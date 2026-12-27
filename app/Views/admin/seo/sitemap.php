<?php
$activeMode = ($sitemapMode ?? 'master') === 'individual' ? 'individual' : 'master';
$modules = $moduleBreakdown ?? [];
$enabledModuleCount = count(array_filter($modules, fn($m) => !empty($m['enabled'])));
?>
<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
            <a href="<?= url('/admin/seo/dashboard') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-fw-500">
                <i class="fas fa-arrow-left"></i> SEO Dashboard
            </a>
            <span class="nh-c-muted nh-fs-12">/</span>
            <span class="nh-fs-13 nh-fw-600 nh-c-primary">XML Sitemap</span>
        </div>
        <h1 class="dashboard-title" style="font-size:1.85rem; font-weight:800; margin:0 0 6px 0; color:var(--text-primary); display:flex; align-items:center; gap:12px;">
            <i class="fas fa-sitemap nh-c-primary"></i> XML Sitemap Manager &amp; Validator
        </h1>
        <p class="dashboard-subtitle nh-maxw-850" style="margin:0; font-size:14px; color:var(--text-secondary)">
            Choose between one unified Master Sitemap or Individual Module Sitemaps, control which site modules are indexed, validate XML syntax, and submit directly to Google Search Console.
        </p>
    </div>
    <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
        <button type="button" id="copyMasterSitemapBtn" class="btn btn-outline nh-br-10 nh-fw-600 nh-p-10-16" data-copy-url="<?= e($sitemapUrl) ?>">
            <i class="fas fa-copy"></i> Copy Sitemap URL
        </button>
        <a href="<?= e($sitemapUrl) ?>" target="_blank" class="btn btn-outline" style="border-radius:10px; font-weight:600; padding:10px 18px;">
            <i class="fas fa-external-link-alt"></i> View Live Sitemap.xml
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
    <a href="<?= url('/admin/seo/sitemap') ?>" class="btn btn-sm btn-primary nh-br-8 nh-fw-600 nh-fs-13">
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
    <a href="<?= url('/admin/seo/analytics') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-chart-pie"></i> Analytics &amp; GSC
    </a>
    <a href="<?= url('/admin/seo/integrations') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-plug"></i> API Integrations
    </a>
</div>

<!-- SITEMAP STAT CARDS -->
<div class="grid grid-4 gap-3 mb-4 nh-mb-24">
    <div class="dashboard-card" style="padding:22px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card);">
        <span class="nh-fs-13 nh-fw-600 nh-c-sec nh-tt-upper nh-ls-05 nh-d-block nh-mb-10">Sitemap Status</span>
        <div class="nh-d-flex nh-ai-center nh-gap-10 nh-flex-wrap">
            <span class="badge <?= $exists ? 'badge-success' : 'badge-danger' ?> nh-fs-135 nh-fw-700 nh-p-6-12 nh-br-8">
                <i class="fas <?= $exists ? 'fa-check-circle' : 'fa-times-circle' ?>"></i> <?= $exists ? 'Generated & Live' : 'Missing on Disk' ?>
            </span>
        </div>
        <div style="margin-top:10px; font-size:12px; color:var(--text-muted); word-break:break-all;">
            Active: <code><?= e($sitemapUrl) ?></code>
        </div>
    </div>

    <div class="dashboard-card" style="padding:22px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card);">
        <span class="nh-fs-13 nh-fw-600 nh-c-sec nh-tt-upper nh-ls-05 nh-d-block nh-mb-10">Total Indexed URLs</span>
        <div style="font-size:2.1rem; font-weight:800; color:var(--text-primary);">
            <?= number_format((int)$urlCount) ?>
        </div>
        <div class="nh-mt-10 nh-fs-12 nh-c-muted">
            Across <?= (int)$enabledModuleCount ?> enabled site modules
        </div>
    </div>

    <div class="dashboard-card" style="padding:22px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card);">
        <span class="nh-fs-13 nh-fw-600 nh-c-sec nh-tt-upper nh-ls-05 nh-d-block nh-mb-10">Architecture &amp; XML</span>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-flex-wrap">
            <span class="badge badge-primary" style="font-size:12.5px; font-weight:700; padding:5px 10px; border-radius:8px;">
                <?= $activeMode === 'individual' ? 'Individual Index' : 'Master Single Sitemap' ?>
            </span>
            <span class="badge <?= $isValidXml ? 'badge-success' : 'badge-warning' ?>" style="font-size:12.5px; font-weight:700; padding:5px 10px; border-radius:8px;">
                <i class="fas <?= $isValidXml ? 'fa-check' : 'fa-exclamation-triangle' ?>"></i> <?= $isValidXml ? 'Valid XML' : 'Warning' ?>
            </span>
        </div>
        <div class="nh-mt-10 nh-fs-12 nh-c-muted">
            Root schema: <code>&lt;<?= e($xmlRootFormat ?? 'urlset') ?>&gt;</code>
        </div>
    </div>

    <div class="dashboard-card" style="padding:22px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card);">
        <span class="nh-fs-13 nh-fw-600 nh-c-sec nh-tt-upper nh-ls-05 nh-d-block nh-mb-10">File Size &amp; Timestamp</span>
        <div style="font-size:1.6rem; font-weight:800; color:var(--text-primary);">
            <?= e($sizeFormatted) ?>
        </div>
        <div class="nh-mt-10 nh-fs-12 nh-c-muted">
            Updated: <?= e($lastMod ?: 'Never') ?>
        </div>
    </div>
</div>

<!-- XML SYNTAX ERRORS IF ANY -->
<?php if (!empty($xmlErrors)): ?>
    <div class="dashboard-card mb-4" style="padding:20px; border-radius:12px; background:rgba(239, 68, 68, 0.08); border:1.5px solid rgba(239, 68, 68, 0.3); margin-bottom:24px;">
        <strong class="nh-c-danger nh-fs-14 nh-d-block nh-mb-8">
            <i class="fas fa-exclamation-triangle"></i> XML Syntax Validation Errors:
        </strong>
        <ul style="margin:0; padding-left:20px; font-size:12.5px; color:var(--danger);">
            <?php foreach ($xmlErrors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<link rel="stylesheet" href="<?= asset('css/admin/seo-sitemap.css') ?>">

<!-- ADMIN SITEMAP BUILDER & MODULE CONTROLS FORM -->
<form action="<?= url('/admin/seo/sitemap/regenerate') ?>" method="POST" class="nh-mb-24">
    <?= csrf_field() ?>
    <input type="hidden" name="sitemap_modules_submitted" value="1">

    <div class="dashboard-card nh-p-24 nh-br-16 nh-b-border nh-mb-24">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12 nh-mb-16">
            <div>
                <h2 style="margin:0 0 4px 0; font-size:17px; font-weight:700; color:var(--text-primary);">
                    <i class="fas fa-sliders-h nh-c-primary nh-mr-6"></i> 1. Choose Sitemap Generation Mode
                </h2>
                <p class="nh-m-0 nh-fs-13 nh-c-muted">
                    Choose whether <code>/sitemap.xml</code> is generated as one unified Master file covering the whole portal or split into separate module files.
                </p>
            </div>
            <button type="submit" class="btn btn-primary nh-br-10 nh-fw-700 nh-p-10-20">
                <i class="fas fa-sync-alt"></i> Save Mode &amp; Build Sitemap
            </button>
        </div>

        <div class="sitemap-mode-grid">
            <label class="sitemap-mode-card <?= $activeMode === 'master' ? 'is-selected' : '' ?>">
                <div class="nh-d-flex nh-ai-start nh-gap-12">
                    <input type="radio" name="sitemap_mode" value="master" <?= $activeMode === 'master' ? 'checked' : '' ?> style="margin-top:4px; width:18px; height:18px;">
                    <div>
                        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-flex-wrap nh-mb-4">
                            <strong class="nh-fs-15 nh-c-text">Master Unified Sitemap</strong>
                            <span class="badge badge-success nh-fs-11">One File &bull; Recommended</span>
                        </div>
                        <p style="margin:0 0 8px 0; font-size:12.5px; color:var(--text-secondary); line-height:1.5;">
                            Combines every enabled module (Pages, Tools, Jobs, Companies, Categories, Blogs, Communities, Interview Q&amp;A) into a single standard <code>sitemap.xml</code> (<code>&lt;urlset&gt;</code>).
                        </p>
                        <div class="nh-fs-115 nh-c-primary nh-fw-600">
                            Submit just <code>sitemap.xml</code> once in Google Search Console.
                        </div>
                    </div>
                </div>
            </label>

            <label class="sitemap-mode-card <?= $activeMode === 'individual' ? 'is-selected' : '' ?>">
                <div class="nh-d-flex nh-ai-start nh-gap-12">
                    <input type="radio" name="sitemap_mode" value="individual" <?= $activeMode === 'individual' ? 'checked' : '' ?> style="margin-top:4px; width:18px; height:18px;">
                    <div>
                        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-flex-wrap nh-mb-4">
                            <strong class="nh-fs-15 nh-c-text">Individual Module Sitemaps</strong>
                            <span class="badge badge-info nh-fs-11">Modular Index</span>
                        </div>
                        <p style="margin:0 0 8px 0; font-size:12.5px; color:var(--text-secondary); line-height:1.5;">
                            Writes separate XML sitemaps per module (<code>sitemap-jobs.xml</code>, <code>sitemap-companies.xml</code>, <code>sitemap-blogs.xml</code>, etc.) linked under one <code>sitemap.xml</code> index.
                        </p>
                        <div class="nh-fs-115 nh-c-muted nh-fw-600">
                            Great for monitoring per-module crawl coverage in Search Console.
                        </div>
                    </div>
                </div>
            </label>
        </div>

        <h3 style="margin:0 0 12px 0; font-size:15.5px; font-weight:700; color:var(--text-primary);">
            <i class="fas fa-layer-group nh-c-primary nh-mr-6"></i> 2. Site Modules Included in Sitemap (<?= count($modules) ?> Modules)
        </h3>
        <div class="sitemap-mod-grid">
            <?php foreach ($modules as $modKey => $mod): ?>
                <div class="nh-p-16 nh-br-12 nh-bg-main nh-b-border nh-d-flex nh-flex-col nh-jc-between nh-gap-12">
                    <div class="nh-d-flex nh-jc-between nh-ai-start nh-gap-12">
                        <label class="nh-d-flex nh-ai-start nh-gap-10 nh-cur-pointer nh-flex-1">
                            <input type="hidden" name="<?= e($mod['setting_key']) ?>" value="0">
                            <input type="checkbox" name="<?= e($mod['setting_key']) ?>" value="1" <?= !empty($mod['enabled']) ? 'checked' : '' ?> style="margin-top:3px; width:17px; height:17px; flex-shrink:0;">
                            <div>
                                <div style="font-weight:700; font-size:14px; color:var(--text-primary); display:flex; align-items:center; gap:7px; flex-wrap:wrap;">
                                    <i class="fas <?= e($mod['icon']) ?> nh-c-primary"></i>
                                    <span><?= e($mod['label']) ?></span>
                                </div>
                                <div class="nh-fs-12 nh-c-muted nh-mt-3 nh-lh-14">
                                    <?= e($mod['description']) ?>
                                </div>
                            </div>
                        </label>
                        <span class="badge <?= !empty($mod['enabled']) ? 'badge-success' : 'badge-secondary' ?> nh-ws-nowrap nh-fs-12">
                            <?= number_format((int)$mod['count']) ?> URLs
                        </span>
                    </div>

                    <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; padding-top:10px; border-top:1px dashed var(--border-color);">
                        <code style="font-size:11.5px; color:var(--text-secondary); word-break:break-all;"><?= e('/' . $mod['file']) ?></code>
                        <div class="nh-d-flex nh-gap-6 nh-ai-center">
                            <button type="button" class="btn btn-outline btn-sm copy-submap-btn nh-p-4-10 nh-fs-115 nh-br-6" data-copy-url="<?= e($mod['url']) ?>" aria-label="Copy <?= e($mod['label']) ?> sitemap URL" title="Copy individual sitemap URL for Google Search Console">
                                <i class="fas fa-copy"></i> Copy
                            </button>
                            <a href="<?= e($mod['url']) ?>" target="_blank" class="btn btn-outline btn-sm nh-p-4-10 nh-fs-115 nh-br-6" aria-label="Open XML sitemap for <?= e($mod['label']) ?>">
                                <i class="fas fa-external-link-alt"></i> Open XML
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</form>

<!-- GOOGLE SEARCH CONSOLE SUBMISSION GUIDE -->
<div class="dashboard-card" style="padding:22px; border-radius:14px; background:rgba(99, 102, 241, 0.05); border:1px solid rgba(99, 102, 241, 0.22);">
    <h3 style="margin:0 0 10px 0; font-size:15.5px; font-weight:700; color:var(--primary); display:flex; align-items:center; gap:8px;">
        <i class="fab fa-google"></i> Submitting to Google Search Console
    </h3>
    <ol style="margin:0; padding-left:20px; font-size:13.5px; color:var(--text-secondary); line-height:1.7;">
        <li>Open <a href="https://search.google.com/search-console" target="_blank" rel="noopener noreferrer" class="nh-c-primary nh-fw-700 nh-td-under">Google Search Console</a> and choose your verified property.</li>
        <li>Click <strong>Sitemaps</strong> in the left menu and submit <code class="nh-fw-700">sitemap.xml</code> (which automatically resolves in your chosen <strong><?= $activeMode === 'individual' ? 'Individual Module Index' : 'Master Unified' ?></strong> format and excludes any <code>noindex</code> URLs).</li>
        <li>Your <a href="<?= url('/robots.txt') ?>" target="_blank" class="nh-c-primary nh-fw-600">robots.txt</a> already advertises <code>Sitemap: <?= e($sitemapUrl) ?></code>, and you can also submit any individual module feed above directly if needed.</li>
    </ol>
</div>

<script nonce="<?= cspNonce() ?>">
(function() {
    document.querySelectorAll('input[name="sitemap_mode"]').forEach(function(radio) {
        radio.addEventListener('change', function() {
            document.querySelectorAll('.sitemap-mode-card').forEach(function(card) {
                card.classList.remove('is-selected');
            });
            this.closest('.sitemap-mode-card')?.classList.add('is-selected');
        });
    });
    document.querySelectorAll('#copyMasterSitemapBtn, .copy-submap-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var urlToCopy = this.getAttribute('data-copy-url');
            if (!urlToCopy) return;
            var origHtml = this.innerHTML;
            var self = this;
            var showCopied = function() {
                self.innerHTML = '<i class="fas fa-check" style="color:#047857;"></i> Copied';
                if (typeof window.showToast === 'function') {
                    window.showToast('Sitemap URL copied to clipboard.', 'success');
                }
                setTimeout(function() { self.innerHTML = origHtml; }, 1800);
            };
            var fallbackCopy = function(text) {
                try {
                    var ta = document.createElement('textarea');
                    ta.value = text;
                    ta.setAttribute('readonly', '');
                    ta.style.position = 'fixed';
                    ta.style.left = '-9999px';
                    ta.style.opacity = '0';
                    document.body.appendChild(ta);
                    ta.select();
                    document.execCommand('copy');
                    document.body.removeChild(ta);
                    showCopied();
                } catch (err) {}
            };
            if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                navigator.clipboard.writeText(urlToCopy).then(showCopied).catch(function() {
                    fallbackCopy(urlToCopy);
                });
            } else {
                fallbackCopy(urlToCopy);
            }
        });
    });
})();
</script>
