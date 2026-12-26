import { test, expect, Page, BrowserContext } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import { createRoleContext, ALL_ROLES, TestRole } from '../helpers/auth';
import { ensureResultsDir, loadSeedManifest, RESULTS_DIR } from '../helpers/report';

interface RecordedRequest {
  role: TestRole;
  method: string;
  pathname: string;
  query: string;
  status: number;
  resourceType: string;
  sourceScreen: string;
  triggerType: 'navigation' | 'click' | 'form' | 'interactive_js' | 'auto_poll';
  triggerLabel: string;
  triggerSelector: string;
}

interface DeadControlHit {
  role: TestRole;
  screen: string;
  tag: string;
  id: string;
  text: string;
  reason: string;
}

interface ScreenVisit {
  role: TestRole;
  urlPath: string;
  status: number;
  consoleErrors: string[];
  pageErrors: string[];
  duplicateIds: Array<{ id: string; count: number }>;
  forms: Array<{ action: string; method: string; submitLabels: string[] }>;
  deadControls: DeadControlHit[];
  clickedControls: string[];
  discoveredLinksCount: number;
}

const allRequests: RecordedRequest[] = [];
const allVisits: ScreenVisit[] = [];
const allDeadControls: DeadControlHit[] = [];

const DESTRUCTIVE_RE = /\b(delete|remove|logout|sign out|ban|suspend|purge|wipe|restore|rollback|cancel subscription|reset|deactivate|destroy|terminate|drop|discard)\b/i;

function isSkippedHref(rawPath: string): boolean {
  const lower = rawPath.toLowerCase();
  return (
    lower === '/logout'
    || lower.startsWith('/logout?')
    || lower.startsWith('/install')
    || lower.startsWith('/cron/')
    || lower.startsWith('/api/cron/')
    || lower.includes('/delete')
    || lower.includes('/remove')
    || lower.includes('/export')
    || lower.includes('/download')
    || lower.endsWith('.xml')
    || lower.endsWith('.txt')
    || lower.endsWith('.ics')
    || lower.endsWith('.json')
    || lower.endsWith('.csv')
    || lower.endsWith('.xlsx')
  );
}

function attachNetworkRecorder(
  page: Page,
  role: TestRole,
  origin: string,
  stateRef: { screen: string; triggerType: RecordedRequest['triggerType']; triggerLabel: string; triggerSelector: string }
) {
  const pendingMap = new WeakMap<any, RecordedRequest>();

  page.on('request', (req) => {
    try {
      const u = new URL(req.url());
      if (u.origin !== origin) return;
      const rt = req.resourceType();
      if (rt === 'stylesheet' || rt === 'image' || rt === 'font' || rt === 'media') return;
      // Ignore background real-time sync heartbeats unless explicitly triggered
      if (u.pathname === '/api/realtime/sync' || u.pathname === '/notifications/count') {
        // Still record once if needed, tagged as auto_poll
        const rec: RecordedRequest = {
          role,
          method: req.method().toUpperCase(),
          pathname: u.pathname,
          query: u.search,
          status: 0,
          resourceType: rt,
          sourceScreen: stateRef.screen,
          triggerType: 'auto_poll',
          triggerLabel: 'background-poll',
          triggerSelector: '',
        };
        pendingMap.set(req, rec);
        allRequests.push(rec);
        return;
      }
      const rec: RecordedRequest = {
        role,
        method: req.method().toUpperCase(),
        pathname: u.pathname,
        query: u.search,
        status: 0,
        resourceType: rt,
        sourceScreen: stateRef.screen,
        triggerType: stateRef.triggerType,
        triggerLabel: stateRef.triggerLabel,
        triggerSelector: stateRef.triggerSelector,
      };
      pendingMap.set(req, rec);
      allRequests.push(rec);
    } catch {
      // ignore invalid URL
    }
  });

  page.on('response', (resp) => {
    const rec = pendingMap.get(resp.request());
    if (rec) {
      rec.status = resp.status();
    }
  });
}

async function installClickTracker(page: Page) {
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
}

const ENTRY_PAGES: Record<TestRole, string[]> = {
  anonymous: ['/', '/login', '/register', '/register/recruiter', '/forgot-password', '/admin-login', '/tools'],
  jobseeker: ['/seeker/dashboard', '/', '/jobs', '/notifications', '/messages', '/tools'],
  recruiter_approved: ['/recruiter/dashboard', '/notifications', '/messages'],
  recruiter_pending: ['/recruiter/dashboard', '/recruiter/approval'],
  admin: ['/admin/dashboard', '/notifications'],
};

test.describe('Step A: Real-Browser Flow Atlas Recorder', () => {
  test.afterAll(() => {
    const outDir = ensureResultsDir('atlas');
    fs.writeFileSync(
      path.join(outDir, 'browser-recordings.json'),
      JSON.stringify(
        {
          generated_at: new Date().toISOString(),
          requests_count: allRequests.length,
          visits_count: allVisits.length,
          dead_controls_count: allDeadControls.length,
          requests: allRequests,
          visits: allVisits,
          dead_controls: allDeadControls,
        },
        null,
        2
      ) + '\n',
      'utf8'
    );
  });

  for (const role of ALL_ROLES) {
    test(`Atlas UI-graph crawl & control click recorder for role "${role}"`, async ({ browser, baseURL }) => {
      test.setTimeout(420_000);
      const url = baseURL || 'http://127.0.0.1:8012';
      const origin = new URL(url).origin;

      const ctx = await createRoleContext(browser, role, url);
      const page = await ctx.newPage();
      await installClickTracker(page);

      const stateRef: {
        screen: string;
        triggerType: RecordedRequest['triggerType'];
        triggerLabel: string;
        triggerSelector: string;
      } = {
        screen: '/',
        triggerType: 'navigation',
        triggerLabel: 'entry',
        triggerSelector: '',
      };
      attachNetworkRecorder(page, role, origin, stateRef);

      const queue: string[] = [];
      const seenExact = new Set<string>();
      const seenPathnameCounts = new Map<string, number>();

      const normalizeBucket = (raw: string): string => {
        const u = new URL(raw, 'http://127.0.0.1');
        // Collapse numeric/slug job/company/blog/community/user detail duplicates so we visit 1 representative per pattern
        const normPath = u.pathname
          .replace(/^\/jobs\/(?!search$)[^/]+$/, '/jobs/{slug}')
          .replace(/^\/job\/[^/]+$/, '/job/{slug}')
          .replace(/^\/companies\/[^/]+$/, '/companies/{slug}')
          .replace(/^\/blogs\/[^/]+$/, '/blogs/{slug}')
          .replace(/^\/communities\/post\/\d+$/, '/communities/post/{id}')
          .replace(/^\/communities\/[^/]+$/, '/communities/{slug}')
          .replace(/^\/interview-questions\/company\/[^/]+$/, '/interview-questions/company/{slug}')
          .replace(/^\/page\/[^/]+$/, '/page/{slug}')
          .replace(/^\/recruiter\/jobs\/\d+\/kanban$/, '/recruiter/jobs/{id}/kanban')
          .replace(/^\/recruiter\/jobs\/edit\/\d+$/, '/recruiter/jobs/edit/{id}')
          .replace(/^\/recruiter\/applicants\/\d+$/, '/recruiter/applicants/{id}')
          .replace(/^\/recruiter\/candidate\/\d+$/, '/recruiter/candidate/{id}')
          .replace(/^\/recruiter\/ads\/analytics\/\d+$/, '/recruiter/ads/analytics/{id}')
          .replace(/^\/recruiter\/ads\/invoice\/\d+$/, '/recruiter/ads/invoice/{id}')
          .replace(/^\/admin\/users\/\d+$/, '/admin/users/{id}')
          .replace(/^\/admin\/cms\/blogs\/edit\/\d+$/, '/admin/cms/blogs/edit/{id}')
          .replace(/^\/admin\/cms\/pages\/edit\/\d+$/, '/admin/cms/pages/edit/{id}')
          .replace(/^\/messages\/\d+$/, '/messages/{convId}');
        const tab = u.searchParams.get('tab') || u.searchParams.get('entity') || '';
        return tab ? `${normPath}?tab=${tab}` : normPath;
      };

      const enqueue = (raw: string) => {
        const clean = (raw.split('#')[0] || '/').trim();
        if (!clean.startsWith('/')) return;
        if (isSkippedHref(clean)) return;
        if (seenExact.has(clean)) return;
        const bucket = normalizeBucket(clean);
        const cnt = seenPathnameCounts.get(bucket) || 0;
        if (cnt >= 1) return;
        seenExact.add(clean);
        seenPathnameCounts.set(bucket, cnt + 1);
        queue.push(clean);
      };

      for (const ep of ENTRY_PAGES[role]) {
        enqueue(ep);
      }

      const maxPages = role === 'admin' ? 140 : 80;
      let visited = 0;

      console.log(`[Atlas] Starting UI crawl for role=${role}`);

      try {
        while (queue.length > 0 && visited < maxPages) {
          const targetPath = queue.shift()!;
          visited++;

          stateRef.screen = targetPath;
          stateRef.triggerType = 'navigation';
          stateRef.triggerLabel = `visit:${targetPath}`;
          stateRef.triggerSelector = 'a[href]';

          const consoleErrors: string[] = [];
          const pageErrors: string[] = [];
          const onConsole = (msg: any) => {
            if (msg.type() === 'error') consoleErrors.push(msg.text());
          };
          const onPageError = (err: Error) => pageErrors.push(err.message);
          page.on('console', onConsole);
          page.on('pageerror', onPageError);

          let status = 0;
          try {
            const resp = await page.goto(targetPath, { waitUntil: 'domcontentloaded', timeout: 20_000 });
            status = resp?.status() || 0;
            await page.waitForTimeout(120);

            const contentType = resp?.headers()['content-type'] || '';
            if (!contentType.includes('text/html') && contentType !== '') {
              allVisits.push({
                role,
                urlPath: targetPath,
                status,
                consoleErrors,
                pageErrors,
                duplicateIds: [],
                forms: [],
                deadControls: [],
                clickedControls: [],
                discoveredLinksCount: 0,
              });
              continue;
            }

            // Extract DOM structure, forms, duplicate IDs, discovered links, and dead controls
            const audit = await page.evaluate(
              ({ expectedOrigin, roleName, currentPath }) => {
                const hasDirectListener = (window as any).__hasDirectClickListener || (() => false);
                const idCounts = new Map<string, number>();
                for (const el of Array.from(document.querySelectorAll('[id]'))) {
                  const idVal = el.getAttribute('id') || '';
                  if (!idVal) continue;
                  idCounts.set(idVal, (idCounts.get(idVal) || 0) + 1);
                }
                const duplicateIds = Array.from(idCounts.entries())
                  .filter(([, cnt]) => cnt > 1)
                  .map(([id, count]) => ({ id, count }));

                const discoveredLinks: string[] = [];
                const linkSeen = new Set<string>();
                for (const a of Array.from(document.querySelectorAll('a[href]'))) {
                  const rawHref = (a.getAttribute('href') || '').trim();
                  if (!rawHref || rawHref.startsWith('#') || rawHref.startsWith('mailto:') || rawHref.startsWith('tel:') || rawHref.startsWith('javascript:')) {
                    continue;
                  }
                  try {
                    const u = new URL(rawHref, window.location.href);
                    if (u.origin === expectedOrigin) {
                      const p = u.pathname + u.search;
                      const pageNum = parseInt(u.searchParams.get('page') || '1', 10);
                      if (pageNum <= 2 && !linkSeen.has(p)) {
                        linkSeen.add(p);
                        discoveredLinks.push(p);
                      }
                    }
                  } catch {
                    // ignore
                  }
                }

                const forms = Array.from(document.querySelectorAll('form')).map((f) => {
                  const rawAct = (f.getAttribute('action') || window.location.pathname).trim();
                  let actionPath = rawAct;
                  try {
                    actionPath = new URL(rawAct, window.location.href).pathname;
                  } catch {
                    // keep raw
                  }
                  const method = (f.getAttribute('method') || 'GET').toUpperCase();
                  const submitLabels = Array.from(f.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]'))
                    .map((b) => ((b.textContent || (b as HTMLInputElement).value || '').trim().replace(/\s+/g, ' ').slice(0, 60)))
                    .filter(Boolean);
                  return { action: actionPath, method, submitLabels };
                });

                const deadControls: Array<{ role: any; screen: string; tag: string; id: string; text: string; reason: string }> = [];
                const root = document.querySelector('main, .main-content, .dashboard-main, .content-wrapper') || document.body;
                for (const el of Array.from(root.querySelectorAll('a, button, input[type="button"], input[type="submit"], [role="button"]'))) {
                  const st = window.getComputedStyle(el);
                  if (st.display === 'none' || st.visibility === 'hidden') continue;
                  const rect = el.getBoundingClientRect();
                  if (rect.width === 0 || rect.height === 0) continue;

                  const tag = el.tagName.toLowerCase();
                  const id = el.getAttribute('id') || '';
                  const text = ((el.textContent || (el as HTMLInputElement).value || el.getAttribute('aria-label') || el.getAttribute('title') || '')).trim().replace(/\s+/g, ' ').slice(0, 60);
                  const href = (el.getAttribute('href') || '').trim();
                  const type = (el.getAttribute('type') || '').toLowerCase();

                  const hasAttr =
                    el.hasAttribute('onclick') ||
                    el.hasAttribute('data-csp-click') ||
                    el.hasAttribute('data-csp-submit') ||
                    el.hasAttribute('data-bs-toggle') ||
                    el.hasAttribute('data-toggle') ||
                    el.hasAttribute('data-modal') ||
                    el.hasAttribute('data-open-modal') ||
                    el.hasAttribute('data-tab') ||
                    el.hasAttribute('data-action') ||
                    el.hasAttribute('data-dismiss') ||
                    el.hasAttribute('data-bs-dismiss') ||
                    el.hasAttribute('data-copy') ||
                    el.hasAttribute('data-confirm') ||
                    el.hasAttribute('data-filter') ||
                    el.hasAttribute('aria-controls');

                  if (tag === 'a') {
                    const lh = href.toLowerCase();
                    if (lh === '' || lh === '#' || lh === '#!' || lh.startsWith('javascript:void(0)') || lh === 'javascript:;') {
                      if (!hasAttr && !hasDirectListener(el)) {
                        deadControls.push({ role: roleName, screen: currentPath, tag, id, text, reason: `dead-link:${href || 'empty'}` });
                      }
                    }
                  } else if (tag === 'button') {
                    const inForm = Boolean(el.closest('form'));
                    const isSubmit = inForm && (type === 'submit' || type === '');
                    const hasOnclickProp = typeof (el as any).onclick === 'function';
                    const knownHook =
                      el.hasAttribute('data-toggle-password') ||
                      el.classList.contains('password-toggle') ||
                      el.classList.contains('modal-close') ||
                      el.classList.contains('close') ||
                      el.classList.contains('select-trigger') ||
                      el.classList.contains('custom-dropdown-btn') ||
                      el.classList.contains('js-view-chat-btn') ||
                      el.classList.contains('btn-change-status') ||
                      el.classList.contains('btn-archive-user') ||
                      el.classList.contains('nav-to-tab') ||
                      el.getAttribute('aria-haspopup') === 'listbox' ||
                      Boolean(el.closest('.modern-select, .custom-select, .custom-dropdown'));
                    if (!isSubmit && !hasAttr && !hasOnclickProp && !hasDirectListener(el) && !knownHook && !(el as HTMLButtonElement).disabled) {
                      deadControls.push({ role: roleName, screen: currentPath, tag, id, text, reason: 'button-no-handler' });
                    }
                  }
                }

                return { duplicateIds, discoveredLinks, forms, deadControls };
              },
              { expectedOrigin: origin, roleName: role, currentPath: targetPath }
            );

            // Record every form endpoint declared on this screen as UI-mapped
            for (const f of audit.forms) {
              if (f.action && f.action.startsWith('/')) {
                allRequests.push({
                  role,
                  method: f.method,
                  pathname: f.action,
                  query: '',
                  status: 0,
                  resourceType: 'form_declared',
                  sourceScreen: targetPath,
                  triggerType: 'form',
                  triggerLabel: f.submitLabels[0] || `form:${f.action}`,
                  triggerSelector: `form[action="${f.action}"]`,
                });
              }
            }

            for (const l of audit.discoveredLinks) {
              enqueue(l);
            }
            allDeadControls.push(...audit.deadControls);

            // Click safe interactive controls (tabs, safe modals, safe CSP click triggers)
            const clickedControls: string[] = [];

            const tabSel = '[role="tab"], .tab-btn, .nav-tab, .settings-tab, .cust-tab, [data-tab], [data-bs-toggle="tab"], .reports-tab-link';
            const tabLoc = page.locator(tabSel);
            const tabCount = Math.min(18, await tabLoc.count());
            for (let i = 0; i < tabCount; i++) {
              const el = tabLoc.nth(i);
              try {
                if (await el.isVisible()) {
                  const lbl = ((await el.textContent()) || '').trim().replace(/\s+/g, ' ').slice(0, 40) || `tab-${i}`;
                  stateRef.triggerType = 'click';
                  stateRef.triggerLabel = `tab:${lbl}`;
                  stateRef.triggerSelector = tabSel;
                  await el.click({ timeout: 600 });
                  await page.waitForTimeout(40);
                  clickedControls.push(`tab:${lbl}`);
                }
              } catch {
                // ignore
              }
            }

            const modalSel = '[data-modal], [data-bs-toggle="modal"], [data-open-modal], [data-csp-click*="Modal"], [data-csp-click*="open"]';
            const modalLoc = page.locator(modalSel);
            const modalCount = Math.min(4, await modalLoc.count());
            for (let i = 0; i < modalCount; i++) {
              const el = modalLoc.nth(i);
              try {
                if (await el.isVisible()) {
                  const lbl = ((await el.textContent()) || '').trim().replace(/\s+/g, ' ').slice(0, 40) || `modal-${i}`;
                  if (DESTRUCTIVE_RE.test(lbl)) continue;
                  stateRef.triggerType = 'click';
                  stateRef.triggerLabel = `modal:${lbl}`;
                  stateRef.triggerSelector = modalSel;
                  await el.click({ timeout: 600 });
                  await page.waitForTimeout(50);
                  clickedControls.push(`modal:${lbl}`);
                  await page.keyboard.press('Escape').catch(() => {});
                  const closeBtn = page.locator('.modal.show .close, .modal.active .modal-close, .modal-overlay.active .modal-close, [data-dismiss="modal"], [data-bs-dismiss="modal"]').first();
                  if ((await closeBtn.count()) > 0 && (await closeBtn.isVisible())) {
                    await closeBtn.click({ timeout: 500 }).catch(() => {});
                  }
                }
              } catch {
                // ignore
              }
            }

            allVisits.push({
              role,
              urlPath: targetPath,
              status,
              consoleErrors,
              pageErrors,
              duplicateIds: audit.duplicateIds,
              forms: audit.forms,
              deadControls: audit.deadControls,
              clickedControls,
              discoveredLinksCount: audit.discoveredLinks.length,
            });
          } catch {
            allVisits.push({
              role,
              urlPath: targetPath,
              status,
              consoleErrors,
              pageErrors,
              duplicateIds: [],
              forms: [],
              deadControls: [],
              clickedControls: [],
              discoveredLinksCount: 0,
            });
          } finally {
            page.off('console', onConsole);
            page.off('pageerror', onPageError);
          }
        }
      } finally {
        console.log(`[Atlas] Finished role=${role}: visited=${visited}, requests=${allRequests.length}`);
        await ctx.close();
      }

      expect(visited).toBeGreaterThan(0);
    });
  }

  test('Atlas JS-driven dynamic controls verification across roles', async ({ browser, baseURL }) => {
    test.setTimeout(300_000);
    const url = baseURL || 'http://127.0.0.1:8012';
    const origin = new URL(url).origin;
    const manifest = loadSeedManifest();

    // 1. Visitor JS tools & chatbot
    {
      const ctx = await createRoleContext(browser, 'anonymous', url);
      const page = await ctx.newPage();
      const stateRef = { screen: '/tools', triggerType: 'interactive_js' as const, triggerLabel: '', triggerSelector: '' };
      attachNetworkRecorder(page, 'anonymous', origin, stateRef);

      try {
        // Chatbot open + message
        await page.goto('/', { waitUntil: 'domcontentloaded' });
        const fab = page.locator('#chatbotFab');
        if ((await fab.count()) > 0 && (await fab.isVisible())) {
          stateRef.screen = '/';
          stateRef.triggerLabel = 'chatbot-send';
          await fab.click();
          await page.waitForTimeout(200);
          const chatIn = page.locator('#chatbotInput');
          if ((await chatIn.count()) > 0 && (await chatIn.isVisible())) {
            await chatIn.fill('help finding jobs');
            await page.locator('#chatbotSendBtn').click().catch(() => {});
            await page.waitForTimeout(400);
          }
        }

        // Resume Checker tool
        await page.goto('/tools/resume-checker', { waitUntil: 'domcontentloaded' });
        stateRef.screen = '/tools/resume-checker';
        stateRef.triggerLabel = 'resume-checker-analyze';
        const rcText = page.locator('#resumeTextInput, textarea[name="resume_text"], textarea').first();
        if ((await rcText.count()) > 0 && (await rcText.isVisible())) {
          await rcText.fill('Senior PHP 8.3 MySQL Developer with 5 years experience building Laravel and MVC portals.');
          await page.locator('button[type="submit"], #analyzeBtn, [data-csp-click*="analyze"]').first().click().catch(() => {});
          await page.waitForTimeout(500);
        }

        // LinkedIn Optimizer tool
        await page.goto('/tools/linkedin-optimizer', { waitUntil: 'domcontentloaded' });
        stateRef.screen = '/tools/linkedin-optimizer';
        stateRef.triggerLabel = 'linkedin-optimizer-analyze';
        const liText = page.locator('textarea').first();
        if ((await liText.count()) > 0 && (await liText.isVisible())) {
          await liText.fill('Backend PHP Engineer building scalable web portals and REST APIs.');
          await page.locator('button[type="submit"], #analyzeBtn, [data-csp-click*="analyze"]').first().click().catch(() => {});
          await page.waitForTimeout(500);
        }

        // Mock Interview tool
        await page.goto('/tools/mock-interview', { waitUntil: 'domcontentloaded' });
        stateRef.screen = '/tools/mock-interview';
        stateRef.triggerLabel = 'mock-interview-start';
        const roleInput = page.locator('input[name="role"], #targetRole, #jobRole, input[type="text"]').first();
        if ((await roleInput.count()) > 0 && (await roleInput.isVisible())) {
          await roleInput.fill('PHP Developer');
          await page.locator('button[type="submit"], #startInterviewBtn, [data-csp-click*="start"]').first().click().catch(() => {});
          await page.waitForTimeout(500);
        }
      } finally {
        await ctx.close();
      }
    }

    // 2. Jobseeker JS controls (Resume Builder, AI Tools, Visibility toggle, Profile views API)
    {
      const ctx = await createRoleContext(browser, 'jobseeker', url);
      const page = await ctx.newPage();
      const stateRef = { screen: '/seeker/resume-builder', triggerType: 'interactive_js' as const, triggerLabel: '', triggerSelector: '' };
      attachNetworkRecorder(page, 'jobseeker', origin, stateRef);

      try {
        await page.goto('/seeker/resume-builder', { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(600);
        stateRef.triggerLabel = 'resume-builder-save';
        const saveBtn = page.locator('#saveResumeBtn, [data-csp-click*="saveResume"], button:has-text("Save")').first();
        if ((await saveBtn.count()) > 0 && (await saveBtn.isVisible())) {
          await saveBtn.click().catch(() => {});
          await page.waitForTimeout(500);
        }

        await page.goto('/seeker/ai-tools', { waitUntil: 'domcontentloaded' });
        stateRef.screen = '/seeker/ai-tools';
        await page.waitForTimeout(300);
        for (const tabSel of ['[data-tab="cover-letter"]', '[data-tab="interview-prep"]', '[data-tab="tailor-resume"]', '[data-tab="import-url"]']) {
          const t = page.locator(tabSel).first();
          if ((await t.count()) > 0 && (await t.isVisible())) {
            await t.click().catch(() => {});
            await page.waitForTimeout(100);
          }
        }

        await page.goto('/seeker/profile', { waitUntil: 'domcontentloaded' });
        stateRef.screen = '/seeker/profile';
        const visToggle = page.locator('#visibilityToggle, [data-csp-change*="visibility"], [data-csp-click*="visibility"]').first();
        if ((await visToggle.count()) > 0 && (await visToggle.isVisible())) {
          stateRef.triggerLabel = 'visibility-toggle';
          await visToggle.click().catch(() => {});
          await page.waitForTimeout(300);
        }

        await page.goto('/seeker/profile-views', { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(400);
      } finally {
        await ctx.close();
      }
    }

    // 3. Approved Recruiter JS controls (Kanban drawer, notes, applicants details, analytics)
    {
      const ctx = await createRoleContext(browser, 'recruiter_approved', url);
      const page = await ctx.newPage();
      const jobId = manifest.jobs?.active || 1;
      const stateRef = { screen: `/recruiter/jobs/${jobId}/kanban`, triggerType: 'interactive_js' as const, triggerLabel: '', triggerSelector: '' };
      attachNetworkRecorder(page, 'recruiter_approved', origin, stateRef);

      try {
        await page.goto(`/recruiter/jobs/${jobId}/kanban`, { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(300);
        const card = page.locator('.kanban-card, [data-app-id]').first();
        if ((await card.count()) > 0 && (await card.isVisible())) {
          stateRef.triggerLabel = 'kanban-card-details';
          await card.click().catch(() => {});
          await page.waitForTimeout(500);
        }

        await page.goto('/recruiter/analytics', { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(400);
      } finally {
        await ctx.close();
      }
    }

    // 4. Admin JS controls (Locations AJAX states/districts/talukas/villages, Customization tabs, Data Exchange, Maintenance active-jobs)
    {
      const ctx = await createRoleContext(browser, 'admin', url);
      const page = await ctx.newPage();
      const stateRef = { screen: '/admin/locations', triggerType: 'interactive_js' as const, triggerLabel: '', triggerSelector: '' };
      attachNetworkRecorder(page, 'admin', origin, stateRef);

      try {
        await page.goto('/admin/locations', { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(300);
        // Select first state if present to trigger districts/talukas/villages AJAX
        const stateRow = page.locator('.state-item, [data-state-id], #statesList li, #statesList tr').first();
        if ((await stateRow.count()) > 0 && (await stateRow.isVisible())) {
          stateRef.triggerLabel = 'locations-select-state';
          await stateRow.click().catch(() => {});
          await page.waitForTimeout(400);
        }

        await page.goto('/admin/maintenance', { waitUntil: 'domcontentloaded' });
        stateRef.screen = '/admin/maintenance';
        await page.waitForTimeout(500);

        await page.goto('/admin/customization', { waitUntil: 'domcontentloaded' });
        stateRef.screen = '/admin/customization';
        await page.waitForTimeout(300);

        await page.goto('/admin/data-exchange', { waitUntil: 'domcontentloaded' });
        stateRef.screen = '/admin/data-exchange';
        await page.waitForTimeout(300);
      } finally {
        await ctx.close();
      }
    }
  });
});
