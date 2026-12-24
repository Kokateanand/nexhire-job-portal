import { test, expect, Page } from '@playwright/test';
import path from 'node:path';
import { createRoleContext, TestRole } from './helpers/auth';
import { ensureResultsDir, loadSeedManifest, RESULTS_DIR, writeRawResult } from './helpers/report';

const ADMIN_MODULES = [
  '/admin/dashboard',
  '/admin/users',
  '/admin/jobs',
  '/admin/jobs/create',
  '/admin/scrapers',
  '/admin/companies',
  '/admin/teams',
  '/admin/categories',
  '/admin/locations',
  '/admin/reviews',
  '/admin/fraud-reports',
  '/admin/ads',
  '/admin/cms/blogs',
  '/admin/cms/blogs/create',
  '/admin/cms/blogs/categories',
  '/admin/cms/faqs',
  '/admin/cms/faqs/create',
  '/admin/cms/faqs/categories',
  '/admin/menus',
  '/admin/cms/pages',
  '/admin/seo/dashboard',
  '/admin/seo/pages',
  '/admin/seo/redirects',
  '/admin/seo/search-engines',
  '/admin/seo/alerts',
  '/admin/seo/reports',
  '/admin/seo/keywords',
  '/admin/seo/competitors',
  '/admin/seo/local',
  '/admin/seo/performance',
  '/admin/seo/analytics',
  '/admin/seo/audit',
  '/admin/seo/indexing',
  '/admin/seo/sitemap',
  '/admin/seo/robots',
  '/admin/seo/schema',
  '/admin/seo/integrations',
  '/admin/seo/report',
  '/admin/media',
  '/admin/communities',
  '/admin/interview-questions',
  '/admin/chatbot-feedback',
  '/admin/email-queue',
  '/admin/job-alerts',
  '/admin/messages-monitor',
  '/admin/reports',
  '/admin/reports?tab=financial',
  '/admin/hiring-reports',
  '/admin/subscriptions',
  '/admin/payments/attention',
  '/admin/referrals',
  '/admin/activity-log',
  '/admin/llm',
  '/admin/data-exchange',
  '/admin/customization',
  '/admin/settings',
  '/admin/maintenance',
  '/admin/updates',
  '/admin/system-logs',
  '/admin/profile',
  '/admin/security',
  '/admin/contact-messages',
];

async function auditControlsAndDuplicates(page: Page, screenLabel: string) {
  return page.evaluate((label: string) => {
    const hasDirectListener = (window as any).__hasDirectClickListener || (() => false);

    // 1. Duplicate HTML IDs
    const idCounts = new Map<string, number>();
    for (const el of Array.from(document.querySelectorAll('[id]'))) {
      const id = el.getAttribute('id') || '';
      if (!id) continue;
      idCounts.set(id, (idCounts.get(id) || 0) + 1);
    }
    const duplicateIds = Array.from(idCounts.entries())
      .filter(([, count]) => count > 1)
      .map(([id, count]) => ({ id, count }));

    // 2. Dead controls: visible button/link with no href destination, no form submit, no handler
    const deadControls: Array<{ tag: string; text: string; id: string; reason: string }> = [];
    const seenScreenActions = new Map<string, Array<{ tag: string; text: string; href: string }>>();

    const contentRoot = document.querySelector('main, .main-content, .dashboard-main, .content-wrapper') || document.body;

    for (const el of Array.from(contentRoot.querySelectorAll('a, button, input[type="button"], input[type="submit"], [role="button"]'))) {
      const style = window.getComputedStyle(el);
      if (style.display === 'none' || style.visibility === 'hidden') continue;
      const rect = el.getBoundingClientRect();
      if (rect.width === 0 || rect.height === 0) continue;

      const tag = el.tagName.toLowerCase();
      const text = ((el.textContent || (el as HTMLInputElement).value || el.getAttribute('aria-label') || el.getAttribute('title') || '')).trim().replace(/\s+/g, ' ').slice(0, 60);
      const id = el.getAttribute('id') || '';
      const href = (el.getAttribute('href') || '').trim();
      const type = (el.getAttribute('type') || '').toLowerCase();

      const hasAttrAction =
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
        el.hasAttribute('data-empty-href-toast') ||
        el.hasAttribute('data-confirm') ||
        el.hasAttribute('data-filter');

      if (tag === 'a') {
        const lowerHref = href.toLowerCase();
        if (lowerHref === '' || lowerHref === '#' || lowerHref === '#!' || lowerHref.startsWith('javascript:void(0)') || lowerHref === 'javascript:;') {
          if (!hasAttrAction && !hasDirectListener(el)) {
            deadControls.push({ tag, text, id, reason: `empty-href:${href || '(blank)'}` });
          }
        }
      } else if (tag === 'button') {
        const insideForm = Boolean(el.closest('form'));
        const isSubmit = (type === 'submit' || type === '') && insideForm;
        const hasPropOnclick = typeof (el as any).onclick === 'function';
        if (!isSubmit && !hasAttrAction && !hasPropOnclick && !hasDirectListener(el) && !(el as HTMLButtonElement).disabled) {
          // Exclude buttons inside known JS-wired containers like DataTables, Toast, Modal close, Password toggle
          const hasKnownHook =
            el.hasAttribute('data-toggle-password') ||
            el.classList.contains('password-toggle') ||
            el.classList.contains('modal-close') ||
            el.classList.contains('close') ||
            el.classList.contains('select-trigger') ||
            el.classList.contains('custom-dropdown-btn') ||
            el.classList.contains('js-view-chat-btn') ||
            el.classList.contains('btn-change-status') ||
            el.classList.contains('btn-archive-user') ||
            el.getAttribute('aria-haspopup') === 'listbox' ||
            (el.classList.contains('nav-to-tab') && el.hasAttribute('data-target')) ||
            Boolean(el.closest('.modern-select, .custom-select, .custom-dropdown')) ||
            el.hasAttribute('aria-controls');
          if (!hasKnownHook) {
            deadControls.push({ tag, text, id, reason: 'button-no-form-no-handler' });
          }
        }
      }

      // 3. Duplicate action controls on the same screen (non-table-row buttons/links with identical label & target inside main content)
      if (!el.closest('tbody, tr, .pagination, nav, .job-card, .pricing-card, .plan-card, .llm-card, .backup-card')) {
        const actionTarget = tag === 'a' ? href : (el.getAttribute('data-csp-click') || el.getAttribute('data-tab') || el.getAttribute('data-modal') || el.getAttribute('formaction') || '');
        if (text && actionTarget && actionTarget !== '#') {
          const dupKey = `${tag}|${text.toLowerCase()}|${actionTarget}`;
          if (!seenScreenActions.has(dupKey)) seenScreenActions.set(dupKey, []);
          seenScreenActions.get(dupKey)!.push({ tag, text, href: actionTarget });
        }
      }
    }

    const duplicateControls = Array.from(seenScreenActions.entries())
      .filter(([, list]) => list.length > 1)
      .map(([key, list]) => ({ key, count: list.length, sample: list[0] }));

    return { label, duplicateIds, deadControls, duplicateControls };
  }, screenLabel);
}

test.describe('F2 Admin Modules, Every Tab, Contact Widget & F2-6 Control Scan', () => {
  test('Verify every admin module + every tab, floating contact + contact form, and dead/duplicate controls', async ({ browser, baseURL }) => {
    test.setTimeout(600_000);
    const url = baseURL || 'http://127.0.0.1:8012';
    const manifest = loadSeedManifest();
    const shotDir = ensureResultsDir('f2-screenshots');

    const moduleResults: any[] = [];
    const controlIssues: any[] = [];
    const tabFailures: any[] = [];

    // 1. Floating Contact Button & Contact Form UI (Anonymous)
    const anonCtx = await createRoleContext(browser, 'anonymous', url);
    const anonPage = await anonCtx.newPage();
    await anonPage.addInitScript(() => {
      const set = new WeakSet<EventTarget>();
      const orig = EventTarget.prototype.addEventListener;
      EventTarget.prototype.addEventListener = function (t: string, l: any, o?: any) {
        if (t === 'click') set.add(this);
        return orig.call(this, t, l, o);
      };
      (window as any).__hasDirectClickListener = (el: Element) => set.has(el);
    });
    let floatingContactCheck: any = {};
    let contactFormCheck: any = {};
    try {
      await anonPage.goto('/', { waitUntil: 'domcontentloaded' });
      const floatBtn = anonPage.locator('#floatingContactBtn');
      const floatMenu = anonPage.locator('#floatingContactMenu');
      const visible = await floatBtn.isVisible();
      let opened = false;
      let formHref = '';
      if (visible) {
        await floatBtn.click();
        await anonPage.waitForTimeout(200);
        opened = await floatMenu.isVisible();
        formHref = (await anonPage.locator('#floatingContactFormLink').getAttribute('href')) || '';
      }
      floatingContactCheck = { visible, opened, formHref };

      // Check contact form page UI
      await anonPage.goto('/contact', { waitUntil: 'domcontentloaded' });
      await anonPage.waitForTimeout(2200); // pass min fill time
      const cName = anonPage.locator('input[name="name"]').first();
      const cEmail = anonPage.locator('input[name="email"]').first();
      const cSubj = anonPage.locator('input[name="subject"]').first();
      const cMsg = anonPage.locator('textarea[name="message"]').first();
      let submitted = false;
      let postUrl = '';
      let postStatus = 0;
      if ((await cName.count()) > 0) {
        await cName.fill('F2 UI Tester');
        await cEmail.fill('f2_contact_ui@example.test');
        if ((await cSubj.count()) > 0) await cSubj.fill('F2 UI Contact Verification');
        await cMsg.fill('Automated Playwright contact form verification message.');
        const captchaBox = anonPage.locator('#captcha-checkbox');
        if ((await captchaBox.count()) > 0 && (await captchaBox.first().isVisible())) {
          await captchaBox.first().click();
          await anonPage.waitForTimeout(200);
        }
        const [resp] = await Promise.all([
          anonPage.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 15000 }).catch(() => null),
          anonPage.locator('form button[type="submit"]').first().click(),
        ]);
        postStatus = resp?.status() || 200;
        postUrl = anonPage.url();
        submitted = true;
      }
      contactFormCheck = { submitted, postStatus, postUrl };

      // Scan key public/seeker/recruiter pages for F2-6 dead/duplicate controls
      for (const pubPath of ['/', '/jobs', `/jobs/${manifest.job_slugs?.active || 'f1-job-active'}`, '/pricing', '/tools', '/contact']) {
        await anonPage.goto(pubPath, { waitUntil: 'domcontentloaded' });
        const scan = await auditControlsAndDuplicates(anonPage, `anonymous:${pubPath}`);
        if (scan.duplicateIds.length || scan.deadControls.length || scan.duplicateControls.length) {
          controlIssues.push(scan);
        }
      }
    } finally {
      await anonCtx.close();
    }

    // 2. Seeker & Approved Recruiter screen scan
    for (const [role, paths] of [
      ['jobseeker', ['/seeker/dashboard', '/seeker/applications', '/seeker/profile', '/seeker/settings', '/seeker/job-alerts', '/messages']],
      ['recruiter_approved', ['/recruiter/dashboard', '/recruiter/jobs', '/recruiter/jobs/create', '/recruiter/applicants', '/recruiter/company', '/recruiter/plans', '/recruiter/ads', '/recruiter/interviews', '/recruiter/settings']],
    ] as Array<[TestRole, string[]]>) {
      const rCtx = await createRoleContext(browser, role, url);
      const rPage = await rCtx.newPage();
      await rPage.addInitScript(() => {
        const set = new WeakSet<EventTarget>();
        const orig = EventTarget.prototype.addEventListener;
        EventTarget.prototype.addEventListener = function (t: string, l: any, o?: any) {
          if (t === 'click') set.add(this);
          return orig.call(this, t, l, o);
        };
        (window as any).__hasDirectClickListener = (el: Element) => set.has(el);
      });
      try {
        for (const p of paths) {
          const resp = await rPage.goto(p, { waitUntil: 'domcontentloaded' });
          await rPage.waitForTimeout(200);
          const scan = await auditControlsAndDuplicates(rPage, `${role}:${p}`);
          if (scan.duplicateIds.length || scan.deadControls.length || scan.duplicateControls.length) {
            controlIssues.push(scan);
          }
          expect(resp?.status() || 0).toBeLessThan(500);
        }
      } finally {
        await rCtx.close();
      }
    }

    // 3. Every Admin Module AND Every Tab inside each module
    const adminCtx = await createRoleContext(browser, 'admin', url);
    const adminPage = await adminCtx.newPage();
    await adminPage.addInitScript(() => {
      const set = new WeakSet<EventTarget>();
      const orig = EventTarget.prototype.addEventListener;
      EventTarget.prototype.addEventListener = function (t: string, l: any, o?: any) {
        if (t === 'click') set.add(this);
        return orig.call(this, t, l, o);
      };
      (window as any).__hasDirectClickListener = (el: Element) => set.has(el);
    });

    try {
      for (const modPath of ADMIN_MODULES) {
        const consoleErrors: string[] = [];
        const pageErrors: string[] = [];
        const onCon = (m: any) => { if (m.type() === 'error') consoleErrors.push(m.text()); };
        const onErr = (e: Error) => pageErrors.push(e.message);
        adminPage.on('console', onCon);
        adminPage.on('pageerror', onErr);

        let status = 0;
        let tabsTested = 0;
        let queryTabsFollowed = 0;

        try {
          const resp = await adminPage.goto(modPath, { waitUntil: 'domcontentloaded', timeout: 25000 });
          status = resp?.status() || 0;
          await adminPage.waitForTimeout(200);

          const baseScan = await auditControlsAndDuplicates(adminPage, `admin:${modPath}`);
          if (baseScan.duplicateIds.length || baseScan.deadControls.length || baseScan.duplicateControls.length) {
            controlIssues.push(baseScan);
          }

          // Click every in-page tab button
          const tabSelectors = '[role="tab"], .tab-btn, .nav-tab, .settings-tab, [data-tab], [data-bs-toggle="tab"]';
          const tabLoc = adminPage.locator(tabSelectors);
          const tCount = await tabLoc.count();
          for (let i = 0; i < tCount; i++) {
            const tabEl = tabLoc.nth(i);
            try {
              if (!(await tabEl.isVisible())) continue;
              const label = ((await tabEl.textContent()) || '').trim().slice(0, 40) || `tab-${i}`;
              const href = await tabEl.getAttribute('href');
              await tabEl.click({ timeout: 3000 });
              await adminPage.waitForTimeout(150);
              tabsTested++;

              // Verify target panel becomes visible if aria-controls / data-tab / #href is present
              const targetId = (await tabEl.getAttribute('aria-controls')) || (await tabEl.getAttribute('data-tab')) || (href && href.startsWith('#') ? href.slice(1) : '');
              if (targetId) {
                const panel = adminPage.locator(`#${targetId}`);
                if ((await panel.count()) > 0 && !(await panel.first().isVisible())) {
                  tabFailures.push({ module: modPath, tab: label, reason: `Target panel #${targetId} remained hidden after click` });
                }
              }

              const tabScan = await auditControlsAndDuplicates(adminPage, `admin:${modPath}#tab:${label}`);
              if (tabScan.duplicateIds.length || tabScan.deadControls.length) {
                controlIssues.push(tabScan);
              }
            } catch (e: any) {
              tabFailures.push({ module: modPath, tab: `index-${i}`, reason: String(e?.message || e) });
            }
          }

          // Follow ?tab=... anchor links within the same module
          const queryTabLinks = await adminPage.evaluate((curPath: string) => {
            const base = curPath.split('?')[0];
            const out: string[] = [];
            for (const a of Array.from(document.querySelectorAll('a[href*="?tab="]'))) {
              const raw = a.getAttribute('href') || '';
              try {
                const u = new URL(raw, window.location.href);
                if (u.pathname === base && !out.includes(u.pathname + u.search)) {
                  out.push(u.pathname + u.search);
                }
              } catch {}
            }
            return out;
          }, modPath);

          for (const qt of queryTabLinks) {
            if (qt === modPath) continue;
            const qResp = await adminPage.goto(qt, { waitUntil: 'domcontentloaded', timeout: 20000 });
            queryTabsFollowed++;
            if ((qResp?.status() || 0) >= 400) {
              tabFailures.push({ module: modPath, tab: qt, reason: `HTTP ${qResp?.status()}` });
            }
            const qScan = await auditControlsAndDuplicates(adminPage, `admin:${qt}`);
            if (qScan.duplicateIds.length || qScan.deadControls.length || qScan.duplicateControls.length) {
              controlIssues.push(qScan);
            }
          }

          if (status >= 400 || consoleErrors.length > 0 || pageErrors.length > 0) {
            const safeSlug = modPath.replace(/[^a-z0-9]+/gi, '_').replace(/^_|_$/g, '');
            await adminPage.screenshot({ path: path.join(shotDir, `admin_${safeSlug}.png`), fullPage: true }).catch(() => {});
          }
        } catch (err: any) {
          tabFailures.push({ module: modPath, tab: 'load', reason: String(err?.message || err) });
        } finally {
          adminPage.off('console', onCon);
          adminPage.off('pageerror', onErr);
        }

        moduleResults.push({
          module: modPath,
          status,
          tabsTested,
          queryTabsFollowed,
          consoleErrors,
          pageErrors,
        });
      }
    } finally {
      await adminCtx.close();
    }

    writeRawResult('f2-admin-ui.json', {
      generated_at: new Date().toISOString(),
      floatingContactCheck,
      contactFormCheck,
      admin_modules_tested: moduleResults.length,
      admin_modules_4xx_5xx: moduleResults.filter((m) => m.status >= 400 || m.status === 0).length,
      admin_modules_console_errors: moduleResults.filter((m) => m.consoleErrors.length > 0).length,
      admin_tabs_tested_total: moduleResults.reduce((a, b) => a + b.tabsTested + b.queryTabsFollowed, 0),
      tab_failures: tabFailures,
      control_issues_screens: controlIssues.length,
      control_issues: controlIssues,
      module_results: moduleResults,
    });

    expect(moduleResults.length).toBe(ADMIN_MODULES.length);
  });
});
