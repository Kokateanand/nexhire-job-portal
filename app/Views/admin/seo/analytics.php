<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
            <a href="<?= url('/admin/seo/dashboard') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-fw-500">
                <i class="fas fa-arrow-left"></i> SEO Dashboard
            </a>
            <span class="nh-c-muted nh-fs-12">/</span>
            <span class="nh-fs-13 nh-fw-600 nh-c-primary">Search &amp; Traffic Analytics</span>
        </div>
        <h1 class="dashboard-title" style="font-size:1.85rem; font-weight:800; margin:0 0 6px 0; color:var(--text-primary); display:flex; align-items:center; gap:12px;">
            <i class="fas fa-chart-pie nh-c-primary"></i> Google Search Console &amp; Traffic Analytics
        </h1>
        <p class="dashboard-subtitle nh-maxw-850" style="margin:0; font-size:14px; color:var(--text-secondary)">
            Comprehensive performance metrics: Clicks, Impressions, Average Click-Through Rate (CTR), and top-performing landing page rankings.
        </p>
    </div>
    <div class="nh-d-flex nh-gap-10 nh-ai-center">
        <a href="<?= url('/admin/seo/integrations') ?>" class="btn btn-outline" style="border-radius:10px; font-weight:600; padding:10px 18px;">
            <i class="fas fa-plug"></i> Integration Settings
        </a>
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
    <a href="<?= url('/admin/seo/redirects') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-random"></i> 404s &amp; Redirects
    </a>
    <a href="<?= url('/admin/seo/performance') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-tachometer-alt"></i> PageSpeed &amp; Vitals
    </a>
    <a href="<?= url('/admin/seo/analytics') ?>" class="btn btn-sm btn-primary nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-chart-pie"></i> Analytics &amp; GSC
    </a>
    <a href="<?= url('/admin/seo/integrations') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-plug"></i> API Integrations
    </a>
</div>

<!-- API CONNECTION STATUS BANNER -->
<div class="dashboard-card mb-4" style="padding:18px 20px; border-radius:12px; margin-bottom:24px; border:1px solid var(--border-color);">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-14">
        <div class="nh-d-flex nh-ai-center nh-flex-wrap nh-gap-20">
            <div>
                <span class="nh-fs-115 nh-c-muted nh-d-block nh-tt-upper">Google Search Console:</span>
                <?php if ($gscConnected || !empty($googleVerification)): ?>
                    <strong style="color:#047857; font-size:13px;"><i class="fas fa-check-circle"></i> Connected (Site Verification Tag Active)</strong>
                <?php else: ?>
                    <strong style="color:#b91c1c; font-size:13px;"><i class="fas fa-times-circle"></i> Not Connected</strong>
                <?php endif; ?>
            </div>
            <div style="height:28px; width:1px; background:var(--border-color);" class="hide-mobile"></div>
            <div>
                <span class="nh-fs-115 nh-c-muted nh-d-block nh-tt-upper">Google Analytics 4:</span>
                <?php if ($gaConnected || !empty($gaId)): ?>
                    <strong style="color:#047857; font-size:13px;"><i class="fas fa-check-circle"></i> Configured (ID: <?= e($gaId) ?>)</strong>
                <?php else: ?>
                    <strong style="color:#b91c1c; font-size:13px;"><i class="fas fa-times-circle"></i> Not Configured</strong>
                <?php endif; ?>
            </div>
        </div>
        <div class="nh-d-flex nh-gap-8 nh-ai-center nh-flex-wrap">
            <form action="<?= url('/admin/seo/analytics/verify-tag') ?>" method="POST" class="nh-m-0">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-12">
                    <i class="fas fa-check-double"></i> Verify Public Tag &amp; Admin Exclusion
                </button>
            </form>
            <a href="<?= url('/admin/seo/integrations') ?>" class="btn btn-sm btn-primary nh-br-8 nh-fw-600 nh-fs-12">
                <i class="fas fa-cog"></i> Configure Accounts &rarr;
            </a>
        </div>
    </div>
</div>

<?php if (!$gscConnected && empty($googleVerification)): ?>
    <!-- NOT CONNECTED GUIDANCE CARD -->
    <div class="dashboard-card mb-4" style="padding:24px; border-radius:14px; background:rgba(234, 67, 53, 0.05); border:1.5px solid rgba(234, 67, 53, 0.25); margin-bottom:24px;">
        <div class="nh-d-flex nh-ai-start nh-gap-16">
            <div style="width:48px; height:48px; border-radius:12px; background:rgba(234, 67, 53, 0.12); color:#ea4335; display:flex; align-items:center; justify-content:center; font-size:24px; flex-shrink:0;">
                <i class="fab fa-google"></i>
            </div>
            <div>
                <h3 style="margin:0 0 6px 0; font-size:16px; font-weight:800; color:var(--text-primary);">
                    Google Search Console Is Not Connected
                </h3>
                <p class="nh-maxw-850" style="margin:0 0 14px 0; font-size:13px; color:var(--text-secondary); line-height:1.5">
                    Official organic search clicks, search impressions, queries, and ranking telemetry can only be retrieved from Google Search Console. We strictly display real data and never fabricate dummy visitor numbers. Follow the 3-step setup below to connect your property.
                </p>
                <div class="grid grid-3 gap-3 mb-3 nh-mb-14 nh-fs-125">
                    <div class="nh-p-12 nh-br-8 nh-bg-main nh-b-border">
                        <strong>Step 1: Open GSC</strong>
                        <p style="margin:4px 0 0 0; color:var(--text-muted);">Add your domain or URL in <a href="https://search.google.com/search-console" target="_blank" class="nh-c-primary nh-td-under">Google Search Console</a>.</p>
                    </div>
                    <div class="nh-p-12 nh-br-8 nh-bg-main nh-b-border">
                        <strong>Step 2: Copy HTML Tag</strong>
                        <p style="margin:4px 0 0 0; color:var(--text-muted);">Select "HTML tag" verification and copy the code content inside the tag.</p>
                    </div>
                    <div class="nh-p-12 nh-br-8 nh-bg-main nh-b-border">
                        <strong>Step 3: Save in Settings</strong>
                        <p style="margin:4px 0 0 0; color:var(--text-muted);">Paste the verification code into Integrations and click Save.</p>
                    </div>
                </div>
                <a href="<?= url('/admin/seo/integrations') ?>" class="btn btn-sm btn-primary nh-br-8 nh-fw-700">
                    <i class="fas fa-plug"></i> Connect Google Search Console in Integrations &rarr;
                </a>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- 4 KPI CARDS -->
<div class="grid grid-4 gap-3 mb-4 nh-mb-24">
    <!-- Clicks -->
    <div class="dashboard-card" style="padding:22px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card);">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Organic Search Clicks</span>
        <div style="font-size:2.2rem; font-weight:900; color:var(--text-primary); margin-top:8px;">
            <?= ($report['total_clicks'] !== null) ? number_format($report['total_clicks']) : '<span style="font-size:1.1rem; color:var(--text-muted); font-weight:600;">Not connected</span>' ?>
        </div>
        <span class="nh-fs-12 nh-c-muted">From Google &amp; Bing organic searches</span>
    </div>

    <!-- Impressions -->
    <div class="dashboard-card" style="padding:22px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card);">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Total Search Impressions</span>
        <div style="font-size:2.2rem; font-weight:900; color:#1d4ed8; margin-top:8px;">
            <?= ($report['total_impressions'] !== null) ? number_format($report['total_impressions']) : '<span style="font-size:1.1rem; color:var(--text-muted); font-weight:600;">Not connected</span>' ?>
        </div>
        <span class="nh-fs-12 nh-c-muted">Total SERP query appearances</span>
    </div>

    <!-- Average CTR -->
    <div class="dashboard-card" style="padding:22px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card);">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Average CTR</span>
        <div style="font-size:2.2rem; font-weight:900; color:#047857; margin-top:8px;">
            <?= ($report['avg_ctr'] !== null) ? e($report['avg_ctr']) : '<span style="font-size:1.1rem; color:var(--text-muted); font-weight:600;">Not connected</span>' ?>
        </div>
        <span class="nh-fs-12 nh-c-muted">Organic click-through rate</span>
    </div>

    <!-- Top Ranked Pages -->
    <div class="dashboard-card" style="padding:22px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card);">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Indexed Portal URLs</span>
        <div style="font-size:2.2rem; font-weight:800; color:#6d28d9; margin-top:8px;">
            <?= (int)($report['total_indexed'] ?? count($report['pages'] ?? [])) ?>
        </div>
        <span class="nh-fs-12 nh-c-muted">Published and in sitemap</span>
    </div>
</div>

<!-- LANDING PAGES SERP PERFORMANCE TABLE -->
<div class="dashboard-card nh-p-0 nh-br-14 nh-ov-hidden">
    <div style="padding:18px 22px; border-bottom:1px solid var(--border-color); display:flex; justify-content:space-between; align-items:center;">
        <h3 class="nh-m-0 nh-fs-16 nh-fw-700 nh-c-text">
            <i class="fas fa-list-ol nh-c-primary nh-mr-8"></i> Portal Landing Pages Directory &amp; SERP Status
        </h3>
        <span class="nh-fs-12 nh-c-muted">Showing managed portal URLs</span>
    </div>

    <div class="table-responsive">
        <table class="data-table nh-w-100 nh-b-collapse nh-fs-13">
            <thead>
                <tr class="nh-bg-main nh-bb-border nh-ta-left nh-c-sec nh-tt-upper nh-fs-12">
                    <th scope="col" style="padding:12px 18px;">Landing Page &amp; Title</th>
                    <th scope="col" class="nh-p-12-14">Page Type</th>
                    <th scope="col" class="nh-p-12-14">SERP Status / Rank</th>
                    <th scope="col" class="nh-p-12-14">Impressions</th>
                    <th scope="col" class="nh-p-12-14">Clicks</th>
                    <th scope="col" style="padding:12px 18px; text-align:right;">CTR</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($report['pages'])): ?>
                    <?php foreach (array_slice($report['pages'], 0, 50) as $p): ?>
                        <tr class="nh-bb-border">
                            <td class="nh-maxw-280" style="padding:12px 18px">
                                <div class="nh-fw-600 nh-c-text nh-mb-2">
                                    <?= e($p['title']) ?>
                                </div>
                                <div style="font-size:11.5px; color:var(--text-muted); font-family:monospace; word-break:break-all;">
                                    <?= e($p['path']) ?>
                                </div>
                            </td>
                            <td class="nh-p-12-14">
                                <span class="badge badge-info nh-fs-11"><?= e($p['type']) ?></span>
                            </td>
                            <td class="nh-p-12-14 nh-fw-600 nh-c-sec">
                                <?= e($p['rank_pos']) ?>
                            </td>
                            <td class="nh-p-12-14 nh-fw-600 nh-c-text">
                                <?= ($p['impressions'] !== null) ? number_format($p['impressions']) : '<span style="color:var(--text-muted);">&mdash;</span>' ?>
                            </td>
                            <td class="nh-p-12-14 nh-fw-600 nh-c-text">
                                <?= ($p['clicks'] !== null) ? number_format($p['clicks']) : '<span style="color:var(--text-muted);">&mdash;</span>' ?>
                            </td>
                            <td style="padding:12px 18px; text-align:right; font-weight:600; color:var(--text-secondary);">
                                <?= ($p['ctr'] !== null) ? e($p['ctr']) : '<span style="color:var(--text-muted);">&mdash;</span>' ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
