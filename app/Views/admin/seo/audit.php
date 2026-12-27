<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
            <a href="<?= url('/admin/seo/dashboard') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-fw-500">
                <i class="fas fa-arrow-left"></i> SEO Dashboard
            </a>
            <span class="nh-c-muted nh-fs-12">/</span>
            <span class="nh-fs-13 nh-fw-600 nh-c-primary">Technical Audit</span>
        </div>
        <h1 class="dashboard-title" style="font-size:1.85rem; font-weight:800; margin:0 0 6px 0; color:var(--text-primary); display:flex; align-items:center; gap:12px;">
            <i class="fas fa-stethoscope nh-c-primary"></i> Technical SEO Crawler &amp; Site Audit
        </h1>
        <p class="dashboard-subtitle nh-maxw-850" style="margin:0; font-size:14px; color:var(--text-secondary)">
            Automated internal crawler identifying broken links, missing metadata, canonical issues, heading hierarchy violations, and indexing obstacles.
        </p>
    </div>
    <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
        <a href="<?= url('/admin/seo/audit/export-csv') ?>" class="btn btn-outline" style="border-radius:10px; font-weight:600; padding:10px 18px;">
            <i class="fas fa-file-csv"></i> Export Issues CSV
        </a>
        <form action="<?= url('/admin/seo/audit/run') ?>" method="POST" class="nh-m-0">
            <?= csrf_field() ?>
            <input type="hidden" name="max_pages" value="50">
            <button type="submit" class="btn btn-primary nh-br-10 nh-fw-700 nh-p-10-20">
                <i class="fas fa-spider"></i> Run Technical SEO Crawl Now
            </button>
        </form>
    </div>
</div>

<!-- SEO MODULE SUB-NAV -->
<div class="nh-d-flex nh-gap-8 nh-flex-wrap nh-mb-20 nh-bb-border nh-pb-12">
    <a href="<?= url('/admin/seo/dashboard') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-chart-line"></i> Dashboard
    </a>
    <a href="<?= url('/admin/seo/audit') ?>" class="btn btn-sm btn-primary nh-br-8 nh-fw-600 nh-fs-13">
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

<?php if (empty($latestAudit)): ?>
    <div class="dashboard-card" style="padding:40px; text-align:center; border-radius:14px;">
        <i class="fas fa-search" style="font-size:40px; color:var(--text-muted); margin-bottom:12px; display:block;"></i>
        <h3 style="font-size:18px; font-weight:700; color:var(--text-primary); margin:0 0 8px 0;">No Technical SEO Audits Recorded Yet</h3>
        <p style="font-size:14px; color:var(--text-secondary); margin:0 0 20px 0;">Run an automated crawl audit to discover broken links, missing meta tags, and indexing issues.</p>
        <form action="<?= url('/admin/seo/audit/run') ?>" method="POST" class="nh-m-0">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-primary" style="padding:10px 24px; font-weight:700; border-radius:8px;">
                <i class="fas fa-play"></i> Start Initial Technical Audit
            </button>
        </form>
    </div>
<?php else: ?>
    <!-- AUDIT SUMMARY KPI CARDS -->
    <div class="grid grid-5 gap-3 mb-4 nh-mb-24">
        <!-- Health Score -->
        <div class="dashboard-card nh-p-20 nh-br-12 nh-b-border nh-bg-card">
            <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Audit Health Score</span>
            <div style="font-size:2.2rem; font-weight:900; margin-top:4px; color:<?= $latestAudit['health_score'] >= 80 ? '#047857' : ($latestAudit['health_score'] >= 60 ? '#b45309' : '#b91c1c') ?>;">
                <?= (int)$latestAudit['health_score'] ?>%
            </div>
            <span class="nh-fs-115 nh-c-muted"><?= (int)$latestAudit['total_pages_scanned'] ?> URLs crawled</span>
        </div>

        <!-- Critical -->
        <div class="dashboard-card nh-p-20 nh-br-12 nh-b-border nh-bg-card">
            <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Critical Issues</span>
            <div style="font-size:2.2rem; font-weight:900; margin-top:4px; color:#b91c1c;">
                <?= (int)$latestAudit['critical_issues_count'] ?>
            </div>
            <span class="nh-fs-115 nh-c-muted">404 errors, missing titles</span>
        </div>

        <!-- High -->
        <div class="dashboard-card nh-p-20 nh-br-12 nh-b-border nh-bg-card">
            <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">High Issues</span>
            <div style="font-size:2.2rem; font-weight:900; margin-top:4px; color:#c2410c;">
                <?= (int)$latestAudit['high_issues_count'] ?>
            </div>
            <span class="nh-fs-115 nh-c-muted">Missing desc &amp; canonicals</span>
        </div>

        <!-- Medium -->
        <div class="dashboard-card nh-p-20 nh-br-12 nh-b-border nh-bg-card">
            <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Medium Issues</span>
            <div style="font-size:2.2rem; font-weight:900; margin-top:4px; color:#854d0e;">
                <?= (int)$latestAudit['medium_issues_count'] ?>
            </div>
            <span class="nh-fs-115 nh-c-muted">Short descriptions, headings</span>
        </div>

        <!-- Low / Info -->
        <div class="dashboard-card nh-p-20 nh-br-12 nh-b-border nh-bg-card">
            <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Low &amp; Notices</span>
            <div style="font-size:2.2rem; font-weight:900; margin-top:4px; color:#1d4ed8;">
                <?= (int)($latestAudit['low_issues_count'] + $latestAudit['info_issues_count']) ?>
            </div>
            <span class="nh-fs-115 nh-c-muted">Minor optimizations</span>
        </div>
    </div>

    <!-- ISSUES TABLE CARD -->
    <div class="dashboard-card mb-4 nh-p-0 nh-br-14 nh-ov-hidden nh-mb-24">
        <div style="padding:18px 22px; border-bottom:1px solid var(--border-color); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
            <h3 class="nh-m-0 nh-fs-16 nh-fw-700 nh-c-text">
                Detected SEO Issues (<?= count($issues) ?>)
            </h3>
            <div class="nh-d-flex nh-gap-8 nh-flex-wrap">
                <a href="<?= url('/admin/seo/audit') ?>" class="btn btn-sm btn-outline <?= empty($currentSeverity) ? 'active' : '' ?>">All Severities</a>
                <a href="<?= url('/admin/seo/audit?severity=Critical') ?>" class="btn btn-sm btn-outline <?= $currentSeverity === 'Critical' ? 'active' : '' ?>" style="color:#b91c1c;">Critical</a>
                <a href="<?= url('/admin/seo/audit?severity=High') ?>" class="btn btn-sm btn-outline <?= $currentSeverity === 'High' ? 'active' : '' ?>" style="color:#c2410c;">High</a>
                <a href="<?= url('/admin/seo/audit?severity=Medium') ?>" class="btn btn-sm btn-outline <?= $currentSeverity === 'Medium' ? 'active' : '' ?>" style="color:#854d0e;">Medium</a>
            </div>
        </div>

        <div class="table-responsive" tabindex="0">
            <table class="data-table nh-w-100 nh-b-collapse">
                <thead>
                    <tr class="nh-bg-main nh-bb-border nh-ta-left nh-fs-12 nh-c-sec nh-tt-upper">
                        <th scope="col" style="padding:12px 18px;">Severity</th>
                        <th scope="col" class="nh-p-12-14">Issue Type</th>
                        <th scope="col" class="nh-p-12-14">Affected URL</th>
                        <th scope="col" class="nh-p-12-14">Description &amp; Solution</th>
                        <th scope="col" style="padding:12px 18px; text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($issues)): ?>
                        <tr>
                            <td colspan="5" class="nh-ta-center nh-p-32 nh-c-muted">
                                <i class="fas fa-check-circle nh-fs-24 nh-c-green nh-d-block nh-mb-8"></i>
                                No issues found for the selected filter!
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($issues as $iss): ?>
                            <tr class="nh-bb-border nh-fs-13" id="issue-row-<?= (int)$iss['id'] ?>">
                                <td style="padding:12px 18px;">
                                    <?php
                                    $sevClass = match($iss['severity']) {
                                        'Critical' => 'badge-danger',
                                        'High' => 'badge-warning',
                                        'Medium' => 'badge-warning',
                                        'Low' => 'badge-info',
                                        default => 'badge-info'
                                    };
                                    ?>
                                    <span class="badge <?= e($sevClass) ?> nh-fs-11">
                                        <?= e($iss['severity']) ?>
                                    </span>
                                </td>
                                <td class="nh-p-12-14 nh-fw-700 nh-c-text nh-ws-nowrap">
                                    <?= e($iss['issue_type']) ?>
                                </td>
                                <td class="nh-maxw-240" style="padding:12px 14px">
                                    <code style="font-size:11.5px; word-break:break-all;"><?= e($iss['url']) ?></code>
                                </td>
                                <td class="nh-p-12-14">
                                    <div class="nh-c-text nh-mb-4 nh-fs-125">
                                        <?= e($iss['description']) ?>
                                    </div>
                                    <div class="nh-fs-115 nh-c-muted">
                                        <strong class="nh-c-primary">Recommended:</strong> <?= e($iss['recommendation']) ?>
                                    </div>
                                </td>
                                <td style="padding:12px 18px; text-align:right; white-space:nowrap;">
                                    <?php if (!empty($iss['is_resolved'])): ?>
                                        <span class="badge badge-success"><i class="fas fa-check"></i> Resolved</span>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-sm btn-outline nh-p-4-10 nh-fs-115 nh-br-6" data-csp-click="resolveIssueAjax" data-csp-arg0="<?= (int)$iss['id'] ?>" data-csp-arg0-type="number">
                                            <i class="fas fa-check"></i> Mark Resolved
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- AUDIT RUN HISTORY -->
    <div class="dashboard-card" style="padding:22px; border-radius:14px;">
        <h3 style="margin:0 0 14px 0; font-size:16px; font-weight:700; color:var(--text-primary);">
            <i class="fas fa-history nh-c-primary nh-mr-8"></i> Historical Technical Audit Runs
        </h3>

        <div class="table-responsive" tabindex="0">
            <table class="data-table nh-w-100 nh-b-collapse nh-fs-13">
                <thead>
                    <tr class="nh-bb-border nh-ta-left nh-c-sec">
                        <th scope="col" class="nh-p-8-12">Run Date</th>
                        <th scope="col" class="nh-p-8-12">Pages Scanned</th>
                        <th scope="col" class="nh-p-8-12">Health Score</th>
                        <th scope="col" class="nh-p-8-12">Critical Issues</th>
                        <th scope="col" class="nh-p-8-12">High Issues</th>
                        <th scope="col" class="nh-p-8-12">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($allRuns as $run): ?>
                        <tr class="nh-bb-border">
                            <td class="nh-p-10-12 nh-fw-600"><?= e(formatDateTime((string)$run['crawl_started_at'])) ?></td>
                            <td class="nh-p-10-12"><?= (int)$run['total_pages_scanned'] ?> URLs</td>
                            <td class="nh-p-10-12">
                                <strong style="color:<?= $run['health_score'] >= 80 ? '#047857' : '#b45309' ?>;"><?= (int)$run['health_score'] ?>%</strong>
                            </td>
                            <td style="padding:10px 12px; color:#b91c1c; font-weight:600;"><?= (int)$run['critical_issues_count'] ?></td>
                            <td style="padding:10px 12px; color:#c2410c;"><?= (int)$run['high_issues_count'] ?></td>
                            <td class="nh-p-10-12">
                                <span class="badge badge-success nh-fs-11"><?= e($run['status']) ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<script nonce="<?= cspNonce() ?>">
(function() {
    function getLiveCsrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.getAttribute('content')) return meta.getAttribute('content');
        return '<?= csrf_token() ?>';
    }

    function resolveIssueAjax(id) {
        var token = getLiveCsrf();
        fetch('<?= url('/admin/seo/audit/resolve') ?>', {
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
                var row = document.getElementById('issue-row-' + id);
                if (row) {
                    row.style.opacity = '0.4';
                    var btn = row.querySelector('button');
                    if (btn) btn.outerHTML = '<span class="badge badge-success"><i class="fas fa-check"></i> Resolved</span>';
                }
                if (typeof window.showToast === 'function') {
                    window.showToast('Audit issue marked resolved.', 'success');
                }
            } else if (typeof window.showToast === 'function') {
                window.showToast(data.error || 'Failed to resolve issue.', 'error');
            }
        })
        .catch(function() {
            if (typeof window.showToast === 'function') {
                window.showToast('Network error resolving issue.', 'error');
            }
        });
    }

    if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
        window.NexHireActions.register({ resolveIssueAjax: resolveIssueAjax });
    }
})();
</script>
