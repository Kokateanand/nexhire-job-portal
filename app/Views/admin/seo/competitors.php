<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
            <a href="<?= url('/admin/seo/dashboard') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-fw-500">
                <i class="fas fa-arrow-left"></i> SEO Dashboard
            </a>
            <span class="nh-c-muted nh-fs-12">/</span>
            <span class="nh-fs-13 nh-fw-600 nh-c-primary">Competitors</span>
        </div>
        <h1 class="dashboard-title" style="font-size:1.85rem; font-weight:800; margin:0 0 6px 0; color:var(--text-primary); display:flex; align-items:center; gap:12px;">
            <i class="fas fa-users-slash nh-c-primary"></i> Competitor Intelligence &amp; Content Gap Analysis
        </h1>
        <p class="dashboard-subtitle nh-maxw-850" style="margin:0; font-size:14px; color:var(--text-secondary)">
            Monitor rival job boards, analyze target keyword overlaps, discover content gaps, and track architectural ranking advantages.
        </p>
    </div>
</div>

<!-- OVERLAP & STRATEGIC INSIGHTS -->
<div class="grid grid-2 gap-4 mb-4 nh-mb-24">
    <div class="dashboard-card" style="padding:22px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card);">
        <div class="nh-d-flex nh-ai-center nh-gap-12 nh-mb-14">
            <div style="width:40px; height:40px; border-radius:10px; background:rgba(16, 185, 129, 0.12); color:#10b981; display:flex; align-items:center; justify-content:center; font-size:18px;">
                <i class="fas fa-shield-alt"></i>
            </div>
            <div>
                <h3 class="nh-m-0 nh-fs-16 nh-fw-700 nh-c-text"><?= e(function_exists('siteBrandName') ? siteBrandName() : 'Platform') ?> Advantages</h3>
                <span class="nh-fs-12 nh-c-muted">Core architectural ranking strengths</span>
            </div>
        </div>
        <ul style="margin:0; padding-left:18px; font-size:13px; line-height:1.7; color:var(--text-secondary);">
            <?php foreach ($overlap['unique_advantages'] as $adv): ?>
                <li><strong class="nh-c-text"><?= e($adv) ?></strong></li>
            <?php endforeach; ?>
        </ul>
    </div>

    <div class="dashboard-card" style="padding:22px; border-radius:14px; border:1px solid var(--border-color); background:var(--bg-card);">
        <div class="nh-d-flex nh-ai-center nh-gap-12 nh-mb-14">
            <div style="width:40px; height:40px; border-radius:10px; background:rgba(59, 130, 246, 0.12); color:#3b82f6; display:flex; align-items:center; justify-content:center; font-size:18px;">
                <i class="fas fa-lightbulb"></i>
            </div>
            <div>
                <h3 class="nh-m-0 nh-fs-16 nh-fw-700 nh-c-text">High-ROI Content Gap Opportunities</h3>
                <span class="nh-fs-12 nh-c-muted">Untapped search volumes to target</span>
            </div>
        </div>
        <ul style="margin:0; padding-left:18px; font-size:13px; line-height:1.7; color:var(--text-secondary);">
            <?php foreach ($overlap['content_opportunities'] as $opp): ?>
                <li><strong class="nh-c-text"><?= e($opp) ?></strong></li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>

<!-- COMPETITORS TABLE -->
<div class="dashboard-card mb-4 nh-p-0 nh-br-14 nh-ov-hidden nh-mb-24">
    <div style="padding:18px 22px; border-bottom:1px solid var(--border-color); display:flex; justify-content:space-between; align-items:center;">
        <h3 class="nh-m-0 nh-fs-16 nh-fw-700 nh-c-text">
            Tracked Competitor Domains (<?= count($competitors) ?>)
        </h3>
    </div>

    <div class="table-responsive">
        <table class="data-table nh-w-100 nh-b-collapse nh-fs-13">
            <thead>
                <tr class="nh-bg-main nh-bb-border nh-ta-left nh-c-sec nh-tt-upper nh-fs-12">
                    <th scope="col" style="padding:12px 18px;">Competitor Domain</th>
                    <th scope="col" class="nh-p-12-14">Name</th>
                    <th scope="col" class="nh-p-12-14">Identified Strengths</th>
                    <th scope="col" class="nh-p-12-14">Content Gaps</th>
                    <th scope="col" style="padding:12px 18px; text-align:right;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($competitors)): ?>
                    <tr>
                        <td colspan="5" class="nh-ta-center nh-p-32 nh-c-muted">
                            No competitors added yet. Track your first rival domain below!
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($competitors as $comp): ?>
                        <tr class="nh-bb-border">
                            <td style="padding:12px 18px; font-weight:700; color:var(--primary);">
                                <i class="fas fa-globe nh-fs-11 nh-mr-6"></i>
                                <?= e($comp['domain_name']) ?>
                            </td>
                            <td class="nh-p-12-14 nh-fw-600 nh-c-text">
                                <?= e($comp['competitor_name'] ?? 'Competitor') ?>
                            </td>
                            <td class="nh-maxw-260" style="padding:12px 14px; color:var(--text-secondary)">
                                <?= e($comp['strengths'] ?? 'High domain authority, established backlink network') ?>
                            </td>
                            <td class="nh-maxw-260" style="padding:12px 14px; color:#c2410c">
                                <?= e($comp['content_gaps'] ?? 'Slow mobile loading speed, heavy third-party ad scripts') ?>
                            </td>
                            <td style="padding:12px 18px; text-align:right;">
                                <form action="<?= url('/admin/seo/competitors/delete') ?>" method="POST" class="nh-m-0 nh-d-inline" data-confirm="Remove this competitor from monitoring?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int)$comp['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline" aria-label="Delete competitor" style="color:#b91c1c; padding:4px 8px; border-radius:6px;">
                                        <i class="fas fa-trash-alt"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ADD COMPETITOR FORM -->
<div class="dashboard-card nh-p-24 nh-br-14">
    <h3 style="margin:0 0 16px 0; font-size:16px; font-weight:700; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
        <i class="fas fa-plus-circle nh-c-primary"></i> Add Competitor Domain
    </h3>

    <form action="<?= url('/admin/seo/competitors/add') ?>" method="POST" class="nh-m-0">
        <?= csrf_field() ?>

        <div class="grid grid-2 gap-3 mb-3">
            <div>
                <label for="compDomainName" class="nh-d-block nh-fs-125 nh-fw-600 nh-mb-6">Domain Name *</label>
                <input id="compDomainName" type="text" name="domain_name" required placeholder="e.g. naukri.com or indeed.com" class="form-control nh-w-100 nh-br-8">
            </div>
            <div>
                <label for="compBrandName" class="nh-d-block nh-fs-125 nh-fw-600 nh-mb-6">Brand / Competitor Name</label>
                <input id="compBrandName" type="text" name="competitor_name" placeholder="e.g. Naukri India" class="form-control nh-w-100 nh-br-8">
            </div>
        </div>

        <div class="grid grid-2 gap-3 mb-4">
            <div>
                <label for="compStrengths" class="nh-d-block nh-fs-125 nh-fw-600 nh-mb-6">Competitor Strengths</label>
                <textarea id="compStrengths" name="strengths" rows="3" placeholder="e.g. High enterprise brand recognition, huge company database" class="form-control nh-w-100 nh-br-8"></textarea>
            </div>
            <div>
                <label for="compContentGaps" class="nh-d-block nh-fs-125 nh-fw-600 nh-mb-6">Content Gaps / Weaknesses</label>
                <textarea id="compContentGaps" name="content_gaps" rows="3" placeholder="e.g. Outdated UI, slow search filters, lack of direct chat" class="form-control nh-w-100 nh-br-8"></textarea>
            </div>
        </div>

        <button type="submit" class="btn btn-primary" style="padding:10px 22px; font-weight:700; border-radius:8px;">
            <i class="fas fa-save"></i> Save Competitor to Watchlist
        </button>
    </form>
</div>
