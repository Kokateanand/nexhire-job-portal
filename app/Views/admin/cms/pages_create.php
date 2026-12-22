<?php
$isEdit = !empty($cmsPage) && !empty($cmsPage['id']);
$actionUrl = $isEdit
    ? url('/admin/cms/pages/update/' . (int)$cmsPage['id'])
    : url('/admin/cms/pages/add');
$presetSlug = (string)($preset['slug'] ?? ($cmsPage['slug'] ?? ''));
$presetTitle = (string)($preset['title'] ?? ($cmsPage['title'] ?? ''));
$presetSubtitle = (string)($preset['subtitle'] ?? ($cmsPage['subtitle'] ?? ''));
$presetVersion = (string)($preset['version_label'] ?? ($cmsPage['version_label'] ?? ''));
$presetContent = (string)($cmsPage['content'] ?? ($preset['content'] ?? ''));
$presetMetaTitle = (string)($cmsPage['meta_title'] ?? '');
$presetMetaDesc = (string)($cmsPage['meta_description'] ?? '');
$presetStatus = (string)($cmsPage['status'] ?? 'published');
?>

<div class="dashboard-header nh-mb-24">
    <div>
        <h1 style="font-family:var(--font-heading); font-size:1.75rem; margin-bottom:6px;"><?= $isEdit ? 'Edit CMS Page' : 'Create / Customize Page' ?></h1>
        <p class="nh-c-sec">All HTML content is safely purified server-side before publishing. Built-in slugs (<code class="nh-fs-12">about</code>, <code class="nh-fs-12">contact</code>, <code class="nh-fs-12">privacy-policy</code>, <code class="nh-fs-12">terms-of-service</code>, <code class="nh-fs-12">cookie-policy</code>, <code class="nh-fs-12">how-it-works</code>) customize their respective live pages automatically when published.</p>
    </div>
    <div>
        <a href="<?= url('/admin/cms/pages') ?>" class="btn btn-outline"><i class="fas fa-arrow-left"></i> Back to Pages</a>
    </div>
</div>

<form method="POST" action="<?= e($actionUrl) ?>" class="glass-card nh-p-28" data-autosave="admin_page_<?= $isEdit ? (int)$cmsPage['id'] : 'new' ?>">
    <?= csrf_field() ?>
    <?php if ($isEdit && !empty($cmsPage['updated_at'])): ?>
        <input type="hidden" name="expected_updated_at" value="<?= e((string)$cmsPage['updated_at']) ?>">
    <?php endif; ?>

    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 260px), 1fr)); gap:16px; margin-bottom:18px;">
        <div class="form-group">
            <label for="cmsPageTitle" class="form-label nh-fw-700 nh-fs-13">Page Title <span class="nh-c-danger">*</span></label>
            <input type="text" name="title" id="cmsPageTitle" required value="<?= e($presetTitle) ?>" class="form-control" placeholder="e.g. Privacy Policy">
        </div>
        <div class="form-group">
            <label for="cmsPageSlug" class="form-label nh-fw-700 nh-fs-13">URL Slug <span class="nh-c-danger">*</span></label>
            <input type="text" name="slug" id="cmsPageSlug" required value="<?= e($presetSlug) ?>" class="form-control nh-ff-mono" placeholder="e.g. privacy-policy or careers">
            <small class="nh-fs-115 nh-c-muted">Custom pages serve at <code>/page/{slug}</code>. Legal presets map to <code>/{slug}</code>.</small>
        </div>
    </div>

    <div class="cms-page-meta-row">
        <div class="form-group">
            <label for="cmsPageSubtitle" class="form-label nh-fw-700 nh-fs-13">Hero Subtitle</label>
            <input type="text" id="cmsPageSubtitle" name="subtitle" value="<?= e($presetSubtitle) ?>" class="form-control" placeholder="Brief summary displayed under the heading">
        </div>
        <div class="form-group">
            <label for="cmsPageVersion" class="form-label nh-fw-700 nh-fs-13">Version Badge (Optional)</label>
            <input type="text" id="cmsPageVersion" name="version_label" value="<?= e($presetVersion) ?>" class="form-control" placeholder="e.g. Version 3.2">
        </div>
        <div class="form-group">
            <label for="cmsPageStatus" class="form-label nh-fw-700 nh-fs-13">Publication Status</label>
            <select id="cmsPageStatus" name="status" class="form-control">
                <option value="published" <?= $presetStatus === 'published' ? 'selected' : '' ?>>Published (Live)</option>
                <option value="draft" <?= $presetStatus === 'draft' ? 'selected' : '' ?>>Draft (Use Default / Hidden)</option>
            </select>
        </div>
    </div>

    <div class="form-group nh-mb-20">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-8 nh-mb-8">
            <label class="form-label nh-fw-700 nh-fs-13 nh-m-0">Page Content (HTML Supported)</label>
            <div class="nh-d-flex nh-gap-6 nh-flex-wrap">
                <button type="button" class="btn btn-outline btn-sm cms-tag-btn" data-open="<h2>" data-close="</h2>">H2</button>
                <button type="button" class="btn btn-outline btn-sm cms-tag-btn" data-open="<h3>" data-close="</h3>">H3</button>
                <button type="button" class="btn btn-outline btn-sm cms-tag-btn" data-open="<p>" data-close="</p>">Paragraph</button>
                <button type="button" class="btn btn-outline btn-sm cms-tag-btn" data-open="<strong>" data-close="</strong>">Bold</button>
                <button type="button" class="btn btn-outline btn-sm cms-tag-btn" data-open="<ul>\n  <li>" data-close="</li>\n</ul>">List</button>
                <button type="button" class="btn btn-outline btn-sm cms-tag-btn" data-open='<div class="table-responsive">\n<table>\n  <thead><tr><th>Item</th><th>Details</th></tr></thead>\n  <tbody><tr><td>' data-close='</td><td>Description</td></tr></tbody>\n</table>\n</div>'>Table</button>
                <button type="button" class="btn btn-outline btn-sm cms-tag-btn" data-open='<a href="https://">' data-close="</a>">Link</button>
                <button type="button" class="btn btn-secondary btn-sm" id="toggleCmsPreviewBtn"><i class="fas fa-eye"></i> Preview</button>
            </div>
        </div>
        <div class="nh-fs-115 nh-c-muted nh-mb-8">
            Dynamic white-label placeholders supported: <code>{site_name}</code>, <code>{support_email}</code>, <code>{legal_name}</code>, <code>{year}</code>.
        </div>
        <label for="cmsPageContent" class="sr-only">Page HTML content</label>
        <textarea name="content" id="cmsPageContent" rows="16" class="form-control" style="font-family:monospace; font-size:13px; line-height:1.55;"><?= htmlspecialchars($presetContent, ENT_QUOTES, 'UTF-8') ?></textarea>
        <div id="cmsPagePreviewBox" class="cms-page-preview-box"></div>
    </div>

    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 260px), 1fr)); gap:16px; margin-bottom:24px; padding-top:16px; border-top:1px solid var(--border-color);">
        <div class="form-group">
            <label for="cmsPageMetaTitle" class="form-label nh-fw-700 nh-fs-13">SEO Meta Title (Optional)</label>
            <input id="cmsPageMetaTitle" type="text" name="meta_title" value="<?= e($presetMetaTitle) ?>" class="form-control" placeholder="Defaults to Page Title | Site Name">
        </div>
        <div class="form-group">
            <label for="cmsPageMetaDescription" class="form-label nh-fw-700 nh-fs-13">SEO Meta Description (Optional)</label>
            <input id="cmsPageMetaDescription" type="text" name="meta_description" value="<?= e($presetMetaDesc) ?>" class="form-control" placeholder="Concise search snippet (150-160 chars)">
        </div>
    </div>

    <div class="nh-d-flex nh-jc-end nh-gap-12">
        <a href="<?= url('/admin/cms/pages') ?>" class="btn btn-outline">Cancel</a>
        <button type="submit" class="btn btn-primary nh-fw-700">
            <i class="fas fa-save"></i> <?= $isEdit ? 'Update Page' : 'Save Page' ?>
        </button>
    </div>
</form>

<link rel="stylesheet" href="<?= asset('css/admin/cms-pages_create.css') ?>">

<script nonce="<?= cspNonce() ?>">
(function() {
    var titleEl = document.getElementById('cmsPageTitle');
    var slugEl = document.getElementById('cmsPageSlug');
    var contentEl = document.getElementById('cmsPageContent');
    var previewBox = document.getElementById('cmsPagePreviewBox');
    var toggleBtn = document.getElementById('toggleCmsPreviewBtn');

    if (titleEl && slugEl && !slugEl.value.trim()) {
        titleEl.addEventListener('input', function() {
            if (slugEl.dataset.touched === '1') return;
            slugEl.value = titleEl.value.toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
        });
        slugEl.addEventListener('input', function() { slugEl.dataset.touched = '1'; });
    }

    document.querySelectorAll('.cms-tag-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!contentEl) return;
            var start = contentEl.selectionStart || 0;
            var end = contentEl.selectionEnd || 0;
            var selected = contentEl.value.substring(start, end) || 'Text';
            var openTag = btn.dataset.open || '';
            var closeTag = btn.dataset.close || '';
            var inserted = openTag + selected + closeTag;
            contentEl.value = contentEl.value.substring(0, start) + inserted + contentEl.value.substring(end);
            contentEl.focus();
            contentEl.setSelectionRange(start + openTag.length, start + openTag.length + selected.length);
        });
    });

    if (toggleBtn && contentEl && previewBox) {
        toggleBtn.addEventListener('click', function() {
            var showing = previewBox.style.display === 'block';
            if (showing) {
                previewBox.style.display = 'none';
                contentEl.style.display = 'block';
                toggleBtn.innerHTML = '<i class="fas fa-eye"></i> Preview';
            } else {
                var scriptTagRe = new RegExp('<' + 'script\\b[\\s\\S]*?<\\/' + 'script>', 'gi');
                var cleanHtml = (contentEl.value || '').replace(scriptTagRe, '');
                previewBox.innerHTML = cleanHtml || '<p style="color:var(--text-muted);">Nothing to preview yet.</p>';
                previewBox.querySelectorAll('table').forEach(function(tbl) {
                    if (!tbl.closest('.table-responsive, .nh-ovx-auto')) {
                        var wrap = document.createElement('div');
                        wrap.className = 'table-responsive';
                        wrap.setAttribute('tabindex', '0');
                        tbl.parentNode.insertBefore(wrap, tbl);
                        wrap.appendChild(tbl);
                    }
                });
                contentEl.style.display = 'none';
                previewBox.style.display = 'block';
                toggleBtn.innerHTML = '<i class="fas fa-code"></i> Edit HTML';
            }
        });
    }
})();
</script>
