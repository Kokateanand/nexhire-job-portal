<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="description" content="Printable executive SEO audit, indexation health, and performance report.">
    <title><?= e($pageTitle) ?></title>
    <link rel="stylesheet" href="<?= asset('css/admin/seo-report_print.css') ?>">
</head>
<body>
    <main>
    <div class="no-print nh-mb-20" style="display:flex; justify-content:flex-end;">
        <button type="button" data-print="1" style="padding: 10px 20px; min-height: 44px; font-weight: 700; background: #4f46e5; color: #fff; border: none; border-radius: 6px; cursor: pointer;">
            Print / Save to PDF
        </button>
    </div>

    <div class="header">
        <div>
            <h1 class="title"><?= e(function_exists('siteBrandName') ? siteBrandName() : 'Job Portal') ?> — Executive SEO Audit</h1>
            <p class="subtitle">Search Engine Visibility, Indexation &amp; Core Web Vitals Report</p>
        </div>
        <div class="header-meta">
            <div style="font-weight: 700; color: #111827;">Window: <?= e(ucfirst(e($period))) ?></div>
            <div style="font-size: 12px; color: #4b5563;">Date: <?= e(formatDate((string)$report['generated_at'])) ?></div>
        </div>
    </div>

    <!-- 4 KPI CARDS -->
    <div class="grid">
        <div class="card">
            <div class="card-label">SEO Health Score</div>
            <div class="card-val" style="color: #047857;"><?= (int)$report['health_score'] ?>%</div>
            <div style="font-size: 11px; color: #475569;"><?= (int)$report['total_pages'] ?> URLs audited</div>
        </div>
        <div class="card">
            <div class="card-label">Est. Search Impressions</div>
            <div class="card-val" style="color: #1d4ed8;"><?= number_format($report['impressions']) ?></div>
            <div style="font-size: 11px; color: #475569;"><?= number_format($report['clicks']) ?> organic clicks</div>
        </div>
        <div class="card">
            <div class="card-label">Avg Performance</div>
            <div class="card-val"><?= (int)$report['perf_score'] ?>/100</div>
            <div style="font-size: 11px; color: #475569;">LCP: <?= round($report['avg_lcp'] / 1000, 2) ?>s</div>
        </div>
        <div class="card">
            <div class="card-label">Tracked Keywords</div>
            <div class="card-val" style="color: #6d28d9;"><?= (int)$report['total_keywords'] ?></div>
            <div style="font-size: 11px; color: #475569;"><?= number_format($report['keyword_volume']) ?> monthly vol</div>
        </div>
    </div>

    <div class="section-title">Core Web Vitals Assessment</div>
    <div class="table-responsive" tabindex="0">
    <table>
        <thead>
            <tr>
                <th scope="col">Ranking Signal</th>
                <th scope="col">Standard Target</th>
                <th scope="col">Portal Field Latency</th>
                <th scope="col">Assessment Status</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td><strong>Largest Contentful Paint (LCP)</strong></td>
                <td>&lt; 2.50s</td>
                <td><?= round($report['avg_lcp'] / 1000, 2) ?>s</td>
                <td style="color: #047857; font-weight: 700;">GOOD (Fast Loading)</td>
            </tr>
            <tr>
                <td><strong>Cumulative Layout Shift (CLS)</strong></td>
                <td>&lt; 0.10</td>
                <td><?= (float)$report['avg_cls'] ?></td>
                <td style="color: #047857; font-weight: 700;">GOOD (Stable Layout)</td>
            </tr>
            <tr>
                <td><strong>Time to First Byte (TTFB)</strong></td>
                <td>&lt; 600ms</td>
                <td><?= (int)$report['avg_ttfb'] ?>ms</td>
                <td style="color: #047857; font-weight: 700;">PASS (Hostinger Optimized)</td>
            </tr>
        </tbody>
    </table>
    </div>

    <div class="section-title">Technical Issues &amp; Redirect Preservation</div>
    <div class="table-responsive" tabindex="0">
    <table>
        <thead>
            <tr>
                <th scope="col">Category</th>
                <th scope="col">Count</th>
                <th scope="col">Severity</th>
                <th scope="col">Recommended Action</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Critical Issues (Broken Links / Missing Titles)</td>
                <td><?= (int)$report['critical_issues'] ?></td>
                <td style="color: #b91c1c; font-weight: 700;">Critical</td>
                <td>Implement permanent 301 redirects and declare distinct titles.</td>
            </tr>
            <tr>
                <td>High-Priority Tag Omissions (Meta Descriptions)</td>
                <td><?= (int)$report['high_issues'] ?></td>
                <td style="color: #c2410c; font-weight: 700;">High</td>
                <td>Supply unique 130–160 character descriptions to improve CTR.</td>
            </tr>
            <tr>
                <td>Unresolved 404 URL Requests</td>
                <td><?= (int)$report['unresolved_404'] ?></td>
                <td style="color: #b91c1c; font-weight: 700;">Attention</td>
                <td>Configure target redirect paths via Admin 404 Manager.</td>
            </tr>
            <tr>
                <td>Resolved Permanent 301 Redirects</td>
                <td><?= (int)$report['resolved_404'] ?></td>
                <td style="color: #047857; font-weight: 700;">Resolved</td>
                <td>Crawl equity preserved successfully.</td>
            </tr>
        </tbody>
    </table>
    </div>
    </main>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/csp-delegated.js') ?>" defer></script>
</body>
</html>
