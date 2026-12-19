<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
            <a href="<?= url('/admin/seo/dashboard') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-fw-500">
                <i class="fas fa-arrow-left"></i> SEO Dashboard
            </a>
            <span class="nh-c-muted nh-fs-12">/</span>
            <span class="nh-fs-13 nh-fw-600 nh-c-primary">Pages Directory</span>
        </div>
        <h1 class="dashboard-title" style="font-size:1.85rem; font-weight:800; margin:0 0 6px 0; color:var(--text-primary); display:flex; align-items:center; gap:12px;">
            <i class="fas fa-file-alt nh-c-primary"></i> Page SEO Metadata Manager
        </h1>
        <p class="dashboard-subtitle nh-maxw-850" style="margin:0; font-size:14px; color:var(--text-secondary)">
            Manage title tags, meta descriptions, focus keywords, canonical tags, and OpenGraph social snippets for every published portal page.
        </p>
    </div>
    <div class="nh-d-flex nh-gap-10 nh-ai-center">
        <form action="<?= url('/admin/seo/pages/scan') ?>" method="POST" class="nh-m-0">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-primary" style="border-radius:10px; font-weight:700; padding:10px 18px;">
                <i class="fas fa-radar"></i> Auto-Sync All Portal URLs
            </button>
        </form>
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
    <a href="<?= url('/admin/seo/pages') ?>" class="btn btn-sm btn-primary nh-br-8 nh-fw-600 nh-fs-13">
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
    <a href="<?= url('/admin/seo/analytics') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-chart-pie"></i> Analytics &amp; GSC
    </a>
    <a href="<?= url('/admin/seo/integrations') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-plug"></i> API Integrations
    </a>
</div>

<!-- FILTERS CARD -->
<div class="dashboard-card mb-4" style="padding:18px 20px; border-radius:12px; margin-bottom:20px;">
    <form method="GET" action="<?= url('/admin/seo/pages') ?>" class="nh-d-flex nh-gap-14 nh-ai-center nh-flex-wrap nh-m-0">
        <div class="nh-flex-min-240">
            <label for="seoPagesQuery" class="sr-only">Search SEO pages by URL, title, or focus keyword</label>
            <input id="seoPagesQuery" type="text" name="q" value="<?= e($search ?? '') ?>" placeholder="Search by URL, page title, or focus keyword..." class="form-control" style="width:100%; height:40px; border-radius:8px; padding:0 14px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-primary);">
        </div>
        <div class="nh-minw-160">
            <select name="type" aria-label="Filter by page type" class="form-control" style="width:100%; height:40px; border-radius:8px; padding:0 14px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-primary);">
                <option value="">All Page Types</option>
                <option value="static" <?= ($currentType ?? '') === 'static' ? 'selected' : '' ?>>Static Core Pages</option>
                <option value="job" <?= ($currentType ?? '') === 'job' ? 'selected' : '' ?>>Job Postings</option>
                <option value="company" <?= ($currentType ?? '') === 'company' ? 'selected' : '' ?>>Employer Profiles</option>
                <option value="blog" <?= ($currentType ?? '') === 'blog' ? 'selected' : '' ?>>Blog Articles</option>
            </select>
        </div>
        <div class="nh-minw-150">
            <select name="grade" aria-label="Filter by SEO grade" class="form-control" style="width:100%; height:40px; border-radius:8px; padding:0 14px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-primary);">
                <option value="">All Health Grades</option>
                <option value="A" <?= ($currentGrade ?? '') === 'A' ? 'selected' : '' ?>>Grade A (90-100)</option>
                <option value="B" <?= ($currentGrade ?? '') === 'B' ? 'selected' : '' ?>>Grade B (75-89)</option>
                <option value="C" <?= ($currentGrade ?? '') === 'C' ? 'selected' : '' ?>>Grade C (60-74)</option>
                <option value="D" <?= ($currentGrade ?? '') === 'D' ? 'selected' : '' ?>>Grade D (40-59)</option>
                <option value="F" <?= ($currentGrade ?? '') === 'F' ? 'selected' : '' ?>>Grade F (&lt; 40)</option>
            </select>
        </div>
        <button type="submit" class="btn btn-outline" style="height:40px; border-radius:8px; padding:0 16px; font-weight:600;">
            <i class="fas fa-filter"></i> Filter
        </button>
        <?php if (!empty($search) || !empty($currentType) || !empty($currentGrade)): ?>
            <a href="<?= url('/admin/seo/pages') ?>" class="btn btn-outline" style="height:40px; border-radius:8px; padding:0 14px; font-weight:600; color:var(--text-muted);">
                <i class="fas fa-times"></i> Reset
            </a>
        <?php endif; ?>
    </form>
</div>

<!-- PAGES TABLE CARD -->
<div class="dashboard-card nh-p-0 nh-br-14 nh-ov-hidden">
    <div style="padding:18px 22px; border-bottom:1px solid var(--border-color); display:flex; justify-content:space-between; align-items:center;">
        <h3 class="nh-m-0 nh-fs-16 nh-fw-700 nh-c-text">
            Showing <?= count($pages ?? []) ?> Managed URLs
        </h3>
        <span class="nh-fs-125 nh-c-muted">
            Click <strong>Edit SEO</strong> to customize page-specific metadata.
        </span>
    </div>

    <div class="table-responsive">
        <table class="data-table nh-w-100 nh-b-collapse">
            <thead>
                <tr class="nh-bg-main nh-bb-border nh-ta-left nh-fs-12 nh-c-sec nh-tt-upper">
                    <th scope="col" class="nh-p-14-18">Page URL &amp; Title</th>
                    <th scope="col" style="padding:14px 14px;">Type</th>
                    <th scope="col" style="padding:14px 14px;">Focus Keyword</th>
                    <th scope="col" style="padding:14px 14px;">Robots</th>
                    <th scope="col" style="padding:14px 14px;">SEO Score</th>
                    <th scope="col" class="nh-p-14-18 nh-ta-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($pages)): ?>
                    <tr>
                        <td colspan="6" style="text-align:center; padding:40px; color:var(--text-muted);">
                            <i class="fas fa-search" style="font-size:28px; margin-bottom:10px; display:block; opacity:0.5;"></i>
                            No pages found matching the current criteria. Click "Auto-Sync All Portal URLs" to scan the database.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($pages as $p): ?>
                        <tr class="nh-bb-border nh-fs-135">
                            <td class="nh-maxw-320" style="padding:14px 18px">
                                <div style="font-weight:700; color:var(--text-primary); margin-bottom:3px;">
                                    <?= e($p['page_title'] ?: $p['page_url']) ?>
                                </div>
                                <div style="font-size:12px; color:var(--text-muted); font-family:monospace; word-break:break-all;">
                                    <?= e($p['page_url']) ?>
                                </div>
                                <?php if (!empty($p['seo_title'])): ?>
                                    <div class="nh-fs-115 nh-c-primary nh-mt-2">
                                        <i class="fas fa-tag"></i> <?= e(mb_strimwidth($p['seo_title'], 0, 48, '...')) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="padding:14px 14px;">
                                <span class="badge badge-info" style="font-size:11px; text-transform:capitalize;">
                                    <?= e($p['page_type']) ?>
                                </span>
                            </td>
                            <td style="padding:14px 14px;">
                                <?php if (!empty($p['focus_keyword'])): ?>
                                    <span class="nh-fw-600 nh-c-text nh-fs-125">
                                        <?= e($p['focus_keyword']) ?>
                                    </span>
                                <?php else: ?>
                                    <span style="color:var(--text-muted); font-style:italic; font-size:12px;">None assigned</span>
                                <?php endif; ?>
                            </td>
                            <td style="padding:14px 14px;">
                                <?php if (str_contains(strtolower($p['meta_robots'] ?? ''), 'noindex')): ?>
                                    <span class="badge badge-warning nh-fs-11"><i class="fas fa-ban"></i> Noindex</span>
                                <?php else: ?>
                                    <span class="badge badge-success nh-fs-11"><i class="fas fa-check"></i> Index, Follow</span>
                                <?php endif; ?>
                            </td>
                            <td style="padding:14px 14px;">
                                <div class="nh-d-flex nh-ai-center nh-gap-8">
                                    <span style="font-weight:800; font-size:14px; color:<?= $p['seo_score'] >= 75 ? '#047857' : ($p['seo_score'] >= 50 ? '#92400e' : '#b91c1c') ?>;">
                                        <?= (int)$p['seo_score'] ?>%
                                    </span>
                                    <span class="badge <?= $p['seo_score'] >= 80 ? 'badge-success' : ($p['seo_score'] >= 60 ? 'badge-warning' : 'badge-danger') ?> nh-fs-105 nh-p-2-6">
                                        <?= $p['seo_score'] >= 80 ? 'Good' : ($p['seo_score'] >= 60 ? 'Fair' : 'Needs Fix') ?>
                                    </span>
                                </div>
                            </td>
                            <td class="nh-p-14-18 nh-ta-right nh-ws-nowrap">
                                <a href="<?= e(url('/admin/seo/pages/edit?id=' . $p['id'])) ?>" class="btn btn-sm btn-primary nh-p-6-12 nh-fw-600 nh-br-6 nh-mr-4">
                                    <i class="fas fa-sliders-h"></i> Edit SEO
                                </a>
                                <a href="<?= e(url($p['page_url'])) ?>" target="_blank" class="btn btn-sm btn-outline" style="padding:6px 10px; border-radius:6px;" title="Open Public Page">
                                    <i class="fas fa-external-link-alt"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
