<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
            <a href="<?= url('/admin/seo/dashboard') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-fw-500">
                <i class="fas fa-arrow-left"></i> SEO Dashboard
            </a>
            <span class="nh-c-muted nh-fs-12">/</span>
            <span class="nh-fs-13 nh-fw-600 nh-c-primary">Executive Reports</span>
        </div>
        <h1 class="dashboard-title" style="font-size:1.85rem; font-weight:800; margin:0 0 6px 0; color:var(--text-primary); display:flex; align-items:center; gap:12px;">
            <i class="fas fa-file-export nh-c-primary"></i> Executive SEO &amp; Performance Report Generator
        </h1>
        <p class="dashboard-subtitle nh-maxw-850" style="margin:0; font-size:14px; color:var(--text-secondary)">
            Generate presentation-ready executive audits across indexing health, organic search impressions, Core Web Vitals, and technical recommendations.
        </p>
    </div>

    <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
        <!-- Period Switcher -->
        <div class="nh-d-flex nh-bg-main nh-b-border nh-br-10 nh-p-4 nh-flex-wrap nh-gap-4 nh-mw-full">
            <a href="<?= url('/admin/seo/reports?period=7days') ?>" class="btn btn-sm <?= $period === '7days' ? 'btn-primary' : 'btn-outline' ?> nh-b-none nh-br-8 nh-fs-12 nh-fw-600">7 Days</a>
            <a href="<?= url('/admin/seo/reports?period=30days') ?>" class="btn btn-sm <?= $period === '30days' ? 'btn-primary' : 'btn-outline' ?> nh-b-none nh-br-8 nh-fs-12 nh-fw-600">30 Days</a>
            <a href="<?= url('/admin/seo/reports?period=90days') ?>" class="btn btn-sm <?= $period === '90days' ? 'btn-primary' : 'btn-outline' ?> nh-b-none nh-br-8 nh-fs-12 nh-fw-600">90 Days</a>
        </div>

        <!-- Export CSV Button -->
        <a href="<?= e(url('/admin/seo/reports/export-csv?period=' . $period)) ?>" class="btn btn-outline" style="border-radius:10px; font-weight:600; padding:9px 16px;">
            <i class="fas fa-file-csv nh-c-green"></i> Export CSV
        </a>

        <!-- Print / PDF Button -->
        <a href="<?= e(url('/admin/seo/reports/print?period=' . $period)) ?>" target="_blank" class="btn btn-primary" style="border-radius:10px; font-weight:700; padding:9px 18px;">
            <i class="fas fa-print"></i> Print / Save PDF
        </a>
    </div>
</div>

<!-- EXECUTIVE SUMMARY CARDS -->
<div class="grid grid-4 gap-3 mb-4 nh-mb-24">
    <div class="dashboard-card" style="padding:22px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card);">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Overall Health</span>
        <div style="font-size:2.2rem; font-weight:900; color:<?= $report['health_score'] >= 80 ? '#047857' : '#92400e' ?>; margin-top:4px;">
            <?= (int)$report['health_score'] ?>%
        </div>
        <span class="nh-fs-115 nh-c-muted"><?= (int)$report['total_pages'] ?> total portal URLs audited</span>
    </div>

    <div class="dashboard-card" style="padding:22px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card);">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Search Impressions</span>
        <div style="font-size:2.2rem; font-weight:900; color:#1d4ed8; margin-top:4px;">
            <?= number_format($report['impressions']) ?>
        </div>
        <span class="nh-fs-115 nh-c-muted">Est. <?= number_format($report['clicks']) ?> organic clicks (CTR: <?= e($report['avg_ctr']) ?>)</span>
    </div>

    <div class="dashboard-card" style="padding:22px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card);">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Core Web Vitals</span>
        <div style="font-size:2.2rem; font-weight:900; color:<?= $report['perf_score'] >= 80 ? '#047857' : '#92400e' ?>; margin-top:4px;">
            <?= (int)$report['perf_score'] ?><span style="font-size:1.2rem; color:var(--text-muted);">/100</span>
        </div>
        <span class="nh-fs-115 nh-c-muted">LCP: <?= round($report['avg_lcp'] / 1000, 2) ?>s &bull; TTFB: <?= (int)$report['avg_ttfb'] ?>ms</span>
    </div>

    <div class="dashboard-card" style="padding:22px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card);">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Target Keywords</span>
        <div style="font-size:2.2rem; font-weight:900; color:#8b5cf6; margin-top:4px;">
            <?= (int)$report['total_keywords'] ?>
        </div>
        <span class="nh-fs-115 nh-c-muted"><?= number_format($report['keyword_volume']) ?> total monthly volume</span>
    </div>
</div>

<!-- SECTION 1 & 2 GRID -->
<div class="grid grid-2 gap-4 mb-4 nh-mb-24">
    <!-- Indexing & URLs -->
    <div class="dashboard-card" style="padding:22px; border-radius:14px;">
        <h3 style="margin:0 0 16px 0; font-size:15px; font-weight:700; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
            <i class="fas fa-sitemap nh-c-primary"></i> Section 1: Page Indexing &amp; Sitemaps
        </h3>
        <div class="table-responsive" tabindex="0">
        <table class="nh-w-100 nh-b-collapse nh-fs-13">
            <tr class="nh-bb-border">
                <td style="padding:8px 0; color:var(--text-secondary);">Total Discovered Pages</td>
                <td style="padding:8px 0; text-align:right; font-weight:700;"><?= (int)$report['total_pages'] ?></td>
            </tr>
            <tr class="nh-bb-border">
                <td style="padding:8px 0; color:var(--text-secondary);">Indexable Public Pages</td>
                <td style="padding:8px 0; text-align:right; font-weight:700; color:#047857;"><?= (int)$report['indexed_pages'] ?></td>
            </tr>
            <tr class="nh-bb-border">
                <td style="padding:8px 0; color:var(--text-secondary);">Noindex Directives</td>
                <td style="padding:8px 0; text-align:right; font-weight:700; color:var(--text-muted);"><?= (int)$report['noindex_pages'] ?></td>
            </tr>
            <tr class="nh-bb-border">
                <td style="padding:8px 0; color:var(--text-secondary);">Pending Indexing Queue</td>
                <td style="padding:8px 0; text-align:right; font-weight:700; color:#b45309;"><?= (int)$report['pending_index'] ?></td>
            </tr>
            <tr>
                <td style="padding:8px 0; color:var(--text-secondary);">Search Engine Submissions</td>
                <td style="padding:8px 0; text-align:right; font-weight:700; color:var(--primary);"><?= (int)$report['submitted_index'] ?></td>
            </tr>
        </table>
        </div>
    </div>

    <!-- Technical SEO Health -->
    <div class="dashboard-card" style="padding:22px; border-radius:14px;">
        <h3 style="margin:0 0 16px 0; font-size:15px; font-weight:700; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
            <i class="fas fa-stethoscope nh-c-primary"></i> Section 2: Technical Issues &amp; 404 Resolution
        </h3>
        <div class="table-responsive" tabindex="0">
        <table class="nh-w-100 nh-b-collapse nh-fs-13">
            <tr class="nh-bb-border">
                <td style="padding:8px 0; color:var(--text-secondary);">Critical Crawl Issues</td>
                <td style="padding:8px 0; text-align:right; font-weight:700; color:#b91c1c;"><?= (int)$report['critical_issues'] ?></td>
            </tr>
            <tr class="nh-bb-border">
                <td style="padding:8px 0; color:var(--text-secondary);">High-Priority Tag Issues</td>
                <td style="padding:8px 0; text-align:right; font-weight:700; color:#c2410c;"><?= (int)$report['high_issues'] ?></td>
            </tr>
            <tr class="nh-bb-border">
                <td style="padding:8px 0; color:var(--text-secondary);">Unresolved 404 Broken Links</td>
                <td style="padding:8px 0; text-align:right; font-weight:700; color:#b91c1c;"><?= (int)$report['unresolved_404'] ?></td>
            </tr>
            <tr class="nh-bb-border">
                <td style="padding:8px 0; color:var(--text-secondary);">Resolved 301 Permanent Redirects</td>
                <td style="padding:8px 0; text-align:right; font-weight:700; color:#047857;"><?= (int)$report['resolved_404'] ?></td>
            </tr>
            <tr>
                <td style="padding:8px 0; color:var(--text-secondary);">Average Keyword Difficulty</td>
                <td style="padding:8px 0; text-align:right; font-weight:700;"><?= (float)$report['avg_difficulty'] ?>/100</td>
            </tr>
        </table>
        </div>
    </div>
</div>
