<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
            <a href="<?= url('/admin/seo/pages') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-fw-500">
                <i class="fas fa-arrow-left"></i> Page Directory
            </a>
            <span class="nh-c-muted nh-fs-12">/</span>
            <span class="nh-fs-13 nh-fw-600 nh-c-primary">On-Page SEO Editor</span>
        </div>
        <h1 class="dashboard-title" style="font-size:1.85rem; font-weight:800; margin:0 0 6px 0; color:var(--text-primary); display:flex; align-items:center; gap:12px;">
            <i class="fas fa-sliders-h nh-c-primary"></i> Optimize: <?= e($page['page_title'] ?: $page['page_url']) ?>
        </h1>
        <p class="dashboard-subtitle nh-maxw-850" style="margin:0; font-size:14px; color:var(--text-secondary)">
            Live canonical URL: <code class="nh-bg-main nh-p-2-8 nh-br-4"><?= e($page['page_url']) ?></code>
        </p>
    </div>
    <div class="nh-d-flex nh-gap-10 nh-ai-center">
        <a href="<?= e(url($page['page_url'])) ?>" target="_blank" class="btn btn-outline" style="border-radius:10px; font-weight:600; padding:10px 18px;">
            <i class="fas fa-external-link-alt"></i> View Public Page
        </a>
    </div>
</div>

<form action="<?= url('/admin/seo/pages/save') ?>" method="POST" id="seoEditForm">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)$page['id'] ?>">

    <div class="grid grid-3 gap-3">
        <!-- Left: Form Fields (2 Cols) -->
        <div class="grid-col-2">
            <!-- SERP Snippet Preview -->
            <div class="dashboard-card mb-4" style="padding:22px; border-radius:14px; margin-bottom:22px; background:var(--bg-card); border:1px solid var(--border-color);">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-10 nh-mb-14">
                    <h3 class="nh-m-0 nh-fs-15 nh-fw-700 nh-c-text nh-d-flex nh-ai-center nh-gap-8">
                        <i class="fab fa-google" style="color:#ea4335;"></i> Google Search Result Preview
                    </h3>
                    <div class="nh-d-flex nh-gap-6">
                        <button type="button" class="btn btn-sm btn-outline active nh-p-3-10 nh-fs-11 nh-br-6" id="btnPreviewDesktop" data-csp-click="setPreviewMode" data-csp-arg0="desktop">Desktop</button>
                        <button type="button" class="btn btn-sm btn-outline nh-p-3-10 nh-fs-11 nh-br-6" id="btnPreviewMobile" data-csp-click="setPreviewMode" data-csp-arg0="mobile">Mobile</button>
                    </div>
                </div>

                <div class="nh-maxw-600" id="serpPreviewBox" style="padding:16px; border-radius:10px; background:#fff; border:1px solid #e2e8f0; font-family:arial,sans-serif">
                    <div style="font-size:12px; color:#202124; display:flex; align-items:center; gap:6px; margin-bottom:4px;">
                        <span style="display:inline-block; width:16px; height:16px; border-radius:50%; background:#4f46e5; color:#fff; text-align:center; font-size:10px; line-height:16px; font-weight:bold;">N</span>
                        <span id="previewBreadcrumb" style="color:#4d5156;"><?= e(url($page['page_url'])) ?></span>
                    </div>
                    <div id="previewTitle" style="font-size:18px; color:#1a0dab; font-weight:400; line-height:1.3; margin-bottom:4px; cursor:pointer;">
                        <?= e($page['seo_title'] ?: $page['page_title']) ?>
                    </div>
                    <div id="previewDesc" style="font-size:13px; color:#4d5156; line-height:1.45;">
                        <?= e($page['meta_description'] ?: 'No meta description configured for this page yet. Search engines will attempt to generate an automatic excerpt.') ?>
                    </div>
                </div>
            </div>

            <!-- Core Metadata Form -->
            <div class="dashboard-card mb-4" style="padding:22px; border-radius:14px; margin-bottom:22px;">
                <h3 style="margin:0 0 18px 0; font-size:16px; font-weight:700; color:var(--text-primary);">
                    <i class="fas fa-tags nh-c-primary nh-mr-8"></i> Primary Metadata
                </h3>

                <!-- SEO Title -->
                <div class="form-group mb-3 nh-mb-18">
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                        <label for="inputSeoTitle" class="nh-fw-700 nh-fs-135 nh-c-text nh-m-0">
                            SEO Title Tag <span class="nh-c-danger">*</span>
                        </label>
                        <span id="titleCounter" class="nh-fs-12 nh-fw-600 nh-c-muted">
                            <span id="titleLen">0</span> / 60 characters
                        </span>
                    </div>
                    <input type="text" name="seo_title" id="inputSeoTitle" value="<?= e($page['seo_title'] ?? '') ?>" class="form-control nh-w-100 nh-br-8 nh-p-10-14 nh-b-border nh-bg-main nh-c-text" placeholder="Target: 50-60 characters" data-csp-input="updateSerpPreview">
                    <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Appears as the clickable headline in search results. Optimal length: 50 to 60 characters.</span>
                </div>

                <!-- Meta Description -->
                <div class="form-group mb-3 nh-mb-18">
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                        <label for="inputMetaDesc" class="nh-fw-700 nh-fs-135 nh-c-text nh-m-0">
                            Meta Description <span class="nh-c-danger">*</span>
                        </label>
                        <span id="descCounter" class="nh-fs-12 nh-fw-600 nh-c-muted">
                            <span id="descLen">0</span> / 160 characters
                        </span>
                    </div>
                    <textarea name="meta_description" id="inputMetaDesc" rows="4" class="form-control nh-w-100 nh-br-8 nh-p-10-14 nh-b-border nh-bg-main nh-c-text" placeholder="Summarize content with a compelling call to action..." data-csp-input="updateSerpPreview"><?= e($page['meta_description'] ?? '') ?></textarea>
                    <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Appears under the title in search engine snippets. Optimal length: 130 to 160 characters.</span>
                </div>

                <!-- Keywords -->
                <div class="grid grid-2 gap-3 mb-3 nh-mb-18">
                    <div>
                        <label for="inputFocusKw" class="nh-fw-700 nh-fs-135 nh-c-text nh-d-block nh-mb-6">Focus Target Keyword</label>
                        <input type="text" name="focus_keyword" id="inputFocusKw" value="<?= e($page['focus_keyword'] ?? '') ?>" class="form-control nh-w-100 nh-br-8 nh-p-10-14 nh-b-border nh-bg-main nh-c-text" placeholder="e.g. software engineer jobs" data-csp-input="updateSerpPreview">
                    </div>
                    <div>
                        <label for="inputSecondaryKw" class="nh-fw-700 nh-fs-135 nh-c-text nh-d-block nh-mb-6">Secondary Keywords</label>
                        <input id="inputSecondaryKw" type="text" name="secondary_keywords" value="<?= e($page['secondary_keywords'] ?? '') ?>" class="form-control nh-w-100 nh-br-8 nh-p-10-14 nh-b-border nh-bg-main nh-c-text" placeholder="e.g. backend, remote jobs, php">
                    </div>
                </div>

                <!-- Canonical & Meta Robots -->
                <div class="grid grid-2 gap-3 nh-mb-6">
                    <div>
                        <label for="inputCanonicalUrl" class="nh-fw-700 nh-fs-135 nh-c-text nh-d-block nh-mb-6">Canonical URL Override</label>
                        <input id="inputCanonicalUrl" type="url" name="canonical_url" value="<?= e($page['canonical_url'] ?? '') ?>" placeholder="<?= e(url($page['page_url'])) ?>" class="form-control nh-w-100 nh-br-8 nh-p-10-14 nh-b-border nh-bg-main nh-c-text">
                        <span class="nh-fs-115 nh-c-muted nh-d-block nh-mt-4">Leave empty to use automatic standard URL.</span>
                    </div>
                    <div>
                        <label for="inputMetaRobots" class="nh-fw-700 nh-fs-135 nh-c-text nh-d-block nh-mb-6">Robots Crawling Directive</label>
                        <select id="inputMetaRobots" name="meta_robots" class="form-control" style="width:100%; height:42px; border-radius:8px; padding:0 14px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-primary);">
                            <option value="index, follow" <?= ($page['meta_robots'] ?? '') === 'index, follow' ? 'selected' : '' ?>>index, follow (Standard Public)</option>
                            <option value="noindex, follow" <?= ($page['meta_robots'] ?? '') === 'noindex, follow' ? 'selected' : '' ?>>noindex, follow (Hide from SERP, crawl links)</option>
                            <option value="noindex, nofollow" <?= ($page['meta_robots'] ?? '') === 'noindex, nofollow' ? 'selected' : '' ?>>noindex, nofollow (Complete block)</option>
                            <option value="index, nofollow" <?= ($page['meta_robots'] ?? '') === 'index, nofollow' ? 'selected' : '' ?>>index, nofollow (Index page, ignore links)</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Social Media / OpenGraph Metadata -->
            <div class="dashboard-card mb-4" style="padding:22px; border-radius:14px; margin-bottom:22px;">
                <h3 style="margin:0 0 18px 0; font-size:16px; font-weight:700; color:var(--text-primary);">
                    <i class="fab fa-facebook-square" style="color:#1877f2; margin-right:8px;"></i> OpenGraph &amp; Social Sharing Cards
                </h3>

                <div class="form-group mb-3 nh-mb-16">
                    <label for="inputOgTitle" class="nh-fw-700 nh-fs-13 nh-c-text nh-d-block nh-mb-6">OpenGraph Title (og:title)</label>
                    <input id="inputOgTitle" type="text" name="og_title" value="<?= e($page['og_title'] ?? '') ?>" placeholder="Defaults to SEO title if blank" class="form-control nh-w-100 nh-br-8 nh-p-10-14 nh-b-border nh-bg-main nh-c-text">
                </div>

                <div class="form-group mb-3 nh-mb-16">
                    <label for="inputOgDesc" class="nh-fw-700 nh-fs-13 nh-c-text nh-d-block nh-mb-6">OpenGraph Description (og:description)</label>
                    <textarea id="inputOgDesc" name="og_description" rows="2" placeholder="Defaults to meta description if blank" class="form-control nh-w-100 nh-br-8 nh-p-10-14 nh-b-border nh-bg-main nh-c-text"><?= e($page['og_description'] ?? '') ?></textarea>
                </div>

                <div class="form-group nh-mb-6">
                    <label for="inputOgImage" class="nh-fw-700 nh-fs-13 nh-c-text nh-d-block nh-mb-6">Social Share Image URL (og:image / 1200x630)</label>
                    <input id="inputOgImage" type="text" name="og_image" value="<?= e($page['og_image'] ?? '') ?>" placeholder="e.g. /images/og-share.png or full https:// URL" class="form-control nh-w-100 nh-br-8 nh-p-10-14 nh-b-border nh-bg-main nh-c-text">
                </div>
            </div>

            <!-- Custom Schema JSON-LD Override -->
            <div class="dashboard-card mb-4" style="padding:22px; border-radius:14px; margin-bottom:22px;">
                <h3 style="margin:0 0 10px 0; font-size:16px; font-weight:700; color:var(--text-primary);">
                    <i class="fas fa-code nh-c-primary nh-mr-8"></i> Custom JSON-LD Schema Override
                </h3>
                <p class="nh-fs-125 nh-c-muted nh-mb-14">
                    Optional: Insert custom schema markup for this specific URL. If provided, it will be injected alongside the global schemas.
                </p>
                <label for="inputCustomSchemaJson" class="sr-only">Custom JSON-LD schema override</label>
                <textarea id="inputCustomSchemaJson" name="custom_schema_json" rows="6" placeholder='{ "@context": "https://schema.org", "@type": "FAQPage", ... }' class="form-control nh-w-100 nh-ff-mono nh-fs-12 nh-br-8 nh-p-12 nh-b-border nh-bg-main nh-c-text nh-lh-14"><?= e($page['custom_schema_json'] ?? '') ?></textarea>
            </div>

            <div class="nh-d-flex nh-gap-12 nh-ai-center">
                <button type="submit" class="btn btn-primary" style="padding:12px 28px; font-weight:700; font-size:15px; border-radius:10px;">
                    <i class="fas fa-save"></i> Save SEO Metadata
                </button>
                <a href="<?= url('/admin/seo/pages') ?>" class="btn btn-outline" style="padding:12px 20px; font-weight:600; border-radius:10px;">
                    Cancel
                </a>
            </div>
        </div>

        <!-- Right: SEO Live Score & Checklist (1 Col) -->
        <div class="grid-col-1">
            <!-- SEO Score Card -->
            <div class="dashboard-card mb-4" style="padding:22px; border-radius:14px; margin-bottom:22px; position:sticky; top:20px;">
                <div style="text-align:center; padding-bottom:18px; border-bottom:1px solid var(--border-color); margin-bottom:18px;">
                    <span class="nh-fs-12 nh-fw-700 nh-tt-upper nh-ls-05 nh-c-muted">Calculated On-Page SEO Score</span>
                    <div style="font-size:3.2rem; font-weight:900; margin:8px 0; color:<?= $analysis['score'] >= 75 ? '#047857' : ($analysis['score'] >= 50 ? '#92400e' : '#b91c1c') ?>;">
                        <?= (int)$analysis['score'] ?><span style="font-size:1.6rem; color:var(--text-muted);">/100</span>
                    </div>
                    <span class="badge <?= $analysis['score'] >= 75 ? 'badge-success' : ($analysis['score'] >= 50 ? 'badge-warning' : 'badge-danger') ?> nh-fs-13 nh-fw-700 nh-p-4-12 nh-br-8">
                        Grade <?= e($analysis['grade']) ?> &bull; <?= e($analysis['status']) ?>
                    </span>
                </div>

                <!-- Passed Checks -->
                <div class="nh-mb-18">
                    <strong class="nh-fs-13 nh-c-text nh-d-block nh-mb-10">
                        <i class="fas fa-check-circle nh-c-green nh-mr-6"></i> Passed Checks (<?= count($analysis['passed_checks']) ?>)
                    </strong>
                    <ul class="nh-list-none nh-p-0 nh-m-0 nh-fs-125 nh-c-sec nh-d-flex nh-flex-col nh-gap-8">
                        <?php foreach ($analysis['passed_checks'] as $pc): ?>
                            <li class="nh-d-flex nh-ai-start nh-gap-8">
                                <i class="fas fa-check nh-c-green nh-mt-2 nh-fs-11"></i>
                                <span><?= e($pc['message']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <!-- Warnings -->
                <?php if (!empty($analysis['warnings'])): ?>
                    <div class="nh-mb-18">
                        <strong class="nh-fs-13 nh-c-text nh-d-block nh-mb-10">
                            <i class="fas fa-exclamation-triangle nh-c-amber nh-mr-6"></i> Warnings &amp; Improvements (<?= count($analysis['warnings']) ?>)
                        </strong>
                        <ul class="nh-list-none nh-p-0 nh-m-0 nh-fs-125 nh-c-sec nh-d-flex nh-flex-col nh-gap-8">
                            <?php foreach ($analysis['warnings'] as $w): ?>
                                <li class="nh-d-flex nh-ai-start nh-gap-8">
                                    <i class="fas fa-exclamation nh-c-amber nh-mt-2 nh-fs-11"></i>
                                    <span><?= e($w['message']) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <!-- Critical Issues -->
                <?php if (!empty($analysis['failed_checks'])): ?>
                    <div class="nh-mb-18">
                        <strong class="nh-fs-13 nh-c-danger nh-d-block nh-mb-10">
                            <i class="fas fa-times-circle nh-c-danger nh-mr-6"></i> Critical Action Items (<?= count($analysis['failed_checks']) ?>)
                        </strong>
                        <ul class="nh-list-none nh-p-0 nh-m-0 nh-fs-125 nh-c-danger nh-d-flex nh-flex-col nh-gap-8">
                            <?php foreach ($analysis['failed_checks'] as $fc): ?>
                                <li class="nh-d-flex nh-ai-start nh-gap-8">
                                    <i class="fas fa-times nh-mt-2 nh-fs-11"></i>
                                    <span><?= e($fc['message']) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</form>

<script nonce="<?= cspNonce() ?>">
(function() {
    var fallbackTitle = <?= json_encode($page['page_title'] ?: $page['page_url']) ?>;

    function updateSerpPreview() {
        var titleInput = document.getElementById('inputSeoTitle');
        var descInput = document.getElementById('inputMetaDesc');
        var titleLenEl = document.getElementById('titleLen');
        var descLenEl = document.getElementById('descLen');
        var previewTitle = document.getElementById('previewTitle');
        var previewDesc = document.getElementById('previewDesc');
        if (!titleInput || !descInput) return;

        var titleVal = titleInput.value.trim();
        var descVal = descInput.value.trim();

        if (titleLenEl) {
            titleLenEl.textContent = String(titleVal.length);
            titleLenEl.style.color = (titleVal.length >= 40 && titleVal.length <= 60) ? '#047857' : (titleVal.length > 60 ? '#b91c1c' : '#92400e');
        }
        if (descLenEl) {
            descLenEl.textContent = String(descVal.length);
            descLenEl.style.color = (descVal.length >= 130 && descVal.length <= 160) ? '#047857' : (descVal.length > 160 ? '#b91c1c' : '#92400e');
        }
        if (previewTitle) {
            previewTitle.textContent = titleVal || fallbackTitle;
        }
        if (previewDesc) {
            previewDesc.textContent = descVal || 'No meta description configured for this page yet. Search engines will attempt to generate an automatic excerpt.';
        }
    }

    function setPreviewMode(mode) {
        var box = document.getElementById('serpPreviewBox');
        var btnD = document.getElementById('btnPreviewDesktop');
        var btnM = document.getElementById('btnPreviewMobile');
        if (!box || !btnD || !btnM) return;

        if (mode === 'mobile') {
            box.style.maxWidth = '375px';
            btnM.classList.add('active');
            btnD.classList.remove('active');
        } else {
            box.style.maxWidth = '600px';
            btnD.classList.add('active');
            btnM.classList.remove('active');
        }
    }

    updateSerpPreview();
    if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
        window.NexHireActions.register({
            setPreviewMode: setPreviewMode,
            updateSerpPreview: updateSerpPreview
        });
    }
})();
</script>
