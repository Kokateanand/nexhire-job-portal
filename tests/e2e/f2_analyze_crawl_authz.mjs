import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const resultsDir = path.resolve(__dirname, '../../test-results');

const roles = ['anonymous', 'jobseeker', 'recruiter_approved', 'recruiter_pending', 'admin'];
const crawlFindings = {};

for (const role of roles) {
  const file = path.join(resultsDir, `crawl-${role}.json`);
  if (!fs.existsSync(file)) continue;
  const data = JSON.parse(fs.readFileSync(file, 'utf8'));

  const http4xx5xx = [];
  const consoleErrorPages = [];
  const pageErrorPages = [];
  const failedReqPages = [];
  const dupIdPages = [];
  const missingAltPages = [];
  const emptyLinkPages = [];
  const mixedContentPages = [];

  for (const r of data.results || []) {
    if (r.status >= 400) {
      http4xx5xx.push({ urlPath: r.urlPath, status: r.status, matchedRoute: r.matchedRoute });
    }
    if ((r.consoleErrors || []).length > 0) {
      consoleErrorPages.push({ urlPath: r.urlPath, status: r.status, errors: r.consoleErrors.slice(0, 5) });
    }
    if ((r.pageErrors || []).length > 0) {
      pageErrorPages.push({ urlPath: r.urlPath, status: r.status, errors: r.pageErrors.slice(0, 5) });
    }
    if ((r.failedRequests || []).length > 0) {
      failedReqPages.push({ urlPath: r.urlPath, status: r.status, failed: r.failedRequests.slice(0, 5) });
    }
    if ((r.duplicateIds || []).length > 0) {
      dupIdPages.push({ urlPath: r.urlPath, duplicateIds: r.duplicateIds });
    }
    if ((r.missingAlt || []).length > 0) {
      missingAltPages.push({ urlPath: r.urlPath, missingAlt: r.missingAlt });
    }
    if ((r.emptyLinks || []).length > 0) {
      emptyLinkPages.push({ urlPath: r.urlPath, emptyLinks: r.emptyLinks });
    }
    if ((r.mixedContent || []).length > 0) {
      mixedContentPages.push({ urlPath: r.urlPath, mixedContent: r.mixedContent });
    }
  }

  crawlFindings[role] = {
    pages_crawled: data.pages_crawled,
    http_4xx_5xx_count: http4xx5xx.length,
    http_4xx_5xx: http4xx5xx,
    console_error_pages_count: consoleErrorPages.length,
    console_error_pages: consoleErrorPages.slice(0, 20),
    page_error_pages_count: pageErrorPages.length,
    page_error_pages: pageErrorPages,
    failed_req_pages_count: failedReqPages.length,
    failed_req_pages: failedReqPages.slice(0, 20),
    dup_id_pages_count: dupIdPages.length,
    dup_id_pages: dupIdPages,
    missing_alt_pages_count: missingAltPages.length,
    missing_alt_pages: missingAltPages,
    empty_link_pages_count: emptyLinkPages.length,
    empty_link_samples: emptyLinkPages.slice(0, 10),
    mixed_content_pages_count: mixedContentPages.length,
  };

  console.log(`\n[${role}] pages=${data.pages_crawled} 4xx/5xx=${http4xx5xx.length} consoleErr=${consoleErrorPages.length} pageErr=${pageErrorPages.length} dupIds=${dupIdPages.length} missingAlt=${missingAltPages.length} emptyLinks=${emptyLinkPages.length}`);
  for (const h of http4xx5xx) {
    console.log(`  HTTP ${h.status}: ${h.urlPath}`);
  }
  for (const c of consoleErrorPages.slice(0, 5)) {
    console.log(`  CONSOLE (${c.urlPath}): ${c.errors[0]}`);
  }
  if (emptyLinkPages.length > 0) {
    const uniqueEmpty = new Map();
    for (const ep of emptyLinkPages) {
      for (const el of ep.emptyLinks) {
        const key = `${el.href}|${el.text}`;
        if (!uniqueEmpty.has(key)) uniqueEmpty.set(key, { page: ep.urlPath, ...el, occurrences: 0 });
        uniqueEmpty.get(key).occurrences++;
      }
    }
    console.log(`  UNIQUE EMPTY LINKS (${uniqueEmpty.size}):`, JSON.stringify(Array.from(uniqueEmpty.values()).slice(0, 10)));
  }
}

const authzPath = path.join(resultsDir, 'authz-results.json');
let authzSummary = null;
if (fs.existsSync(authzPath)) {
  const authz = JSON.parse(fs.readFileSync(authzPath, 'utf8'));
  const grouped = {};
  for (const m of authz.mismatches || []) {
    const key = `${m.method} ${m.path} (${m.authLevel})`;
    if (!grouped[key]) grouped[key] = [];
    grouped[key].push(`${m.role}: expected=${m.expected}, got=${m.actualOutcome} (${m.actualStatus})`);
  }
  authzSummary = {
    total: authz.total_matrix_checks,
    matched: authz.matched,
    mismatched: authz.mismatched,
    unique_mismatched_routes: Object.keys(grouped).length,
    grouped_mismatches: grouped,
    idor_passed: authz.idor_passed,
    idor_total: authz.idor_total,
  };
  console.log(`\n[AUTHZ] ${authz.matched}/${authz.total_matrix_checks} matched, ${authz.mismatched} mismatches across ${Object.keys(grouped).length} unique routes; IDOR=${authz.idor_passed}/${authz.idor_total}`);
  for (const [rt, details] of Object.entries(grouped)) {
    console.log(`  MISMATCH ${rt} -> ${details.join(' | ')}`);
  }
}

fs.writeFileSync(
  path.join(resultsDir, 'f2-crawl-authz-findings.json'),
  JSON.stringify({ generated_at: new Date().toISOString(), crawl: crawlFindings, authz: authzSummary }, null, 2) + '\n',
  'utf8'
);
