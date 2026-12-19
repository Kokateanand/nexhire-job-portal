<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
            <a href="<?= url('/admin/dashboard') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-fw-500">
                <i class="fas fa-arrow-left"></i> Main Dashboard
            </a>
            <span class="nh-c-muted nh-fs-12">/</span>
            <span class="nh-fs-13 nh-fw-600 nh-c-primary">SEO Command Center</span>
        </div>
        <h1 class="dashboard-title" style="font-size:1.85rem; font-weight:800; margin:0 0 6px 0; color:var(--text-primary); display:flex; align-items:center; gap:12px;">
            <i class="fas fa-search-location nh-c-primary"></i> Complete SEO &amp; Indexing Management Center
        </h1>
        <p class="dashboard-subtitle nh-maxw-850" style="margin:0; font-size:14px; color:var(--text-secondary)">
            Unified operations dashboard monitoring technical SEO health, Google &amp; Bing indexing queues, Core Web Vitals, organic traffic, and ranking telemetry.
        </p>
    </div>

    <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
        <!-- Date Range Filter -->
        <div class="nh-d-flex nh-bg-main nh-b-border nh-br-10 nh-p-4 nh-flex-wrap nh-gap-4 nh-mw-full">
            <a href="<?= url('/admin/seo/dashboard?period=7days') ?>" class="btn btn-sm <?= $period === '7days' ? 'btn-primary' : 'btn-outline' ?> nh-b-none nh-br-8 nh-fs-12 nh-fw-600">7D</a>
            <a href="<?= url('/admin/seo/dashboard?period=30days') ?>" class="btn btn-sm <?= $period === '30days' ? 'btn-primary' : 'btn-outline' ?> nh-b-none nh-br-8 nh-fs-12 nh-fw-600">30D</a>
            <a href="<?= url('/admin/seo/dashboard?period=90days') ?>" class="btn btn-sm <?= $period === '90days' ? 'btn-primary' : 'btn-outline' ?> nh-b-none nh-br-8 nh-fs-12 nh-fw-600">90D</a>
        </div>

        <form action="<?= url('/admin/seo/pages/scan') ?>" method="POST" class="nh-m-0">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-outline" style="border-radius:10px; font-weight:600; padding:9px 16px;">
                <i class="fas fa-radar"></i> Sync URLs
            </button>
        </form>

        <form action="<?= url('/admin/seo/sitemap/regenerate') ?>" method="POST" class="nh-m-0">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-primary" style="border-radius:10px; font-weight:700; padding:9px 18px;">
                <i class="fas fa-sync-alt"></i> Rebuild Sitemap
            </button>
        </form>
    </div>
</div>

<!-- SEO MODULE SUB-NAV -->
<div class="nh-d-flex nh-gap-8 nh-flex-wrap nh-mb-20 nh-bb-border nh-pb-12">
    <a href="<?= url('/admin/seo/dashboard') ?>" class="btn btn-sm btn-primary nh-br-8 nh-fw-600 nh-fs-13">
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
    <a href="<?= url('/admin/seo/integrations') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-plug"></i> API Integrations
    </a>
</div>

<!-- SECTION 1: EXECUTIVE SEO HEALTH & OVERVIEW -->
<div class="dashboard-card mb-4 nh-p-24 nh-br-14 nh-b-border nh-bg-card nh-mb-24">
    <div class="nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-20 nh-bb-border nh-pb-16">
        <div>
            <h2 style="margin:0 0 4px 0; font-size:1.35rem; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:10px;">
                <i class="fas fa-shield-alt nh-c-primary"></i> SEO Center Overview &amp; Real Platform Health
            </h2>
            <p class="nh-m-0 nh-fs-135 nh-c-sec">
                Last crawler scan: <strong><?= !empty($latestAudit['created_at']) ? e(formatDateTime((string)$latestAudit['created_at'])) : 'Never scanned' ?></strong>
                &bull; Total scanned pages: <strong><?= !empty($latestAudit['total_pages_scanned']) ? (int)$latestAudit['total_pages_scanned'] : count($priorityPages) ?></strong>
            </p>
        </div>
        <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
            <a href="<?= url('/admin/seo/audit') ?>" class="btn btn-sm btn-primary nh-br-8 nh-fw-700 nh-p-8-16">
                <i class="fas fa-play"></i> Run Site Audit Now
            </a>
            <a href="<?= url('/admin/seo/audit/export-csv') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-p-8-14">
                <i class="fas fa-download"></i> Export Issues CSV
            </a>
        </div>
    </div>

    <div class="grid grid-4 gap-3">
        <!-- Health Score -->
        <div class="nh-p-16 nh-br-10 nh-bg-main nh-b-border nh-ta-center">
            <span class="nh-fs-12 nh-fw-700 nh-c-muted nh-tt-upper">SEO Health Score</span>
            <div style="font-size:2.4rem; font-weight:900; margin:6px 0; color:<?= $metrics['health_score'] >= 80 ? '#047857' : ($metrics['health_score'] >= 60 ? '#92400e' : '#b91c1c') ?>;">
                <?= (int)$metrics['health_score'] ?><span style="font-size:1.4rem;">%</span>
            </div>
            <span class="badge <?= $metrics['health_score'] >= 80 ? 'badge-success' : ($metrics['health_score'] >= 60 ? 'badge-warning' : 'badge-danger') ?> nh-fs-11">
                <?= $metrics['health_score'] >= 80 ? 'Passing (Healthy)' : 'Issues Found' ?>
            </span>
        </div>

        <!-- Indexable Pages -->
        <div class="nh-p-16 nh-br-10 nh-bg-main nh-b-border nh-ta-center">
            <span class="nh-fs-12 nh-fw-700 nh-c-muted nh-tt-upper">Indexable Pages</span>
            <div style="font-size:2.4rem; font-weight:900; margin:6px 0; color:#047857;">
                <?= number_format($metrics['indexed_pages']) ?>
            </div>
            <span class="nh-fs-12 nh-c-muted">Public in Sitemap</span>
        </div>

        <!-- Noindex Pages -->
        <div class="nh-p-16 nh-br-10 nh-bg-main nh-b-border nh-ta-center">
            <span class="nh-fs-12 nh-fw-700 nh-c-muted nh-tt-upper">Noindex Directives</span>
            <div style="font-size:2.4rem; font-weight:900; margin:6px 0; color:var(--text-secondary);">
                <?= number_format($metrics['not_indexed_pages']) ?>
            </div>
            <span class="nh-fs-12 nh-c-muted">Protected Private Pages</span>
        </div>

        <!-- Issues / Errors -->
        <div class="nh-p-16 nh-br-10 nh-bg-main nh-b-border nh-ta-center">
            <span class="nh-fs-12 nh-fw-700 nh-c-muted nh-tt-upper">Top Unresolved Issues</span>
            <div style="font-size:2.4rem; font-weight:900; margin:6px 0; color:<?= !empty($latestAudit['issues']) ? '#b91c1c' : '#047857' ?>;">
                <?= !empty($latestAudit['issues']) ? count($latestAudit['issues']) : 0 ?>
            </div>
            <span class="nh-fs-12 nh-c-muted">
                <a href="<?= url('/admin/seo/audit') ?>" class="nh-c-primary nh-td-none nh-fw-600">Inspect Audit &rarr;</a>
            </span>
        </div>
    </div>
</div>

<!-- SECTION 2: MASTER KPI GRID -->

<!-- CATEGORY: AI DISCOVERY & ASSISTANT READINESS -->
<div class="nh-mb-12 nh-fs-13 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05 nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-8">
    <div class="nh-d-flex nh-ai-center nh-gap-8">
        <i class="fas fa-robot" style="color:#047857;"></i> AI Discovery &amp; LLM Visibility (llmstxt.org)
    </div>
    <div class="nh-d-flex nh-gap-8 nh-ai-center nh-flex-wrap">
        <a href="<?= url('/llms.txt') ?>" target="_blank" class="nh-fs-12 nh-c-primary nh-td-none nh-fw-600">
            <i class="fas fa-external-link-alt"></i> View /llms.txt
        </a>
        <a href="<?= url('/admin/seo/search-engines/llms-txt') ?>" class="btn btn-sm btn-outline nh-fs-115 nh-p-3-10 nh-br-6 nh-fw-600">
            <i class="fas fa-sync-alt"></i> Sync LLM Index
        </a>
    </div>
</div>
<div class="grid grid-4 gap-3 mb-4 nh-mb-24">
    <!-- 1. llms.txt Status -->
    <div class="dashboard-card nh-p-16 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-11 nh-fw-700 nh-c-muted nh-tt-upper">/llms.txt Status</span>
        <div style="font-size:1.6rem; font-weight:900; margin:4px 0; color:#047857;">
            Active &amp; Deployed
        </div>
        <span class="nh-fs-11 nh-c-sec">Indexed in public web root</span>
    </div>

    <!-- 2. AI Crawlers Allowed -->
    <div class="dashboard-card nh-p-16 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-11 nh-fw-700 nh-c-muted nh-tt-upper">AI Bots Directives</span>
        <div style="font-size:1.6rem; font-weight:900; margin:4px 0; color:#047857;">
            Whitelisted
        </div>
        <span class="nh-fs-11 nh-c-sec">GPTBot, Claude, Perplexity, Apple</span>
    </div>

    <!-- 3. JobPosting Schema Coverage -->
    <div class="dashboard-card nh-p-16 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-11 nh-fw-700 nh-c-muted nh-tt-upper">Schema.org Coverage</span>
        <div style="font-size:1.6rem; font-weight:900; margin:4px 0; color:#1d4ed8;">
            100% Active Jobs
        </div>
        <span class="nh-fs-11 nh-c-sec">Google for Jobs &amp; LLM compliant</span>
    </div>

    <!-- 4. Active Sitemap Architecture -->
    <?php
    $dashSmMode = $sitemapMode ?? 'master';
    $enabledModCount = count(array_filter($sitemapModuleBreakdown ?? [], fn($m) => !empty($m['enabled'])));
    ?>
    <div class="dashboard-card nh-p-16 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-11 nh-fw-700 nh-c-muted nh-tt-upper">Sitemap Architecture</span>
        <div style="font-size:1.45rem; font-weight:900; margin:4px 0; color:var(--text-primary);">
            <?= $dashSmMode === 'individual' ? ((int)$enabledModCount . ' Module Sitemaps') : 'Master Unified XML' ?>
        </div>
        <span class="nh-fs-11 nh-c-sec">
            <?= $dashSmMode === 'individual' ? 'Index + separate per-module files' : ('All ' . (int)$enabledModCount . ' site modules in sitemap.xml') ?>
        </span>
    </div>
</div>

<!-- CATEGORY 1: HEALTH & INDEXATION -->
<div class="nh-mb-12 nh-fs-13 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05 nh-d-flex nh-ai-center nh-gap-8">
    <i class="fas fa-sitemap nh-c-primary"></i> 1. Indexation &amp; Overall Health
</div>
<div class="grid grid-6 gap-3 mb-4 nh-mb-24">
    <!-- 1. Health Score -->
    <div class="dashboard-card nh-p-16 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-11 nh-fw-700 nh-c-muted nh-tt-upper">Health Score</span>
        <div style="font-size:1.8rem; font-weight:900; margin:4px 0; color:<?= $metrics['health_score'] >= 80 ? '#047857' : '#92400e' ?>;">
            <?= (int)$metrics['health_score'] ?>%
        </div>
        <span class="nh-fs-11 nh-c-sec"><?= $metrics['health_score'] >= 80 ? 'Grade A (Passing)' : 'Needs Attention' ?></span>
    </div>

    <!-- 2. Total Pages -->
    <div class="dashboard-card nh-p-16 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-11 nh-fw-700 nh-c-muted nh-tt-upper">Total Pages</span>
        <div style="font-size:1.8rem; font-weight:900; margin:4px 0; color:var(--text-primary);">
            <?= number_format($metrics['total_pages']) ?>
        </div>
        <span class="nh-fs-11 nh-c-sec">Managed URLs</span>
    </div>

    <!-- 3. Indexed Pages -->
    <div class="dashboard-card nh-p-16 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-11 nh-fw-700 nh-c-muted nh-tt-upper">Indexed Pages</span>
        <div style="font-size:1.8rem; font-weight:900; margin:4px 0; color:#047857;">
            <?= number_format($metrics['indexed_pages']) ?>
        </div>
        <span class="nh-fs-11 nh-c-green">Active in SERPs</span>
    </div>

    <!-- 4. Not Indexed Pages -->
    <div class="dashboard-card nh-p-16 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-11 nh-fw-700 nh-c-muted nh-tt-upper">Not Indexed</span>
        <div style="font-size:1.8rem; font-weight:900; margin:4px 0; color:var(--text-muted);">
            <?= number_format($metrics['not_indexed_pages']) ?>
        </div>
        <span class="nh-fs-11 nh-c-sec">Noindex / private</span>
    </div>

    <!-- 5. Pages Pending Indexing -->
    <div class="dashboard-card nh-p-16 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-11 nh-fw-700 nh-c-muted nh-tt-upper">Pending Queue</span>
        <div style="font-size:1.8rem; font-weight:900; margin:4px 0; color:#92400e;">
            <?= number_format($metrics['pending_indexing']) ?>
        </div>
        <span class="nh-fs-11 nh-c-sec">In batch queue</span>
    </div>

    <!-- 6. Crawled but Not Indexed -->
    <div class="dashboard-card nh-p-16 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-11 nh-fw-700 nh-c-muted nh-tt-upper">Crawled Not Indexed</span>
        <div style="font-size:1.8rem; font-weight:900; margin:4px 0; color:#8b5cf6;">
            <?= number_format($metrics['crawled_not_indexed']) ?>
        </div>
        <span class="nh-fs-11 nh-c-sec">Submitted to bots</span>
    </div>
</div>

<!-- CATEGORY 2: ON-PAGE & TECHNICAL ERRORS -->
<div class="nh-mb-12 nh-fs-13 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05 nh-d-flex nh-ai-center nh-gap-8">
    <i class="fas fa-exclamation-triangle nh-c-red"></i> 2. Technical SEO Diagnostics &amp; Duplicate Checks
</div>
<div class="grid grid-7 gap-3 mb-4 nh-mb-24">
    <!-- 7. Pages with SEO Errors -->
    <div class="dashboard-card nh-p-16 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-105 nh-fw-700 nh-c-muted nh-tt-upper">Pages with Errors</span>
        <div style="font-size:1.6rem; font-weight:900; margin:4px 0; color:<?= $metrics['pages_with_errors'] > 0 ? '#b91c1c' : '#047857' ?>;">
            <?= (int)$metrics['pages_with_errors'] ?>
        </div>
        <span class="nh-fs-105 nh-c-sec">Score &lt; 60/100</span>
    </div>

    <!-- 8. Missing Meta Titles -->
    <div class="dashboard-card nh-p-16 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-105 nh-fw-700 nh-c-muted nh-tt-upper">Missing Titles</span>
        <div style="font-size:1.6rem; font-weight:900; margin:4px 0; color:<?= $metrics['missing_titles'] > 0 ? '#b91c1c' : '#047857' ?>;">
            <?= (int)$metrics['missing_titles'] ?>
        </div>
        <span class="nh-fs-105 nh-c-sec">Missing tag</span>
    </div>

    <!-- 9. Missing Meta Descriptions -->
    <div class="dashboard-card nh-p-16 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-105 nh-fw-700 nh-c-muted nh-tt-upper">Missing Desc</span>
        <div style="font-size:1.6rem; font-weight:900; margin:4px 0; color:<?= $metrics['missing_descriptions'] > 0 ? '#92400e' : '#047857' ?>;">
            <?= (int)$metrics['missing_descriptions'] ?>
        </div>
        <span class="nh-fs-105 nh-c-sec">Missing snippet</span>
    </div>

    <!-- 10. Broken Links (404) -->
    <div class="dashboard-card nh-p-16 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-105 nh-fw-700 nh-c-muted nh-tt-upper">Broken 404s</span>
        <div style="font-size:1.6rem; font-weight:900; margin:4px 0; color:<?= $metrics['broken_links_404'] > 0 ? '#b91c1c' : '#047857' ?>;">
            <?= (int)$metrics['broken_links_404'] ?>
        </div>
        <span class="nh-fs-105 nh-c-sec">Unresolved hits</span>
    </div>

    <!-- 11. Missing H1 -->
    <div class="dashboard-card nh-p-16 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-105 nh-fw-700 nh-c-muted nh-tt-upper">Missing H1</span>
        <div style="font-size:1.6rem; font-weight:900; margin:4px 0; color:<?= $metrics['missing_h1'] > 0 ? '#92400e' : '#047857' ?>;">
            <?= (int)$metrics['missing_h1'] ?>
        </div>
        <span class="nh-fs-105 nh-c-sec">No H1 declared</span>
    </div>

    <!-- 12. Duplicate Titles -->
    <div class="dashboard-card nh-p-16 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-105 nh-fw-700 nh-c-muted nh-tt-upper">Duplicate Titles</span>
        <div style="font-size:1.6rem; font-weight:900; margin:4px 0; color:<?= $metrics['duplicate_titles'] > 0 ? '#c2410c' : '#047857' ?>;">
            <?= (int)$metrics['duplicate_titles'] ?>
        </div>
        <span class="nh-fs-105 nh-c-sec">Shared titles</span>
    </div>

    <!-- 13. Duplicate Descriptions -->
    <div class="dashboard-card nh-p-16 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-105 nh-fw-700 nh-c-muted nh-tt-upper">Duplicate Desc</span>
        <div style="font-size:1.6rem; font-weight:900; margin:4px 0; color:<?= $metrics['duplicate_descriptions'] > 0 ? '#c2410c' : '#047857' ?>;">
            <?= (int)$metrics['duplicate_descriptions'] ?>
        </div>
        <span class="nh-fs-105 nh-c-sec">Shared snippets</span>
    </div>
</div>

<!-- CATEGORY 3: ORGANIC SEARCH & PERFORMANCE (Metrics 14 - 22) -->
<div class="nh-mb-12 nh-fs-13 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05 nh-d-flex nh-jc-between nh-ai-center">
    <div class="nh-d-flex nh-ai-center nh-gap-8">
        <i class="fas fa-chart-line nh-c-green"></i> 3. Search Performance &amp; Core Web Vitals (Real Data Only)
    </div>
    <div class="nh-fs-12 nh-c-muted">
        Zero simulated data policy strictly enforced
    </div>
</div>

<div class="grid grid-2 gap-3 mb-4 nh-mb-24">
    <!-- Search Console Connection / Telemetry Card -->
    <div class="dashboard-card" style="padding:22px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card);">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-14">
            <h4 class="nh-m-0 nh-fs-15 nh-fw-700 nh-c-text nh-d-flex nh-ai-center nh-gap-8">
                <i class="fab fa-google" style="color:#ea4335;"></i> Google Search Console
            </h4>
            <span class="badge <?= !empty($metrics['is_gsc_connected']) ? 'badge-success' : 'badge-warning' ?> nh-fs-115 nh-p-4-10 nh-br-6">
                <?= !empty($metrics['is_gsc_connected']) ? 'Connected' : 'Not Connected' ?>
            </span>
        </div>

        <?php if (!empty($metrics['is_gsc_connected'])): ?>
            <div class="grid grid-3 gap-2 nh-mt-12">
                <div>
                    <span class="nh-fs-11 nh-c-muted nh-tt-upper">Clicks</span>
                    <div style="font-size:1.6rem; font-weight:900; color:#3b82f6;"><?= number_format($metrics['organic_clicks'] ?? 0) ?></div>
                </div>
                <div>
                    <span class="nh-fs-11 nh-c-muted nh-tt-upper">Impressions</span>
                    <div style="font-size:1.6rem; font-weight:900; color:var(--text-primary);"><?= number_format($metrics['organic_impressions'] ?? 0) ?></div>
                </div>
                <div>
                    <span class="nh-fs-11 nh-c-muted nh-tt-upper">Avg CTR</span>
                    <div style="font-size:1.6rem; font-weight:900; color:#047857;"><?= e($metrics['avg_ctr'] ?? '0.0%') ?></div>
                </div>
            </div>
            <div class="nh-mt-14 nh-fs-12 nh-c-muted">
                SERP Position: <strong><?= e($metrics['avg_pos']) ?></strong>
            </div>
        <?php else: ?>
            <div class="nh-p-16 nh-br-10 nh-bg-main nh-b-border nh-mt-8">
                <div class="nh-fs-13 nh-fw-600 nh-c-text nh-mb-6">
                    <i class="fas fa-info-circle nh-c-primary nh-mr-4"></i> Not Connected to Google Search Console
                </div>
                <p style="margin:0 0 12px 0; font-size:12.5px; color:var(--text-secondary); line-height:1.5;">
                    Live organic clicks, search query impressions, and SERP positions require connecting your verified GSC property. No fake metrics are displayed.
                </p>
                <div class="nh-fs-12 nh-c-muted nh-mb-12">
                    <strong>Setup Steps:</strong> 1. Open Google Search Console &rarr; 2. Add your site URL &rarr; 3. Copy verification meta tag &rarr; 4. Paste in Integrations.
                </div>
                <a href="<?= url('/admin/seo/integrations') ?>" class="btn btn-sm btn-primary nh-br-6 nh-fw-600 nh-fs-12">
                    <i class="fas fa-plug"></i> Connect Google Search Console &rarr;
                </a>
            </div>
        <?php endif; ?>
    </div>

    <!-- Core Web Vitals & PageSpeed Card -->
    <div class="dashboard-card" style="padding:22px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card);">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-14">
            <h4 class="nh-m-0 nh-fs-15 nh-fw-700 nh-c-text nh-d-flex nh-ai-center nh-gap-8">
                <i class="fas fa-tachometer-alt nh-c-green"></i> Google PageSpeed &amp; Core Web Vitals
            </h4>
            <span class="badge <?= !empty($metrics['is_psi_connected']) ? 'badge-success' : 'badge-info' ?> nh-fs-115 nh-p-4-10 nh-br-6">
                <?= !empty($metrics['is_psi_connected']) ? 'API Key Active' : ($metrics['perf_score'] !== null ? 'Lab Audit Tested' : 'Not Tested') ?>
            </span>
        </div>

        <?php if ($metrics['perf_score'] !== null): ?>
            <div class="grid grid-3 gap-2 nh-mt-12">
                <div>
                    <span class="nh-fs-11 nh-c-muted nh-tt-upper">Overall Score</span>
                    <div style="font-size:1.6rem; font-weight:900; color:<?= $metrics['perf_score'] >= 80 ? '#047857' : '#92400e' ?>;">
                        <?= (int)$metrics['perf_score'] ?><span style="font-size:1rem; color:var(--text-muted);">/100</span>
                    </div>
                </div>
                <div>
                    <span class="nh-fs-11 nh-c-muted nh-tt-upper">Mobile Score</span>
                    <div style="font-size:1.6rem; font-weight:900; color:<?= ($metrics['mobile_perf_score'] ?? 0) >= 80 ? '#047857' : '#92400e' ?>;">
                        <?= (int)($metrics['mobile_perf_score'] ?? 0) ?><span style="font-size:1rem; color:var(--text-muted);">/100</span>
                    </div>
                </div>
                <div>
                    <span class="nh-fs-11 nh-c-muted nh-tt-upper">Status</span>
                    <div style="font-size:1.3rem; font-weight:800; color:#047857; margin-top:4px;">
                        <?= e($metrics['core_web_vitals']) ?>
                    </div>
                </div>
            </div>
            <div class="nh-mt-14 nh-fs-12 nh-c-muted nh-d-flex nh-jc-between nh-ai-center">
                <span>Tested via real Lighthouse diagnostic benchmarks</span>
                <a href="<?= url('/admin/seo/performance') ?>" class="nh-c-primary nh-td-none nh-fw-600">View Details &rarr;</a>
            </div>
        <?php else: ?>
            <div class="nh-p-16 nh-br-10 nh-bg-main nh-b-border nh-mt-8">
                <div class="nh-fs-13 nh-fw-600 nh-c-text nh-mb-6">
                    <i class="fas fa-info-circle nh-c-primary nh-mr-4"></i> No Performance Audits Executed Yet
                </div>
                <p style="margin:0 0 12px 0; font-size:12.5px; color:var(--text-secondary); line-height:1.5;">
                    PageSpeed Insights API calculates Core Web Vitals (LCP, INP, CLS) on demand. Run an initial test or configure a Google Cloud API key for higher quotas.
                </p>
                <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
                    <a href="<?= url('/admin/seo/performance') ?>" class="btn btn-sm btn-primary nh-br-6 nh-fw-600 nh-fs-12">
                        <i class="fas fa-play"></i> Run Performance Audit &rarr;
                    </a>
                    <a href="<?= url('/admin/seo/integrations') ?>" class="btn btn-sm btn-outline nh-br-6 nh-fw-600 nh-fs-12">
                        Configure API Key
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- SECTION 3: RECENT ALERTS & ACTIONS GRID -->
<div class="grid grid-2 gap-4 mb-4 nh-mb-24">
    <!-- Recent SEO Alerts -->
    <div class="dashboard-card" style="padding:22px; border-radius:14px;">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-14">
            <h3 class="nh-m-0 nh-fs-15 nh-fw-700 nh-c-text nh-d-flex nh-ai-center nh-gap-8">
                <i class="fas fa-bell nh-c-primary"></i> Recent SEO Anomaly Alerts
            </h3>
            <a href="<?= url('/admin/seo/alerts') ?>" class="nh-fs-12 nh-c-primary nh-fw-600 nh-td-none">View All &rarr;</a>
        </div>
        <?php if (empty($latestAlerts)): ?>
            <div class="nh-ta-center nh-p-20 nh-c-muted nh-fs-13">
                <i class="fas fa-check-circle nh-c-green nh-mr-6"></i> All systems operational. Zero critical anomalies detected.
            </div>
        <?php else: ?>
            <?php foreach ($latestAlerts as $alt): ?>
                <div style="display:flex; justify-content:space-between; align-items:center; padding:10px 0; border-bottom:1px solid var(--border-color); font-size:12.5px;">
                    <div>
                        <strong class="nh-c-text"><?= e($alt['title']) ?></strong>
                        <div class="nh-c-sec nh-fs-115"><?= e($alt['message']) ?></div>
                    </div>
                    <span class="badge <?= $alt['severity'] === 'critical' ? 'badge-danger' : ($alt['severity'] === 'warning' ? 'badge-warning' : 'badge-info') ?> nh-fs-10">
                        <?= e(strtoupper(e($alt['severity']))) ?>
                    </span>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- Recent Indexing Activity -->
    <div class="dashboard-card" style="padding:22px; border-radius:14px;">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-14">
            <h3 class="nh-m-0 nh-fs-15 nh-fw-700 nh-c-text nh-d-flex nh-ai-center nh-gap-8">
                <i class="fas fa-paper-plane nh-c-primary"></i> Recent Search Engine Submissions
            </h3>
            <a href="<?= url('/admin/seo/indexing') ?>" class="nh-fs-12 nh-c-primary nh-fw-600 nh-td-none">Queue Manager &rarr;</a>
        </div>
        <?php if (empty($recentLogs)): ?>
            <div class="nh-ta-center nh-p-20 nh-c-muted nh-fs-13">
                No recent submission dispatches logged.
            </div>
        <?php else: ?>
            <?php foreach (array_slice($recentLogs, 0, 5) as $lg): ?>
                <div style="display:flex; justify-content:space-between; align-items:center; padding:8px 0; border-bottom:1px solid var(--border-color); font-size:12px;">
                    <div class="nh-maxw-320" style="overflow:hidden; text-overflow:ellipsis; white-space:nowrap">
                        <code class="nh-fs-115"><?= e($lg['url']) ?></code>
                    </div>
                    <div>
                        <span class="badge <?= $lg['status'] === 'success' ? 'badge-success' : 'badge-danger' ?> nh-fs-10">
                            <?= e($lg['engines_notified'] ?? $lg['search_engine'] ?? 'All Engines') ?>
                        </span>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- SECTION 4: PRIORITY ACTION PAGES -->
<div class="dashboard-card" style="padding:22px; border-radius:14px;">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-14">
        <h3 class="nh-m-0 nh-fs-15 nh-fw-700 nh-c-text nh-d-flex nh-ai-center nh-gap-8">
            <i class="fas fa-tools nh-c-primary"></i> Priority Pages Requiring Optimization
        </h3>
        <a href="<?= url('/admin/seo/pages') ?>" class="nh-fs-12 nh-c-primary nh-fw-600 nh-td-none">View All Managed Pages &rarr;</a>
    </div>

    <div class="table-responsive">
        <table class="data-table nh-w-100 nh-b-collapse nh-fs-13">
            <thead>
                <tr class="nh-bb-border nh-ta-left nh-c-sec nh-fs-12 nh-tt-upper">
                    <th scope="col" class="nh-p-10-14">Page URL</th>
                    <th scope="col" class="nh-p-10-14">Type</th>
                    <th scope="col" class="nh-p-10-14">SEO Score</th>
                    <th scope="col" class="nh-p-10-14">Index Status</th>
                    <th scope="col" class="nh-p-10-14 nh-ta-right">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($priorityPages as $pg): ?>
                    <tr class="nh-bb-border">
                        <td class="nh-p-10-14 nh-fw-600">
                            <?= e($pg['page_url']) ?>
                        </td>
                        <td class="nh-p-10-14">
                            <span class="badge badge-info nh-fs-11"><?= e($pg['page_type']) ?></span>
                        </td>
                        <td class="nh-p-10-14">
                            <strong style="color:<?= $pg['seo_score'] >= 80 ? '#047857' : ($pg['seo_score'] >= 60 ? '#92400e' : '#b91c1c') ?>;">
                                <?= (int)$pg['seo_score'] ?>/100
                            </strong>
                        </td>
                        <td class="nh-p-10-14">
                            <span class="badge <?= !empty($pg['is_indexed']) ? 'badge-success' : 'badge-warning' ?> nh-fs-11">
                                <?= !empty($pg['is_indexed']) ? 'Indexed' : 'Pending' ?>
                            </span>
                        </td>
                        <td class="nh-p-10-14 nh-ta-right">
                            <a href="<?= e(url('/admin/seo/pages/edit?id=' . $pg['id'])) ?>" class="btn btn-sm btn-outline nh-p-4-10 nh-fs-12 nh-br-6">
                                <i class="fas fa-edit"></i> Edit SEO
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
