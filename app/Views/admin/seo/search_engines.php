<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
            <a href="<?= url('/admin/seo/dashboard') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-fw-500">
                <i class="fas fa-arrow-left"></i> SEO Dashboard
            </a>
            <span class="nh-c-muted nh-fs-12">/</span>
            <span class="nh-fs-13 nh-fw-600 nh-c-primary">Multi-Search-Engine &amp; AI Discovery</span>
        </div>
        <h1 class="dashboard-title" style="font-size:1.85rem; font-weight:800; margin:0 0 6px 0; color:var(--text-primary); display:flex; align-items:center; gap:12px;">
            <i class="fas fa-network-wired nh-c-primary"></i> Multi-Search-Engine &amp; AI Discovery Platform Hub
        </h1>
        <p class="dashboard-subtitle nh-maxw-850" style="margin:0; font-size:14px; color:var(--text-secondary)">
            Manage indexing, verification, sitemap discovery, and real-time push submissions across 12 global search engines and 4 leading AI search platforms.
        </p>
    </div>

    <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
        <form action="<?= url('/admin/seo/search-engines/ping-all') ?>" method="POST" class="nh-m-0">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-primary" style="border-radius:10px; font-weight:700; padding:10px 18px;">
                <i class="fas fa-bullhorn"></i> Ping All Search Engines
            </button>
        </form>

        <a href="<?= url('/admin/seo/search-engines/llms-txt') ?>" class="btn btn-outline" style="border-radius:10px; font-weight:600; padding:9px 16px;">
            <i class="fas fa-file-code nh-c-green"></i> Update /llms.txt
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
    <a href="<?= url('/admin/seo/search-engines') ?>" class="btn btn-sm btn-primary nh-br-8 nh-fw-600 nh-fs-13">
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

<!-- AI VISIBILITY & LLM READINESS CHECKLIST -->
<div class="dashboard-card mb-4" style="padding:22px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card); margin-bottom:24px;">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12 nh-mb-16">
        <div>
            <h3 style="margin:0 0 4px 0; font-size:16px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                <i class="fas fa-robot" style="color:#047857;"></i> AI Assistant Visibility &amp; Grounding Checklist
            </h3>
            <p class="nh-m-0 nh-fs-13 nh-c-sec">
                Ensures seamless discovery and accurate citation by ChatGPT, Claude, Perplexity AI, Google Gemini, and Microsoft Copilot.
            </p>
        </div>
        <div class="nh-d-flex nh-gap-8 nh-ai-center nh-flex-wrap">
            <a href="<?= url('/llms.txt') ?>" target="_blank" class="btn btn-sm btn-outline nh-br-8 nh-fs-12 nh-fw-600">
                <i class="fas fa-external-link-alt"></i> View /llms.txt
            </a>
            <a href="<?= url('/admin/seo/robots') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fs-12 nh-fw-600">
                <i class="fas fa-robot"></i> Configure Robots.txt
            </a>
        </div>
    </div>

    <div class="grid grid-5 gap-3">
        <?php foreach (($aiChecklist ?? []) as $k => $chk): ?>
            <div class="nh-p-14 nh-br-10 nh-bg-main nh-b-border nh-d-flex nh-flex-col nh-jc-between">
                <div>
                    <div class="nh-d-flex nh-jc-between nh-ai-start nh-mb-8">
                        <strong style="font-size:13px; color:var(--text-primary); line-height:1.3;"><?= e($chk['title']) ?></strong>
                        <span class="badge <?= $chk['status'] === 'pass' ? 'badge-success' : ($chk['status'] === 'warning' ? 'badge-warning' : 'badge-danger') ?> nh-fs-10 nh-shrink-0">
                            <?= e(strtoupper(e($chk['status']))) ?>
                        </span>
                    </div>
                    <p style="margin:0 0 8px 0; font-size:11.5px; color:var(--text-secondary); line-height:1.4;">
                        <?= e($chk['description']) ?>
                    </p>
                </div>
                <div style="font-size:11px; font-weight:600; color:var(--text-muted); border-top:1px solid var(--border-color); padding-top:6px; margin-top:6px;">
                    <?= e($chk['details']) ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- QUICK STATS BAR -->
<div class="grid grid-4 gap-3 mb-4 nh-mb-24">
    <div class="dashboard-card nh-p-20 nh-br-14 nh-b-border nh-bg-card">
        <span class="nh-fs-115 nh-fw-700 nh-c-sec nh-tt-upper">Search Engines Supported</span>
        <div style="font-size:2rem; font-weight:900; color:var(--text-primary); margin-top:4px;">16 Platforms</div>
        <span class="nh-fs-115 nh-c-muted">12 Global Engines + 4 AI Engines</span>
    </div>

    <div class="dashboard-card nh-p-20 nh-br-14 nh-b-border nh-bg-card">
        <span class="nh-fs-115 nh-fw-700 nh-c-sec nh-tt-upper">IndexNow Protocol</span>
        <div style="font-size:2rem; font-weight:900; color:#0369a1; margin-top:4px;">Active</div>
        <span class="nh-fs-115 nh-c-muted">Instant Bing, Yandex, Naver push</span>
    </div>

    <div class="dashboard-card nh-p-20 nh-br-14 nh-b-border nh-bg-card">
        <span class="nh-fs-115 nh-fw-700 nh-c-sec nh-tt-upper">AI Discovery Standard</span>
        <div style="font-size:2rem; font-weight:900; color:#047857; margin-top:4px;">Ready</div>
        <span class="nh-fs-115 nh-c-muted"><a href="<?= url('/llms.txt') ?>" target="_blank" style="color:#047857; text-decoration:none; font-weight:600;">View /llms.txt &rarr;</a></span>
    </div>

    <div class="dashboard-card nh-p-20 nh-br-14 nh-b-border nh-bg-card">
        <span class="nh-fs-115 nh-fw-700 nh-c-sec nh-tt-upper">Verified / Configured</span>
        <div style="font-size:2rem; font-weight:900; color:#047857; margin-top:4px;">
            <?php
            $verifiedCount = 0;
            foreach ($platforms as $p) {
                if ($p['is_verified']) $verifiedCount++;
            }
            echo (int)$verifiedCount . ' / ' . count($platforms);
            ?>
        </div>
        <span class="nh-fs-115 nh-c-muted">Direct &amp; partner syndicated</span>
    </div>
</div>

<!-- TABS NAVIGATION -->
<div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12 nh-mb-20 nh-bb-border nh-pb-12">
    <div class="nh-d-flex nh-flex-wrap nh-gap-8">
        <a href="<?= url('/admin/seo/search-engines?tab=all') ?>" class="btn btn-sm <?= $currentTab === 'all' ? 'btn-primary' : 'btn-outline' ?> nh-br-8 nh-fw-600 nh-fs-13">
            All Search Engines (16)
        </a>
        <a href="<?= url('/admin/seo/search-engines?tab=global') ?>" class="btn btn-sm <?= $currentTab === 'global' ? 'btn-primary' : 'btn-outline' ?> nh-br-8 nh-fw-600 nh-fs-13">
            <i class="fas fa-globe"></i> Global Search Engines (12)
        </a>
        <a href="<?= url('/admin/seo/search-engines?tab=ai') ?>" class="btn btn-sm <?= $currentTab === 'ai' ? 'btn-primary' : 'btn-outline' ?> nh-br-8 nh-fw-600 nh-fs-13">
            <i class="fas fa-robot"></i> AI Discovery (4)
        </a>
        <a href="<?= url('/admin/seo/search-engines?tab=indexnow') ?>" class="btn btn-sm <?= $currentTab === 'indexnow' ? 'btn-primary' : 'btn-outline' ?> nh-br-8 nh-fw-600 nh-fs-13">
            <i class="fas fa-bolt"></i> IndexNow Control Center
        </a>
    </div>

    <div>
        <a href="#quick-submit-box" class="nh-fs-125 nh-c-primary nh-td-none nh-fw-600">
            <i class="fas fa-paper-plane"></i> Quick Submit URLs &darr;
        </a>
    </div>
</div>

<?php if ($currentTab === 'indexnow' || $currentTab === 'all'): ?>
    <!-- DEDICATED INDEXNOW CONTROL CENTER -->
    <div class="dashboard-card mb-4 nh-p-24 nh-br-14 nh-b-border nh-bg-card nh-mb-24">
        <div class="nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-20">
            <div>
                <h3 style="margin:0 0 6px 0; font-size:18px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:10px;">
                    <i class="fas fa-bolt" style="color:#00a4ef;"></i> IndexNow Protocol Engine
                </h3>
                <p class="nh-maxw-800" style="margin:0; font-size:13.5px; color:var(--text-secondary)">
                    IndexNow is the open cross-search-engine protocol created by Microsoft and Yandex (also supported by Naver, Seznam, and DuckDuckGo) that notifies search engines the second you publish, update, or remove content.
                </p>
            </div>
            <div>
                <span class="badge badge-success nh-fs-12 nh-p-6-14 nh-br-8">
                    <i class="fas fa-check-circle"></i> Protocol Enabled
                </span>
            </div>
        </div>

        <div class="grid grid-2 gap-3 nh-mb-20">
            <div class="nh-p-16 nh-bg-sec nh-br-10 nh-b-border">
                <span class="nh-fs-115 nh-fw-700 nh-c-sec nh-tt-upper">Active API Key</span>
                <div style="font-family:monospace; font-size:15px; font-weight:700; color:var(--text-primary); margin:6px 0;">
                    <?= e($indexNowKeyInfo['key']) ?>
                </div>
                <div class="nh-d-flex nh-gap-10 nh-ai-center nh-mt-8 nh-flex-wrap">
                    <a href="<?= e($indexNowKeyInfo['url']) ?>" target="_blank" class="nh-fs-12 nh-c-primary nh-td-none">
                        <i class="fas fa-external-link-alt"></i> View <?= e($indexNowKeyInfo['file_name']) ?>
                    </a>
                    <span class="nh-c-muted" style="color:var(--border-color);" aria-hidden="true">|</span>
                    <form action="<?= url('/admin/seo/search-engines/indexnow-key') ?>" method="POST" class="nh-m-0" data-confirm="Regenerate your IndexNow API key? Existing search engine key files will be updated.">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-sm btn-outline nh-b-none nh-c-amber-d nh-fs-12 nh-cur-pointer">
                            <i class="fas fa-sync-alt"></i> Regenerate Key
                        </button>
                    </form>
                </div>
            </div>

            <div class="nh-p-16 nh-bg-sec nh-br-10 nh-b-border">
                <span class="nh-fs-115 nh-fw-700 nh-c-sec nh-tt-upper">Key Verification File</span>
                <div style="display:flex; align-items:center; gap:8px; margin:6px 0;">
                    <?php if ($indexNowKeyInfo['exists'] && $indexNowKeyInfo['matches']): ?>
                        <span class="badge badge-success nh-fs-12">
                            <i class="fas fa-check"></i> Verified on Disk (public/<?= e($indexNowKeyInfo['file_name']) ?>)
                        </span>
                    <?php else: ?>
                        <span class="badge badge-danger nh-fs-12">
                            <i class="fas fa-times"></i> Key File Missing on Disk
                        </span>
                    <?php endif; ?>
                </div>
                <p style="font-size:12px; color:var(--text-muted); margin:4px 0 0 0;">
                    IndexNow crawlers verify site ownership by reading this text file at your domain root.
                </p>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- SEARCH ENGINES CARDS GRID -->
<div style="display:flex; flex-direction:column; gap:20px; margin-bottom:30px;">
    <?php foreach ($platforms as $key => $engine): ?>
        <div class="dashboard-card" style="padding:22px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card);">
            <div class="nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-14">
                <div class="nh-d-flex nh-ai-center nh-gap-14">
                    <div style="width:46px; height:46px; border-radius:12px; background:<?= e($engine['brand_bg']) ?>; color:<?= e($engine['brand_color']) ?>; display:flex; align-items:center; justify-content:center; font-size:22px; flex-shrink:0;">
                        <i class="<?= e($engine['icon_class']) ?>"></i>
                    </div>
                    <div>
                        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-flex-wrap">
                            <h3 style="margin:0; font-size:16.5px; font-weight:700; color:var(--text-primary);">
                                <?= e($engine['full_name']) ?>
                            </h3>
                            <!-- Discovery Type Badge -->
                            <span class="badge" style="font-size:11px; padding:3px 8px; border-radius:6px; background:var(--bg-secondary); border:1px solid var(--border-color);">
                                <?= e($engine['discovery_label']) ?>
                            </span>
                            <?php if ($engine['category'] === 'ai'): ?>
                                <span class="badge badge-info nh-fs-105">AI Platform</span>
                            <?php endif; ?>
                        </div>
                        <div class="nh-fs-12 nh-c-muted nh-mt-2">
                            <?= e($engine['market_share']) ?>
                            <?php if (!empty($engine['partner_engine'])): ?>
                                &bull; <span class="nh-c-sec">Syndicated via <?= e($engine['partner_engine']) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="nh-d-flex nh-ai-center nh-gap-10 nh-flex-wrap">
                    <!-- Verification Status Badge -->
                    <?php if ($engine['is_verified']): ?>
                        <span class="badge badge-success" style="font-size:11.5px; padding:5px 10px; border-radius:6px;">
                            <i class="fas fa-check-circle"></i> Verified
                        </span>
                    <?php else: ?>
                        <span class="badge badge-warning" style="font-size:11.5px; padding:5px 10px; border-radius:6px;">
                            <i class="fas fa-exclamation-circle"></i> Verification Needed
                        </span>
                    <?php endif; ?>

                    <!-- IndexNow Support Badge -->
                    <?php if ($engine['supports_indexnow']): ?>
                        <span class="badge" style="font-size:11px; padding:4px 8px; background:rgba(0,164,239,0.1); color:#0369a1; border-radius:6px;" title="Supports real-time IndexNow push">
                            <i class="fas fa-bolt"></i> IndexNow
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Technical Setup & Explanation -->
            <div class="nh-p-12-14 nh-bg-sec nh-br-8 nh-fs-125 nh-c-sec nh-mb-14 nh-lh-15">
                <i class="fas fa-info-circle nh-c-primary nh-mr-4"></i>
                <?= e($engine['setup_guide']) ?>
                <a href="<?= e($engine['portal_url']) ?>" target="_blank" class="nh-ml-8 nh-c-primary nh-td-none nh-fw-600">
                    Open <?= e($engine['name']) ?> Portal &rarr;
                </a>
            </div>

            <!-- Detailed Specifications & Operational Status -->
            <div class="grid grid-4 gap-2 nh-grid-fit-180 nh-gap-10 nh-bg-sec nh-br-8 nh-p-12 nh-mb-14 nh-fs-12 nh-b-border">
                <div>
                    <span class="nh-c-muted nh-d-block nh-fs-11 nh-tt-upper nh-fw-600">Integration Type:</span>
                    <strong class="nh-c-text"><?= e($engine['integration_availability'] ?? $engine['discovery_label']) ?></strong>
                </div>
                <div>
                    <span class="nh-c-muted nh-d-block nh-fs-11 nh-tt-upper nh-fw-600">API / Sync Status:</span>
                    <strong style="color:<?= $engine['is_connected'] ? '#047857' : '#b45309' ?>;">
                        <i class="fas <?= $engine['is_connected'] ? 'fa-check-circle' : 'fa-clock' ?>"></i>
                        <?= $engine['is_connected'] ? 'Active & Synced' : ($engine['discovery_type'] === 'partner_index' ? 'Active via Partner' : 'Config Needed') ?>
                    </strong>
                </div>
                <div>
                    <span class="nh-c-muted nh-d-block nh-fs-11 nh-tt-upper nh-fw-600">Sitemap Submission:</span>
                    <strong style="color:#047857;">
                        <i class="fas fa-sitemap"></i> <?= $engine['supports_sitemap_ping'] ? 'Direct Ping & Robots.txt' : 'Discovered via Robots.txt' ?>
                    </strong>
                </div>
                <div>
                    <span class="nh-c-muted nh-d-block nh-fs-11 nh-tt-upper nh-fw-600">Supported Indexing Data:</span>
                    <span class="nh-c-text nh-fw-600 nh-fs-115"><?= e($engine['indexing_data_support'] ?? 'Webmaster Discovery') ?></span>
                </div>
            </div>

            <!-- Errors & Warnings Bar -->
            <?php if (!empty($engine['last_error'])): ?>
                <div style="padding:8px 12px; background:rgba(239,68,68,0.1); border-left:3px solid #b91c1c; border-radius:4px; font-size:12px; color:#b91c1c; margin-bottom:14px;">
                    <i class="fas fa-exclamation-triangle"></i> <strong>Warning / Error:</strong> <?= e($engine['last_error']) ?>
                </div>
            <?php else: ?>
                <div style="padding:6px 10px; background:rgba(16,185,129,0.06); border-radius:6px; font-size:11.5px; color:#047857; margin-bottom:14px; display:inline-flex; align-items:center; gap:6px;">
                    <i class="fas fa-shield-alt"></i> No active errors or warnings logged for this platform.
                </div>
            <?php endif; ?>

            <!-- Configuration Form -->
            <form action="<?= url('/admin/seo/search-engines/save') ?>" method="POST" class="nh-m-0">
                <?= csrf_field() ?>
                <input type="hidden" name="engine" value="<?= e($engine['id']) ?>">
                <input type="hidden" name="tab" value="<?= e($currentTab) ?>">

                <div class="grid grid-3 gap-2" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr)); gap:12px; margin-bottom:14px;">
                    <?php if (!empty($engine['verification_tag_name'])): ?>
                        <div>
                            <label for="se_verif_<?= e($engine['id']) ?>" class="nh-fs-12 nh-fw-700 nh-c-text nh-d-block nh-mb-4">
                                Verification Tag (<code>&lt;meta name="<?= e($engine['verification_tag_name']) ?>"&gt;</code>)
                            </label>
                            <input id="se_verif_<?= e($engine['id']) ?>" type="text" name="verification_tag" value="<?= e($engine['verification_value']) ?>" placeholder="e.g. <?= e($engine['verification_tag_name']) ?> token" class="form-control" style="width:100%; border-radius:6px; padding:8px 10px; font-size:12.5px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-primary);">
                        </div>
                    <?php endif; ?>

                    <?php if ($engine['supports_api'] || $engine['id'] === 'baidu'): ?>
                        <div>
                            <label for="se_api_<?= e($engine['id']) ?>" class="nh-fs-12 nh-fw-700 nh-c-text nh-d-block nh-mb-4">
                                API Token / Secret Key <?= $engine['id'] === 'baidu' ? '(Baidu Link Push Token)' : '' ?>
                            </label>
                            <?php
                            $existingEngineKey = $engine['credentials']['api_key'] ?? '';
                            $maskedEngineKey = !empty($existingEngineKey) ? maskSecret($existingEngineKey) : '';
                            ?>
                            <input type="password" name="api_key" value="" id="se_api_<?= e($engine['id']) ?>" placeholder="<?= !empty($maskedEngineKey) ? e($maskedEngineKey . ' (Configured - leave blank to keep)') : 'Optional API Key / Access Token' ?>" autocomplete="new-password" class="form-control" style="width:100%; border-radius:6px; padding:8px 10px; font-size:12.5px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-primary);">
                        </div>
                    <?php endif; ?>

                    <div>
                        <label for="se_site_<?= e($engine['id']) ?>" class="nh-fs-12 nh-fw-700 nh-c-text nh-d-block nh-mb-4">
                            Verified Property URL
                        </label>
                        <input id="se_site_<?= e($engine['id']) ?>" type="url" name="site_url" aria-label="Verified Property URL" value="<?= e($engine['credentials']['site_url'] ?? url('/')) ?>" class="form-control" style="width:100%; border-radius:6px; padding:8px 10px; font-size:12.5px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-primary);">
                    </div>
                </div>

                <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-10">
                    <div class="nh-fs-115 nh-c-muted">
                        Sitemap Status: <span style="color:#047857; font-weight:600;"><i class="fas fa-check"></i> Linked in public/robots.txt</span>
                        <?php if (!empty($engine['last_synced_at'])): ?>
                            &bull; Last Synchronized: <?= e(formatDateTime((string)$engine['last_synced_at'])) ?>
                        <?php endif; ?>
                    </div>
                    <div>
                        <button type="submit" class="btn btn-sm btn-primary" style="padding:7px 14px; font-weight:700; border-radius:6px; font-size:12px;">
                            <i class="fas fa-save"></i> Save Configuration
                        </button>
                    </div>
                </div>
            </form>
        </div>
    <?php endforeach; ?>
</div>

<!-- QUICK SUBMIT BOX -->
<div id="quick-submit-box" class="dashboard-card" style="padding:24px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card); margin-bottom:30px;">
    <h3 style="margin:0 0 6px 0; font-size:17px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
        <i class="fas fa-paper-plane nh-c-primary"></i> Instant URL Push &amp; IndexNow Submission
    </h3>
    <p style="margin:0 0 16px 0; font-size:13px; color:var(--text-secondary);">
        Submit newly created or updated URLs directly into search engine discovery pipelines. Submitting via IndexNow simultaneously notifies Bing, Yandex, Naver, DuckDuckGo, and Copilot.
    </p>

    <form action="<?= url('/admin/seo/search-engines/submit-url') ?>" method="POST">
        <?= csrf_field() ?>

        <div class="nh-mb-14">
            <label for="sePushUrls" class="nh-fs-125 nh-fw-700 nh-c-text nh-d-block nh-mb-6">
                Enter URLs to Push (One per line)
            </label>
            <textarea id="sePushUrls" name="urls" rows="4" placeholder="/jobs/senior-laravel-developer&#10;/blogs/career-guide&#10;https://yourdomain.com/companies/tech-corp" required class="nh-w-100 nh-br-8 nh-p-10-12 nh-fs-13 nh-ff-mono nh-b-border nh-bg-main nh-c-text"></textarea>
        </div>

        <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12">
            <div class="nh-d-flex nh-gap-16 nh-ai-center">
                <label class="nh-fs-13 nh-fw-600 nh-c-text nh-d-flex nh-ai-center nh-gap-6 nh-cur-pointer">
                    <input type="radio" name="engine" value="indexnow" checked>
                    IndexNow Multi-Engine Push (Bing, Yandex, Naver, DuckDuckGo)
                </label>
                <label class="nh-fs-13 nh-fw-600 nh-c-text nh-d-flex nh-ai-center nh-gap-6 nh-cur-pointer">
                    <input type="radio" name="engine" value="baidu">
                    Baidu Spider Direct Push
                </label>
            </div>

            <button type="submit" class="btn btn-primary" style="padding:9px 20px; font-weight:700; border-radius:8px;">
                <i class="fas fa-rocket"></i> Submit URLs Now
            </button>
        </div>
    </form>
</div>

<!-- RECENT SUBMISSION LOGS -->
<div class="dashboard-card mb-4" style="padding:22px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card); margin-bottom:24px;">
    <h3 style="margin:0 0 14px 0; font-size:16px; font-weight:700; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
        <i class="fas fa-history nh-c-primary"></i> Recent Search Engine Submissions &amp; Indexing Logs
    </h3>

    <?php if (empty($recentLogs)): ?>
        <p style="color:var(--text-muted); font-size:13px; margin:0; text-align:center; padding:20px 0;">
            No submission logs recorded yet. Use the Quick Submit Box above or run an automation cron cycle.
        </p>
    <?php else: ?>
        <div class="table-responsive" tabindex="0">
            <table class="data-table nh-w-100 nh-b-collapse nh-fs-13">
                <thead>
                    <tr class="nh-bb-border nh-ta-left nh-c-sec nh-fs-12 nh-tt-upper">
                        <th scope="col" class="nh-p-10-14">Submitted URL / Batch</th>
                        <th scope="col" class="nh-p-10-14">Engines Notified</th>
                        <th scope="col" class="nh-p-10-14">Status</th>
                        <th scope="col" class="nh-p-10-14">HTTP Code</th>
                        <th scope="col" class="nh-p-10-14">Timestamp</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentLogs as $log): ?>
                        <tr class="nh-bb-border">
                            <td class="nh-maxw-280" style="padding:12px 14px; font-family:monospace; font-size:12px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap">
                                <?= e($log['url']) ?>
                            </td>
                            <td class="nh-p-12-14 nh-fs-125 nh-c-text">
                                <?= e($log['engines_notified'] ?? 'All Engines') ?>
                            </td>
                            <td class="nh-p-12-14">
                                <span class="badge <?= $log['status'] === 'indexed' || $log['status'] === 'submitted' ? 'badge-success' : 'badge-danger' ?> nh-fs-11">
                                    <?= e(ucfirst(e($log['status']))) ?>
                                </span>
                            </td>
                            <td class="nh-p-12-14 nh-ff-mono nh-fs-12">
                                <?= e($log['http_code'] ?? '200') ?>
                            </td>
                            <td class="nh-p-12-14 nh-c-muted nh-fs-12">
                                <?= e(formatDateTime((string)$log['created_at'])) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- REAL SEARCH ENGINE & AI BOT VISITS LOG -->
<div class="dashboard-card" style="padding:22px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card);">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-14 nh-mb-18">
        <div>
            <h3 style="margin:0 0 4px 0; font-size:16px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                <i class="fas fa-spider" style="color:#00a4ef;"></i> Real-Time Crawler &amp; Bot Visits Log (seo_bot_visits)
            </h3>
            <p class="nh-m-0 nh-fs-13 nh-c-sec">
                Live tracking of verified web spiders and AI crawlers accessing your public pages.
            </p>
        </div>
        <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
            <span class="badge badge-primary nh-fs-12 nh-p-6-12 nh-br-8">
                Total: <?= number_format($botStats['total_visits'] ?? 0) ?>
            </span>
            <span class="badge badge-success nh-fs-12 nh-p-6-12 nh-br-8">
                AI Bots: <?= number_format($botStats['ai_visits'] ?? 0) ?>
            </span>
            <span class="badge badge-info nh-fs-12 nh-p-6-12 nh-br-8">
                Search Engines: <?= number_format($botStats['search_visits'] ?? 0) ?>
            </span>
        </div>
    </div>

    <?php if (empty($botVisits)): ?>
        <div style="text-align:center; padding:32px 20px; color:var(--text-muted); background:var(--bg-main); border-radius:10px; border:1px solid var(--border-color);">
            <i class="fas fa-robot" style="font-size:32px; margin-bottom:10px; display:block; opacity:0.6;"></i>
            <strong class="nh-c-text nh-fs-14 nh-d-block nh-mb-4">No Search or AI Crawler Hits Recorded Yet</strong>
            <p class="nh-m-0 nh-fs-125">Crawler visits from Googlebot, Bingbot, GPTBot, ClaudeBot, and PerplexityBot are automatically logged here in real-time on shutdown without affecting visitor response times.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive" tabindex="0">
            <table class="data-table nh-w-100 nh-b-collapse nh-fs-13">
                <thead>
                    <tr class="nh-bb-border nh-ta-left nh-c-sec nh-fs-12 nh-tt-upper">
                        <th scope="col" class="nh-p-10-14">Timestamp</th>
                        <th scope="col" class="nh-p-10-14">Bot Identifier</th>
                        <th scope="col" class="nh-p-10-14">Type</th>
                        <th scope="col" class="nh-p-10-14">Crawled URL</th>
                        <th scope="col" class="nh-p-10-14">HTTP Code</th>
                        <th scope="col" class="nh-p-10-14">IP Address</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($botVisits as $visit): ?>
                        <tr class="nh-bb-border">
                            <td class="nh-p-12-14 nh-c-muted nh-fs-12 nh-ws-nowrap">
                                <?= e(formatDateTime((string)$visit['visited_at'])) ?>
                            </td>
                            <td class="nh-p-12-14 nh-fw-700 nh-c-text">
                                <?= e($visit['bot_name']) ?>
                            </td>
                            <td class="nh-p-12-14">
                                <span class="badge <?= $visit['bot_type'] === 'ai_crawler' ? 'badge-success' : ($visit['bot_type'] === 'search_engine' ? 'badge-info' : 'badge-outline') ?> nh-fs-11">
                                    <?= $visit['bot_type'] === 'ai_crawler' ? 'AI Crawler' : ($visit['bot_type'] === 'search_engine' ? 'Search Engine' : 'Other') ?>
                                </span>
                            </td>
                            <td class="nh-maxw-260" style="padding:12px 14px; font-family:monospace; font-size:12px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap">
                                <a href="<?= e($visit['url']) ?>" target="_blank" class="nh-c-text nh-td-none"><?= e($visit['url']) ?></a>
                            </td>
                            <td class="nh-p-12-14 nh-ff-mono nh-fs-12">
                                <span class="badge <?= (int)$visit['http_code'] === 200 ? 'badge-success' : ((int)$visit['http_code'] === 301 ? 'badge-warning' : 'badge-danger') ?>">
                                    <?= (int)$visit['http_code'] ?>
                                </span>
                            </td>
                            <td class="nh-p-12-14 nh-ff-mono nh-fs-115 nh-c-muted">
                                <?= e($visit['ip_address']) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
