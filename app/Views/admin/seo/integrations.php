<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
            <a href="<?= url('/admin/seo/dashboard') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-fw-500">
                <i class="fas fa-arrow-left"></i> SEO Dashboard
            </a>
            <span class="nh-c-muted nh-fs-12">/</span>
            <span class="nh-fs-13 nh-fw-600 nh-c-primary">API Integrations</span>
        </div>
        <h1 class="dashboard-title" style="font-size:1.85rem; font-weight:800; margin:0 0 6px 0; color:var(--text-primary); display:flex; align-items:center; gap:12px;">
            <i class="fas fa-plug nh-c-primary"></i> Search Engine API Integrations
        </h1>
        <p class="dashboard-subtitle nh-maxw-850" style="margin:0; font-size:14px; color:var(--text-secondary)">
            Connect official webmaster APIs and analytics services: Google Search Console, Bing Webmaster Tools, PageSpeed Insights, and Google Analytics 4.
        </p>
    </div>
</div>

<!-- SEO MODULE SUB-NAV -->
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
    <a href="<?= url('/admin/seo/integrations') ?>" class="btn btn-sm btn-primary nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-plug"></i> API Integrations
    </a>
</div>

<div class="grid grid-2 gap-3 nh-d-flex nh-flex-col nh-gap-20">
    <!-- 1. Google Search Console -->
    <div class="dashboard-card nh-p-24 nh-br-14 nh-b-border nh-bg-card">
        <div class="nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-14 nh-mb-18">
            <div class="nh-d-flex nh-ai-center nh-gap-14">
                <div style="width:44px; height:44px; border-radius:12px; background:rgba(234, 67, 53, 0.12); color:#ea4335; display:flex; align-items:center; justify-content:center; font-size:22px; flex-shrink:0;">
                    <i class="fab fa-google"></i>
                </div>
                <div>
                    <h3 class="nh-m-0 nh-fs-16 nh-fw-700 nh-c-text">Google Search Console</h3>
                    <p style="margin:2px 0 0 0; font-size:13px; color:var(--text-secondary);">Direct site ownership verification, XML sitemap sync, and search performance reports.</p>
                </div>
            </div>
            <div>
                <span class="badge <?= $gsc['is_connected'] ? 'badge-success' : 'badge-warning' ?> nh-fs-12 nh-p-6-12 nh-br-8">
                    <i class="fas <?= $gsc['is_connected'] ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
                    <?= $gsc['is_connected'] ? 'Verified & Connected' : 'Configuration Needed' ?>
                </span>
            </div>
        </div>

        <form action="<?= url('/admin/seo/integrations/save') ?>" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="provider" value="google_search_console">

            <div class="grid grid-2 gap-3 mb-3 nh-mb-16">
                <div>
                    <label for="gscVerificationTag" class="nh-fw-700 nh-fs-13 nh-c-text nh-d-block nh-mb-6">
                        Google Site Verification Code (Meta Tag Content)
                    </label>
                    <input id="gscVerificationTag" type="text" name="verification_tag" value="<?= e(getSetting('seo_google_verification', $gsc['credentials']['verification_tag'] ?? '')) ?>" placeholder="e.g. google-site-verification code" class="form-control nh-w-100 nh-br-8 nh-p-10-14 nh-b-border nh-bg-main nh-c-text">
                    <span class="nh-fs-115 nh-c-muted nh-d-block nh-mt-4">Automatically injected into <code>&lt;meta name="google-site-verification"&gt;</code> on all public pages.</span>
                </div>
                <div>
                    <label for="gscSiteUrl" class="nh-fw-700 nh-fs-13 nh-c-text nh-d-block nh-mb-6">
                        Google Search Console Property URL
                    </label>
                    <input type="url" id="gscSiteUrl" name="site_url" value="<?= e($gsc['credentials']['site_url'] ?? url('/')) ?>" class="form-control nh-w-100 nh-br-8 nh-p-10-14 nh-b-border nh-bg-main nh-c-text">
                    <span class="nh-fs-115 nh-c-muted nh-d-block nh-mt-4">Verified domain or URL prefix in your Search Console account.</span>
                </div>
            </div>

            <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-10">
                <button type="submit" class="btn btn-primary nh-p-10-20 nh-fw-700 nh-br-8">
                    <i class="fas fa-save"></i> Save Settings
                </button>
                <button type="button" class="btn btn-outline nh-p-10-16 nh-fw-600 nh-br-8" data-csp-click="testConnectionAjax" data-csp-arg0="google_search_console">
                    <i class="fas fa-bolt"></i> Test Verification
                </button>
            </div>
        </form>
    </div>

    <!-- 2. Bing Webmaster Tools -->
    <div class="dashboard-card nh-p-24 nh-br-14 nh-b-border nh-bg-card">
        <div class="nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-14 nh-mb-18">
            <div class="nh-d-flex nh-ai-center nh-gap-14">
                <div style="width:44px; height:44px; border-radius:12px; background:rgba(0, 164, 239, 0.12); color:#00a4ef; display:flex; align-items:center; justify-content:center; font-size:22px; flex-shrink:0;">
                    <i class="fab fa-microsoft"></i>
                </div>
                <div>
                    <h3 class="nh-m-0 nh-fs-16 nh-fw-700 nh-c-text">Microsoft Bing Webmaster Tools</h3>
                    <p style="margin:2px 0 0 0; font-size:13px; color:var(--text-secondary);">Direct Bing crawler integration, IndexNow protocol sync, and Bing search verification.</p>
                </div>
            </div>
            <div>
                <span class="badge <?= $bing['is_connected'] ? 'badge-success' : 'badge-warning' ?> nh-fs-12 nh-p-6-12 nh-br-8">
                    <i class="fas <?= $bing['is_connected'] ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
                    <?= $bing['is_connected'] ? 'Verified & Connected' : 'Configuration Needed' ?>
                </span>
            </div>
        </div>

        <form action="<?= url('/admin/seo/integrations/save') ?>" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="provider" value="bing_webmaster">

            <div class="grid grid-2 gap-3 mb-3 nh-mb-16">
                <div>
                    <label for="bingVerificationTag" class="nh-fw-700 nh-fs-13 nh-c-text nh-d-block nh-mb-6">
                        Bing Authentication / Verification Code (msvalidate.01)
                    </label>
                    <input id="bingVerificationTag" type="text" name="verification_tag" value="<?= e(getSetting('seo_bing_verification', $bing['credentials']['verification_tag'] ?? '')) ?>" placeholder="e.g. 32-character Bing validation token" class="form-control nh-w-100 nh-br-8 nh-p-10-14 nh-b-border nh-bg-main nh-c-text">
                    <span class="nh-fs-115 nh-c-muted nh-d-block nh-mt-4">Injected into <code>&lt;meta name="msvalidate.01"&gt;</code> automatically.</span>
                </div>
                <div>
                    <label for="bingApiKey" class="nh-fw-700 nh-fs-13 nh-c-text nh-d-block nh-mb-6">
                        Bing Webmaster API Key (Optional)
                    </label>
                    <?php
                    $existingBingKey = $bing['credentials']['api_key'] ?? '';
                    $maskedBingKey = !empty($existingBingKey) ? maskSecret($existingBingKey) : '';
                    ?>
                    <input id="bingApiKey" type="password" name="api_key" value="" placeholder="<?= !empty($maskedBingKey) ? e($maskedBingKey . ' (Configured - leave blank to keep)') : 'Optional API Key from Bing Webmaster' ?>" autocomplete="new-password" class="form-control nh-w-100 nh-br-8 nh-p-10-14 nh-b-border nh-bg-main nh-c-text">
                    <span class="nh-fs-115 nh-c-muted nh-d-block nh-mt-4">Enables automated crawl stat queries where available.</span>
                </div>
            </div>

            <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-10">
                <button type="submit" class="btn btn-primary nh-p-10-20 nh-fw-700 nh-br-8">
                    <i class="fas fa-save"></i> Save Settings
                </button>
                <button type="button" class="btn btn-outline nh-p-10-16 nh-fw-600 nh-br-8" data-csp-click="testConnectionAjax" data-csp-arg0="bing_webmaster">
                    <i class="fas fa-bolt"></i> Test Verification
                </button>
            </div>
        </form>
    </div>

    <!-- 3. Google PageSpeed Insights -->
    <div class="dashboard-card nh-p-24 nh-br-14 nh-b-border nh-bg-card">
        <div class="nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-14 nh-mb-18">
            <div class="nh-d-flex nh-ai-center nh-gap-14">
                <div style="width:44px; height:44px; border-radius:12px; background:rgba(16, 185, 129, 0.12); color:#10b981; display:flex; align-items:center; justify-content:center; font-size:22px; flex-shrink:0;">
                    <i class="fas fa-tachometer-alt"></i>
                </div>
                <div>
                    <h3 class="nh-m-0 nh-fs-16 nh-fw-700 nh-c-text">Google PageSpeed Insights API</h3>
                    <p style="margin:2px 0 0 0; font-size:13px; color:var(--text-secondary);">Automated Core Web Vitals (LCP, INP, CLS) and Lighthouse performance diagnostics.</p>
                </div>
            </div>
            <div>
                <span class="badge badge-success nh-fs-12 nh-p-6-12 nh-br-8">
                    <i class="fas fa-check-circle"></i> Ready for Auditing
                </span>
            </div>
        </div>

        <form action="<?= url('/admin/seo/integrations/save') ?>" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="provider" value="google_pagespeed">

            <div class="form-group mb-3 nh-mb-16">
                <label for="psiApiKey" class="nh-fw-700 nh-fs-13 nh-c-text nh-d-block nh-mb-6">
                    Google Cloud PageSpeed API Key (Optional)
                </label>
                <?php
                $existingPsiKey = $psi['credentials']['api_key'] ?? '';
                $maskedPsiKey = !empty($existingPsiKey) ? maskSecret($existingPsiKey) : '';
                ?>
                <input id="psiApiKey" type="password" name="api_key" value="" placeholder="<?= !empty($maskedPsiKey) ? e($maskedPsiKey . ' (Configured - leave blank to keep)') : 'Optional: increases API quota limit to 25,000 requests/day' ?>" autocomplete="new-password" class="form-control nh-w-100 nh-br-8 nh-p-10-14 nh-b-border nh-bg-main nh-c-text">
                <span class="nh-fs-115 nh-c-muted nh-d-block nh-mt-4">Google PSI API functions out of the box without a key at standard query quotas.</span>
            </div>

            <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-10">
                <button type="submit" class="btn btn-primary nh-p-10-20 nh-fw-700 nh-br-8">
                    <i class="fas fa-save"></i> Save Settings
                </button>
                <button type="button" class="btn btn-outline nh-p-10-16 nh-fw-600 nh-br-8" data-csp-click="testConnectionAjax" data-csp-arg0="google_pagespeed">
                    <i class="fas fa-bolt"></i> Test API Endpoint
                </button>
            </div>
        </form>
    </div>

    <!-- 4. Google Analytics 4 -->
    <div class="dashboard-card nh-p-24 nh-br-14 nh-b-border nh-bg-card">
        <div class="nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-14 nh-mb-18">
            <div class="nh-d-flex nh-ai-center nh-gap-14">
                <div style="width:44px; height:44px; border-radius:12px; background:rgba(245, 158, 11, 0.12); color:#f59e0b; display:flex; align-items:center; justify-content:center; font-size:22px; flex-shrink:0;">
                    <i class="fas fa-chart-line"></i>
                </div>
                <div>
                    <h3 class="nh-m-0 nh-fs-16 nh-fw-700 nh-c-text">Google Analytics 4 (GA4)</h3>
                    <p style="margin:2px 0 0 0; font-size:13px; color:var(--text-secondary);">Real-time tracking of organic search visitors, user sessions, bounce rates, and landing page conversions.</p>
                </div>
            </div>
            <div>
                <span class="badge <?= $ga['is_connected'] ? 'badge-success' : 'badge-warning' ?> nh-fs-12 nh-p-6-12 nh-br-8">
                    <i class="fas <?= $ga['is_connected'] ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
                    <?= $ga['is_connected'] ? 'Active Measurement ID' : 'Not Configured' ?>
                </span>
            </div>
        </div>

        <form action="<?= url('/admin/seo/integrations/save') ?>" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="provider" value="google_analytics">

            <div class="form-group mb-3 nh-mb-16">
                <label for="gaVerificationTag" class="nh-fw-700 nh-fs-13 nh-c-text nh-d-block nh-mb-6">
                    GA4 Measurement ID
                </label>
                <input id="gaVerificationTag" type="text" name="verification_tag" value="<?= e((function_exists('getConfiguredGa4Id') && getConfiguredGa4Id() !== '') ? getConfiguredGa4Id() : (preg_match('/^G-X+$/i', (string)($ga['credentials']['verification_tag'] ?? '')) ? '' : ($ga['credentials']['verification_tag'] ?? ''))) ?>" placeholder="e.g. G-XXXXXXXXXX" class="form-control nh-w-100 nh-br-8 nh-p-10-14 nh-b-border nh-bg-main nh-c-text">
                <span class="nh-fs-115 nh-c-muted nh-d-block nh-mt-4">Automatically injects the official Google tag script into all public page headers.</span>
            </div>

            <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-10">
                <button type="submit" class="btn btn-primary nh-p-10-20 nh-fw-700 nh-br-8">
                    <i class="fas fa-save"></i> Save Settings
                </button>
                <button type="button" class="btn btn-outline nh-p-10-16 nh-fw-600 nh-br-8" data-csp-click="testConnectionAjax" data-csp-arg0="google_analytics">
                    <i class="fas fa-bolt"></i> Test Measurement ID
                </button>
            </div>
        </form>
    </div>

    <!-- 5. Microsoft Clarity -->
    <div class="dashboard-card nh-p-24 nh-br-14 nh-b-border nh-bg-card">
        <div class="nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-14 nh-mb-18">
            <div class="nh-d-flex nh-ai-center nh-gap-14">
                <div style="width:44px; height:44px; border-radius:12px; background:rgba(0, 164, 239, 0.12); color:#00a4ef; display:flex; align-items:center; justify-content:center; font-size:22px; flex-shrink:0;">
                    <i class="fab fa-microsoft"></i>
                </div>
                <div>
                    <h3 class="nh-m-0 nh-fs-16 nh-fw-700 nh-c-text">Microsoft Clarity (Heatmaps & Session Recordings)</h3>
                    <p style="margin:2px 0 0 0; font-size:13px; color:var(--text-secondary);">Free behavioral user analysis: heatmaps, scroll depth, session video playback, and rage click detection.</p>
                </div>
            </div>
            <div>
                <span class="badge <?= ($clarity['is_connected'] ?? false) ? 'badge-success' : 'badge-warning' ?> nh-fs-12 nh-p-6-12 nh-br-8">
                    <i class="fas <?= ($clarity['is_connected'] ?? false) ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
                    <?= ($clarity['is_connected'] ?? false) ? 'Active Project ID' : 'Not Configured' ?>
                </span>
            </div>
        </div>

        <form action="<?= url('/admin/seo/integrations/save') ?>" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="provider" value="microsoft_clarity">

            <div class="form-group mb-3 nh-mb-16">
                <label for="clarityVerificationTag" class="nh-fw-700 nh-fs-13 nh-c-text nh-d-block nh-mb-6">
                    Clarity Project ID
                </label>
                <input id="clarityVerificationTag" type="text" name="verification_tag" value="<?= e(getSetting('clarity_project_id', getSetting('seo_clarity_project_id', $clarity['credentials']['verification_tag'] ?? ''))) ?>" placeholder="e.g. j65z1r81h5" class="form-control nh-w-100 nh-br-8 nh-p-10-14 nh-b-border nh-bg-main nh-c-text">
                <span class="nh-fs-115 nh-c-muted nh-d-block nh-mt-4">Automatically injects the official Microsoft Clarity tracking code into all platform page headers.</span>
            </div>

            <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-10">
                <button type="submit" class="btn btn-primary nh-p-10-20 nh-fw-700 nh-br-8">
                    <i class="fas fa-save"></i> Save Settings
                </button>
                <button type="button" class="btn btn-outline nh-p-10-16 nh-fw-600 nh-br-8" data-csp-click="testConnectionAjax" data-csp-arg0="microsoft_clarity">
                    <i class="fas fa-bolt"></i> Test Project ID
                </button>
            </div>
        </form>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
(function() {
    function getLiveCsrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.getAttribute('content')) return meta.getAttribute('content');
        return '<?= csrf_token() ?>';
    }

    function testConnectionAjax(provider) {
        var token = getLiveCsrf();
        fetch('<?= url('/admin/seo/integrations/test') ?>', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': token
            },
            body: '<?= CSRF_TOKEN_NAME ?>=' + encodeURIComponent(token) + '&provider=' + encodeURIComponent(provider)
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (typeof window.showToast === 'function') {
                window.showToast(data.message || 'Integration test completed.', data.success ? 'success' : 'warning');
            }
        })
        .catch(function() {
            if (typeof window.showToast === 'function') {
                window.showToast('Network error testing provider connection.', 'error');
            }
        });
    }

    if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
        window.NexHireActions.register({ testConnectionAjax: testConnectionAjax });
    }
})();
</script>
