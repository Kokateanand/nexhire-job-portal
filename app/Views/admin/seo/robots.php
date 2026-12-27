<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
            <a href="<?= url('/admin/seo/dashboard') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-fw-500">
                <i class="fas fa-arrow-left"></i> SEO Dashboard
            </a>
            <span class="nh-c-muted nh-fs-12">/</span>
            <span class="nh-fs-13 nh-fw-600 nh-c-primary">Robots.txt &amp; AI Crawler Manager</span>
        </div>
        <h1 class="dashboard-title" style="font-size:1.85rem; font-weight:800; margin:0 0 6px 0; color:var(--text-primary); display:flex; align-items:center; gap:12px;">
            <i class="fas fa-robot nh-c-primary"></i> Robots.txt &amp; AI Crawler Routing Manager
        </h1>
        <p class="dashboard-subtitle nh-maxw-850" style="margin:0; font-size:14px; color:var(--text-secondary)">
            Configure crawler indexing access for global search engines and modern AI assistants (ChatGPT, Claude, Perplexity, Gemini) with per-bot toggles and real-time rule generation.
        </p>
    </div>
    <div class="nh-d-flex nh-gap-10 nh-ai-center">
        <a href="<?= url('/robots.txt') ?>" target="_blank" class="btn btn-outline" style="border-radius:10px; font-weight:600; padding:10px 18px;">
            <i class="fas fa-external-link-alt"></i> View Live robots.txt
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
    <a href="<?= url('/admin/seo/robots') ?>" class="btn btn-sm btn-primary nh-br-8 nh-fw-600 nh-fs-13">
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

<form action="<?= url('/admin/seo/robots/save') ?>" method="POST" id="robotsForm">
    <?= csrf_field() ?>

    <!-- AI Crawler & Search Engine Per-Bot Switches -->
    <div class="dashboard-card mb-4 nh-p-24 nh-br-14 nh-mb-24">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12 nh-mb-18">
            <div>
                <h3 style="margin:0 0 4px 0; font-size:1.15rem; font-weight:800; color:var(--text-primary);">
                    <i class="fas fa-sliders-h nh-c-primary nh-mr-8"></i> Search Engine &amp; AI Assistant Crawler Permissions
                </h3>
                <p class="nh-m-0 nh-fs-13 nh-c-muted">
                    Enable or disable specific bots. Changes take effect on public <code>/robots.txt</code> immediately.
                </p>
            </div>
            <button type="button" class="btn btn-sm btn-outline" data-csp-click="generateFromToggles" style="border-radius:8px; font-weight:700; padding:7px 14px;">
                <i class="fas fa-sync-alt"></i> Compile Rules from Toggles
            </button>
        </div>

        <div class="grid grid-2 nh-gap-14">
            <?php foreach ($crawlers as $key => $info): ?>
            <div class="nh-d-flex nh-ai-center nh-jc-between nh-p-14-18 nh-br-10 nh-bg-main nh-b-border">
                <div class="nh-d-flex nh-ai-center nh-gap-12">
                    <div style="width:36px; height:36px; border-radius:8px; background:rgba(108,99,255,0.08); display:flex; align-items:center; justify-content:center; color:<?= e($info['color']) ?>; font-size:16px;">
                        <i class="<?= e($info['icon']) ?>"></i>
                    </div>
                    <div>
                        <strong class="nh-c-text nh-fs-14 nh-d-block"><?= e($info['name']) ?></strong>
                        <span class="nh-fs-12 nh-c-muted"><?= e($info['desc']) ?></span>
                    </div>
                </div>
                <label class="switch" style="position:relative; display:inline-block; width:48px; height:26px; margin:0; flex-shrink:0;">
                    <input type="checkbox" name="<?= e($key) ?>" value="1" <?= !empty($info['enabled']) ? 'checked' : '' ?> data-bot="<?= e($info['name']) ?>" aria-label="Allow <?= e($info['name']) ?>" class="crawler-checkbox" style="opacity:0; width:0; height:0;">
                    <span class="slider round" style="position:absolute; cursor:pointer; top:0; left:0; right:0; bottom:0; background-color:var(--border-color); transition:.3s; border-radius:34px;"></span>
                </label>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="grid grid-3 gap-3">
        <!-- Left: Editor (2 Cols) -->
        <div class="grid-col-2">
            <div class="dashboard-card nh-p-24 nh-br-14">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-12">
                    <label class="nh-fw-700 nh-fs-14 nh-c-text nh-m-0">
                        Live <code>robots.txt</code> Content
                    </label>
                    <span class="nh-fs-12 nh-c-muted">
                        File path: <code>public/robots.txt</code>
                    </span>
                </div>

                <div class="form-group mb-3 nh-mb-20">
                    <textarea name="robots_content" id="robotsContent" aria-label="Robots.txt directives content" rows="16" class="form-control" style="width:100%; font-family:Consolas, Monaco, monospace; font-size:13px; line-height:1.5; padding:14px; border-radius:10px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-primary);" required><?= e($robotsContent) ?></textarea>
                </div>

                <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12">
                    <button type="submit" class="btn btn-primary" style="padding:12px 24px; font-weight:700; border-radius:10px;">
                        <i class="fas fa-save"></i> Save &amp; Apply robots.txt Rules
                    </button>
                    <button type="button" class="btn btn-outline" data-csp-click="loadRecommendedRules" style="padding:12px 18px; font-weight:600; border-radius:10px;">
                        <i class="fas fa-undo"></i> Reset to Recommended
                    </button>
                </div>
            </div>
        </div>

        <!-- Right: Rules & Best Practices (1 Col) -->
        <div class="grid-col-1">
            <div class="dashboard-card" style="padding:22px; border-radius:14px;">
                <h3 style="margin:0 0 16px 0; font-size:16px; font-weight:700; color:var(--text-primary);">
                    <i class="fas fa-info-circle nh-c-primary nh-mr-8"></i> Crawler Guidelines
                </h3>

                <div style="display:flex; flex-direction:column; gap:14px; font-size:13px; color:var(--text-secondary); line-height:1.55;">
                    <div style="padding:12px; border-radius:8px; background:var(--bg-main); border-left:3px solid var(--primary);">
                        <strong class="nh-c-text nh-d-block nh-mb-4">Allow Public Pages &amp; Assets</strong>
                        Googlebot and modern AI engines require access to public CSS and JavaScript to render and score pages.
                    </div>

                    <div style="padding:12px; border-radius:8px; background:var(--bg-main); border-left:3px solid var(--warning);">
                        <strong class="nh-c-text nh-d-block nh-mb-4">Protect Admin, User &amp; Auth</strong>
                        Never allow crawlers to index administrative workspaces (<code>/admin/</code>), user dashboards (<code>/seeker/</code>, <code>/recruiter/</code>), or auth endpoints.
                    </div>

                    <div style="padding:12px; border-radius:8px; background:var(--bg-main); border-left:3px solid #10b981;">
                        <strong class="nh-c-text nh-d-block nh-mb-4">Sitemap &amp; AI Discovery</strong>
                        Always declare canonical XML sitemap and LLM machine index at the bottom:
                        <code style="display:block; margin-top:4px; font-size:11px; word-break:break-all;">Sitemap: <?= e($sitemapUrl) ?></code>
                        <code style="display:block; margin-top:4px; font-size:11px; word-break:break-all;"># LLM Knowledge Index: <?= e(url('/llms.txt')) ?></code>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<link rel="stylesheet" href="<?= asset('css/admin/seo-robots.css') ?>">

<script nonce="<?= cspNonce() ?>">
(function() {
    function generateFromToggles() {
        var sitemapUrl = <?= json_encode($sitemapUrl) ?>;
        var llmsUrl = <?= json_encode(url('/llms.txt')) ?>;
        var robotsSiteBrand = <?= json_encode(function_exists('siteBrandName') ? siteBrandName() : 'Job Portal') ?>;

        var rules = "# =============================================================================\n";
        rules += "# " + robotsSiteBrand + " Job Portal - Production Robots.txt\n";
        rules += "# Generated dynamically with per-bot crawler access management\n";
        rules += "# =============================================================================\n\n";

        rules += "User-agent: *\n";
        rules += "Allow: /\n";
        rules += "Allow: /jobs\n";
        rules += "Allow: /companies\n";
        rules += "Allow: /blogs\n";
        rules += "Allow: /how-it-works\n";
        rules += "Allow: /faqs\n";
        rules += "Allow: /pricing\n";
        rules += "Allow: /about\n";
        rules += "Allow: /contact\n";
        rules += "Disallow: /admin/\n";
        rules += "Disallow: /seeker/\n";
        rules += "Disallow: /recruiter/\n";
        rules += "Disallow: /user/\n";
        rules += "Disallow: /api/\n";
        rules += "Disallow: /login\n";
        rules += "Disallow: /register\n";
        rules += "Disallow: /verify-otp\n";
        rules += "Disallow: /reset-password\n";
        rules += "Disallow: /forgot-password\n";
        rules += "Disallow: /checkout/\n";
        rules += "Disallow: /payment/\n";
        rules += "Disallow: /uploads/resumes/\n";
        rules += "Disallow: /uploads/documents/\n";
        rules += "Disallow: /uploads/kyc/\n";
        rules += "Disallow: /uploads/reports/\n";
        rules += "Disallow: /writable/\n";
        rules += "Disallow: /storage/\n";
        rules += "Disallow: /*?*sort=\n";
        rules += "Disallow: /*?*q=\n";
        rules += "Disallow: /*?*filter=\n\n";

        document.querySelectorAll('.crawler-checkbox').forEach(function(cb) {
            var bot = cb.getAttribute('data-bot');
            var allowed = cb.checked;
            rules += "# " + bot + "\n";
            rules += "User-agent: " + bot + "\n";
            if (allowed) {
                rules += "Allow: /\n";
                rules += "Allow: /jobs\n";
                rules += "Allow: /companies\n";
                rules += "Allow: /blogs\n";
                rules += "Allow: /how-it-works\n";
                rules += "Disallow: /admin/\n";
                rules += "Disallow: /seeker/\n";
                rules += "Disallow: /recruiter/\n";
                rules += "Disallow: /user/\n";
                rules += "Disallow: /api/\n";
                rules += "Disallow: /uploads/resumes/\n\n";
            } else {
                rules += "Disallow: /\n\n";
            }
        });

        rules += "Sitemap: " + sitemapUrl + "\n";
        rules += "# LLM Knowledge Index: " + llmsUrl + "\n";

        var ta = document.getElementById('robotsContent');
        if (ta) ta.value = rules;
    }

    function applyRecommendedRules() {
        document.querySelectorAll('.crawler-checkbox').forEach(function(cb) { cb.checked = true; });
        generateFromToggles();
        if (typeof window.showToast === 'function') {
            window.showToast('Recommended robots.txt rules compiled.', 'info');
        }
    }

    function loadRecommendedRules() {
        if (typeof window.confirmModal === 'function') {
            window.confirmModal({
                title: 'Reset robots.txt rules?',
                message: 'Reset crawler toggles and directives to recommended production defaults?',
                confirmText: 'Reset Rules',
                type: 'warning'
            }).then(function(confirmed) {
                if (confirmed) applyRecommendedRules();
            });
            return;
        }
        applyRecommendedRules();
    }

    if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
        window.NexHireActions.register({
            generateFromToggles: generateFromToggles,
            loadRecommendedRules: loadRecommendedRules
        });
    }
})();
</script>
