<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
            <a href="<?= url('/admin/seo/dashboard') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-fw-500">
                <i class="fas fa-arrow-left"></i> SEO Dashboard
            </a>
            <span class="nh-c-muted nh-fs-12">/</span>
            <span class="nh-fs-13 nh-fw-600 nh-c-primary">Indexing Queue &amp; Inspection</span>
        </div>
        <h1 class="dashboard-title" style="font-size:1.85rem; font-weight:800; margin:0 0 6px 0; color:var(--text-primary); display:flex; align-items:center; gap:12px;">
            <i class="fas fa-paper-plane nh-c-primary"></i> Search Engine Indexing Queue &amp; URL Inspection
        </h1>
        <p class="dashboard-subtitle nh-maxw-850" style="margin:0; font-size:14px; color:var(--text-secondary)">
            Manage automated submission queues across Google, Bing, Yahoo!, Yandex, DuckDuckGo, and Baidu. Inspect live indexability of any portal URL.
        </p>
    </div>
    <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
        <form action="<?= url('/admin/seo/indexing/process') ?>" method="POST" class="nh-m-0">
            <?= csrf_field() ?>
            <input type="hidden" name="batch_size" value="25">
            <button type="submit" class="btn btn-primary" style="border-radius:10px; font-weight:700; padding:10px 18px;">
                <i class="fas fa-play"></i> Process Queue Now (25 Batch)
            </button>
        </form>
        <form action="<?= url('/admin/seo/indexing/retry') ?>" method="POST" class="nh-m-0">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-outline nh-br-10 nh-fw-600 nh-p-10-16">
                <i class="fas fa-redo"></i> Retry Failed
            </button>
        </form>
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
    <a href="<?= url('/admin/seo/indexing') ?>" class="btn btn-sm btn-primary nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-paper-plane"></i> Indexing Queue
    </a>
    <a href="<?= url('/admin/seo/search-engines') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-network-wired"></i> Search Engines &amp; AI
    </a>
    <a href="<?= url('/admin/seo/redirects') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-random"></i> 404s &amp; Redirects
    </a>
    <a href="<?= url('/admin/seo/performance') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-tachometer-alt"></i> PageSpeed &amp; Vitals
    </a>
    <a href="<?= url('/admin/seo/integrations') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-plug"></i> API Integrations
    </a>
</div>

<!-- QUEUE KPI CARDS -->
<div class="grid grid-5 gap-3 mb-4 nh-mb-24">
    <div class="dashboard-card" style="padding:18px 20px; border-radius:12px; background:var(--bg-card); border:1px solid var(--border-color);">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Total in Queue</span>
        <div style="font-size:1.8rem; font-weight:800; color:var(--text-primary); margin-top:4px;"><?= number_format($stats['total'] ?? 0) ?></div>
        <span class="nh-fs-115 nh-c-muted">Cumulative items</span>
    </div>

    <div class="dashboard-card" style="padding:18px 20px; border-radius:12px; background:var(--bg-card); border:1px solid var(--border-color);">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Pending</span>
        <div style="font-size:1.8rem; font-weight:800; color:#f59e0b; margin-top:4px;"><?= number_format($stats['pending'] ?? 0) ?></div>
        <span class="nh-fs-115 nh-c-muted">Awaiting batch dispatch</span>
    </div>

    <div class="dashboard-card" style="padding:18px 20px; border-radius:12px; background:var(--bg-card); border:1px solid var(--border-color);">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Submitted</span>
        <div style="font-size:1.8rem; font-weight:800; color:#3b82f6; margin-top:4px;"><?= number_format($stats['submitted'] ?? 0) ?></div>
        <span class="nh-fs-115 nh-c-muted">Dispatched to crawlers</span>
    </div>

    <div class="dashboard-card" style="padding:18px 20px; border-radius:12px; background:var(--bg-card); border:1px solid var(--border-color);">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Indexed / Confirmed</span>
        <div style="font-size:1.8rem; font-weight:800; color:#10b981; margin-top:4px;"><?= number_format($stats['indexed'] ?? 0) ?></div>
        <span class="nh-fs-115 nh-c-muted">Active in SERPs</span>
    </div>

    <div class="dashboard-card" style="padding:18px 20px; border-radius:12px; background:var(--bg-card); border:1px solid var(--border-color);">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Errors</span>
        <div style="font-size:1.8rem; font-weight:800; color:#ef4444; margin-top:4px;"><?= number_format($stats['error'] ?? 0) ?></div>
        <span class="nh-fs-115 nh-c-muted">Encountered issues</span>
    </div>
</div>

<!-- LIVE URL INSPECTION TOOL -->
<div class="dashboard-card mb-4" style="padding:22px; border-radius:14px; margin-bottom:24px; border:1px solid var(--border-color);">
    <h3 style="margin:0 0 8px 0; font-size:16px; font-weight:700; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
        <i class="fas fa-search nh-c-primary"></i> Live URL Inspection Tool
    </h3>
    <p style="margin:0 0 16px 0; font-size:13px; color:var(--text-secondary);">
        Inspect any URL on this domain to verify crawling status, canonical declaration, robots.txt accessibility, and sitemap inclusion.
    </p>

    <div class="nh-d-flex nh-gap-12 nh-ai-center nh-flex-wrap nh-mb-16">
        <div class="nh-flex-min-280">
            <label for="inspectUrlInput" class="sr-only">URL to inspect</label>
            <input type="text" id="inspectUrlInput" placeholder="e.g. /jobs or https://yoursite.com/jobs/senior-developer" class="form-control" style="width:100%; height:44px; border-radius:8px; padding:0 14px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-primary);">
        </div>
        <button type="button" class="btn btn-primary" data-csp-click="runUrlInspection" id="btnInspect" style="height:44px; padding:0 22px; border-radius:8px; font-weight:700;">
            <i class="fas fa-microscope" id="inspectSpinner"></i> Inspect URL
        </button>
    </div>

    <!-- Inspection Results Container -->
    <div id="inspectionResultBox" style="display:none; padding:16px 20px; border-radius:10px; background:var(--bg-main); border:1px solid var(--border-color);">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-12 nh-bb-border nh-pb-10">
            <strong id="inspectTargetDisplay" style="font-size:14px; color:var(--text-primary); word-break:break-all;"></strong>
            <span id="inspectVerdictBadge" class="badge"></span>
        </div>
        <div class="grid grid-4 gap-3 nh-fs-13">
            <div>
                <span class="nh-c-muted nh-d-block nh-fs-115 nh-tt-upper">Robots.txt Access</span>
                <strong id="inspectRobotsStatus" class="nh-fs-13"></strong>
            </div>
            <div>
                <span class="nh-c-muted nh-d-block nh-fs-115 nh-tt-upper">Sitemap Inclusion</span>
                <strong id="inspectSitemapStatus" class="nh-fs-13"></strong>
            </div>
            <div>
                <span class="nh-c-muted nh-d-block nh-fs-115 nh-tt-upper">Meta Robots</span>
                <strong id="inspectRobotsDirective" class="nh-fs-13"></strong>
            </div>
            <div>
                <span class="nh-c-muted nh-d-block nh-fs-115 nh-tt-upper">Queue Status</span>
                <strong id="inspectQueueStatus" class="nh-fs-13"></strong>
            </div>
        </div>
    </div>
</div>

<div class="grid grid-3 gap-3 mb-4">
    <!-- Queue Management & Table (2 Cols) -->
    <div class="grid-col-2">
        <div class="dashboard-card nh-p-0 nh-br-14 nh-ov-hidden">
            <div style="padding:18px 22px; border-bottom:1px solid var(--border-color); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                <h3 class="nh-m-0 nh-fs-16 nh-fw-700 nh-c-text">
                    Active Queue Items (<?= count($queueItems) ?>)
                </h3>
                <div class="nh-d-flex nh-gap-8 nh-flex-wrap">
                    <a href="<?= url('/admin/seo/indexing') ?>" class="btn btn-sm btn-outline <?= empty($currentStatus) ? 'active' : '' ?>">All</a>
                    <a href="<?= url('/admin/seo/indexing?status=pending') ?>" class="btn btn-sm btn-outline <?= $currentStatus === 'pending' ? 'active' : '' ?>">Pending</a>
                    <a href="<?= url('/admin/seo/indexing?status=submitted') ?>" class="btn btn-sm btn-outline <?= $currentStatus === 'submitted' ? 'active' : '' ?>">Submitted</a>
                    <a href="<?= url('/admin/seo/indexing?status=error') ?>" class="btn btn-sm btn-outline <?= $currentStatus === 'error' ? 'active' : '' ?>">Errors</a>
                </div>
            </div>

            <div class="table-responsive">
                <table class="data-table nh-w-100 nh-b-collapse">
                    <thead>
                        <tr class="nh-bg-main nh-bb-border nh-ta-left nh-fs-12 nh-c-sec nh-tt-upper">
                            <th scope="col" class="nh-p-12-16">URL / Title</th>
                            <th scope="col" class="nh-p-12-14">Engine</th>
                            <th scope="col" class="nh-p-12-14">Status</th>
                            <th scope="col" class="nh-p-12-14">Retries</th>
                            <th scope="col" class="nh-p-12-16 nh-ta-right">Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($queueItems)): ?>
                            <tr>
                                <td colspan="5" class="nh-ta-center nh-p-32 nh-c-muted">
                                    <i class="fas fa-check-circle nh-fs-24 nh-c-green nh-d-block nh-mb-8"></i>
                                    Indexing queue is currently clear. No pending or error items!
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($queueItems as $qi): ?>
                                <tr class="nh-bb-border nh-fs-13">
                                    <td class="nh-maxw-280" style="padding:12px 16px">
                                        <div class="nh-fw-600 nh-c-text nh-mb-2">
                                            <?= e($qi['page_title'] ?: $qi['url']) ?>
                                        </div>
                                        <div style="font-size:11.5px; color:var(--text-muted); font-family:monospace; word-break:break-all;">
                                            <?= e($qi['url']) ?>
                                        </div>
                                        <?php if (!empty($qi['error_details'])): ?>
                                            <div class="nh-fs-11 nh-c-danger nh-mt-2">
                                                <i class="fas fa-exclamation-circle"></i> <?= e($qi['error_details']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="nh-p-12-14">
                                        <span class="badge badge-info" style="font-size:11px; text-transform:capitalize;">
                                            <?= e($qi['search_engine']) ?>
                                        </span>
                                    </td>
                                    <td class="nh-p-12-14">
                                        <?php
                                        $badgeClass = match($qi['status']) {
                                            'submitted' => 'badge-info',
                                            'indexed' => 'badge-success',
                                            'error' => 'badge-danger',
                                            default => 'badge-warning'
                                        };
                                        ?>
                                        <span class="badge <?= e($badgeClass) ?>" style="font-size:11px; text-transform:capitalize;">
                                            <?= e($qi['status']) ?>
                                        </span>
                                    </td>
                                    <td class="nh-p-12-14 nh-fw-600 nh-c-sec">
                                        <?= (int)$qi['retry_count'] ?>
                                    </td>
                                    <td class="nh-p-12-16 nh-ta-right nh-fs-12 nh-c-muted nh-ws-nowrap">
                                        <?= e(formatDateTime((string)$qi['created_at'])) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Enqueue Panel & Engine Stats (1 Col) -->
    <div class="grid-col-1">
        <!-- Manual Enqueue Card -->
        <div class="dashboard-card mb-4" style="padding:22px; border-radius:14px; margin-bottom:20px;">
            <h3 style="margin:0 0 14px 0; font-size:16px; font-weight:700; color:var(--text-primary);">
                <i class="fas fa-plus-circle nh-c-primary nh-mr-6"></i> Enqueue URLs Manually
            </h3>

            <form action="<?= url('/admin/seo/indexing/submit') ?>" method="POST">
                <?= csrf_field() ?>

                <div class="form-group mb-3 nh-mb-14">
                    <label for="idxSingleUrl" class="nh-fw-700 nh-fs-13 nh-c-text nh-d-block nh-mb-6">Single URL</label>
                    <input id="idxSingleUrl" type="text" name="url" placeholder="https://... or /jobs/slug" class="form-control nh-w-100 nh-br-8 nh-p-10-12 nh-b-border nh-bg-main nh-c-text">
                </div>

                <div class="form-group mb-3 nh-mb-14">
                    <label for="idxBulkUrls" class="nh-fw-700 nh-fs-13 nh-c-text nh-d-block nh-mb-6">Or Bulk URLs (One per line)</label>
                    <textarea id="idxBulkUrls" name="bulk_urls" rows="4" placeholder="/jobs/developer&#10;/jobs/designer&#10;/blogs/career-guide" class="form-control nh-w-100 nh-ff-mono nh-fs-12 nh-br-8 nh-p-10-12 nh-b-border nh-bg-main nh-c-text"></textarea>
                </div>

                <div class="form-group mb-3 nh-mb-16">
                    <label for="idxTargetEngine" class="nh-fw-700 nh-fs-13 nh-c-text nh-d-block nh-mb-6">Target Search Engine</label>
                    <select id="idxTargetEngine" name="search_engine" class="form-control" style="width:100%; height:40px; border-radius:8px; padding:0 12px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-primary);">
                        <option value="all">All Engines (Google, Bing, IndexNow)</option>
                        <option value="google">Google Search Console</option>
                        <option value="bing">Microsoft Bing Webmaster</option>
                        <option value="indexnow">IndexNow API</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-primary nh-w-100 nh-p-10 nh-fw-700 nh-br-8">
                    <i class="fas fa-plus"></i> Add to Indexing Queue
                </button>
            </form>
        </div>

        <!-- Direct Google Indexing API Card -->
        <div class="dashboard-card mb-4" style="padding:22px; border-radius:14px; margin-bottom:20px; border:1px solid #ea4335;">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-12">
                <h3 class="nh-m-0 nh-fs-16 nh-fw-700 nh-c-text nh-d-flex nh-ai-center nh-gap-8">
                    <i class="fab fa-google" style="color:#ea4335;"></i> Google Indexing API
                </h3>
                <span class="badge badge-success nh-fs-105">Direct v3</span>
            </div>
            <p style="margin:0 0 14px 0; font-size:12.5px; color:var(--text-secondary);">
                Instantly notify Google bots when job postings or broadcasts are added, updated, or removed.
            </p>

            <form action="<?= url('/admin/seo/indexing/google-api') ?>" method="POST">
                <?= csrf_field() ?>

                <div class="form-group mb-3 nh-mb-12">
                    <label for="idxGoogleUrls" style="font-weight:700; font-size:12.5px; color:var(--text-primary); display:block; margin-bottom:5px;">URLs (One per line)</label>
                    <textarea id="idxGoogleUrls" name="urls" rows="3" placeholder="/jobs/senior-software-engineer-101&#10;/jobs/product-manager-102" class="form-control nh-w-100 nh-ff-mono nh-fs-12 nh-br-8 nh-p-10-12 nh-b-border nh-bg-main nh-c-text"></textarea>
                </div>

                <div class="form-group mb-3 nh-mb-14">
                    <label for="idxGoogleActionType" style="font-weight:700; font-size:12.5px; color:var(--text-primary); display:block; margin-bottom:5px;">Action Type</label>
                    <select id="idxGoogleActionType" name="action_type" class="form-control" style="width:100%; height:38px; border-radius:8px; padding:0 12px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-primary);">
                        <option value="URL_UPDATED">URL_UPDATED (Publish or Update)</option>
                        <option value="URL_DELETED">URL_DELETED (Job Expired or Removed)</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-outline" style="width:100%; padding:9px; font-weight:700; border-radius:8px; color:#b91c1c; border-color:#b91c1c;">
                    <i class="fab fa-google"></i> Push to Google Indexing API
                </button>
            </form>
        </div>

        <!-- Engines Monitored -->
        <div class="dashboard-card" style="padding:22px; border-radius:14px;">
            <h3 style="margin:0 0 14px 0; font-size:15px; font-weight:700; color:var(--text-primary);">
                <i class="fas fa-network-wired nh-c-primary nh-mr-6"></i> Supported Search Engines
            </h3>

            <div class="nh-d-flex nh-flex-col nh-gap-10 nh-fs-13">
                <div class="nh-d-flex nh-jc-between nh-ai-center">
                    <span><i class="fab fa-google" style="color:#ea4335; width:20px;"></i> Google Search</span>
                    <span class="badge badge-success">API &amp; Ping Active</span>
                </div>
                <div class="nh-d-flex nh-jc-between nh-ai-center">
                    <span><i class="fab fa-microsoft" style="color:#00a4ef; width:20px;"></i> Microsoft Bing</span>
                    <span class="badge badge-success">IndexNow Ready</span>
                </div>
                <div class="nh-d-flex nh-jc-between nh-ai-center">
                    <span><i class="fab fa-yahoo" style="color:#720e9e; width:20px;"></i> Yahoo! Search</span>
                    <span class="badge badge-success">IndexNow Synced</span>
                </div>
                <div class="nh-d-flex nh-jc-between nh-ai-center">
                    <span><i class="fas fa-search" style="color:#de5833; width:20px;"></i> DuckDuckGo</span>
                    <span class="badge badge-success">IndexNow Synced</span>
                </div>
                <div class="nh-d-flex nh-jc-between nh-ai-center">
                    <span><i class="fas fa-globe" style="color:#fc3f1d; width:20px;"></i> Yandex &amp; Baidu</span>
                    <span class="badge badge-success">Auto-Notified</span>
                </div>
            </div>
        </div>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
(function() {
    function notify(msg, type) {
        if (typeof window.showToast === 'function') {
            window.showToast(msg, type || 'info');
        }
    }

    function getLiveCsrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.getAttribute('content')) return meta.getAttribute('content');
        return '<?= csrf_token() ?>';
    }

    function runUrlInspection() {
        var input = document.getElementById('inspectUrlInput');
        var url = input ? input.value.trim() : '';
        if (!url) {
            notify('Please enter a valid page URL to inspect.', 'warning');
            if (input) input.focus();
            return;
        }

        var btn = document.getElementById('btnInspect');
        var spinner = document.getElementById('inspectSpinner');
        var box = document.getElementById('inspectionResultBox');
        var token = getLiveCsrf();

        if (btn) btn.disabled = true;
        if (spinner) spinner.className = 'fas fa-spinner fa-spin';

        fetch('<?= url('/admin/seo/indexing/inspect') ?>', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': token
            },
            body: '<?= CSRF_TOKEN_NAME ?>=' + encodeURIComponent(token) + '&url=' + encodeURIComponent(url)
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (btn) btn.disabled = false;
            if (spinner) spinner.className = 'fas fa-microscope';

            if (data.success && data.report && box) {
                var r = data.report;
                box.style.display = 'block';
                document.getElementById('inspectTargetDisplay').textContent = r.url;

                var badge = document.getElementById('inspectVerdictBadge');
                badge.textContent = r.is_indexable ? 'Indexable' : 'Warnings';
                badge.className = 'badge ' + (r.is_indexable ? 'badge-success' : 'badge-warning');

                var robEl = document.getElementById('inspectRobotsStatus');
                robEl.textContent = r.robots_blocked ? 'Blocked by robots.txt' : 'Allowed';
                robEl.style.color = r.robots_blocked ? 'var(--danger)' : '#047857';

                var smEl = document.getElementById('inspectSitemapStatus');
                smEl.textContent = r.in_sitemap ? 'Included in sitemap.xml' : 'Not in sitemap.xml';
                smEl.style.color = r.in_sitemap ? '#047857' : '#92400e';

                document.getElementById('inspectRobotsDirective').textContent = r.robots_directive;
                document.getElementById('inspectQueueStatus').textContent = r.queue_status;
            } else {
                notify(data.error || 'Inspection failed.', 'error');
            }
        })
        .catch(function() {
            if (btn) btn.disabled = false;
            if (spinner) spinner.className = 'fas fa-microscope';
            notify('Network error while running URL inspection.', 'error');
        });
    }

    if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
        window.NexHireActions.register({ runUrlInspection: runUrlInspection });
    }
})();
</script>
