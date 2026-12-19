<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
            <a href="<?= url('/admin/seo/dashboard') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-fw-500">
                <i class="fas fa-arrow-left"></i> SEO Dashboard
            </a>
            <span class="nh-c-muted nh-fs-12">/</span>
            <span class="nh-fs-13 nh-fw-600 nh-c-primary">Schema Markup</span>
        </div>
        <h1 class="dashboard-title" style="font-size:1.85rem; font-weight:800; margin:0 0 6px 0; color:var(--text-primary); display:flex; align-items:center; gap:12px;">
            <i class="fas fa-code nh-c-primary"></i> Schema.org &amp; JSON-LD Structured Data
        </h1>
        <p class="dashboard-subtitle nh-maxw-850" style="margin:0; font-size:14px; color:var(--text-secondary)">
            Structured data enhances search engine understanding, enabling Google for Jobs rich cards, Breadcrumb snippets, and Organization Knowledge Graph panels.
        </p>
    </div>
</div>

<!-- SCHEMA TYPES GRID -->
<div class="nh-d-flex nh-flex-col nh-gap-20">
    <?php
    $schemaMeta = [
        'job_posting' => [
            'title' => 'Google for Jobs (JobPosting Schema)',
            'desc' => 'Enables rich Google for Jobs search cards with company logo, salary range, job type, and location details directly in SERPs.',
            'icon' => 'fa-briefcase',
            'badge' => 'High SERP Value'
        ],
        'organization' => [
            'title' => 'Organization Knowledge Graph',
            'desc' => 'Defines company branding, official logos, verified social profiles, and contact details for Google Knowledge Panels.',
            'icon' => 'fa-building',
            'badge' => 'Brand Authority'
        ],
        'website' => [
            'title' => 'WebSite & Sitelinks Search Box',
            'desc' => 'Enables Google to display an inline search box right under your main domain search result.',
            'icon' => 'fa-globe',
            'badge' => 'Click-Through Boost'
        ],
        'breadcrumb' => [
            'title' => 'BreadcrumbList Hierarchy',
            'desc' => 'Replaces boring raw URLs in search snippets with clean, readable category and navigation pathways.',
            'icon' => 'fa-chevron-right',
            'badge' => 'UX & Indexing'
        ],
        'article' => [
            'title' => 'Article & BlogPosting (News / Guides)',
            'desc' => 'Structures career articles, blog posts, and guides for Google Discover and Article rich snippets.',
            'icon' => 'fa-newspaper',
            'badge' => 'Content Reach'
        ]
    ];
    ?>

    <?php foreach ($schemaMeta as $key => $meta): ?>
        <?php 
        $current = $settings[$key] ?? ['is_enabled' => true, 'config' => []];
        $previewJson = isset($previews[$key]) ? json_encode($previews[$key], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '{}';
        ?>
        <div class="dashboard-card nh-p-24 nh-br-14 nh-b-border nh-bg-card">
            <div class="nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-16">
                <div class="nh-d-flex nh-ai-center nh-gap-14">
                    <div style="width:44px; height:44px; border-radius:12px; background:rgba(79, 70, 229, 0.12); color:#4f46e5; display:flex; align-items:center; justify-content:center; font-size:20px; flex-shrink:0;">
                        <i class="fas <?= e($meta['icon']) ?>"></i>
                    </div>
                    <div>
                        <div class="nh-d-flex nh-ai-center nh-gap-8">
                            <h3 class="nh-m-0 nh-fs-16 nh-fw-700 nh-c-text"><?= e($meta['title']) ?></h3>
                            <span class="badge badge-info nh-fs-11"><?= e($meta['badge']) ?></span>
                        </div>
                        <p class="nh-maxw-680" style="margin:4px 0 0 0; font-size:13px; color:var(--text-secondary)"><?= e($meta['desc']) ?></p>
                    </div>
                </div>

                <form action="<?= url('/admin/seo/schema/save') ?>" method="POST" class="nh-m-0 nh-d-flex nh-ai-center nh-gap-10">
                    <?= csrf_field() ?>
                    <input type="hidden" name="schema_type" value="<?= e($key) ?>">
                    <input type="hidden" name="is_enabled" value="<?= $current['is_enabled'] ? '0' : '1' ?>">
                    <button type="submit" class="btn btn-sm <?= $current['is_enabled'] ? 'btn-outline' : 'btn-primary' ?> nh-br-8 nh-fw-600 nh-p-6-14">
                        <i class="fas <?= $current['is_enabled'] ? 'fa-pause' : 'fa-play' ?>"></i>
                        <?= $current['is_enabled'] ? 'Disable Schema' : 'Enable Schema' ?>
                    </button>
                    <span class="badge <?= $current['is_enabled'] ? 'badge-success' : 'badge-warning' ?>" style="font-size:12px; padding:6px 10px; border-radius:8px;">
                        <?= $current['is_enabled'] ? 'Active in Output' : 'Paused' ?>
                    </span>
                </form>
            </div>

            <!-- Preview Toggle Button & Code Container -->
            <div>
                <details class="nh-bg-main nh-br-10 nh-b-border nh-p-12-16">
                    <summary style="font-weight:600; font-size:13px; color:var(--text-primary); cursor:pointer; user-select:none;">
                        <i class="fas fa-eye nh-mr-6 nh-c-primary"></i> View Standard JSON-LD Schema Payload Preview
                    </summary>
                    <div class="nh-mt-12">
                        <pre style="margin:0; padding:14px; background:#1e1e2e; color:#cdd6f4; border-radius:8px; font-family:Consolas, Monaco, monospace; font-size:12px; line-height:1.45; overflow-x:auto;"><code><?= e($previewJson) ?></code></pre>
                    </div>
                </details>
            </div>
        </div>
    <?php endforeach; ?>
</div>
