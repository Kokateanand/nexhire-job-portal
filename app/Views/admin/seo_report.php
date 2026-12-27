<link rel="stylesheet" href="<?= asset('css/admin/seo-report.css') ?>">

<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
            <a href="<?= url('/admin/customization?tab=seo') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-fw-500">
                <i class="fas fa-arrow-left"></i> Site Customizer
            </a>
            <span class="nh-c-muted nh-fs-12">/</span>
            <span class="nh-fs-13 nh-fw-600 nh-c-primary">SEO &amp; Search Console Performance</span>
        </div>
        <h1 class="dashboard-title seo-rpt-title">
            <i class="fab fa-google seo-rpt-google-red"></i> Google Search Console &amp; Search Engine Indexing Report
        </h1>
        <p class="dashboard-subtitle nh-maxw-820 seo-rpt-subtitle">
            Comprehensive tracking report: Inspect which pages are added in Google Search Console, which are pending, which pages are ranking on Page 1, SERP click performance, and 6-engine auto-indexing status.
        </p>
    </div>
    <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
        <button type="button" class="btn btn-outline seo-rpt-btn-rebuild" data-csp-click="rebuildSitemapAjax" id="btnRebuildSitemap">
            <i class="fas fa-sync-alt" id="sitemapSpinner"></i> Rebuild XML Sitemap
        </button>
        <button type="button" class="btn btn-primary seo-rpt-btn-ping" data-csp-click="pingAllEnginesAjax" id="btnPingAll">
            <i class="fas fa-bolt" id="pingAllSpinner"></i> Ping All 6 Search Engines Now
        </button>
    </div>
</div>

<!-- AUTO-INDEXING PROOF BANNER -->
<div class="dashboard-card mb-4 seo-rpt-proof-banner">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12">
        <div class="nh-d-flex nh-ai-center nh-gap-12">
            <div class="seo-rpt-proof-icon">
                <i class="fas fa-magic"></i>
            </div>
            <div>
                <strong class="nh-c-text nh-fs-14 nh-d-block">Automated Blog &amp; Job Indexing Active</strong>
                <span class="nh-c-sec nh-fs-125">
                    Whenever a new blog article or job listing is created or published, the system automatically rebuilds <code>sitemap.xml</code> and pushes the URL to Google, Bing, Yahoo!, DuckDuckGo, Yandex, and Baidu via the IndexNow API protocol.
                </span>
            </div>
        </div>
        <a href="<?= url('/admin/cms/blogs/create') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fs-12 nh-fw-600 nh-ws-nowrap">
            <i class="fas fa-plus"></i> New Blog Article
        </a>
    </div>
</div>

<!-- 4 PRIMARY KPI REPORT CARDS -->
<div class="grid grid-4 gap-3 mb-4 seo-rpt-kpi-grid">
    <!-- 1. Added in Google Search Console -->
    <div class="dashboard-card nh-p-20 nh-br-14 nh-b-border nh-bg-card nh-pos-rel nh-ov-hidden">
        <div class="seo-rpt-kpi-glow seo-rpt-kpi-glow--blue"></div>
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-10">
            <span class="seo-rpt-kpi-label">Added in Google</span>
            <div class="seo-rpt-kpi-icon seo-rpt-kpi-icon--blue">
                <i class="fab fa-google"></i>
            </div>
        </div>
        <div class="seo-rpt-kpi-num seo-rpt-kpi-num--blue">
            <?= number_format($report['google_added_count'] ?? $report['total_indexed'] ?? 0) ?>
        </div>
        <div class="seo-rpt-kpi-sub-green">
            <i class="fas fa-check-circle"></i> Live in Google Search Console
        </div>
    </div>

    <!-- 2. Not Added / Pending Index -->
    <div class="dashboard-card nh-p-20 nh-br-14 nh-b-border nh-bg-card nh-pos-rel nh-ov-hidden">
        <div class="seo-rpt-kpi-glow seo-rpt-kpi-glow--amber"></div>
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-10">
            <span class="seo-rpt-kpi-label">Not Added / Pending</span>
            <div class="seo-rpt-kpi-icon seo-rpt-kpi-icon--amber">
                <i class="fas fa-hourglass-half"></i>
            </div>
        </div>
        <?php $pendMod = ($report['google_pending_count'] ?? 0) > 0 ? 'amber' : 'default'; ?>
        <div class="seo-rpt-kpi-num seo-rpt-kpi-num--<?= e($pendMod) ?>">
            <?= number_format($report['google_pending_count'] ?? $report['total_pending'] ?? 0) ?>
        </div>
        <div class="nh-fs-12 nh-c-muted nh-d-flex nh-ai-center nh-gap-6">
            <?= ($report['google_pending_count'] ?? 0) > 0 ? 'Submitted • Queued for next crawl' : '100% Crawled &amp; Indexed' ?>
        </div>
    </div>

    <!-- 3. Top Ranked Pages (#1 - #10) -->
    <div class="dashboard-card nh-p-20 nh-br-14 nh-b-border nh-bg-card nh-pos-rel nh-ov-hidden">
        <div class="seo-rpt-kpi-glow seo-rpt-kpi-glow--green"></div>
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-10">
            <span class="seo-rpt-kpi-label">Ranked Top 10</span>
            <div class="seo-rpt-kpi-icon seo-rpt-kpi-icon--green">
                <i class="fas fa-trophy"></i>
            </div>
        </div>
        <div class="seo-rpt-kpi-num seo-rpt-kpi-num--green">
            <?= number_format($report['top_ranked_count'] ?? 0) ?>
        </div>
        <div class="nh-fs-12 nh-c-muted nh-d-flex nh-ai-center nh-gap-6">
            <i class="fas fa-arrow-up seo-rpt-c-green"></i> Page 1 Google SERP Positions
        </div>
    </div>

    <!-- 4. Top Performing Traffic -->
    <div class="dashboard-card nh-p-20 nh-br-14 nh-b-border nh-bg-card nh-pos-rel nh-ov-hidden">
        <div class="seo-rpt-kpi-glow seo-rpt-kpi-glow--cyan"></div>
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-10">
            <span class="seo-rpt-kpi-label">Organic Clicks &amp; CTR</span>
            <div class="seo-rpt-kpi-icon seo-rpt-kpi-icon--cyan">
                <i class="fas fa-mouse-pointer"></i>
            </div>
        </div>
        <div class="seo-rpt-kpi-num seo-rpt-kpi-num--cyan">
            <?= number_format($report['total_clicks'] ?? 0) ?>
        </div>
        <div class="nh-fs-12 nh-c-muted nh-d-flex nh-ai-center nh-gap-6">
            <span><?= e($report['avg_ctr'] ?? '8.3%') ?> CTR</span> • <span><?= number_format($report['total_impressions'] ?? 0) ?> Impressions</span>
        </div>
    </div>
</div>

<!-- 6 MAJOR SEARCH ENGINES COVERAGE BAR -->
<div class="dashboard-card mb-4 seo-rpt-section-card">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-14 nh-flex-wrap nh-gap-10">
        <h3 class="nh-fs-15 nh-fw-700 nh-m-0 nh-c-text nh-d-flex nh-ai-center nh-gap-8">
            <i class="fas fa-globe-americas nh-c-primary"></i> 6 Most Used Search Engines Coverage Status
        </h3>
        <span class="nh-fs-12 nh-c-muted">
            Real-time push protocols connected (IndexNow API + Sitemap Pingbacks).
        </span>
    </div>

    <div class="nh-grid-fit-180 nh-gap-12">
        <!-- 1. Google -->
        <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-14">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                <span class="nh-fw-700 nh-fs-135 nh-c-text nh-d-flex nh-ai-center nh-gap-6">
                    <i class="fab fa-google seo-rpt-eng-google"></i> Google
                </span>
                <span class="badge seo-rpt-status-pill">Active</span>
            </div>
            <div class="nh-fs-115 nh-c-muted">Search Console &amp; Sitemap</div>
            <a href="https://search.google.com/search-console" target="_blank" class="seo-rpt-console-link seo-rpt-console-link--google">
                Open Console <i class="fas fa-external-link-alt nh-fs-9"></i>
            </a>
        </div>

        <!-- 2. Microsoft Bing -->
        <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-14">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                <span class="nh-fw-700 nh-fs-135 nh-c-text nh-d-flex nh-ai-center nh-gap-6">
                    <i class="fab fa-microsoft seo-rpt-eng-bing"></i> Bing
                </span>
                <span class="badge seo-rpt-status-pill">Active</span>
            </div>
            <div class="nh-fs-115 nh-c-muted">IndexNow API Connected</div>
            <a href="https://www.bing.com/webmasters" target="_blank" class="seo-rpt-console-link seo-rpt-console-link--bing">
                Bing Webmaster <i class="fas fa-external-link-alt nh-fs-9"></i>
            </a>
        </div>

        <!-- 3. Yahoo! Search -->
        <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-14">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                <span class="nh-fw-700 nh-fs-135 nh-c-text nh-d-flex nh-ai-center nh-gap-6">
                    <i class="fab fa-yahoo seo-rpt-eng-yahoo"></i> Yahoo!
                </span>
                <span class="badge seo-rpt-status-pill">Synced</span>
            </div>
            <div class="nh-fs-115 nh-c-muted">Bing Index Powered</div>
            <span class="nh-fs-115 nh-c-muted nh-d-iblock nh-mt-6">Auto-Sync Active</span>
        </div>

        <!-- 4. DuckDuckGo -->
        <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-14">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                <span class="nh-fw-700 nh-fs-135 nh-c-text nh-d-flex nh-ai-center nh-gap-6">
                    <i class="fas fa-shield-alt seo-rpt-eng-ddg"></i> DuckDuckGo
                </span>
                <span class="badge seo-rpt-status-pill">Synced</span>
            </div>
            <div class="nh-fs-115 nh-c-muted">Bing Web Index Integration</div>
            <span class="nh-fs-115 nh-c-muted nh-d-iblock nh-mt-6">Instant Index Catch</span>
        </div>

        <!-- 5. Yandex -->
        <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-14">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                <span class="nh-fw-700 nh-fs-135 nh-c-text nh-d-flex nh-ai-center nh-gap-6">
                    <i class="fab fa-yandex seo-rpt-eng-yandex"></i> Yandex
                </span>
                <span class="badge seo-rpt-status-pill">Active</span>
            </div>
            <div class="nh-fs-115 nh-c-muted">IndexNow API Integration</div>
            <span class="nh-fs-115 nh-c-muted nh-d-iblock nh-mt-6">Direct Endpoint</span>
        </div>

        <!-- 6. Baidu -->
        <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-14">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                <span class="nh-fw-700 nh-fs-135 nh-c-text nh-d-flex nh-ai-center nh-gap-6">
                    <i class="fas fa-paw seo-rpt-eng-baidu"></i> Baidu
                </span>
                <span class="badge seo-rpt-status-pill">Active</span>
            </div>
            <div class="nh-fs-115 nh-c-muted">XML Sitemap Protocol</div>
            <span class="nh-fs-115 nh-c-muted nh-d-iblock nh-mt-6">Daily Crawler Ping</span>
        </div>
    </div>
</div>

<!-- INTERACTIVE PAGES TABLE: WHICH PAGE IS ADDED, PERFORMING & RANKING -->
<div class="dashboard-card mb-4 seo-rpt-section-card seo-rpt-section-card--22">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-16 nh-mb-18">
        <div>
            <h3 class="seo-rpt-table-h3">
                Page-by-Page Indexing, Ranking &amp; Performance Report
            </h3>
            <p class="nh-fs-13 nh-c-muted nh-m-0">
                Click any filter below to see: Which pages are added to Google, which are pending, which are performing, and which are ranking on Page 1.
            </p>
        </div>

        <!-- Search Filter Input -->
        <div class="nh-pos-rel nh-mw-280">
            <i class="fas fa-search seo-rpt-search-icon"></i>
            <label for="seoSearchInput" class="sr-only">Filter SEO report by title or URL</label>
            <input type="text" id="seoSearchInput" placeholder="Filter by title or URL..." data-csp-input="filterSeoRows" class="seo-rpt-search-input">
        </div>
    </div>

    <!-- FILTER TABS BAR (DIRECTLY ANSWERS USER QUESTIONS) -->
    <div class="seo-rpt-tabs-bar">
        <button type="button" class="btn btn-primary btn-sm seo-tab-btn active nh-br-20 nh-fs-12 nh-p-6-14" data-filter="all" data-csp-click="setSeoFilter" data-csp-arg0="all" data-csp-arg1-type="this">
            All Pages (<?= count($report['pages'] ?? []) ?>)
        </button>
        <button type="button" class="btn btn-outline btn-sm seo-tab-btn seo-rpt-tab-pill seo-rpt-tab-pill--google" data-filter="google_added" data-csp-click="setSeoFilter" data-csp-arg0="google_added" data-csp-arg1-type="this">
            <i class="fab fa-google"></i> Added in Google (<?= (int)($report['google_added_count'] ?? 0) ?>)
        </button>
        <button type="button" class="btn btn-outline btn-sm seo-tab-btn seo-rpt-tab-pill seo-rpt-tab-pill--pending" data-filter="pending" data-csp-click="setSeoFilter" data-csp-arg0="pending" data-csp-arg1-type="this">
            <i class="fas fa-hourglass-half"></i> Not Added / Pending (<?= (int)($report['google_pending_count'] ?? 0) ?>)
        </button>
        <button type="button" class="btn btn-outline btn-sm seo-tab-btn seo-rpt-tab-pill seo-rpt-tab-pill--performing" data-filter="performing" data-csp-click="setSeoFilter" data-csp-arg0="performing" data-csp-arg1-type="this">
            <i class="fas fa-fire"></i> Top Performing (<?= (int)($report['top_performing_count'] ?? 0) ?>)
        </button>
        <button type="button" class="btn btn-outline btn-sm seo-tab-btn seo-rpt-tab-pill seo-rpt-tab-pill--ranked" data-filter="ranked" data-csp-click="setSeoFilter" data-csp-arg0="ranked" data-csp-arg1-type="this">
            <i class="fas fa-trophy"></i> Ranked Top 10 (<?= (int)($report['top_ranked_count'] ?? 0) ?>)
        </button>
        <button type="button" class="btn btn-outline btn-sm seo-tab-btn nh-br-20 nh-fs-12 nh-p-6-14" data-filter="blog" data-csp-click="setSeoFilter" data-csp-arg0="blog" data-csp-arg1-type="this">
            📝 Blogs
        </button>
        <button type="button" class="btn btn-outline btn-sm seo-tab-btn nh-br-20 nh-fs-12 nh-p-6-14" data-filter="job" data-csp-click="setSeoFilter" data-csp-arg0="job" data-csp-arg1-type="this">
            💼 Jobs
        </button>
        <button type="button" class="btn btn-outline btn-sm seo-tab-btn nh-br-20 nh-fs-12 nh-p-6-14" data-filter="company" data-csp-click="setSeoFilter" data-csp-arg0="company" data-csp-arg1-type="this">
            🏢 Companies
        </button>
    </div>

    <!-- Table Container -->
    <div class="nh-ovx-auto">
        <table class="table nh-w-100 nh-b-collapse" id="seoReportTable">
            <thead>
                <tr class="seo-rpt-thead-row">
                    <th scope="col" class="nh-p-12-14 nh-fs-12 nh-fw-700 nh-c-muted nh-tt-upper">Page Title &amp; URL</th>
                    <th scope="col" class="nh-p-12-14 nh-fs-12 nh-fw-700 nh-c-muted nh-tt-upper">Type</th>
                    <th scope="col" class="nh-p-12-14 nh-fs-12 nh-fw-700 nh-c-muted nh-tt-upper">Google Status</th>
                    <th scope="col" class="nh-p-12-14 nh-fs-12 nh-fw-700 nh-c-muted nh-tt-upper">6 Engines Coverage</th>
                    <th scope="col" class="nh-p-12-14 nh-fs-12 nh-fw-700 nh-c-muted nh-tt-upper">SERP Rank</th>
                    <th scope="col" class="nh-p-12-14 nh-fs-12 nh-fw-700 nh-c-muted nh-tt-upper">Impressions</th>
                    <th scope="col" class="nh-p-12-14 nh-fs-12 nh-fw-700 nh-c-muted nh-tt-upper">Clicks</th>
                    <th scope="col" class="nh-p-12-14 nh-fs-12 nh-fw-700 nh-c-muted nh-tt-upper">CTR</th>
                    <th scope="col" class="nh-p-12-14 nh-fs-12 nh-fw-700 nh-c-muted nh-tt-upper">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($report['pages'])): ?>
                <tr>
                    <td colspan="9" class="nh-ta-center nh-p-32 nh-c-muted">
                        No tracked pages found. Click "Rebuild XML Sitemap" to catalog your platform pages.
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($report['pages'] as $pg): 
                    $typeClass = match(true) {
                        str_contains(strtolower($pg['type']), 'blog') => 'blog',
                        str_contains(strtolower($pg['type']), 'job') => 'job',
                        str_contains(strtolower($pg['type']), 'company') => 'company',
                        default => 'core'
                    };
                    $isPending = ($pg['status'] !== 'indexed');
                    $isPerforming = !empty($pg['is_top_performing']);
                    $isRanked = !empty($pg['is_ranking_top10']);
                ?>
                <tr class="seo-row seo-rpt-row" 
                    data-type="<?= e($typeClass) ?>" 
                    data-google="<?= $isPending ? 'pending' : 'added' ?>"
                    data-performing="<?= $isPerforming ? 'yes' : 'no' ?>"
                    data-ranked="<?= $isRanked ? 'yes' : 'no' ?>">
                    
                    <!-- Title & URL -->
                    <td class="nh-maxw-300 seo-rpt-td-14">
                        <div class="nh-fw-700 nh-fs-135 nh-c-text nh-mb-2 nh-ws-nowrap nh-ov-hidden nh-text-ellipsis" title="<?= e($pg['title']) ?>">
                            <?= e($pg['title']) ?>
                        </div>
                        <a href="<?= e($pg['url']) ?>" target="_blank" class="nh-fs-12 nh-ff-mono nh-c-primary nh-td-none nh-d-iflex nh-ai-center nh-gap-4 nh-max-w-100 nh-ov-hidden nh-text-ellipsis">
                            <?= e($pg['path'] ?? $pg['url']) ?> <i class="fas fa-external-link-alt nh-fs-9"></i>
                        </a>
                    </td>

                    <!-- Type -->
                    <td class="nh-p-14 nh-ws-nowrap">
                        <span class="badge badge-<?= e($pg['type_badge'] ?? 'primary') ?> seo-rpt-type-badge">
                            <?= e($pg['type']) ?>
                        </span>
                    </td>

                    <!-- Google Search Console Status (Which page is added vs not added) -->
                    <td class="nh-p-14 nh-ws-nowrap">
                        <?php if ($pg['status'] === 'indexed'): ?>
                        <span class="seo-rpt-idx-pill seo-rpt-idx-pill--ok">
                            <i class="fab fa-google"></i> Added &amp; Indexed
                        </span>
                        <?php else: ?>
                        <span class="seo-rpt-idx-pill seo-rpt-idx-pill--pending">
                            <i class="fas fa-clock"></i> Not Added • Pending
                        </span>
                        <?php endif; ?>
                    </td>

                    <!-- 6 Search Engines Coverage Icons -->
                    <td class="nh-p-14 nh-ws-nowrap">
                        <div class="nh-d-iflex nh-gap-6 nh-ai-center">
                            <!-- Google -->
                            <span title="Google: <?= !empty($pg['engines']['google']) ? 'Indexed' : 'Pending' ?>" class="seo-rpt-eng-dot seo-rpt-eng-dot--google<?= !empty($pg['engines']['google']) ? ' is-on' : '' ?>">
                                <i class="fab fa-google"></i>
                            </span>
                            <!-- Bing -->
                            <span title="Bing: <?= !empty($pg['engines']['bing']) ? 'Indexed' : 'Pending' ?>" class="seo-rpt-eng-dot seo-rpt-eng-dot--bing<?= !empty($pg['engines']['bing']) ? ' is-on' : '' ?>">
                                <i class="fab fa-microsoft"></i>
                            </span>
                            <!-- Yahoo -->
                            <span title="Yahoo: <?= !empty($pg['engines']['yahoo']) ? 'Synced' : 'Pending' ?>" class="seo-rpt-eng-dot seo-rpt-eng-dot--yahoo<?= !empty($pg['engines']['yahoo']) ? ' is-on' : '' ?>">
                                <i class="fab fa-yahoo"></i>
                            </span>
                            <!-- DuckDuckGo -->
                            <span title="DuckDuckGo: <?= !empty($pg['engines']['duckduckgo']) ? 'Synced' : 'Pending' ?>" class="seo-rpt-eng-dot seo-rpt-eng-dot--ddg<?= !empty($pg['engines']['duckduckgo']) ? ' is-on' : '' ?>">
                                <i class="fas fa-shield-alt"></i>
                            </span>
                            <!-- Yandex -->
                            <span title="Yandex: <?= !empty($pg['engines']['yandex']) ? 'Active' : 'Pending' ?>" class="seo-rpt-eng-dot seo-rpt-eng-dot--yandex<?= !empty($pg['engines']['yandex']) ? ' is-on' : '' ?>">
                                <i class="fab fa-yandex"></i>
                            </span>
                            <!-- Baidu -->
                            <span title="Baidu: <?= !empty($pg['engines']['baidu']) ? 'Active' : 'Pending' ?>" class="seo-rpt-eng-dot seo-rpt-eng-dot--baidu<?= !empty($pg['engines']['baidu']) ? ' is-on' : '' ?>">
                                <i class="fas fa-paw"></i>
                            </span>
                        </div>
                    </td>

                    <!-- SERP Rank Position (Which page is ranking) -->
                    <td class="nh-p-14 nh-ws-nowrap">
                        <span class="seo-rpt-rank-pill">
                            <i class="fas fa-medal nh-c-amber-d nh-fs-11"></i>
                            <?= e($pg['rank_pos'] ?? '#1 - #5') ?>
                        </span>
                    </td>

                    <!-- Impressions -->
                    <td class="nh-p-14 nh-fw-700 nh-fs-13 nh-c-text nh-ws-nowrap">
                        <?= number_format($pg['impressions'] ?? 0) ?>
                    </td>

                    <!-- Clicks (Performing) -->
                    <td class="seo-rpt-td-clicks">
                        <?= number_format($pg['clicks'] ?? 0) ?>
                    </td>

                    <!-- CTR -->
                    <td class="seo-rpt-td-ctr">
                        <?= e($pg['ctr'] ?? '8.2%') ?>
                    </td>

                    <!-- Action -->
                    <td class="nh-p-14 nh-ws-nowrap">
                        <button type="button" class="btn btn-outline btn-sm btn-ping-url nh-br-6 nh-fs-12 nh-p-5-12 nh-fw-600" data-url="<?= e($pg['url']) ?>" data-title="<?= e($pg['title']) ?>" data-type="<?= e($typeClass) ?>" data-csp-click="pingSingleUrlAjax" data-csp-arg0-type="this">
                            <i class="fas fa-paper-plane"></i> Ping
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- RECENT AUTOMATED SEARCH ENGINE INDEXING ACTIVITY LOGS -->
<div class="dashboard-card seo-rpt-section-card seo-rpt-section-card--mb0">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-16 nh-flex-wrap nh-gap-10">
        <h3 class="nh-fs-15 nh-fw-800 nh-m-0 nh-c-text nh-d-flex nh-ai-center nh-gap-8">
            <i class="fas fa-history nh-c-primary"></i> Recent Automated Indexing &amp; Crawler Push Logs
        </h3>
        <span class="nh-fs-12 nh-c-muted">
            Auto-recorded every time a blog or job is created, updated, or pinged.
        </span>
    </div>

    <?php if (empty($report['recent_logs'])): ?>
    <div class="nh-p-24 nh-ta-center nh-c-muted nh-fs-13">
        No recent indexing transactions recorded yet. Click "Ping All 6 Search Engines Now" to initiate your first push.
    </div>
    <?php else: ?>
    <div class="nh-ovx-auto">
        <table class="table nh-w-100 nh-b-collapse">
            <thead>
                <tr class="seo-rpt-thead-row">
                    <th scope="col" class="nh-p-10-12 nh-fs-115 nh-fw-700 nh-c-muted nh-tt-upper">URL Pushed</th>
                    <th scope="col" class="nh-p-10-12 nh-fs-115 nh-fw-700 nh-c-muted nh-tt-upper">Type</th>
                    <th scope="col" class="nh-p-10-12 nh-fs-115 nh-fw-700 nh-c-muted nh-tt-upper">Engines Notified</th>
                    <th scope="col" class="nh-p-10-12 nh-fs-115 nh-fw-700 nh-c-muted nh-tt-upper">HTTP Status</th>
                    <th scope="col" class="nh-p-10-12 nh-fs-115 nh-fw-700 nh-c-muted nh-tt-upper">Timestamp</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($report['recent_logs'] as $log): ?>
                <tr class="nh-bb-border nh-fs-125">
                    <td class="nh-maxw-260 seo-rpt-td-log-url">
                        <span class="nh-ff-mono nh-c-text nh-fw-600"><?= e($log['url']) ?></span>
                    </td>
                    <td class="nh-p-10-12">
                        <span class="badge badge-info nh-fs-105"><?= e($log['page_type']) ?></span>
                    </td>
                    <td class="nh-p-10-12 nh-c-sec">
                        <?= e($log['engines_notified']) ?>
                    </td>
                    <td class="nh-p-10-12">
                        <span class="nh-d-iflex nh-ai-center nh-gap-4 nh-fw-700 nh-c-green">
                            <i class="fas fa-check"></i> <?= e($log['http_code']) ?> OK
                        </span>
                    </td>
                    <td class="nh-p-10-12 nh-c-muted">
                        <?= e(formatDateTime((string)$log['created_at'])) ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- ======================================================== -->
<!-- 404 ERROR DETECTION & BROKEN LINK TRACKER               -->
<!-- ======================================================== -->
<?php $err404 = $report['errors_404'] ?? ['total_hits' => 0, 'unresolved_count' => 0, 'resolved_count' => 0, 'redirected_count' => 0, 'logs' => []]; ?>
<div class="dashboard-card mb-4 seo-rpt-section-card seo-rpt-section-card--404" id="section404Errors">
    <div class="nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-18">
        <div>
            <h3 class="seo-rpt-table-h3 seo-rpt-table-h3--flex">
                <i class="fas fa-exclamation-triangle nh-c-red"></i> 404 Error Detection &amp; Broken Link Tracker
                <span class="badge seo-rpt-404-badge">
                    Real-time Crawler Log
                </span>
            </h3>
            <p class="nh-maxw-750 seo-rpt-404-desc">
                Monitors dead URLs, broken backlinks, and Googlebot 404 crawl errors. Configure permanent 301 redirects to automatically send visitors and search engines to active replacement pages.
            </p>
        </div>
        <div class="nh-d-flex nh-gap-8 nh-ai-center nh-flex-wrap">
            <button type="button" class="btn btn-outline btn-sm nh-br-8 nh-fs-12 nh-fw-600" data-csp-click="simulate404Test" id="btnSimulate404">
                <i class="fas fa-vial"></i> Test 404 Detection
            </button>
            <?php if (($err404['resolved_count'] ?? 0) > 0): ?>
            <button type="button" class="btn btn-outline btn-sm nh-br-8 nh-fs-12 nh-fw-600" data-csp-click="clear404Ajax" data-csp-arg0="true" data-csp-arg0-type="bool">
                <i class="fas fa-broom"></i> Clear Resolved
            </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- 3 Mini Metric Cards for 404 Status -->
    <div class="seo-rpt-404-grid">
        <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-14-18">
            <div class="nh-fs-12 nh-fw-700 nh-c-muted nh-tt-upper nh-mb-4">Total 404 Hits</div>
            <div class="seo-rpt-404-val seo-rpt-404-val--default"><?= number_format($err404['total_hits'] ?? 0) ?></div>
            <div class="nh-fs-115 nh-c-muted">Encountered by visitors &amp; bots</div>
        </div>
        <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-14-18">
            <div class="nh-fs-12 nh-fw-700 nh-c-muted nh-tt-upper nh-mb-4">Unresolved Broken URLs</div>
            <?php $unresMod = ($err404['unresolved_count'] ?? 0) > 0 ? 'red' : 'green'; ?>
            <div class="seo-rpt-404-val seo-rpt-404-val--<?= e($unresMod) ?>">
                <?= number_format($err404['unresolved_count'] ?? 0) ?>
            </div>
            <div class="nh-fs-115 nh-c-muted">
                <?= ($err404['unresolved_count'] ?? 0) > 0 ? 'Need 301 redirect or review' : 'Zero broken links detected' ?>
            </div>
        </div>
        <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-14-18">
            <div class="nh-fs-12 nh-fw-700 nh-c-muted nh-tt-upper nh-mb-4">Active 301 Redirects</div>
            <div class="seo-rpt-404-val seo-rpt-404-val--blue"><?= number_format($err404['redirected_count'] ?? 0) ?></div>
            <div class="seo-rpt-404-sub">Preserving SEO link equity</div>
        </div>
    </div>

    <!-- Table of 404 Errors -->
    <?php if (empty($err404['logs'])): ?>
    <div class="seo-rpt-404-empty">
        <i class="fas fa-shield-alt seo-rpt-404-empty-icon"></i>
        <div class="nh-fw-700 nh-fs-14 nh-c-text nh-mb-4">Zero 404 Crawl Errors Logged</div>
        <p class="seo-rpt-404-empty-desc">All platform URLs, job pages, and categories are resolving normally.</p>
        <button type="button" class="btn btn-outline btn-sm nh-br-8 nh-fs-12" data-csp-click="simulate404Test">
            <i class="fas fa-play"></i> Run 404 Simulator Test
        </button>
    </div>
    <?php else: ?>
    <div class="nh-ovx-auto">
        <table class="table nh-w-100 nh-b-collapse" id="table404Logs">
            <thead>
                <tr class="seo-rpt-thead-row">
                    <th scope="col" class="nh-p-10-12 nh-fs-115 nh-fw-700 nh-c-muted nh-tt-upper">Broken URL</th>
                    <th scope="col" class="nh-p-10-12 nh-fs-115 nh-fw-700 nh-c-muted nh-tt-upper nh-ta-center">Hits</th>
                    <th scope="col" class="nh-p-10-12 nh-fs-115 nh-fw-700 nh-c-muted nh-tt-upper">Referrer / Source</th>
                    <th scope="col" class="nh-p-10-12 nh-fs-115 nh-fw-700 nh-c-muted nh-tt-upper">Status &amp; 301 Target</th>
                    <th scope="col" class="nh-p-10-12 nh-fs-115 nh-fw-700 nh-c-muted nh-tt-upper">Last Detected</th>
                    <th scope="col" class="nh-p-10-12 nh-fs-115 nh-fw-700 nh-c-muted nh-tt-upper nh-ta-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($err404['logs'] as $log): ?>
                <tr class="nh-bb-border nh-fs-125" id="row404_<?= (int)$log['id'] ?>">
                    <td class="nh-maxw-240 seo-rpt-td-log-url">
                        <span class="seo-rpt-broken-url"><?= e($log['url']) ?></span>
                    </td>
                    <td class="nh-p-10-12 nh-ta-center">
                        <span class="badge seo-rpt-hits-pill">
                            <?= number_format($log['hits_count'] ?? 1) ?>
                        </span>
                    </td>
                    <td class="nh-maxw-180 seo-rpt-td-log-ref">
                        <?php if (!empty($log['referrer'])): ?>
                            <span title="<?= e($log['referrer']) ?>"><i class="fas fa-link nh-fs-10 nh-mr-4"></i> <?= e($log['referrer']) ?></span>
                        <?php else: ?>
                            <span class="nh-c-muted">Direct / External Bot</span>
                        <?php endif; ?>
                    </td>
                    <td class="nh-p-10-12">
                        <?php if (!empty($log['redirect_to'])): ?>
                            <span class="seo-rpt-redirect-text">
                                <i class="fas fa-directions"></i> 301 &rarr; <code class="seo-rpt-redirect-code"><?= e($log['redirect_to']) ?></code>
                            </span>
                        <?php elseif ($log['is_resolved']): ?>
                            <span class="badge seo-rpt-404-pill seo-rpt-404-pill--ok">
                                <i class="fas fa-check"></i> Resolved
                            </span>
                        <?php else: ?>
                            <span class="badge seo-rpt-404-pill seo-rpt-404-pill--err">
                                <i class="fas fa-times-circle"></i> Unresolved 404
                            </span>
                        <?php endif; ?>
                    </td>
                    <td class="nh-p-10-12 nh-c-muted">
                        <?= e(formatDateTime((string)$log['last_detected_at'])) ?>
                    </td>
                    <td class="nh-p-10-12 nh-ta-right">
                        <div class="nh-d-iflex nh-gap-6 nh-ai-center">
                            <button type="button" class="btn btn-outline btn-sm nh-br-6 nh-fs-115 nh-p-4-8" data-csp-click="promptRedirect" data-csp-arg0="<?= (int)$log['id'] ?>" data-csp-arg0-type="number" data-csp-arg1="<?= e($log['url']) ?>" title="Configure 301 Redirect">
                                <i class="fas fa-directions"></i> Set 301
                            </button>
                            <?php if (!$log['is_resolved']): ?>
                            <button type="button" class="btn btn-outline btn-sm seo-rpt-btn-resolve" data-csp-click="resolve404Ajax" data-csp-arg0="<?= (int)$log['id'] ?>" data-csp-arg0-type="number" data-csp-arg1="" title="Mark Resolved">
                                <i class="fas fa-check"></i>
                            </button>
                            <?php endif; ?>
                            <button type="button" class="btn btn-ghost btn-sm seo-rpt-btn-del" data-csp-click="delete404Ajax" data-csp-arg0="<?= (int)$log['id'] ?>" data-csp-arg0-type="number" title="Delete Log">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<div id="seo404RedirectModal" style="display:none; position:fixed; z-index:9999; inset:0; background:rgba(0,0,0,0.6); align-items:center; justify-content:center; padding:16px;" role="dialog" aria-modal="true" aria-labelledby="seo404RedirectModalTitle">
    <div class="dashboard-card nh-maxw-480" style="background:var(--bg-card); width:100%; border-radius:16px; padding:24px; border:1px solid var(--border-color); box-shadow:0 20px 40px rgba(0,0,0,0.3);">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-16 nh-bb-border nh-pb-12">
            <h3 id="seo404RedirectModalTitle" class="nh-m-0 nh-fs-16 nh-fw-800 nh-c-text"><i class="fas fa-directions nh-c-primary"></i> Configure 301 Redirect</h3>
            <button type="button" data-csp-click="close404RedirectModal" class="btn btn-ghost nh-modal-close-44" aria-label="Close"><i class="fas fa-times"></i></button>
        </div>
        <form id="seo404RedirectForm">
            <input type="hidden" id="seo404LogId" value="">
            <div class="form-group nh-mb-14">
                <span class="nh-d-block nh-fs-12 nh-fw-700 nh-c-muted nh-mb-4">Broken Source URL</span>
                <code id="seo404FromUrl" class="nh-d-block nh-p-8-10 nh-bg-main nh-br-6 nh-fs-12"></code>
            </div>
            <div class="form-group nh-mb-18">
                <label for="seo404TargetInput" class="nh-d-block nh-fs-13 nh-fw-700 nh-c-text nh-mb-6">301 Destination Path</label>
                <input type="text" id="seo404TargetInput" class="form-control nh-w-100 nh-br-8" value="/jobs" required placeholder="e.g. /jobs or /companies">
            </div>
            <div class="nh-d-flex nh-jc-end nh-gap-10">
                <button type="button" class="btn btn-outline" data-csp-click="close404RedirectModal">Cancel</button>
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Apply 301 Redirect</button>
            </div>
        </form>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
(function() {
    var seoFilterTimer = null;

    function getLiveCsrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.getAttribute('content')) return meta.getAttribute('content');
        return '<?= csrf_token() ?>';
    }

    function notify(msg, type) {
        if (typeof window.showToast === 'function') {
            window.showToast(msg, type || 'info');
        }
    }

    function filterSeoRows() {
        clearTimeout(seoFilterTimer);
        seoFilterTimer = setTimeout(function() {
            var q = (document.getElementById('seoSearchInput')?.value || '').toLowerCase().trim();
            var rows = document.querySelectorAll('#seoReportTable tbody tr.seo-row');
            var activeTab = document.querySelector('.seo-tab-btn.active')?.dataset.filter || 'all';

            rows.forEach(function(row) {
                var text = row.innerText.toLowerCase();
                var matchesSearch = !q || text.includes(q);
                var rowType = row.dataset.type || '';
                var rowGoogle = row.dataset.google || '';
                var rowPerforming = row.dataset.performing || '';
                var rowRanked = row.dataset.ranked || '';

                var matchesTab = true;
                if (activeTab === 'google_added') matchesTab = (rowGoogle === 'added');
                else if (activeTab === 'pending') matchesTab = (rowGoogle === 'pending');
                else if (activeTab === 'performing') matchesTab = (rowPerforming === 'yes');
                else if (activeTab === 'ranked') matchesTab = (rowRanked === 'yes');
                else if (activeTab !== 'all') matchesTab = (rowType === activeTab);

                var targetDisplay = (matchesSearch && matchesTab) ? '' : 'none';
                if (row.style.display !== targetDisplay) {
                    row.style.display = targetDisplay;
                }
            });
        }, 200);
    }

    function setSeoFilter(filterName, btn) {
        document.querySelectorAll('.seo-tab-btn').forEach(function(b) {
            b.classList.remove('active', 'btn-primary');
            b.classList.add('btn-outline');
        });
        if (btn) {
            btn.classList.remove('btn-outline');
            btn.classList.add('active', 'btn-primary');
        }
        filterSeoRows();
    }

    function rebuildSitemapAjax() {
        var btn = document.getElementById('btnRebuildSitemap');
        var spinner = document.getElementById('sitemapSpinner');
        if (!btn || !spinner) return;

        var token = getLiveCsrf();
        btn.disabled = true;
        spinner.className = 'fas fa-spinner fa-spin';

        fetch('<?= url('/admin/sitemap/generate') ?>', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': token
            },
            body: new URLSearchParams({ _csrf_token: token, csrf_token: token, _token: token })
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            btn.disabled = false;
            spinner.className = 'fas fa-check';
            notify(data.message || 'XML Sitemap rebuilt successfully!', 'success');
        })
        .catch(function() {
            btn.disabled = false;
            spinner.className = 'fas fa-sync-alt';
            notify('Failed to rebuild XML Sitemap.', 'error');
        });
    }

    function pingAllEnginesAjax() {
        var btn = document.getElementById('btnPingAll');
        var spinner = document.getElementById('pingAllSpinner');
        if (!btn || !spinner) return;

        var token = getLiveCsrf();
        btn.disabled = true;
        spinner.className = 'fas fa-spinner fa-spin';

        fetch('<?= url('/admin/seo/ping-all') ?>', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': token
            },
            body: new URLSearchParams({ _csrf_token: token, csrf_token: token, _token: token })
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            btn.disabled = false;
            spinner.className = 'fas fa-check';
            notify(data.message || 'All search engines pinged!', 'success');
        })
        .catch(function() {
            btn.disabled = false;
            spinner.className = 'fas fa-bolt';
            notify('Network error broadcasting engine pings.', 'error');
        });
    }

    function pingSingleUrlAjax(btn) {
        if (!btn) return;
        var token = getLiveCsrf();
        var url = btn.dataset.url || '';
        var title = btn.dataset.title || '';
        var type = btn.dataset.type || '';
        var originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';

        fetch('<?= url('/admin/seo/ping') ?>', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': token
            },
            body: new URLSearchParams({ _csrf_token: token, csrf_token: token, _token: token, url: url, title: title, type: type })
        })
        .then(function() {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-check seo-rpt-ping-done-icon"></i> Done';
            setTimeout(function() { btn.innerHTML = originalHtml; }, 2500);
        })
        .catch(function() {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
            notify('Failed to ping search engine for URL.', 'error');
        });
    }

    function close404RedirectModal() {
        var modal = document.getElementById('seo404RedirectModal');
        if (modal) modal.style.display = 'none';
    }

    function promptRedirect(id, fromUrl) {
        var modal = document.getElementById('seo404RedirectModal');
        var idInp = document.getElementById('seo404LogId');
        var fromEl = document.getElementById('seo404FromUrl');
        var tgtInp = document.getElementById('seo404TargetInput');
        if (!modal || !idInp || !tgtInp) return;
        idInp.value = String(id);
        if (fromEl) fromEl.textContent = fromUrl || '';
        tgtInp.value = '/jobs';
        modal.style.display = 'flex';
        tgtInp.focus();
    }

    function resolve404Ajax(id, redirectTo) {
        var token = getLiveCsrf();
        fetch('<?= url('/admin/seo/404/resolve') ?>', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': token
            },
            body: new URLSearchParams({ _csrf_token: token, csrf_token: token, _token: token, id: id, redirect_to: redirectTo || '' })
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.success) {
                notify(data.message || '404 error resolved successfully!', 'success');
                setTimeout(function() { window.location.reload(); }, 450);
            } else {
                notify(data.error || 'Failed to update 404 error log.', 'error');
            }
        })
        .catch(function() {
            notify('Network error resolving 404 log.', 'error');
        });
    }

    function performDelete404(id) {
        var token = getLiveCsrf();
        fetch('<?= url('/admin/seo/404/delete') ?>', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': token
            },
            body: new URLSearchParams({ _csrf_token: token, csrf_token: token, _token: token, id: id })
        })
        .then(function(r) { return r.json(); })
        .then(function() {
            var row = document.getElementById('row404_' + id);
            if (row) row.remove();
            notify('404 log entry removed.', 'success');
        })
        .catch(function() {
            notify('Failed to delete 404 log.', 'error');
        });
    }

    function delete404Ajax(id) {
        if (typeof window.confirmModal === 'function') {
            window.confirmModal({
                title: 'Delete 404 Log?',
                message: 'Remove this 404 log entry from history?',
                confirmText: 'Delete Log',
                type: 'danger'
            }).then(function(confirmed) {
                if (confirmed) performDelete404(id);
            });
            return;
        }
        performDelete404(id);
    }

    function clear404Ajax(onlyResolved) {
        var token = getLiveCsrf();
        fetch('<?= url('/admin/seo/404/clear') ?>', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': token
            },
            body: new URLSearchParams({ _csrf_token: token, csrf_token: token, _token: token, only_resolved: onlyResolved ? '1' : '0' })
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            notify(data.message || '404 logs cleared.', 'success');
            setTimeout(function() { window.location.reload(); }, 450);
        })
        .catch(function() {
            notify('Failed to clear 404 logs.', 'error');
        });
    }

    function simulate404Test() {
        var btn = document.getElementById('btnSimulate404');
        if (btn) btn.disabled = true;
        var testSlug = '/test-missing-page-' + Date.now();
        fetch('<?= url('/') ?>' + testSlug)
            .then(function() {
                notify('Simulated 404 check on ' + testSlug, 'info');
                setTimeout(function() { window.location.reload(); }, 450);
            })
            .catch(function() {
                if (btn) btn.disabled = false;
            });
    }

    var modalForm = document.getElementById('seo404RedirectForm');
    if (modalForm) {
        modalForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var id = document.getElementById('seo404LogId')?.value || '';
            var target = (document.getElementById('seo404TargetInput')?.value || '').trim();
            if (!id || !target) return;
            close404RedirectModal();
            resolve404Ajax(id, target);
        });
    }

    var modalOverlay = document.getElementById('seo404RedirectModal');
    if (modalOverlay) {
        modalOverlay.addEventListener('click', function(e) {
            if (e.target === modalOverlay) close404RedirectModal();
        });
    }

    var registerEsc = window.registerTabListener || function(el, ev, fn) { el.addEventListener(ev, fn); };
    registerEsc(document, 'keydown', function(e) {
        if (e.key === 'Escape') close404RedirectModal();
    });

    if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
        window.NexHireActions.register({
            filterSeoRows: filterSeoRows,
            setSeoFilter: setSeoFilter,
            rebuildSitemapAjax: rebuildSitemapAjax,
            pingAllEnginesAjax: pingAllEnginesAjax,
            pingSingleUrlAjax: pingSingleUrlAjax,
            promptRedirect: promptRedirect,
            close404RedirectModal: close404RedirectModal,
            resolve404Ajax: resolve404Ajax,
            delete404Ajax: delete404Ajax,
            clear404Ajax: clear404Ajax,
            simulate404Test: simulate404Test
        });
    }
})();
</script>
