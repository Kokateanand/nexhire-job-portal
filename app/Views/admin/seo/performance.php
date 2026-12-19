<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-24">
    <div>
        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-6">
            <a href="<?= url('/admin/seo/dashboard') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-fw-500">
                <i class="fas fa-arrow-left"></i> SEO Dashboard
            </a>
            <span class="nh-c-muted nh-fs-12">/</span>
            <span class="nh-fs-13 nh-fw-600 nh-c-primary">Core Web Vitals</span>
        </div>
        <h1 class="dashboard-title" style="font-size:1.85rem; font-weight:800; margin:0 0 6px 0; color:var(--text-primary); display:flex; align-items:center; gap:12px;">
            <i class="fas fa-tachometer-alt nh-c-primary"></i> Website Performance &amp; Core Web Vitals
        </h1>
        <p class="dashboard-subtitle nh-maxw-850" style="margin:0; font-size:14px; color:var(--text-secondary)">
            Measure Google PageSpeed Insights diagnostics and field Core Web Vitals metrics: LCP (loading), INP (interactivity), and CLS (visual stability).
        </p>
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
    <a href="<?= url('/admin/seo/performance') ?>" class="btn btn-sm btn-primary nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-tachometer-alt"></i> PageSpeed &amp; Vitals
    </a>
    <a href="<?= url('/admin/seo/integrations') ?>" class="btn btn-sm btn-outline nh-br-8 nh-fw-600 nh-fs-13">
        <i class="fas fa-plug"></i> API Integrations
    </a>
</div>

<?php if (empty($psiConnected)): ?>
    <!-- API KEY NOT CONFIGURED BANNER -->
    <div class="dashboard-card mb-4" style="padding:22px; border-radius:14px; background:rgba(16, 185, 129, 0.05); border:1.5px solid rgba(16, 185, 129, 0.25); margin-bottom:24px;">
        <div class="nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16">
            <div class="nh-d-flex nh-ai-start nh-gap-16">
                <div style="width:48px; height:48px; border-radius:12px; background:rgba(16, 185, 129, 0.12); color:#10b981; display:flex; align-items:center; justify-content:center; font-size:24px; flex-shrink:0;">
                    <i class="fas fa-tachometer-alt"></i>
                </div>
                <div>
                    <h3 style="margin:0 0 6px 0; font-size:16px; font-weight:800; color:var(--text-primary);">
                        Google PageSpeed Insights API Key (Not Connected)
                    </h3>
                    <p class="nh-maxw-850" style="margin:0 0 12px 0; font-size:13px; color:var(--text-secondary); line-height:1.5">
                        PageSpeed Insights API allows automated Core Web Vitals (LCP, INP, CLS) and Lighthouse lab audits. You can run individual page audits immediately below, or configure a free Google Cloud API key for higher automated query limits (25,000 requests/day).
                    </p>
                    <div class="nh-fs-12 nh-c-muted">
                        <strong>Setup Guide:</strong> 1. Visit Google Cloud Console &rarr; 2. Enable "PageSpeed Insights API" &rarr; 3. Generate API Key &rarr; 4. Save in Integrations.
                    </div>
                </div>
            </div>
            <a href="<?= url('/admin/seo/integrations') ?>" class="btn btn-sm btn-primary nh-br-8 nh-fw-700 nh-ws-nowrap">
                <i class="fas fa-key"></i> Add PageSpeed API Key &rarr;
            </a>
        </div>
    </div>
<?php endif; ?>

<!-- TOP CORE WEB VITALS KPI CARDS -->
<div class="grid grid-5 gap-3 mb-4 nh-mb-24">
    <!-- Performance Score -->
    <div class="dashboard-card nh-p-20 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">Avg Performance</span>
        <div style="font-size:2.2rem; font-weight:900; margin-top:4px; color:<?= ($stats['avg_score'] ?? 0) >= 90 ? '#047857' : (($stats['avg_score'] ?? 0) >= 75 ? '#b45309' : '#b91c1c') ?>;">
            <?= ($stats['avg_score'] !== null) ? (int)$stats['avg_score'] . '<span style="font-size:1.2rem; color:var(--text-muted);">/100</span>' : '<span style="font-size:1.1rem; color:var(--text-muted); font-weight:600;">Not tested</span>' ?>
        </div>
        <span class="nh-fs-115 nh-c-muted">
            <?= ($stats['avg_score'] !== null) ? 'Desktop: ' . (int)$stats['avg_desktop_score'] . ' &bull; Mobile: ' . (int)$stats['avg_mobile_score'] : 'Run audit below' ?>
        </span>
    </div>

    <!-- LCP -->
    <div class="dashboard-card nh-p-20 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">LCP (Loading)</span>
        <div style="font-size:2.2rem; font-weight:900; margin-top:4px; color:<?= ($stats['avg_lcp'] ?? 9999) <= 2500 ? '#047857' : (($stats['avg_lcp'] ?? 9999) <= 4000 ? '#b45309' : '#b91c1c') ?>;">
            <?= ($stats['avg_lcp'] !== null) ? round($stats['avg_lcp'] / 1000, 2) . 's' : '<span style="font-size:1.1rem; color:var(--text-muted); font-weight:600;">Not tested</span>' ?>
        </div>
        <span class="nh-fs-115 nh-c-muted">Target: &lt; 2.5s (Good)</span>
    </div>

    <!-- INP -->
    <div class="dashboard-card nh-p-20 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">INP (Interactivity)</span>
        <div style="font-size:2.2rem; font-weight:900; margin-top:4px; color:<?= ($stats['avg_inp'] ?? 9999) <= 200 ? '#047857' : (($stats['avg_inp'] ?? 9999) <= 500 ? '#b45309' : '#b91c1c') ?>;">
            <?= ($stats['avg_inp'] !== null) ? (int)$stats['avg_inp'] . 'ms' : '<span style="font-size:1.1rem; color:var(--text-muted); font-weight:600;">Not tested</span>' ?>
        </div>
        <span class="nh-fs-115 nh-c-muted">Target: &lt; 200ms (Fast)</span>
    </div>

    <!-- CLS -->
    <div class="dashboard-card nh-p-20 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">CLS (Visual Stability)</span>
        <div style="font-size:2.2rem; font-weight:900; margin-top:4px; color:<?= ($stats['avg_cls'] ?? 1) <= 0.1 ? '#047857' : '#b45309' ?>;">
            <?= ($stats['avg_cls'] !== null) ? e((string)$stats['avg_cls']) : '<span style="font-size:1.1rem; color:var(--text-muted); font-weight:600;">Not tested</span>' ?>
        </div>
        <span class="nh-fs-115 nh-c-muted">Target: &lt; 0.1 (Zero Shift)</span>
    </div>

    <!-- TTFB -->
    <div class="dashboard-card nh-p-20 nh-br-12 nh-b-border nh-bg-card">
        <span class="nh-fs-12 nh-fw-700 nh-c-sec nh-tt-upper nh-ls-05">TTFB (Server Latency)</span>
        <div style="font-size:2.2rem; font-weight:900; margin-top:4px; color:<?= ($stats['avg_ttfb'] ?? 9999) <= 600 ? '#047857' : '#b45309' ?>;">
            <?= ($stats['avg_ttfb'] !== null) ? (int)$stats['avg_ttfb'] . 'ms' : '<span style="font-size:1.1rem; color:var(--text-muted); font-weight:600;">Not tested</span>' ?>
        </div>
        <span class="nh-fs-115 nh-c-muted">Target: &lt; 800ms</span>
    </div>
</div>

<!-- TEST URL CONTROLLER CARD -->
<div class="dashboard-card mb-4" style="padding:22px; border-radius:14px; margin-bottom:24px;">
    <h3 style="margin:0 0 10px 0; font-size:16px; font-weight:700; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
        <i class="fas fa-play-circle nh-c-primary"></i> Audit Any Portal Page Performance
    </h3>
    <p style="margin:0 0 16px 0; font-size:13px; color:var(--text-secondary);">
        Simulate Google Lighthouse diagnostics across mobile and desktop devices.
    </p>

    <form action="<?= url('/admin/seo/performance/run') ?>" method="POST" class="nh-d-flex nh-gap-12 nh-ai-center nh-flex-wrap nh-m-0">
        <?= csrf_field() ?>

        <div class="nh-flex-min-280">
            <label for="perfAuditUrl" class="sr-only">Target Page URL</label>
            <input id="perfAuditUrl" type="text" name="url" value="<?= e(url('/')) ?>" placeholder="e.g. /jobs or full https:// URL" class="form-control" style="width:100%; height:44px; border-radius:8px; padding:0 14px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-primary);">
        </div>

        <div class="nh-minw-140">
            <label for="perfAuditDevice" class="sr-only">Test Device Profile</label>
            <select id="perfAuditDevice" name="device" class="form-control" style="width:100%; height:44px; border-radius:8px; padding:0 14px; border:1px solid var(--border-color); background:var(--bg-main); color:var(--text-primary);">
                <option value="mobile">Mobile (Moto G4)</option>
                <option value="desktop">Desktop (Broadband)</option>
            </select>
        </div>

        <button type="submit" class="btn btn-primary" style="height:44px; padding:0 22px; border-radius:8px; font-weight:700;">
            <i class="fas fa-bolt"></i> Run Performance Audit
        </button>
    </form>
</div>

<!-- RECENT AUDITS TABLE -->
<div class="dashboard-card nh-p-0 nh-br-14 nh-ov-hidden">
    <div style="padding:18px 22px; border-bottom:1px solid var(--border-color);">
        <h3 class="nh-m-0 nh-fs-16 nh-fw-700 nh-c-text">
            <i class="fas fa-history nh-c-primary nh-mr-8"></i> Performance Test History &amp; Diagnostics
        </h3>
    </div>

    <div class="table-responsive">
        <table class="data-table nh-w-100 nh-b-collapse nh-fs-13">
            <thead>
                <tr class="nh-bg-main nh-bb-border nh-ta-left nh-c-sec nh-tt-upper nh-fs-12">
                    <th scope="col" style="padding:12px 18px;">URL / Page</th>
                    <th scope="col" class="nh-p-12-14">Device</th>
                    <th scope="col" class="nh-p-12-14">Score</th>
                    <th scope="col" class="nh-p-12-14">LCP</th>
                    <th scope="col" class="nh-p-12-14">INP</th>
                    <th scope="col" class="nh-p-12-14">CLS</th>
                    <th scope="col" class="nh-p-12-14">TTFB</th>
                    <th scope="col" style="padding:12px 18px; text-align:right;">Tested At</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recentAudits)): ?>
                    <tr>
                        <td colspan="8" class="nh-ta-center nh-p-32 nh-c-muted">
                            No performance audits recorded yet. Run a test using the form above!
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recentAudits as $a): ?>
                        <tr class="nh-bb-border">
                            <td class="nh-maxw-260" style="padding:12px 18px">
                                <div style="font-weight:600; color:var(--text-primary); word-break:break-all;">
                                    <?= e($a['url']) ?>
                                </div>
                            </td>
                            <td class="nh-p-12-14">
                                <span class="badge <?= $a['device'] === 'mobile' ? 'badge-info' : 'badge-primary' ?>" style="font-size:11px; text-transform:capitalize;">
                                    <i class="fas <?= $a['device'] === 'mobile' ? 'fa-mobile-alt' : 'fa-desktop' ?>"></i> <?= e($a['device']) ?>
                                </span>
                            </td>
                            <td class="nh-p-12-14">
                                <strong style="font-size:14px; color:<?= $a['performance_score'] >= 90 ? '#047857' : ($a['performance_score'] >= 75 ? '#b45309' : '#b91c1c') ?>;">
                                    <?= (int)$a['performance_score'] ?>/100
                                </strong>
                            </td>
                            <td class="nh-p-12-14">
                                <?php if ($a['lcp_ms'] !== null): ?>
                                    <span style="font-weight:600; color:<?= $a['lcp_ms'] <= 2500 ? '#047857' : ($a['lcp_ms'] <= 4000 ? '#b45309' : '#b91c1c') ?>;">
                                        <?= round($a['lcp_ms'] / 1000, 2) ?>s
                                    </span>
                                <?php else: ?>
                                    <span class="nh-c-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td style="padding:12px 14px; font-weight:600; color:<?= ($a['inp_ms'] !== null && $a['inp_ms'] <= 200) ? '#047857' : ($a['inp_ms'] !== null ? '#b45309' : 'var(--text-muted)') ?>;">
                                <?= $a['inp_ms'] !== null ? (int)$a['inp_ms'] . 'ms' : '—' ?>
                            </td>
                            <td style="padding:12px 14px; color:<?= ($a['cls'] !== null && $a['cls'] <= 0.1) ? '#047857' : ($a['cls'] !== null ? '#b45309' : 'var(--text-muted)') ?>; font-weight:600;">
                                <?= $a['cls'] !== null ? e($a['cls']) : '—' ?>
                            </td>
                            <td class="nh-p-12-14 nh-c-sec">
                                <?= $a['ttfb_ms'] !== null ? (int)$a['ttfb_ms'] . 'ms' : '—' ?>
                            </td>
                            <td style="padding:12px 18px; text-align:right; color:var(--text-muted); font-size:12px; white-space:nowrap;">
                                <?= e(formatDateTime((string)$a['tested_at'])) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
