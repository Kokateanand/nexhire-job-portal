import fs from 'node:fs';
import path from 'node:path';

const rootDir = path.resolve(path.dirname(new URL(import.meta.url).pathname.replace(/^\/([A-Za-z]:)/, '$1')), '../../..');
const staticMapPath = path.join(rootDir, 'test-results', 'atlas', 'static-map.json');
const browserPath = path.join(rootDir, 'test-results', 'atlas', 'browser-recordings.json');
const qaDir = path.join(rootDir, 'qa-report');

if (!fs.existsSync(staticMapPath) || !fs.existsSync(browserPath)) {
  console.error('Missing static-map.json or browser-recordings.json. Run export_atlas_metadata.php and atlas-recorder.spec.ts first.');
  process.exit(1);
}

const staticMap = JSON.parse(fs.readFileSync(staticMapPath, 'utf8'));
const browserData = JSON.parse(fs.readFileSync(browserPath, 'utf8'));

function compileRouteRegex(routePath) {
  const escaped = routePath
    .replace(/[.+?^${}()|[\]\\]/g, (ch) => (ch === '{' || ch === '}' ? ch : `\\${ch}`))
    .replace(/\\\{[a-zA-Z_][a-zA-Z0-9_]*\\\}/g, '[^/]+')
    .replace(/\{[a-zA-Z_][a-zA-Z0-9_]*\}/g, '[^/]+');
  return new RegExp(`^${escaped}$`);
}

const compiledRoutes = staticMap.routes.map((r, idx) => ({
  idx,
  ...r,
  regex: compileRouteRegex(r.path),
  hasParams: r.path.includes('{'),
}));

function matchRoute(method, pathname) {
  const cleanPath = (pathname || '/').replace(/\/+$/, '') || '/';
  const upperMethod = (method || 'GET').toUpperCase();

  // Exact match first
  for (const r of compiledRoutes) {
    if (r.method === upperMethod && r.path === cleanPath) return r;
  }
  // Parameterized match
  for (const r of compiledRoutes) {
    if (r.method === upperMethod && r.hasParams && r.regex.test(cleanPath)) return r;
  }
  return null;
}

const routeHits = new Map();
for (const r of compiledRoutes) {
  routeHits.set(`${r.method} ${r.path}`, {
    networkHits: [],
    formHits: [],
    statuses: new Set(),
    rolesHit: new Set(),
  });
}

const unmatchedRequests = [];
const failedRequests = [];

for (const req of browserData.requests) {
  const matched = matchRoute(req.method, req.pathname);
  if (!matched) {
    if (req.status >= 400 || req.triggerType !== 'auto_poll') {
      unmatchedRequests.push(req);
    }
    continue;
  }
  const key = `${matched.method} ${matched.path}`;
  const bucket = routeHits.get(key);
  bucket.rolesHit.add(req.role);
  if (req.resourceType === 'form_declared') {
    bucket.formHits.push({
      role: req.role,
      screen: req.sourceScreen,
      label: req.triggerLabel,
    });
  } else {
    bucket.networkHits.push({
      role: req.role,
      screen: req.sourceScreen,
      triggerType: req.triggerType,
      label: req.triggerLabel,
      status: req.status,
    });
    if (req.status > 0) {
      bucket.statuses.add(req.status);
    }
    if (req.status === 404 || req.status === 405 || req.status >= 500) {
      failedRequests.push({
        route: key,
        role: req.role,
        screen: req.sourceScreen,
        status: req.status,
        triggerLabel: req.triggerLabel,
        pathname: req.pathname,
      });
    }
  }
}

function classifyUnhitBackendRoute(r) {
  const p = r.path;
  if (p.startsWith('/webhook/') || p.startsWith('/api/v1/webhook/')) {
    return { category: 'webhook', reason: 'Inbound cryptographic payment/integration webhook' };
  }
  if (p.startsWith('/cron/') || p.startsWith('/api/cron/') || p.startsWith('/api/scrapers/') || p.startsWith('/api/v1/scrapers/')) {
    return { category: 'cron_or_scraper_api', reason: 'Token-authenticated cron or external scraper trigger' };
  }
  if (p.startsWith('/api/v1/') && (p.startsWith('/api/v1/auth/') || p.startsWith('/api/v1/jobs') || p.startsWith('/api/v1/applications') || p === '/api/v1/ping' || p === '/api/v1/stats')) {
    return { category: 'api_v1_headless', reason: 'Versioned REST API v1 endpoint for mobile/CLI/Bearer clients' };
  }
  if (p.startsWith('/install')) {
    return { category: 'installer', reason: 'First-run installer route (disabled with 404 on installed environment)' };
  }
  if (
    p.startsWith('/jobseeker')
    || p === '/privacy' || p === '/terms' || p === '/cookies' || p === '/faq' || p === '/help'
    || p === '/blog' || p.startsWith('/blog/') || p.startsWith('/company/') || p === '/job/{slug}'
    || p === '/jobs/id/{id}' || p === '/jobs/search' || p === '/sitemap' || p === '/manifest.json'
    || p.startsWith('/tools/pdf-compressor') || p.startsWith('/tools/image-compressor')
    || p.startsWith('/tools/ats-checker') || p.startsWith('/tools/interview-practice')
    || p === '/admin/login' || p === '/seeker/login' || p === '/recruiter/login'
    || p === '/admin/blog' || p === '/admin/billing' || p === '/admin/data-transfer'
    || p === '/admin/reports/download' || p === '/resume-builder'
    || p === '/secure-document/documents/{folder}/{filename}' || p === '/files/signed-download' || p === '/storage/signed'
  ) {
    return { category: 'legacy_alias_or_redirect', reason: 'Legacy compatibility alias or SEO redirect route' };
  }
  if (
    p === '/csp-report'
    || p.includes('phonepe-return')
    || p === '/api/realtime/stream'
    || p === '/api/realtime/sync'
    || p.startsWith('/api/push/')
    || p === '/BingSiteAuth.xml'
    || p === '/google{hash}.html'
    || p === '/.well-known/llms.txt'
    || p === '/robots.txt'
    || p === '/llms.txt'
    || p.startsWith('/sitemap')
    || p === '/site.webmanifest'
  ) {
    return { category: 'infra_callback_or_crawler', reason: 'Browser policy report, gateway callback, SSE/push, or crawler/SEO endpoint' };
  }
  return { category: 'missing_ui_or_dead', reason: 'Not triggered by any visited UI control or rendered form — inspect: build UI, prove dynamic JS trigger, or delete' };
}

const backendWithoutUi = [];
const triggeredRoutes = [];

for (const r of compiledRoutes) {
  const key = `${r.method} ${r.path}`;
  const hit = routeHits.get(key);
  const hasNetwork = hit.networkHits.length > 0;
  const hasForm = hit.formHits.length > 0;
  if (hasNetwork || hasForm) {
    triggeredRoutes.push({
      key,
      flow: r.flow,
      networkCount: hit.networkHits.length,
      formCount: hit.formHits.length,
      statuses: Array.from(hit.statuses),
      roles: Array.from(hit.rolesHit),
    });
  } else {
    const cls = classifyUnhitBackendRoute(r);
    backendWithoutUi.push({
      method: r.method,
      path: r.path,
      flow: r.flow,
      controller: `${r.controller}::${r.action}`,
      source: r.source,
      auth_level: r.auth_level,
      category: cls.category,
      reason: cls.reason,
    });
  }
}

// Visit errors, duplicate IDs, dead controls
const duplicateIdScreens = [];
const consoleErrorScreens = [];
const pageErrorScreens = [];
const badStatusVisits = [];
const visitedViews = new Set();

for (const v of browserData.visits) {
  if (v.duplicateIds && v.duplicateIds.length > 0) {
    duplicateIdScreens.push({ role: v.role, screen: v.urlPath, duplicateIds: v.duplicateIds });
  }
  if (v.consoleErrors && v.consoleErrors.length > 0) {
    consoleErrorScreens.push({ role: v.role, screen: v.urlPath, errors: v.consoleErrors });
  }
  if (v.pageErrors && v.pageErrors.length > 0) {
    pageErrorScreens.push({ role: v.role, screen: v.urlPath, errors: v.pageErrors });
  }
  if (v.status >= 400 || v.status === 0) {
    badStatusVisits.push({ role: v.role, screen: v.urlPath, status: v.status });
  }
  const matched = matchRoute('GET', v.urlPath.split('?')[0]);
  if (matched && matched.views) {
    for (const vw of matched.views) {
      if (vw.file) visitedViews.add(vw.file);
    }
  }
}

const orphanScreens = staticMap.views.filter((vw) => {
  if (vw.kind !== 'screen') return vw.is_orphan;
  return !visitedViews.has(vw.file);
});

// Group ordered steps by Flow F01..F18
const flowGroups = {};
for (let i = 1; i <= 18; i++) {
  flowGroups[`F${String(i).padStart(2, '0')}`] = [];
}
for (const r of compiledRoutes) {
  const key = `${r.method} ${r.path}`;
  const hit = routeHits.get(key);
  const triggerList = [
    ...hit.networkHits.map((h) => `[${h.role}] ${h.screen} -> ${h.triggerType}: ${h.label} (${h.status})`),
    ...hit.formHits.map((f) => `[${f.role}] ${f.screen} -> form: ${f.label}`),
  ];
  const uniqueTriggers = Array.from(new Set(triggerList)).slice(0, 3);
  flowGroups[r.flow].push({
    method: r.method,
    path: r.path,
    screens: r.views.map((v) => v.file || v.name),
    controls: uniqueTriggers,
    controller: `${r.controller}::${r.action}`,
    source: r.source,
    db_writes: r.db_writes,
    side_effects: r.side_effects,
    next_screens: r.redirects,
    hit_by_ui: hit.networkHits.length > 0 || hit.formHits.length > 0,
  });
}

// Sort each flow: GET screens first, then POST/PUT/DELETE, then APIs
for (const fId of Object.keys(flowGroups)) {
  flowGroups[fId].sort((a, b) => {
    const score = (x) => (x.path.startsWith('/api/') ? 2 : x.method === 'GET' ? 0 : 1);
    return score(a) - score(b) || a.path.localeCompare(b.path);
  });
}

const actionNeededBackend = backendWithoutUi.filter((x) => x.category === 'missing_ui_or_dead');
const atlasJson = {
  generated_at: new Date().toISOString(),
  summary: {
    total_routes: staticMap.total_routes,
    total_views: staticMap.total_views,
    triggered_routes_count: triggeredRoutes.length,
    backend_without_ui_total: backendWithoutUi.length,
    backend_without_ui_action_needed: actionNeededBackend.length,
    dead_controls_count: browserData.dead_controls.length,
    failed_click_requests_count: failedRequests.length,
    bad_status_visits_count: badStatusVisits.length,
    duplicate_id_screens_count: duplicateIdScreens.length,
    console_error_screens_count: consoleErrorScreens.length,
    page_error_screens_count: pageErrorScreens.length,
    orphan_screens_count: orphanScreens.length,
  },
  backend_without_ui: backendWithoutUi,
  ui_without_backend: {
    dead_controls: browserData.dead_controls,
    failed_requests: failedRequests,
    bad_status_visits: badStatusVisits,
    unmatched_requests: unmatchedRequests,
    duplicate_id_screens: duplicateIdScreens,
    console_error_screens: consoleErrorScreens,
    page_error_screens: pageErrorScreens,
  },
  orphan_screens: orphanScreens,
  flows: flowGroups,
};

fs.mkdirSync(qaDir, { recursive: true });
fs.writeFileSync(path.join(qaDir, 'flow-atlas.json'), JSON.stringify(atlasJson, null, 2) + '\n', 'utf8');

// Generate flow-atlas.md
const md = [];
md.push('# NexHire Live-Browser Flow Atlas');
md.push('');
md.push(`Generated: ${atlasJson.generated_at}`);
md.push('');
md.push('## Summary');
md.push('');
md.push('| Metric | Count |');
md.push('|---|---:|');
md.push(`| Total registered routes | ${atlasJson.summary.total_routes} |`);
md.push(`| Routes hit via UI navigation/clicks/forms | ${atlasJson.summary.triggered_routes_count} |`);
md.push(`| Backend without UI (total) | ${atlasJson.summary.backend_without_ui_total} |`);
md.push(`| Backend without UI (action needed / verify JS) | ${atlasJson.summary.backend_without_ui_action_needed} |`);
md.push(`| UI dead controls | ${atlasJson.summary.dead_controls_count} |`);
md.push(`| UI clicks returning 404/405/5xx | ${atlasJson.summary.failed_click_requests_count} |`);
md.push(`| Visited screens returning >=400 or 0 | ${atlasJson.summary.bad_status_visits_count} |`);
md.push(`| Screens with duplicate HTML IDs | ${atlasJson.summary.duplicate_id_screens_count} |`);
md.push(`| Screens with JS console/page errors | ${consoleErrorScreens.length} / ${pageErrorScreens.length} |`);
md.push(`| Orphan screens / unvisited screen views | ${atlasJson.summary.orphan_screens_count} |`);
md.push('');

md.push('## (i) Backend Without UI — Action Needed');
md.push('');
md.push('| Flow | Method | Path | Controller::Method | Auth | Source |');
md.push('|---|---|---|---|---|---|');
for (const item of actionNeededBackend) {
  md.push(`| ${item.flow} | \`${item.method}\` | \`${item.path}\` | \`${item.controller}\` | \`${item.auth_level}\` | \`${item.source}\` |`);
}
md.push('');

md.push('## (i-b) Backend Without UI — Classified Headless / Aliases / Infra');
md.push('');
md.push('| Category | Count | Reason |');
md.push('|---|---:|---|');
const catCounts = {};
for (const item of backendWithoutUi) {
  if (item.category === 'missing_ui_or_dead') continue;
  if (!catCounts[item.category]) catCounts[item.category] = { count: 0, reason: item.reason };
  catCounts[item.category].count++;
}
for (const [cat, info] of Object.entries(catCounts)) {
  md.push(`| \`${cat}\` | ${info.count} | ${info.reason} |`);
}
md.push('');
md.push('<details><summary>Full headless/alias/infra route list</summary>');
md.push('');
md.push('| Category | Method | Path | Flow | Reason |');
md.push('|---|---|---|---|---|');
for (const item of backendWithoutUi.filter((x) => x.category !== 'missing_ui_or_dead')) {
  md.push(`| \`${item.category}\` | \`${item.method}\` | \`${item.path}\` | ${item.flow} | ${item.reason} |`);
}
md.push('');
md.push('</details>');
md.push('');

md.push('## (ii) UI Without Backend & DOM/Runtime Issues');
md.push('');
md.push('### Dead Controls');
md.push('');
if (browserData.dead_controls.length === 0) {
  md.push('None detected.');
} else {
  md.push('| Role | Screen | Tag | ID | Text | Reason |');
  md.push('|---|---|---|---|---|---|');
  for (const dc of browserData.dead_controls) {
    md.push(`| ${dc.role} | \`${dc.screen}\` | \`${dc.tag}\` | \`${dc.id}\` | ${dc.text.replace(/\|/g, '/')} | \`${dc.reason}\` |`);
  }
}
md.push('');

md.push('### Failed Click/Navigation Requests (404 / 405 / 5xx)');
md.push('');
if (failedRequests.length === 0 && badStatusVisits.length === 0) {
  md.push('None detected.');
} else {
  md.push('| Role | Screen | Method/Route | Status | Trigger |');
  md.push('|---|---|---|---|---|');
  for (const fr of failedRequests) {
    md.push(`| ${fr.role} | \`${fr.screen}\` | \`${fr.route}\` (\`${fr.pathname}\`) | ${fr.status} | ${fr.triggerLabel} |`);
  }
  for (const bv of badStatusVisits) {
    md.push(`| ${bv.role} | \`${bv.screen}\` | GET | ${bv.status} | navigation |`);
  }
}
md.push('');

md.push('### Duplicate HTML IDs');
md.push('');
if (duplicateIdScreens.length === 0) {
  md.push('None detected.');
} else {
  md.push('| Role | Screen | Duplicate IDs |');
  md.push('|---|---|---|');
  for (const d of duplicateIdScreens) {
    const ids = d.duplicateIds.map((x) => `${x.id} (x${x.count})`).join(', ');
    md.push(`| ${d.role} | \`${d.screen}\` | \`${ids}\` |`);
  }
}
md.push('');

md.push('### Console & Page JS Errors');
md.push('');
if (consoleErrorScreens.length === 0 && pageErrorScreens.length === 0) {
  md.push('None detected.');
} else {
  for (const ce of consoleErrorScreens) {
    md.push(`- **Console [${ce.role}]** \`${ce.screen}\`: ${ce.errors.join(' ; ')}`);
  }
  for (const pe of pageErrorScreens) {
    md.push(`- **PageError [${pe.role}]** \`${pe.screen}\`: ${pe.errors.join(' ; ')}`);
  }
}
md.push('');

md.push('## (iii) Orphan Screens & Unvisited Views');
md.push('');
if (orphanScreens.length === 0) {
  md.push('None detected.');
} else {
  md.push('| View File | Kind | Bound Routes | Referenced By Code |');
  md.push('|---|---|---|---|');
  for (const vw of orphanScreens) {
    md.push(`| \`${vw.file}\` | ${vw.kind} | ${vw.rendered_by_routes.map((x) => `\`${x}\``).join(', ') || 'None'} | ${vw.referenced_by_code.slice(0, 3).join(', ') || 'None'} |`);
  }
}
md.push('');

md.push('## (iv) Ordered Steps Per Flow (`F01`–`F18`)');
md.push('');
for (const [fId, steps] of Object.entries(flowGroups)) {
  const hitCnt = steps.filter((s) => s.hit_by_ui).length;
  md.push(`### ${fId} (${hitCnt}/${steps.length} routes triggered in UI)`);
  md.push('');
  md.push('| # | Screen | Control / UI Trigger | Route | Controller::Method | DB Writes | Notifications / Side Effects | Next Screen / Redirect |');
  md.push('|---:|---|---|---|---|---|---|---|');
  steps.forEach((s, idx) => {
    const scr = s.screens.join(', ') || (s.method === 'GET' ? '(redirect/API)' : '(action)');
    const ctrl = s.controls.join('<br>') || (s.hit_by_ui ? 'UI hit' : '**NONE (Backend only)**');
    const writes = s.db_writes.join(', ') || '-';
    const fx = s.side_effects.join(', ') || '-';
    const next = s.next_screens.join(', ') || '-';
    md.push(`| ${idx + 1} | ${scr} | ${ctrl.replace(/\|/g, '/')} | \`${s.method} ${s.path}\` | \`${s.controller}\` | ${writes} | ${fx} | ${next} |`);
  });
  md.push('');
}

fs.writeFileSync(path.join(qaDir, 'flow-atlas.md'), md.join('\n') + '\n', 'utf8');
console.log('FLOW ATLAS WRITTEN:', JSON.stringify(atlasJson.summary, null, 2));
