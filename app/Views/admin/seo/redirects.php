<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
            <a href="<?= url('/admin/seo/dashboard') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-fw-500">
                <i class="fas fa-arrow-left"></i> SEO Dashboard
            </a>
            <span class="nh-c-muted nh-fs-12">/</span>
            <span class="nh-fs-13 nh-fw-600 nh-c-primary">404 Monitor &amp; Redirect Manager</span>
        </div>
        <h1 class="dashboard-title" style="font-size:1.85rem; font-weight:800; margin:0 0 6px 0; color:var(--text-primary); display:flex; align-items:center; gap:12px;">
            <i class="fas fa-random nh-c-primary"></i> 404 Monitor &amp; 301 Redirect Manager
        </h1>
        <p class="dashboard-subtitle nh-maxw-850" style="margin:0; font-size:14px; color:var(--text-secondary)">
            Monitor live broken link requests, log real 404 errors, and configure search-engine compliant 301 permanent redirects in one click.
        </p>
    </div>

    <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
        <button type="button" class="btn btn-primary" data-csp-click="openAddRedirectModal" style="border-radius:10px; font-weight:700; padding:10px 18px;">
            <i class="fas fa-plus-circle"></i> Add New 301 Redirect
        </button>
    </div>
</div>

<!-- SEO MODULE SUB-NAV -->
<div class="nh-d-flex nh-gap-8 nh-flex-wrap nh-mb-20 nh-bb-border nh-pb-12">
    <a href="<?= url('/admin/seo/dashboard') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-chart-line"></i> Dashboard
    </a>
    <a href="<?= url('/admin/seo/audit') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-stethoscope"></i> Site Audit
    </a>
    <a href="<?= url('/admin/seo/pages') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-file-alt"></i> Page SEO Manager
    </a>
    <a href="<?= url('/admin/seo/sitemap') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-sitemap"></i> Sitemap
    </a>
    <a href="<?= url('/admin/seo/robots') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-robot"></i> Robots.txt
    </a>
    <a href="<?= url('/admin/seo/indexing') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-paper-plane"></i> Indexing Queue
    </a>
    <a href="<?= url('/admin/seo/search-engines') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-network-wired"></i> Search Engines &amp; AI
    </a>
    <a href="<?= url('/admin/seo/redirects') ?>" class="btn btn-sm btn-primary nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-random"></i> 404s &amp; Redirects
    </a>
    <a href="<?= url('/admin/seo/performance') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-tachometer-alt"></i> PageSpeed &amp; Vitals
    </a>
    <a href="<?= url('/admin/seo/integrations') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-plug"></i> API Integrations
    </a>
</div>

<!-- STATS SUMMARY CARDS -->
<div class="grid grid-4 gap-3 mb-4 nh-mb-24">
    <div class="dashboard-card nh-p-20 nh-br-14 nh-b-border nh-bg-card">
        <span class="nh-fs-115 nh-fw-700 nh-c-sec nh-tt-upper">Active Redirects</span>
        <div style="font-size:2rem; font-weight:900; color:var(--text-primary); margin-top:4px;">
            <?= count($redirects ?? []) ?>
        </div>
        <span class="nh-fs-115 nh-c-muted">Configured 301/302 routes</span>
    </div>

    <div class="dashboard-card nh-p-20 nh-br-14 nh-b-border nh-bg-card">
        <span class="nh-fs-115 nh-fw-700 nh-c-sec nh-tt-upper">Unresolved 404s</span>
        <div style="font-size:2rem; font-weight:900; color:<?= ($stats404['unresolved_count'] ?? 0) > 0 ? '#ef4444' : '#10b981' ?>; margin-top:4px;">
            <?= (int)($stats404['unresolved_count'] ?? 0) ?>
        </div>
        <span class="nh-fs-115 nh-c-muted">URLs needing destination</span>
    </div>

    <div class="dashboard-card nh-p-20 nh-br-14 nh-b-border nh-bg-card">
        <span class="nh-fs-115 nh-fw-700 nh-c-sec nh-tt-upper">Resolved 404 Errors</span>
        <div style="font-size:2rem; font-weight:900; color:#10b981; margin-top:4px;">
            <?= (int)($stats404['resolved_count'] ?? 0) ?>
        </div>
        <span class="nh-fs-115 nh-c-muted">Redirected or marked safe</span>
    </div>

    <div class="dashboard-card nh-p-20 nh-br-14 nh-b-border nh-bg-card">
        <span class="nh-fs-115 nh-fw-700 nh-c-sec nh-tt-upper">Total 404 Hits</span>
        <div style="font-size:2rem; font-weight:900; color:#3b82f6; margin-top:4px;">
            <?= number_format($stats404['total_hits'] ?? 0) ?>
        </div>
        <span class="nh-fs-115 nh-c-muted">Cumulative broken requests</span>
    </div>
</div>

<!-- TABS NAVIGATION -->
<div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12 nh-mb-20 nh-bb-border nh-pb-12">
    <div class="nh-d-flex nh-gap-8 nh-flex-wrap">
        <a href="<?= url('/admin/seo/redirects?tab=redirects') ?>" class="btn btn-sm <?= $currentTab !== '404s' ? 'btn-primary' : 'btn-outline' ?> nh-br-8 nh-fw-600 nh-fs-13">
            <i class="fas fa-directions"></i> Active Redirect Rules (<?= count($redirects ?? []) ?>)
        </a>
        <a href="<?= url('/admin/seo/redirects?tab=404s') ?>" class="btn btn-sm <?= $currentTab === '404s' ? 'btn-primary' : 'btn-outline' ?> nh-br-8 nh-fw-600 nh-fs-13">
            <i class="fas fa-exclamation-triangle"></i> Detected 404 Error Log (<?= count($stats404['logs'] ?? []) ?>)
        </a>
    </div>

    <?php if ($currentTab === '404s'): ?>
        <?php $activeStatus = $statusFilter ?? 'all'; ?>
        <div class="nh-d-flex nh-gap-8 nh-flex-wrap nh-ai-center">
            <a href="<?= url('/admin/seo/redirects?tab=404s&status=all') ?>" class="btn btn-sm <?= $activeStatus === 'all' ? 'btn-primary' : 'btn-outline' ?> nh-br-8 nh-fs-12">
                All
            </a>
            <a href="<?= url('/admin/seo/redirects?tab=404s&status=unresolved') ?>" class="btn btn-sm <?= $activeStatus === 'unresolved' ? 'btn-primary' : 'btn-outline' ?> nh-br-8 nh-fs-12">
                Unresolved (<?= (int)($stats404['unresolved_count'] ?? 0) ?>)
            </a>
            <a href="<?= url('/admin/seo/redirects?tab=404s&status=resolved') ?>" class="btn btn-sm <?= $activeStatus === 'resolved' ? 'btn-primary' : 'btn-outline' ?> nh-br-8 nh-fs-12">
                Resolved (<?= (int)($stats404['resolved_count'] ?? 0) ?>)
            </a>
            <?php if (!empty($stats404['logs'])): ?>
                <form action="<?= url('/admin/seo/404/clear') ?>" method="POST" data-confirm="Clear all resolved 404 log entries?" class="nh-m-0">
                    <?= csrf_field() ?>
                    <input type="hidden" name="only_resolved" value="1">
                    <button type="submit" class="btn btn-sm btn-outline nh-br-8 nh-fs-12">
                        <i class="fas fa-broom"></i> Clean Resolved 404s
                    </button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php if ($currentTab !== '404s'): ?>
    <!-- TAB 1: ACTIVE REDIRECTS TABLE -->
    <div class="dashboard-card nh-p-0 nh-br-14 nh-ov-hidden">
        <div style="padding:18px 22px; border-bottom:1px solid var(--border-color); display:flex; justify-content:space-between; align-items:center;">
            <h3 class="nh-m-0 nh-fs-16 nh-fw-700 nh-c-text">
                Configured URL Redirects (<?= count($redirects ?? []) ?>)
            </h3>
            <span class="nh-fs-12 nh-c-muted">
                Executed automatically on incoming HTTP requests
            </span>
        </div>

        <div class="table-responsive">
            <table class="data-table nh-w-100 nh-b-collapse nh-fs-13">
                <thead>
                    <tr class="nh-bg-main nh-bb-border nh-ta-left nh-c-sec nh-fs-12 nh-tt-upper">
                        <th scope="col" style="padding:12px 18px;">Source URL (Old Path)</th>
                        <th scope="col" class="nh-p-12-14">Target Destination (New URL)</th>
                        <th scope="col" class="nh-p-12-14">Status Code</th>
                        <th scope="col" class="nh-p-12-14">Hits</th>
                        <th scope="col" class="nh-p-12-14">Last Accessed</th>
                        <th scope="col" style="padding:12px 18px; text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($redirects)): ?>
                        <tr>
                            <td colspan="6" style="text-align:center; padding:36px; color:var(--text-muted);">
                                <i class="fas fa-random" style="font-size:32px; margin-bottom:8px; display:block; opacity:0.5;"></i>
                                No active redirects configured. Click "Add New 301 Redirect" above or convert a 404 in the Detected 404s tab.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($redirects as $r): ?>
                            <tr class="nh-bb-border">
                                <td style="padding:12px 18px; font-weight:600; font-family:monospace; color:var(--text-primary);">
                                    <?= e($r['source_url']) ?>
                                </td>
                                <td class="nh-p-12-14 nh-ff-mono nh-c-primary">
                                    <a href="<?= e($r['target_url']) ?>" target="_blank" class="nh-c-primary nh-td-none">
                                        <?= e($r['target_url']) ?> <i class="fas fa-external-link-alt nh-fs-10"></i>
                                    </a>
                                </td>
                                <td class="nh-p-12-14">
                                    <span class="badge <?= (int)$r['status_code'] === 301 ? 'badge-success' : 'badge-info' ?> nh-fs-11">
                                        <?= (int)$r['status_code'] === 301 ? '301 Permanent' : ((int)$r['status_code'] === 302 ? '302 Temporary' : (int)$r['status_code']) ?>
                                    </span>
                                </td>
                                <td class="nh-p-12-14 nh-fw-700 nh-c-text">
                                    <?= number_format($r['hits_count']) ?>
                                </td>
                                <td class="nh-p-12-14 nh-c-muted nh-fs-12">
                                    <?= !empty($r['last_accessed_at']) ? e(formatDateTime((string)$r['last_accessed_at'])) : 'Never accessed' ?>
                                </td>
                                <td style="padding:12px 18px; text-align:right;">
                                    <form action="<?= url('/admin/seo/redirects/delete') ?>" method="POST" data-confirm="Delete this redirect rule?" class="nh-d-iblock nh-m-0">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline nh-c-danger nh-br-6 nh-p-4-10 nh-fs-115">
                                            <i class="fas fa-trash"></i> Delete
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php else: ?>
    <!-- TAB 2: DETECTED 404 ERRORS LOG -->
    <div class="dashboard-card nh-p-0 nh-br-14 nh-ov-hidden">
        <div style="padding:18px 22px; border-bottom:1px solid var(--border-color); display:flex; justify-content:space-between; align-items:center;">
            <h3 class="nh-m-0 nh-fs-16 nh-fw-700 nh-c-text">
                Detected 404 URL Requests (<?= count($stats404['logs'] ?? []) ?>)
            </h3>
            <span class="nh-fs-12 nh-c-muted">
                Click <strong>1-Click 301 Redirect</strong> to fix broken links instantly
            </span>
        </div>

        <div class="table-responsive">
            <table class="data-table nh-w-100 nh-b-collapse nh-fs-13">
                <thead>
                    <tr class="nh-bg-main nh-bb-border nh-ta-left nh-c-sec nh-fs-12 nh-tt-upper">
                        <th scope="col" style="padding:12px 18px;">Requested Missing URL</th>
                        <th scope="col" class="nh-p-12-14">Hits</th>
                        <th scope="col" class="nh-p-12-14">Referrer</th>
                        <th scope="col" class="nh-p-12-14">Last Detected</th>
                        <th scope="col" class="nh-p-12-14">Status</th>
                        <th scope="col" style="padding:12px 18px; text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($stats404['logs'])): ?>
                        <tr>
                            <td colspan="6" style="text-align:center; padding:36px; color:var(--text-muted);">
                                <i class="fas fa-check-circle" style="font-size:32px; color:#10b981; margin-bottom:8px; display:block;"></i>
                                Excellent! No broken 404 URLs currently detected.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($stats404['logs'] as $log): ?>
                            <tr class="nh-bb-border">
                                <td class="nh-maxw-280" style="padding:12px 18px; font-family:monospace; font-weight:700; color:var(--text-primary); word-break:break-all">
                                    <?= e($log['url']) ?>
                                    <?php if (!empty($log['redirect_to'])): ?>
                                        <div class="nh-fs-11 nh-c-green nh-fw-400 nh-mt-2">
                                            &rarr; Redirects to: <code><?= e($log['redirect_to']) ?></code>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td style="padding:12px 14px; font-weight:800; color:<?= (int)$log['hits_count'] > 5 ? '#b91c1c' : 'var(--text-primary)' ?>;">
                                    <?= number_format($log['hits_count']) ?>
                                </td>
                                <td class="nh-maxw-200" style="padding:12px 14px; font-size:12px; color:var(--text-muted); overflow:hidden; text-overflow:ellipsis; white-space:nowrap">
                                    <?= !empty($log['referrer']) ? e($log['referrer']) : '<span style="color:var(--text-muted);">Direct / None</span>' ?>
                                </td>
                                <td class="nh-p-12-14 nh-c-muted nh-fs-12">
                                    <?= e(formatDateTime((string)$log['last_detected_at'])) ?>
                                </td>
                                <td class="nh-p-12-14">
                                    <span class="badge <?= !empty($log['is_resolved']) ? 'badge-success' : 'badge-danger' ?> nh-fs-11">
                                        <?= !empty($log['is_resolved']) ? 'Resolved' : 'Unresolved' ?>
                                    </span>
                                </td>
                                <td style="padding:12px 18px; text-align:right;">
                                    <div class="nh-d-flex nh-gap-6 nh-jc-end nh-ai-center">
                                        <button type="button" class="btn btn-sm btn-primary nh-p-4-10 nh-fs-115 nh-br-6 nh-fw-600" data-csp-click="oneClickRedirect" data-csp-arg0="<?= e($log['url']) ?>">
                                            <i class="fas fa-random"></i> 1-Click 301
                                        </button>
                                        <form action="<?= url('/admin/seo/404/delete') ?>" method="POST" data-confirm="Delete this 404 log entry?" class="nh-d-iblock nh-m-0">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= (int)$log['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline nh-c-muted nh-br-6 nh-p-4-8 nh-fs-11" title="Dismiss log">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<!-- MODAL: ADD / EDIT REDIRECT -->
<div id="redirectModal" style="display:none; position:fixed; z-index:9999; inset:0; background:rgba(0,0,0,0.6); align-items:center; justify-content:center; padding:16px;" role="dialog" aria-modal="true" aria-labelledby="redirectModalTitle">
    <div class="dashboard-card nh-maxw-520" style="background:var(--bg-card); width:100%; border-radius:16px; padding:24px; box-shadow:0 20px 40px rgba(0,0,0,0.3); border:1px solid var(--border-color); max-height:90dvh; overflow-y:auto">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-18 nh-bb-border nh-pb-12">
            <h3 id="redirectModalTitle" class="nh-m-0 nh-fs-16 nh-fw-800 nh-c-text nh-d-flex nh-ai-center nh-gap-8">
                <i class="fas fa-random nh-c-primary"></i> Configure URL Redirect
            </h3>
            <button type="button" data-csp-click="closeRedirectModal" aria-label="Close" class="nh-bg-none nh-b-none nh-c-muted nh-fs-18 nh-cur-pointer nh-modal-close-44 nh-br-8 nh-d-flex nh-ai-center nh-jc-center">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <form action="<?= url('/admin/seo/redirects/save') ?>" method="POST">
            <?= csrf_field() ?>

            <div class="form-group mb-3 nh-mb-16">
                <label for="modalSourceUrl" class="nh-fw-700 nh-fs-13 nh-c-text nh-d-block nh-mb-6">
                    Source URL (Old Path) <span class="nh-c-danger">*</span>
                </label>
                <input type="text" name="source_url" id="modalSourceUrl" required placeholder="e.g. /old-jobs or /jobs/angular-dev" class="form-control nh-w-100 nh-br-8 nh-p-10-14 nh-b-border nh-bg-main nh-c-text nh-ff-mono">
                <span class="nh-fs-115 nh-c-muted nh-d-block nh-mt-4">The path visitors or crawlers are trying to reach.</span>
            </div>

            <div class="form-group mb-3 nh-mb-16">
                <label for="modalTargetUrl" class="nh-fw-700 nh-fs-13 nh-c-text nh-d-block nh-mb-6">
                    Target Destination (New URL) <span class="nh-c-danger">*</span>
                </label>
                <input type="text" name="target_url" id="modalTargetUrl" required placeholder="e.g. /jobs or https://example.com/new-path" class="form-control nh-w-100 nh-br-8 nh-p-10-14 nh-b-border nh-bg-main nh-c-text nh-ff-mono">
                <span class="nh-fs-115 nh-c-muted nh-d-block nh-mt-4">Where the request will be automatically forwarded.</span>
            </div>

            <div class="form-group mb-4 nh-mb-20">
                <label for="modalStatusCode" class="nh-fw-700 nh-fs-13 nh-c-text nh-d-block nh-mb-6">
                    HTTP Redirect Status Code
                </label>
                <select name="status_code" id="modalStatusCode" class="form-control" style="width:100%; height:42px; border-radius:8px; padding:0 14px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-primary);">
                    <option value="301" selected>301 Moved Permanently (SEO Standard &bull; Recommended)</option>
                    <option value="302">302 Found (Temporary Redirect)</option>
                    <option value="307">307 Temporary Redirect</option>
                    <option value="308">308 Permanent Redirect</option>
                </select>
                <span class="nh-fs-115 nh-c-muted nh-d-block nh-mt-4">301 transfers ranking equity and link juice to the destination.</span>
            </div>

            <div class="nh-d-flex nh-jc-end nh-gap-10">
                <button type="button" class="btn btn-outline" data-csp-click="closeRedirectModal" style="padding:10px 18px; border-radius:8px; font-weight:600;">
                    Cancel
                </button>
                <button type="submit" class="btn btn-primary" style="padding:10px 22px; border-radius:8px; font-weight:700;">
                    <i class="fas fa-save"></i> Save &amp; Activate Redirect
                </button>
            </div>
        </form>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
(function() {
    var modal = document.getElementById('redirectModal');

    function openAddRedirectModal(source, target) {
        if (!modal) return;
        var src = document.getElementById('modalSourceUrl');
        var tgt = document.getElementById('modalTargetUrl');
        if (src) src.value = source || '';
        if (tgt) tgt.value = target || '';
        modal.style.display = 'flex';
        if (!(source || '') && src) {
            src.focus();
        } else if (tgt) {
            tgt.focus();
        }
    }

    function closeRedirectModal() {
        if (modal) modal.style.display = 'none';
    }

    function oneClickRedirect(brokenUrl) {
        openAddRedirectModal(brokenUrl, '/jobs');
    }

    var bind = window.registerTabListener || function(el, ev, fn) { el.addEventListener(ev, fn); };
    bind(document, 'keydown', function(e) {
        if (e.key === 'Escape' && modal && modal.style.display === 'flex') {
            closeRedirectModal();
        }
    });

    if (modal) {
        modal.addEventListener('click', function(e) {
            if (e.target === modal) {
                closeRedirectModal();
            }
        });
    }

    if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
        window.NexHireActions.register({
            openAddRedirectModal: openAddRedirectModal,
            closeRedirectModal: closeRedirectModal,
            oneClickRedirect: oneClickRedirect
        });
    }
})();
</script>
