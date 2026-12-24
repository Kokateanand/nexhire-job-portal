import { test, expect, Page } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import { createRoleContext, ALL_ROLES, TestRole } from './helpers/auth';
import {
  loadRouteInventory,
  loadSeedManifest,
  RouteEntry,
  RESULTS_DIR,
  writeRawResult,
} from './helpers/report';

interface PageCrawlResult {
  role: TestRole;
  urlPath: string;
  matchedRoute: string | null;
  status: number;
  contentType: string;
  consoleErrors: string[];
  pageErrors: string[];
  failedRequests: Array<{ url: string; status: number | string; resourceType: string }>;
  mixedContent: Array<{ tag: string; src: string }>;
  duplicateIds: Array<{ id: string; count: number }>;
  missingAlt: Array<{ src: string; altPresent: boolean }>;
  emptyLinks: Array<{ text: string; href: string }>;
  controls: {
    links: number;
    buttons: number;
    forms: number;
    modals: number;
    tabs: number;
    used: number;
    usedLabels: string[];
  };
  discoveredLinks: string[];
}

function resolveRouteParams(routePath: string, manifest: any): string {
  const replacements: Record<string, string> = {
    '{slug}': manifest.job_slugs?.active || 'f1-job-active',
    '{id}': String(manifest.jobs?.active || 1),
    '{convId}': String(manifest.conversation || 1),
    '{token}': manifest.room_token || 'f1-test-room-token-001',
    '{ref}': manifest.ad_booking?.ref || 'F1-AD-SANDBOX-001',
    '{code}': '560001',
    '{folder}': 'documents',
    '{filename}': 'f1_seeker_resume.pdf',
    '{hash}': '0000000000000000',
  };

  let out = routePath;
  if (out.includes('/compan')) {
    out = out.replace('{slug}', manifest.company_slugs?.approved || 'f1-approved-tech');
    out = out.replace('{id}', String(manifest.companies?.approved || 1));
  } else if (out.includes('/blog')) {
    out = out.replace('{slug}', manifest.blog?.slug || 'f1-test-career-guide');
    out = out.replace('{id}', String(manifest.blog?.id || 1));
  } else if (out.includes('/communit')) {
    out = out.replace('{slug}', manifest.community?.slug || 'f1-php-developers');
    out = out.replace('{id}', String(manifest.community?.post_id || 1));
  } else if (out.includes('/seeker/applications') || out.includes('/recruiter/applicants')) {
    out = out.replace('{id}', String(manifest.jobs?.active || 1));
  } else if (out.includes('/admin/users')) {
    out = out.replace('{id}', String(manifest.users?.seeker || 5));
  } else if (out.includes('/recruiter/candidate')) {
    out = out.replace('{id}', String(manifest.users?.seeker || 5));
  } else if (out.includes('/recruiter/ads')) {
    out = out.replace('{id}', String(manifest.ad_booking?.id || 1));
  }

  for (const [token, val] of Object.entries(replacements)) {
    out = out.split(token).join(val);
  }
  out = out.replace(/\{[^}]+\}/g, '1');
  return out;
}

function isNonHtmlOrDownloadPath(urlPath: string): boolean {
  const lower = urlPath.toLowerCase();
  return (
    lower.startsWith('/api/') ||
    lower.startsWith('/webhook') ||
    lower.endsWith('.xml') ||
    lower.endsWith('.txt') ||
    lower.endsWith('.json') ||
    lower.endsWith('.webmanifest') ||
    lower.endsWith('.ics') ||
    lower.includes('/export') ||
    lower.includes('/download') ||
    lower.startsWith('/files/') ||
    lower.startsWith('/storage/') ||
    lower.startsWith('/resume/download') ||
    lower.startsWith('/secure-document') ||
    lower.includes('notifications/count') ||
    lower.includes('/stream') ||
    lower.includes('settings-export') ||
    lower.includes('/cron/run')
  );
}

function isSessionDestructivePath(urlPath: string): boolean {
  const lower = urlPath.toLowerCase();
  return (
    lower === '/logout' ||
    lower.startsWith('/logout?') ||
    lower === '/install' ||
    lower.startsWith('/install/')
  );
}

function matchPathToRoute(urlPath: string, getRoutes: RouteEntry[]): string | null {
  const clean = urlPath.split('?')[0] || '/';
  for (const r of getRoutes) {
    if (r.path === clean) return r.path;
  }
  for (const r of getRoutes) {
    if (!r.path.includes('{')) continue;
    const regexStr = '^' + r.path.replace(/\{[a-zA-Z_][a-zA-Z0-9_]*\}/g, '[^/]+') + '$';
    if (new RegExp(regexStr).test(clean)) {
      return r.path;
    }
  }
  return null;
}

async function exerciseSafeControls(page: Page): Promise<string[]> {
  const used: string[] = [];

  // 1. Click visible tabs (up to 6 per page)
  const tabLoc = page.locator('[role="tab"], .tab-btn, .nav-tab, .settings-tab, [data-tab], [data-bs-toggle="tab"]');
  const tabCount = Math.min(6, await tabLoc.count());
  for (let i = 0; i < tabCount; i++) {
    const el = tabLoc.nth(i);
    try {
      if (await el.isVisible()) {
        const label = ((await el.textContent()) || '').trim().slice(0, 40) || `tab-${i}`;
        await el.click({ timeout: 2000 });
        await page.waitForTimeout(80);
        used.push(`tab:${label}`);
      }
    } catch {
      // ignore non-interactive or hidden tab
    }
  }

  // 2. Open and close safe modal triggers (up to 2 per page, avoiding destructive delete confirmations)
  const modalTriggers = page.locator('[data-modal], [data-bs-toggle="modal"], [data-open-modal]');
  const modalCount = Math.min(2, await modalTriggers.count());
  for (let i = 0; i < modalCount; i++) {
    const el = modalTriggers.nth(i);
    try {
      if (await el.isVisible()) {
        const txt = ((await el.textContent()) || '').trim();
        if (/delete|remove|logout|ban|suspend/i.test(txt)) continue;
        await el.click({ timeout: 2000 });
        await page.waitForTimeout(120);
        used.push(`modal:${txt.slice(0, 30) || i}`);
        const closeBtn = page.locator('.modal.show [data-bs-dismiss="modal"], .modal.open .modal-close, .modal [aria-label*="Close" i], .modal .close-modal').first();
        if ((await closeBtn.count()) > 0 && (await closeBtn.isVisible())) {
          await closeBtn.click({ timeout: 1500 }).catch(() => {});
        } else {
          await page.keyboard.press('Escape').catch(() => {});
        }
      }
    } catch {
      // ignore
    }
  }

  return used;
}

const roleSummaries: Record<string, any> = {};

test.describe('F1 Authenticated Per-Role Crawler', () => {
  test.afterAll(() => {
    writeRawResult('crawl-results.json', {
      generated_at: new Date().toISOString(),
      roles: roleSummaries,
    });
  });

  for (const role of ALL_ROLES) {
    test(`Crawl routes and discovered links as role "${role}"`, async ({ browser, baseURL }) => {
      test.setTimeout(600_000);
      const url = baseURL || 'http://127.0.0.1:8012';
      const origin = new URL(url).origin;
      const inventory = loadRouteInventory();
      const manifest = loadSeedManifest();

      const getRoutes = inventory.routes.filter((r) => r.method === 'GET');
      const roleGetRoutes = getRoutes.filter((r) => r.allowed_roles.includes(role));

      // Prioritize role-specific routes before generic public routes so each role exercises its own screens first
      const prioritized = [
        ...roleGetRoutes.filter((r) => !r.allowed_roles.includes('anonymous')),
        ...roleGetRoutes.filter((r) => r.allowed_roles.includes('anonymous')),
      ];

      const queue: string[] = [];
      const seen = new Set<string>();
      const enqueue = (rawPath: string) => {
        const clean = rawPath.split('#')[0] || '/';
        if (!clean.startsWith('/')) return;
        if (seen.has(clean)) return;
        seen.add(clean);
        queue.push(clean);
      };

      for (const r of prioritized) {
        enqueue(resolveRouteParams(r.path, manifest));
      }

      const ctx = await createRoleContext(browser, role, url);
      const page = await ctx.newPage();

      // Instrument addEventListener('click') before any page script executes so empty-link detection catches JS handlers
      await page.addInitScript(() => {
        const clickElements = new WeakSet<EventTarget>();
        const origAdd = EventTarget.prototype.addEventListener;
        EventTarget.prototype.addEventListener = function (type: string, listener: any, options?: any) {
          if (type === 'click') {
            clickElements.add(this);
          }
          return origAdd.call(this, type, listener, options);
        };
        (window as any).__hasDirectClickListener = (el: Element) => clickElements.has(el);
      });

      const results: PageCrawlResult[] = [];
      let discoveredBudget = 150;
      const maxPagesToCrawl = 360;

      try {
        while (queue.length > 0 && results.length < maxPagesToCrawl) {
          const targetPath = queue.shift()!;
          const matchedRoute = matchPathToRoute(targetPath, getRoutes);

          if (isSessionDestructivePath(targetPath)) {
            results.push({
              role,
              urlPath: targetPath,
              matchedRoute,
              status: 0,
              contentType: 'skipped-session-destructive',
              consoleErrors: [],
              pageErrors: [],
              failedRequests: [],
              mixedContent: [],
              duplicateIds: [],
              missingAlt: [],
              emptyLinks: [],
              controls: { links: 0, buttons: 0, forms: 0, modals: 0, tabs: 0, used: 0, usedLabels: [] },
              discoveredLinks: [],
            });
            continue;
          }

          if (isNonHtmlOrDownloadPath(targetPath)) {
            try {
              const apiRes = await ctx.request.get(targetPath, { maxRedirects: 0 });
              results.push({
                role,
                urlPath: targetPath,
                matchedRoute,
                status: apiRes.status(),
                contentType: apiRes.headers()['content-type'] || '',
                consoleErrors: [],
                pageErrors: [],
                failedRequests: apiRes.status() >= 400 ? [{ url: targetPath, status: apiRes.status(), resourceType: 'xhr' }] : [],
                mixedContent: [],
                duplicateIds: [],
                missingAlt: [],
                emptyLinks: [],
                controls: { links: 0, buttons: 0, forms: 0, modals: 0, tabs: 0, used: 0, usedLabels: [] },
                discoveredLinks: [],
              });
            } catch (err: any) {
              results.push({
                role,
                urlPath: targetPath,
                matchedRoute,
                status: 0,
                contentType: 'request-error',
                consoleErrors: [],
                pageErrors: [],
                failedRequests: [{ url: targetPath, status: String(err?.message || err), resourceType: 'xhr' }],
                mixedContent: [],
                duplicateIds: [],
                missingAlt: [],
                emptyLinks: [],
                controls: { links: 0, buttons: 0, forms: 0, modals: 0, tabs: 0, used: 0, usedLabels: [] },
                discoveredLinks: [],
              });
            }
            continue;
          }

          const consoleErrors: string[] = [];
          const pageErrors: string[] = [];
          const failedRequests: Array<{ url: string; status: number | string; resourceType: string }> = [];

          const onConsole = (msg: any) => {
            if (msg.type() === 'error') {
              consoleErrors.push(msg.text());
            }
          };
          const onPageError = (err: Error) => {
            pageErrors.push(err.message);
          };
          const onResponse = (resp: any) => {
            if (resp.status() >= 400) {
              failedRequests.push({
                url: resp.url(),
                status: resp.status(),
                resourceType: resp.request().resourceType(),
              });
            }
          };
          const onRequestFailed = (req: any) => {
            const errTxt = req.failure()?.errorText || 'failed';
            if (errTxt === 'net::ERR_ABORTED') return;
            failedRequests.push({
              url: req.url(),
              status: errTxt,
              resourceType: req.resourceType(),
            });
          };

          page.on('console', onConsole);
          page.on('pageerror', onPageError);
          page.on('response', onResponse);
          page.on('requestfailed', onRequestFailed);

          let status = 0;
          let contentType = '';
          try {
            const response = await page.goto(targetPath, { waitUntil: 'domcontentloaded', timeout: 25_000 });
            status = response?.status() || 0;
            contentType = response?.headers()['content-type'] || '';
            await page.waitForTimeout(150);

            const isHtml = contentType.includes('text/html') || contentType === '';
            let domAudit = {
              mixedContent: [] as Array<{ tag: string; src: string }>,
              duplicateIds: [] as Array<{ id: string; count: number }>,
              missingAlt: [] as Array<{ src: string; altPresent: boolean }>,
              emptyLinks: [] as Array<{ text: string; href: string }>,
              linksCount: 0,
              buttonsCount: 0,
              formsCount: 0,
              modalsCount: 0,
              tabsCount: 0,
              discoveredLinks: [] as string[],
            };

            if (isHtml) {
              domAudit = await page.evaluate((expectedOrigin: string) => {
                const isHttps = window.location.protocol === 'https:';
                const mixedContent: Array<{ tag: string; src: string }> = [];
                if (isHttps) {
                  for (const el of Array.from(document.querySelectorAll('img[src], script[src], link[href], iframe[src], video[src], audio[src]'))) {
                    const attr = el.tagName === 'LINK' ? el.getAttribute('href') : el.getAttribute('src');
                    if (attr && attr.trim().toLowerCase().startsWith('http://')) {
                      mixedContent.push({ tag: el.tagName.toLowerCase(), src: attr.trim() });
                    }
                  }
                }

                const idCounts = new Map<string, number>();
                for (const el of Array.from(document.querySelectorAll('[id]'))) {
                  const idVal = el.getAttribute('id') || '';
                  if (!idVal) continue;
                  idCounts.set(idVal, (idCounts.get(idVal) || 0) + 1);
                }
                const duplicateIds = Array.from(idCounts.entries())
                  .filter(([, cnt]) => cnt > 1)
                  .map(([id, count]) => ({ id, count }));

                const missingAlt: Array<{ src: string; altPresent: boolean }> = [];
                for (const img of Array.from(document.querySelectorAll('img'))) {
                  if (!img.hasAttribute('alt')) {
                    missingAlt.push({ src: (img.getAttribute('src') || '').slice(0, 140), altPresent: false });
                  }
                }

                const hasDirectListener = (window as any).__hasDirectClickListener || (() => false);
                const emptyLinks: Array<{ text: string; href: string }> = [];
                const discoveredSet = new Set<string>();
                const anchors = Array.from(document.querySelectorAll('a'));

                for (const a of anchors) {
                  const rawHref = (a.getAttribute('href') || '').trim();
                  const lowerHref = rawHref.toLowerCase();
                  if (lowerHref === '#' || lowerHref.startsWith('javascript:void(0)') || lowerHref === 'javascript:;') {
                    const hasAttrHandler =
                      a.hasAttribute('onclick') ||
                      a.hasAttribute('data-bs-toggle') ||
                      a.hasAttribute('data-toggle') ||
                      a.hasAttribute('data-modal') ||
                      a.hasAttribute('data-open-modal') ||
                      a.hasAttribute('data-tab') ||
                      a.hasAttribute('data-action') ||
                      a.hasAttribute('data-dismiss') ||
                      a.hasAttribute('data-bs-dismiss');
                    if (!hasAttrHandler && !hasDirectListener(a)) {
                      emptyLinks.push({
                        text: ((a.textContent || '').trim() || a.getAttribute('aria-label') || '(empty)').slice(0, 60),
                        href: rawHref,
                      });
                    }
                    continue;
                  }

                  if (!rawHref || lowerHref.startsWith('mailto:') || lowerHref.startsWith('tel:') || lowerHref.startsWith('javascript:')) {
                    continue;
                  }

                  try {
                    const parsedUrl = new URL(rawHref, window.location.href);
                    if (parsedUrl.origin === expectedOrigin) {
                      const pathWithQuery = parsedUrl.pathname + parsedUrl.search;
                      // Avoid infinite page=N crawl loops
                      const pageNum = parseInt(parsedUrl.searchParams.get('page') || '1', 10);
                      if (pageNum <= 2) {
                        discoveredSet.add(pathWithQuery);
                      }
                    }
                  } catch {
                    // ignore malformed href
                  }
                }

                return {
                  mixedContent,
                  duplicateIds,
                  missingAlt,
                  emptyLinks,
                  linksCount: anchors.length,
                  buttonsCount: document.querySelectorAll('button, input[type="submit"], input[type="button"], [role="button"]').length,
                  formsCount: document.querySelectorAll('form').length,
                  modalsCount: document.querySelectorAll('.modal, [role="dialog"], [data-modal], [data-bs-toggle="modal"]').length,
                  tabsCount: document.querySelectorAll('[role="tab"], .tab-btn, .nav-tab, .settings-tab, [data-tab], [data-bs-toggle="tab"]').length,
                  discoveredLinks: Array.from(discoveredSet),
                };
              }, origin);

              const usedControls = await exerciseSafeControls(page);

              if (discoveredBudget > 0) {
                for (const d of domAudit.discoveredLinks) {
                  if (!seen.has(d) && discoveredBudget > 0) {
                    enqueue(d);
                    discoveredBudget--;
                  }
                }
              }

              results.push({
                role,
                urlPath: targetPath,
                matchedRoute,
                status,
                contentType,
                consoleErrors,
                pageErrors,
                failedRequests,
                mixedContent: domAudit.mixedContent,
                duplicateIds: domAudit.duplicateIds,
                missingAlt: domAudit.missingAlt,
                emptyLinks: domAudit.emptyLinks,
                controls: {
                  links: domAudit.linksCount,
                  buttons: domAudit.buttonsCount,
                  forms: domAudit.formsCount,
                  modals: domAudit.modalsCount,
                  tabs: domAudit.tabsCount,
                  used: usedControls.length,
                  usedLabels: usedControls,
                },
                discoveredLinks: domAudit.discoveredLinks,
              });
            } else {
              results.push({
                role,
                urlPath: targetPath,
                matchedRoute,
                status,
                contentType,
                consoleErrors,
                pageErrors,
                failedRequests,
                mixedContent: [],
                duplicateIds: [],
                missingAlt: [],
                emptyLinks: [],
                controls: { links: 0, buttons: 0, forms: 0, modals: 0, tabs: 0, used: 0, usedLabels: [] },
                discoveredLinks: [],
              });
            }
          } catch (err: any) {
            failedRequests.push({ url: targetPath, status: String(err?.message || err), resourceType: 'document' });
            results.push({
              role,
              urlPath: targetPath,
              matchedRoute,
              status,
              contentType,
              consoleErrors,
              pageErrors,
              failedRequests,
              mixedContent: [],
              duplicateIds: [],
              missingAlt: [],
              emptyLinks: [],
              controls: { links: 0, buttons: 0, forms: 0, modals: 0, tabs: 0, used: 0, usedLabels: [] },
              discoveredLinks: [],
            });
          } finally {
            page.off('console', onConsole);
            page.off('pageerror', onPageError);
            page.off('response', onResponse);
            page.off('requestfailed', onRequestFailed);
          }
        }
      } finally {
        await ctx.close();
      }

      const roleReport = {
        role,
        pages_crawled: results.length,
        http_5xx: results.filter((r) => r.status >= 500).length,
        http_4xx: results.filter((r) => r.status >= 400 && r.status < 500).length,
        console_error_pages: results.filter((r) => r.consoleErrors.length > 0).length,
        page_error_pages: results.filter((r) => r.pageErrors.length > 0).length,
        failed_request_pages: results.filter((r) => r.failedRequests.length > 0).length,
        mixed_content_pages: results.filter((r) => r.mixedContent.length > 0).length,
        duplicate_id_pages: results.filter((r) => r.duplicateIds.length > 0).length,
        missing_alt_pages: results.filter((r) => r.missingAlt.length > 0).length,
        empty_link_pages: results.filter((r) => r.emptyLinks.length > 0).length,
        results,
      };

      writeRawResult(`crawl-${role}.json`, roleReport);
      roleSummaries[role] = {
        pages_crawled: roleReport.pages_crawled,
        http_5xx: roleReport.http_5xx,
        http_4xx: roleReport.http_4xx,
        console_error_pages: roleReport.console_error_pages,
        page_error_pages: roleReport.page_error_pages,
        failed_request_pages: roleReport.failed_request_pages,
        mixed_content_pages: roleReport.mixed_content_pages,
        duplicate_id_pages: roleReport.duplicate_id_pages,
        missing_alt_pages: roleReport.missing_alt_pages,
        empty_link_pages: roleReport.empty_link_pages,
        file: path.relative(RESULTS_DIR, path.join(RESULTS_DIR, `crawl-${role}.json`)).replace(/\\/g, '/'),
      };

      expect(results.length).toBeGreaterThan(0);
    });
  }
});
