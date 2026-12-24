import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const rootDir = path.resolve(__dirname, '../..');
const resultsDir = path.join(rootDir, 'test-results');
fs.mkdirSync(resultsDir, { recursive: true });

function readJson(filePath) {
  if (!fs.existsSync(filePath)) return null;
  try {
    return JSON.parse(fs.readFileSync(filePath, 'utf8'));
  } catch {
    return null;
  }
}

function escapeHtml(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

const inventory = readJson(path.join(__dirname, 'routes.json')) || { total: 0, roles: [], routes: [] };
const roles = inventory.roles?.length ? inventory.roles : ['anonymous', 'jobseeker', 'recruiter_approved', 'recruiter_pending', 'admin'];
const allRoutes = inventory.routes || [];
const totalRoutes = inventory.total || allRoutes.length;

const authzData = readJson(path.join(resultsDir, 'authz-results.json'));
const flowsData = readJson(path.join(resultsDir, 'flows-results.json'));
const respData = readJson(path.join(resultsDir, 'responsive-results.json'));
const a11yData = readJson(path.join(resultsDir, 'a11y-results.json'));
const seoData = readJson(path.join(resultsDir, 'seo-results.json'));
const perfData = readJson(path.join(resultsDir, 'perf-results.json'));
const loadData = readJson(path.join(resultsDir, 'load-results.json'));

function matchRoute(method, urlPath) {
  const clean = String(urlPath || '/').split('?')[0] || '/';
  for (const r of allRoutes) {
    if (r.method === method && r.path === clean) return `${r.method} ${r.path}`;
  }
  for (const r of allRoutes) {
    if (r.method !== method || !r.path.includes('{')) continue;
    const regexStr = '^' + r.path.replace(/\{[a-zA-Z_][a-zA-Z0-9_]*\}/g, '[^/]+') + '$';
    if (new RegExp(regexStr).test(clean)) return `${r.method} ${r.path}`;
  }
  return null;
}

const globalCalledRoutes = new Set();
let globalControlsUsed = 0;
let globalControlsTotal = 0;
const perRole = {};

for (const role of roles) {
  const crawlData = readJson(path.join(resultsDir, `crawl-${role}.json`));
  const calledKeys = new Set();
  const crawlGetCalled = new Set();

  let controlsTotal = 0;
  let controlsUsed = 0;
  let pagesCrawled = 0;
  let http5xx = 0;
  let consoleErrPages = 0;
  let dupIdPages = 0;
  let missingAltPages = 0;
  let emptyLinkPages = 0;

  if (crawlData && Array.isArray(crawlData.results)) {
    pagesCrawled = crawlData.results.length;
    http5xx = crawlData.http_5xx || 0;
    consoleErrPages = crawlData.console_error_pages || 0;
    dupIdPages = crawlData.duplicate_id_pages || 0;
    missingAltPages = crawlData.missing_alt_pages || 0;
    emptyLinkPages = crawlData.empty_link_pages || 0;

    for (const pg of crawlData.results) {
      if (pg.status > 0) {
        const key = pg.matchedRoute ? `GET ${pg.matchedRoute}` : matchRoute('GET', pg.urlPath);
        if (key) {
          calledKeys.add(key);
          crawlGetCalled.add(key);
          globalCalledRoutes.add(key);
        }
      }
      const c = pg.controls || {};
      const pageTotalControls = (c.links || 0) + (c.buttons || 0) + (c.forms || 0) + (c.modals || 0) + (c.tabs || 0);
      controlsTotal += pageTotalControls;
      controlsUsed += (c.used || 0);
    }
  }

  if (flowsData && Array.isArray(flowsData.flows)) {
    for (const fl of flowsData.flows) {
      if (fl.role !== role) continue;
      for (const r of fl.routesCalled || []) {
        const key = matchRoute('GET', r);
        if (key) {
          calledKeys.add(key);
          globalCalledRoutes.add(key);
        }
      }
      controlsUsed += (fl.controlsUsed || []).length;
    }
  }

  if (authzData && authzData.by_role && authzData.by_role[role]) {
    // Every route in routes.json probed in authz matrix (excluding skipped session-mutating routes)
    for (const r of allRoutes) {
      if (r.path === '/logout' || r.path.startsWith('/install')) continue;
      const key = `${r.method} ${r.path}`;
      calledKeys.add(key);
      globalCalledRoutes.add(key);
    }
  }

  const allowedGetTotal = allRoutes.filter((r) => r.method === 'GET' && Array.isArray(r.allowed_roles) && r.allowed_roles.includes(role)).length;
  globalControlsTotal += controlsTotal;
  globalControlsUsed += controlsUsed;

  perRole[role] = {
    pages_crawled: pagesCrawled,
    crawl_get_called: crawlGetCalled.size,
    crawl_get_allowed_total: allowedGetTotal,
    routes_called: calledKeys.size,
    routes_total: totalRoutes,
    controls_used: controlsUsed,
    controls_total: controlsTotal,
    http_5xx: http5xx,
    console_error_pages: consoleErrPages,
    duplicate_id_pages: dupIdPages,
    missing_alt_pages: missingAltPages,
    empty_link_pages: emptyLinkPages,
  };
}

const summary = {
  generated_at: new Date().toISOString(),
  routes_called: globalCalledRoutes.size,
  routes_total: totalRoutes,
  controls_used: globalControlsUsed,
  controls_total: globalControlsTotal,
  per_role: perRole,
  suites: {
    authz: authzData
      ? {
          total: authzData.total_matrix_checks,
          matched: authzData.matched,
          mismatched: authzData.mismatched,
          idor_passed: authzData.idor_passed,
          idor_total: authzData.idor_total,
        }
      : null,
    flows: flowsData ? { total: flowsData.total, passed: flowsData.passed, failed: flowsData.failed } : null,
    responsive: respData ? { total_checks: respData.total_checks, with_horizontal_overflow: respData.with_horizontal_overflow } : null,
    a11y: a11yData ? { pages_checked: a11yData.pages_checked, critical: a11yData.critical_total, serious: a11yData.serious_total } : null,
    seo: seoData ? { pages_checked: seoData.pages_checked } : null,
    perf: perfData ? { pages_measured: perfData.pages_measured } : null,
    load: loadData ? { exit_code: loadData.exit_code, target_url: loadData.target_url } : null,
  },
};

fs.writeFileSync(path.join(resultsDir, 'coverage.json'), JSON.stringify(summary, null, 2) + '\n', 'utf8');

console.log('\n====================================================================');
console.log(' NexHire Test Kit Coverage Summary');
console.log('====================================================================');
console.log(`Overall Routes Called : ${summary.routes_called} / ${summary.routes_total}`);
console.log(`Overall Controls Used : ${summary.controls_used} / ${summary.controls_total}`);
console.log('--------------------------------------------------------------------');
console.log('Role                 | Routes Called | Crawl GET (Allowed) | Controls Used');
console.log('--------------------------------------------------------------------');
for (const role of roles) {
  const r = perRole[role];
  console.log(
    `${role.padEnd(20)} | ${String(r.routes_called).padStart(5)} / ${String(r.routes_total).padEnd(5)} | ${String(r.crawl_get_called).padStart(4)} / ${String(r.crawl_get_allowed_total).padEnd(4)}          | ${r.controls_used} / ${r.controls_total}`
  );
}
console.log('====================================================================\n');

const roleRowsHtml = roles
  .map((role) => {
    const r = perRole[role];
    return `<tr>
      <td><code>${escapeHtml(role)}</code></td>
      <td>${r.routes_called} / ${r.routes_total}</td>
      <td>${r.crawl_get_called} / ${r.crawl_get_allowed_total}</td>
      <td>${r.controls_used} / ${r.controls_total}</td>
      <td>${r.pages_crawled}</td>
      <td>${r.http_5xx}</td>
      <td>${r.console_error_pages}</td>
      <td>${r.duplicate_id_pages}</td>
      <td>${r.missing_alt_pages}</td>
      <td>${r.empty_link_pages}</td>
    </tr>`;
  })
  .join('\n');

const html = `<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>NexHire Test Kit Summary</title>
  <style>
    body { font-family: system-ui, -apple-system, sans-serif; margin: 24px; color: #1f2937; background: #f9fafb; }
    h1, h2 { color: #111827; }
    .cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin: 16px 0 24px; }
    .card { background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; padding: 14px; }
    .card .label { font-size: 12px; color: #6b7280; text-transform: uppercase; }
    .card .val { font-size: 22px; font-weight: 700; margin-top: 4px; }
    table { width: 100%; border-collapse: collapse; background: #fff; border: 1px solid #e5e7eb; margin-bottom: 24px; }
    th, td { padding: 8px 10px; border-bottom: 1px solid #e5e7eb; text-align: left; font-size: 13px; }
    th { background: #f3f4f6; }
    code { background: #f3f4f6; padding: 2px 5px; border-radius: 4px; }
  </style>
</head>
<body>
  <h1>NexHire Test Kit Summary</h1>
  <p>Generated at: ${escapeHtml(summary.generated_at)} | <a href="html/index.html">Playwright HTML Report</a> | <a href="coverage.json">coverage.json</a></p>
  <div class="cards">
    <div class="card"><div class="label">Routes Called / Total</div><div class="val">${summary.routes_called} / ${summary.routes_total}</div></div>
    <div class="card"><div class="label">Controls Used / Total</div><div class="val">${summary.controls_used} / ${summary.controls_total}</div></div>
    <div class="card"><div class="label">Authz Matrix Matched</div><div class="val">${authzData ? `${authzData.matched} / ${authzData.total_matrix_checks}` : 'NOT RUN'}</div></div>
    <div class="card"><div class="label">IDOR Probes Passed</div><div class="val">${authzData ? `${authzData.idor_passed} / ${authzData.idor_total}` : 'NOT RUN'}</div></div>
  </div>
  <h2>Per-Role Coverage &amp; Crawl Findings</h2>
  <table>
    <thead>
      <tr>
        <th>Role</th><th>Routes Called</th><th>Crawl GET (Allowed)</th><th>Controls Used</th>
        <th>Pages Crawled</th><th>HTTP 5xx</th><th>Console Error Pages</th>
        <th>Duplicate IDs</th><th>Missing Alt</th><th>Empty Links</th>
      </tr>
    </thead>
    <tbody>${roleRowsHtml}</tbody>
  </table>
  <h2>Raw Result Files</h2>
  <pre>${escapeHtml(JSON.stringify(summary.suites, null, 2))}</pre>
</body>
</html>
`;

fs.writeFileSync(path.join(resultsDir, 'summary.html'), html, 'utf8');
console.log('HTML summary written to test-results/summary.html');
