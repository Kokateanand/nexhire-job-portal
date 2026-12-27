<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
            <a href="<?= url('/admin/seo/dashboard') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-fw-500">
                <i class="fas fa-arrow-left"></i> SEO Dashboard
            </a>
            <span class="nh-c-muted nh-fs-12">/</span>
            <span class="nh-fs-13 nh-fw-600 nh-c-primary">Keyword Intelligence</span>
        </div>
        <h1 class="dashboard-title" style="font-size:1.85rem; font-weight:800; margin:0 0 6px 0; color:var(--text-primary); display:flex; align-items:center; gap:12px;">
            <i class="fas fa-key nh-c-primary"></i> Keyword Research &amp; SERP Ranking Tracker
        </h1>
        <p class="dashboard-subtitle nh-maxw-850" style="margin:0; font-size:14px; color:var(--text-secondary)">
            Track high-intent recruitment keywords, monthly search volume, keyword difficulty, search intent categorization, and target landing pages.
        </p>
    </div>
    <div class="nh-d-flex nh-gap-10 nh-ai-center">
        <button type="button" id="btnTrackNewKeyword" class="btn btn-primary" style="border-radius:10px; font-weight:700; padding:10px 18px;">
            <i class="fas fa-plus-circle"></i> Track New Keyword
        </button>
    </div>
</div>

<!-- 5 KPI CARDS -->
<div class="grid grid-5 gap-3 mb-4 nh-mb-24">
    <div class="dashboard-card nh-p-20 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Target Keywords</span>
        <div style="font-size:2.2rem; font-weight:900; margin-top:4px; color:var(--text-primary);">
            <?= (int)$stats['total_keywords'] ?>
        </div>
        <span class="nh-fs-115 nh-c-muted">In active monitoring</span>
    </div>

    <div class="dashboard-card nh-p-20 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Total Search Volume</span>
        <div style="font-size:2.2rem; font-weight:900; margin-top:4px; color:#1d4ed8;">
            <?= number_format($stats['total_volume']) ?>
        </div>
        <span class="nh-fs-115 nh-c-muted">Est. monthly impressions</span>
    </div>

    <div class="dashboard-card nh-p-20 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Avg Difficulty</span>
        <div style="font-size:2.2rem; font-weight:900; margin-top:4px; color:<?= $stats['avg_difficulty'] <= 40 ? '#047857' : ($stats['avg_difficulty'] <= 65 ? '#92400e' : '#b91c1c') ?>;">
            <?= (int)$stats['avg_difficulty'] ?><span style="font-size:1.1rem; color:var(--text-muted);">/100</span>
        </div>
        <span class="nh-fs-115 nh-c-muted"><?= $stats['avg_difficulty'] <= 40 ? 'Low competition' : 'Medium-high effort' ?></span>
    </div>

    <div class="dashboard-card nh-p-20 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Keyword Clusters</span>
        <div style="font-size:2.2rem; font-weight:900; margin-top:4px; color:#8b5cf6;">
            <?= (int)$stats['total_groups'] ?>
        </div>
        <span class="nh-fs-115 nh-c-muted">Distinct content categories</span>
    </div>

    <div class="dashboard-card nh-p-20 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">High-Intent Queries</span>
        <div style="font-size:2.2rem; font-weight:900; margin-top:4px; color:#047857;">
            <?= (int)$stats['high_intent_count'] ?>
        </div>
        <span class="nh-fs-115 nh-c-muted">Commercial &amp; Transactional</span>
    </div>
</div>

<!-- KEYWORDS TABLE CARD -->
<div class="dashboard-card mb-4 nh-p-0 nh-br-14 nh-ov-hidden nh-mb-24">
    <div style="padding:18px 22px; border-bottom:1px solid var(--border-color); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <h3 class="nh-m-0 nh-fs-16 nh-fw-700 nh-c-text">
            Tracked Keywords (<?= count($keywords) ?>)
        </h3>

        <!-- Filter Form -->
        <form action="<?= url('/admin/seo/keywords') ?>" method="GET" class="nh-d-flex nh-gap-10 nh-ai-center nh-m-0 nh-flex-wrap">
            <select name="group" aria-label="Filter by keyword group" class="form-control" style="font-size:12.5px; height:36px; padding:0 12px; border-radius:8px; border:1px solid var(--border-color);" data-auto-submit="1">
                <option value="">All Groups</option>
                <?php foreach ($groups as $g): ?>
                    <option value="<?= e($g) ?>" <?= $selectedGroup === $g ? 'selected' : '' ?>><?= e($g) ?></option>
                <?php endforeach; ?>
            </select>

            <select name="intent" aria-label="Filter by search intent" class="form-control" style="font-size:12.5px; height:36px; padding:0 12px; border-radius:8px; border:1px solid var(--border-color);" data-auto-submit="1">
                <option value="">All Intents</option>
                <option value="Commercial" <?= $selectedIntent === 'Commercial' ? 'selected' : '' ?>>Commercial</option>
                <option value="Transactional" <?= $selectedIntent === 'Transactional' ? 'selected' : '' ?>>Transactional</option>
                <option value="Informational" <?= $selectedIntent === 'Informational' ? 'selected' : '' ?>>Informational</option>
                <option value="Navigational" <?= $selectedIntent === 'Navigational' ? 'selected' : '' ?>>Navigational</option>
            </select>

            <?php if (!empty($selectedGroup) || !empty($selectedIntent)): ?>
                <a href="<?= url('/admin/seo/keywords') ?>" class="btn btn-sm btn-outline nh-fs-12">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="table-responsive">
        <table class="data-table nh-w-100 nh-b-collapse nh-fs-13">
            <thead>
                <tr class="nh-bg-main nh-bb-border nh-ta-left nh-c-sec nh-tt-upper nh-fs-12">
                    <th scope="col" style="padding:12px 18px;">Target Keyword</th>
                    <th scope="col" class="nh-p-12-14">Group / Cluster</th>
                    <th scope="col" class="nh-p-12-14">Search Intent</th>
                    <th scope="col" class="nh-p-12-14">Target URL</th>
                    <th scope="col" class="nh-p-12-14">Monthly Vol</th>
                    <th scope="col" class="nh-p-12-14">Difficulty</th>
                    <th scope="col" class="nh-p-12-14">SERP Rank</th>
                    <th scope="col" style="padding:12px 18px; text-align:right;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($keywords)): ?>
                    <tr>
                        <td colspan="8" class="nh-ta-center nh-p-32 nh-c-muted">
                            No keywords tracked matching the selected filters.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($keywords as $kw): ?>
                        <tr class="nh-bb-border">
                            <td style="padding:12px 18px; font-weight:700; color:var(--text-primary);">
                                <i class="fas fa-search nh-fs-11 nh-c-muted nh-mr-6"></i>
                                <?= e($kw['keyword']) ?>
                            </td>
                            <td class="nh-p-12-14">
                                <span class="badge badge-info nh-fs-11"><?= e($kw['group_name']) ?></span>
                            </td>
                            <td class="nh-p-12-14">
                                <?php
                                $intentBadge = match($kw['search_intent']) {
                                    'Transactional' => 'badge-success',
                                    'Commercial' => 'badge-primary',
                                    'Informational' => 'badge-info',
                                    default => 'badge-warning'
                                };
                                ?>
                                <span class="badge <?= e($intentBadge) ?> nh-fs-11">
                                    <?= e($kw['search_intent']) ?>
                                </span>
                            </td>
                            <td class="nh-p-12-14">
                                <code class="nh-fs-115"><?= e($kw['target_page_url']) ?></code>
                            </td>
                            <td class="nh-p-12-14 nh-fw-600 nh-c-text">
                                <?= number_format($kw['monthly_volume']) ?>
                            </td>
                            <td class="nh-p-12-14">
                                <div class="nh-d-flex nh-ai-center nh-gap-8">
                                    <div style="flex:1; width:60px; height:6px; background:var(--border-color); border-radius:3px; overflow:hidden;">
                                        <div style="width:<?= (int)$kw['difficulty'] ?>%; height:100%; background:<?= $kw['difficulty'] <= 35 ? '#10b981' : ($kw['difficulty'] <= 60 ? '#f59e0b' : '#ef4444') ?>;"></div>
                                    </div>
                                    <span class="nh-fs-115 nh-fw-600"><?= (int)$kw['difficulty'] ?></span>
                                </div>
                            </td>
                            <td class="nh-p-12-14 nh-fs-12">
                                <span class="nh-c-green nh-fw-700"><?= e($kw['current_rank']) ?></span>
                            </td>
                            <td style="padding:12px 18px; text-align:right;">
                                <form action="<?= url('/admin/seo/keywords/delete') ?>" method="POST" class="nh-m-0 nh-d-inline" data-confirm="Remove this keyword from tracking?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int)$kw['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline nh-c-danger nh-p-4-8 nh-br-6" title="Delete Keyword">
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

<!-- ADD KEYWORD FORM CARD -->
<div class="dashboard-card nh-p-24 nh-br-14" id="addKeywordCard">
    <h3 style="margin:0 0 16px 0; font-size:16px; font-weight:700; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
        <i class="fas fa-plus-circle nh-c-primary"></i> Add Target Keyword
    </h3>

    <form action="<?= url('/admin/seo/keywords/add') ?>" method="POST" class="nh-m-0">
        <?= csrf_field() ?>

        <div class="grid grid-3 gap-3 mb-3">
            <div>
                <label for="kwInputKeyword" class="nh-d-block nh-fs-125 nh-fw-600 nh-mb-6">Keyword *</label>
                <input id="kwInputKeyword" type="text" name="keyword" required placeholder="e.g. backend developer jobs in mumbai" class="form-control nh-w-100 nh-br-8">
            </div>
            <div>
                <label for="kwInputGroup" class="nh-d-block nh-fs-125 nh-fw-600 nh-mb-6">Cluster / Group</label>
                <input id="kwInputGroup" type="text" name="group_name" placeholder="e.g. Location Hubs, Tech Careers" value="General" class="form-control nh-w-100 nh-br-8">
            </div>
            <div>
                <label for="kwInputIntent" class="nh-d-block nh-fs-125 nh-fw-600 nh-mb-6">Search Intent</label>
                <select id="kwInputIntent" name="search_intent" class="form-control nh-w-100 nh-br-8">
                    <option value="Commercial">Commercial (Investigating jobs/employers)</option>
                    <option value="Transactional">Transactional (Ready to apply now)</option>
                    <option value="Informational">Informational (Guides, salary insights)</option>
                    <option value="Navigational">Navigational (Brand / specific employer)</option>
                </select>
            </div>
        </div>

        <div class="grid grid-4 gap-3 mb-4">
            <div>
                <label for="kwTargetUrl" class="nh-d-block nh-fs-125 nh-fw-600 nh-mb-6">Target Page URL</label>
                <input id="kwTargetUrl" type="text" name="target_page_url" placeholder="/jobs or /companies" value="/jobs" class="form-control nh-w-100 nh-br-8">
            </div>
            <div>
                <label for="kwMonthlyVol" class="nh-d-block nh-fs-125 nh-fw-600 nh-mb-6">Est. Monthly Volume</label>
                <input id="kwMonthlyVol" type="number" name="monthly_volume" placeholder="e.g. 15000" value="5000" class="form-control nh-w-100 nh-br-8">
            </div>
            <div>
                <label for="kwDifficulty" class="nh-d-block nh-fs-125 nh-fw-600 nh-mb-6">Difficulty (0-100)</label>
                <input id="kwDifficulty" type="number" name="difficulty" min="0" max="100" placeholder="e.g. 40" value="35" class="form-control nh-w-100 nh-br-8">
            </div>
            <div>
                <label for="kwCurrentRank" class="nh-d-block nh-fs-125 nh-fw-600 nh-mb-6">Initial Rank</label>
                <input id="kwCurrentRank" type="text" name="current_rank" placeholder="e.g. #4 or Awaiting" value="Awaiting SERP Update" class="form-control nh-w-100 nh-br-8">
            </div>
        </div>

        <button type="submit" class="btn btn-primary" style="padding:10px 22px; font-weight:700; border-radius:8px;">
            <i class="fas fa-save"></i> Save Keyword Target
        </button>
    </form>
</div>

<script nonce="<?= cspNonce() ?>">
(function() {
    var btn = document.getElementById('btnTrackNewKeyword');
    if (btn) {
        btn.addEventListener('click', function() {
            document.getElementById('addKeywordCard')?.scrollIntoView({ behavior: 'smooth' });
        });
    }
})();
</script>
