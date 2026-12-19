<div class="dashboard-header nh-mb-28">
    <div>
        <h1 style="font-family:var(--font-heading); font-size:1.85rem; margin-bottom:6px;">Pages &amp; Legal CMS</h1>
        <p class="nh-c-sec">Customize legal policies, informational pages, or publish brand-new custom pages (<code class="nh-fs-12">/page/your-slug</code>).</p>
    </div>
    <div>
        <a href="<?= url('/admin/cms/pages/create') ?>" class="btn btn-primary nh-d-iflex nh-ai-center nh-gap-8">
            <i class="fas fa-plus"></i> Create / Customize Page
        </a>
    </div>
</div>

<!-- Quick-Customize Built-In Pages Presets -->
<?php
$builtInSlugs = [
    'about'            => ['label' => 'About Us', 'route' => '/about', 'icon' => 'fa-building'],
    'contact'          => ['label' => 'Contact & Support', 'route' => '/contact', 'icon' => 'fa-envelope-open-text'],
    'privacy-policy'   => ['label' => 'Privacy Policy', 'route' => '/privacy-policy', 'icon' => 'fa-shield-alt'],
    'terms-of-service' => ['label' => 'Terms of Service', 'route' => '/terms-of-service', 'icon' => 'fa-file-contract'],
    'cookie-policy'    => ['label' => 'Cookie Policy', 'route' => '/cookie-policy', 'icon' => 'fa-cookie-bite'],
    'how-it-works'     => ['label' => 'How It Works', 'route' => '/how-it-works', 'icon' => 'fa-route'],
];
$existingBySlug = [];
foreach (($pages ?? []) as $pg) {
    $existingBySlug[strtolower((string)$pg['slug'])] = $pg;
}
?>
<div class="glass-card nh-p-20 nh-mb-24">
    <h3 style="font-size:15px; font-weight:700; margin:0 0 12px 0; color:var(--text-primary);">
        <i class="fas fa-magic nh-c-primary nh-mr-6"></i> Built-in Site &amp; Legal Pages
    </h3>
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 210px), 1fr)); gap:12px;">
        <?php foreach ($builtInSlugs as $bSlug => $meta):
            $matched = $existingBySlug[$bSlug] ?? null;
            $isPublishedOverride = ($matched && $matched['status'] === 'published' && (!empty($matched['has_content']) || trim(strip_tags((string)($matched['content'] ?? ''))) !== ''));
        ?>
            <div class="nh-p-14 nh-br-12 nh-bg-sec nh-b-border nh-d-flex nh-flex-col nh-jc-between nh-gap-10">
                <div>
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-gap-8 nh-mb-4">
                        <strong class="nh-fs-14 nh-c-text"><i class="fas <?= e($meta['icon']) ?> nh-c-primary nh-mr-6"></i><?= e($meta['label']) ?></strong>
                        <span class="badge <?= $isPublishedOverride ? 'badge-success' : 'badge-secondary' ?> nh-fs-10">
                            <?= $isPublishedOverride ? 'CMS Override' : 'Default View' ?>
                        </span>
                    </div>
                    <div class="nh-fs-12 nh-c-muted nh-ff-mono"><?= e($meta['route']) ?></div>
                </div>
                <div class="nh-d-flex nh-gap-8 nh-ai-center">
                    <?php if ($matched): ?>
                        <a href="<?= e(url('/admin/cms/pages/edit/' . (int)$matched['id'])) ?>" class="btn btn-outline btn-sm nh-flex-1 nh-ta-center">
                            <i class="fas fa-edit"></i> Edit Override
                        </a>
                    <?php else: ?>
                        <a href="<?= e(url('/admin/cms/pages/create?preset=' . urlencode($bSlug))) ?>" class="btn btn-outline btn-sm nh-flex-1 nh-ta-center">
                            <i class="fas fa-pen"></i> Customize
                        </a>
                    <?php endif; ?>
                    <a href="<?= e(url($meta['route'])) ?>" target="_blank" class="btn btn-ghost btn-sm" title="Preview Live Page"><i class="fas fa-external-link-alt"></i></a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="glass-card nh-p-24">
    <h3 style="font-size:16px; font-weight:700; margin:0 0 16px 0;"><i class="fas fa-list-alt nh-c-primary nh-mr-6"></i> All Managed Pages (<?= count($pages ?? []) ?>)</h3>
    <?php if (empty($pages)): ?>
        <div style="text-align:center; padding:40px 20px; color:var(--text-muted);">
            <i class="fas fa-file-alt" style="font-size:2.2rem; opacity:0.35; display:block; margin-bottom:10px;"></i>
            No CMS pages customized yet. Built-in templates are active cleanly. Click <strong>Customize</strong> above or create a new custom page!
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table nh-w-100 nh-b-collapse nh-fs-135">
                <thead>
                    <tr style="border-bottom:2px solid var(--border-color); text-align:left; color:var(--text-muted);">
                        <th scope="col" style="padding:12px 10px;">Page Title</th>
                        <th scope="col" style="padding:12px 10px;">URL Route</th>
                        <th scope="col" style="padding:12px 10px;">Status</th>
                        <th scope="col" style="padding:12px 10px;">Updated</th>
                        <th scope="col" style="padding:12px 10px; text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pages as $pg):
                        $slugKey = strtolower((string)$pg['slug']);
                        $liveHref = $builtInSlugs[$slugKey]['route'] ?? ('/page/' . $slugKey);
                    ?>
                    <tr class="nh-bb-border">
                        <td style="padding:12px 10px;">
                            <div class="nh-fw-700 nh-c-text"><?= e($pg['title']) ?></div>
                            <?php if (!empty($pg['version_label'])): ?>
                                <div class="nh-fs-115 nh-c-muted"><?= e($pg['version_label']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td style="padding:12px 10px;">
                            <a href="<?= e(url($liveHref)) ?>" target="_blank" class="nh-ff-mono nh-fs-12 nh-c-primary nh-td-none">
                                <?= e($liveHref) ?> <i class="fas fa-external-link-alt nh-fs-10"></i>
                            </a>
                        </td>
                        <td style="padding:12px 10px;">
                            <form method="POST" action="<?= e(url('/admin/cms/pages/toggle/' . (int)$pg['id'])) ?>" class="nh-d-inline">
                                <?= csrf_field() ?>
                                <button type="submit" class="badge <?= $pg['status'] === 'published' ? 'badge-success' : 'badge-warning' ?> nh-b-none nh-cur-pointer nh-p-4-10">
                                    <?= $pg['status'] === 'published' ? 'Published' : 'Draft' ?>
                                </button>
                            </form>
                        </td>
                        <td style="padding:12px 10px; font-size:12px; color:var(--text-muted);">
                            <?= !empty($pg['updated_at']) ? e(formatDate((string)$pg['updated_at'])) : '—' ?>
                        </td>
                        <td style="padding:12px 10px; text-align:right; white-space:nowrap;">
                            <a href="<?= e(url('/admin/cms/pages/edit/' . (int)$pg['id'])) ?>" class="btn btn-ghost btn-sm" title="Edit"><i class="fas fa-edit"></i></a>
                            <form method="POST" action="<?= e(url('/admin/cms/pages/delete/' . (int)$pg['id'])) ?>" class="nh-d-inline" data-confirm="Delete this CMS page entry? Built-in pages will revert to their default template.">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-ghost btn-sm nh-c-danger" title="Delete"><i class="fas fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
