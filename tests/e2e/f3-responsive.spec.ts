import { test, expect, Page } from '@playwright/test';
import path from 'node:path';
import { createRoleContext, TestRole } from './helpers/auth';
import { ensureResultsDir, loadSeedManifest, RESULTS_DIR, writeRawResult } from './helpers/report';

const VIEWPORTS = [
  { name: '360x800', width: 360, height: 800 },
  { name: '390x844', width: 390, height: 844 },
  { name: '844x390-landscape', width: 844, height: 390 },
  { name: '768x1024', width: 768, height: 1024 },
  { name: '1024x768', width: 1024, height: 768 },
  { name: '1366x768', width: 1366, height: 768 },
  { name: '1920x1080', width: 1920, height: 1080 },
];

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

async function runDomChecks(page: Page) {
  return page.evaluate(() => {
    const docEl = document.documentElement;
    const overflowPx = Math.max(0, Math.round(docEl.scrollWidth - window.innerWidth));
    let offscreenCount = 0;
    let buttonTextOverflowCount = 0;
    let smallTouchTargetCount = 0;
    let smallFontCount = 0;
    let headerOverlapCount = 0;
    let modalTallerThanScreenCount = 0;
    let modalMissingCloseIconCount = 0;

    const isMobile = window.innerWidth <= 768;
    const header = document.querySelector('header, .navbar, .topbar, .admin-topbar');
    const headerStyle = header ? window.getComputedStyle(header) : null;
    const headerIsFixed = headerStyle && (headerStyle.position === 'fixed' || headerStyle.position === 'sticky');
    const headerRect = header && headerIsFixed ? header.getBoundingClientRect() : null;

    for (const el of Array.from(document.querySelectorAll('a, button, input:not([type="hidden"]), select, textarea, h1, h2, h3, p, span'))) {
      const style = window.getComputedStyle(el);
      if (style.display === 'none' || style.visibility === 'hidden' || style.opacity === '0') continue;
      const r = el.getBoundingClientRect();
      if (r.width === 0 || r.height === 0) continue;

      if (r.right > window.innerWidth + 2 || r.left < -2) {
        offscreenCount++;
      }

      const fontPx = parseFloat(style.fontSize || '14');
      if (fontPx > 0 && fontPx < 12 && (el.textContent || '').trim().length > 0 && !el.closest('.badge, .chip, .tag')) {
        smallFontCount++;
      }

      if (el.tagName === 'BUTTON' || el.classList.contains('btn')) {
        if (el.scrollWidth > el.clientWidth + 4) {
          buttonTextOverflowCount++;
        }
      }

      if (isMobile && ['BUTTON', 'A', 'INPUT', 'SELECT'].includes(el.tagName) && !el.closest('td, .breadcrumb, footer')) {
        if (r.height < 44 || r.width < 44) {
          smallTouchTargetCount++;
        }
      }

      if (headerRect && headerRect.height > 0 && headerRect.top <= 1 && (el.tagName === 'H1' || el.classList.contains('dashboard-title'))) {
        if (r.top >= 0 && r.top < headerRect.bottom - 2 && r.bottom > headerRect.top) {
          headerOverlapCount++;
        }
      }
    }

    // Modal checks for currently visible open modals
    const modalSelectors = '.modal.show, .modal.active, .one-click-modal.active, .custom-modal.active, [role="dialog"][aria-modal="true"], dialog[open]';
    for (const mod of Array.from(document.querySelectorAll(modalSelectors))) {
      const ms = window.getComputedStyle(mod);
      if (ms.display === 'none' || ms.visibility === 'hidden') continue;
      const panel = mod.querySelector('.modal-content, .modal-dialog, .one-click-modal-content, .nh-modal-panel, .modal-panel') || mod;
      const pr = panel.getBoundingClientRect();
      if (pr.height === 0) continue;
      if (pr.height > window.innerHeight + 2) {
        modalTallerThanScreenCount++;
      }
      const closeBtn = mod.querySelector('button[aria-label*="close" i], .close, .modal-close, .modal-close-btn, .one-click-close-btn, [data-dismiss], [data-bs-dismiss], [data-csp-click*="close" i]');
      if (!closeBtn) {
        modalMissingCloseIconCount++;
      } else {
        const cs = window.getComputedStyle(closeBtn);
        const cr = closeBtn.getBoundingClientRect();
        if (cs.display === 'none' || cs.visibility === 'hidden' || cr.width === 0 || cr.height === 0) {
          modalMissingCloseIconCount++;
        }
      }
    }

    return {
      overflowPx,
      offscreenCount,
      buttonTextOverflowCount,
      smallTouchTargetCount,
      smallFontCount,
      headerOverlapCount,
      modalTallerThanScreenCount,
      modalMissingCloseIconCount,
    };
  });
}

test.describe('F3-3 Full Multi-Viewport Responsive & Visual Baseline Suite', () => {
  test('Capture baseline screenshots & inspect all checks across pages, admin tabs, and open modal', async ({ browser, baseURL }) => {
    test.setTimeout(900_000);
    const url = baseURL || 'http://127.0.0.1:8012';
    const manifest = loadSeedManifest();
    const shotDir = ensureResultsDir('f3-responsive-baseline');
    const results: any[] = [];

    const nonAdminTargets: Array<{ role: TestRole; route: string; slug: string }> = [
      { role: 'anonymous', route: '/', slug: 'pub_home' },
      { role: 'anonymous', route: '/jobs', slug: 'pub_jobs' },
      { role: 'anonymous', route: `/jobs/${manifest.job_slugs?.active || 'f1-job-active'}`, slug: 'pub_job_detail' },
      { role: 'anonymous', route: `/companies/${manifest.company_slugs?.approved || 'f1-approved-tech'}`, slug: 'pub_company' },
      { role: 'anonymous', route: `/blogs/${manifest.blog?.slug || 'f1-test-career-guide'}`, slug: 'pub_blog' },
      { role: 'anonymous', route: '/pricing', slug: 'pub_pricing' },
      { role: 'anonymous', route: '/tools', slug: 'pub_tools' },
      { role: 'anonymous', route: '/about', slug: 'pub_about' },
      { role: 'anonymous', route: '/contact', slug: 'pub_contact' },
      { role: 'anonymous', route: '/faqs', slug: 'pub_faqs' },
      { role: 'anonymous', route: '/login', slug: 'pub_login' },
      { role: 'anonymous', route: '/register', slug: 'pub_register' },
      { role: 'anonymous', route: '/forgot-password', slug: 'pub_forgot_password' },
      { role: 'jobseeker', route: '/seeker/dashboard', slug: 'seeker_dashboard' },
      { role: 'jobseeker', route: '/seeker/profile', slug: 'seeker_profile' },
      { role: 'jobseeker', route: '/seeker/applications', slug: 'seeker_applications' },
      { role: 'jobseeker', route: '/seeker/saved-jobs', slug: 'seeker_saved_jobs' },
      { role: 'jobseeker', route: '/seeker/job-alerts', slug: 'seeker_job_alerts' },
      { role: 'jobseeker', route: '/seeker/settings', slug: 'seeker_settings' },
      { role: 'jobseeker', route: '/messages', slug: 'seeker_messages' },
      { role: 'recruiter_approved', route: '/recruiter/dashboard', slug: 'recruiter_dashboard' },
      { role: 'recruiter_approved', route: '/recruiter/jobs', slug: 'recruiter_jobs' },
      { role: 'recruiter_approved', route: '/recruiter/jobs/create', slug: 'recruiter_jobs_create' },
      { role: 'recruiter_approved', route: '/recruiter/applicants', slug: 'recruiter_applicants' },
      { role: 'recruiter_approved', route: '/recruiter/company', slug: 'recruiter_company' },
      { role: 'recruiter_approved', route: '/recruiter/plans', slug: 'recruiter_plans' },
      { role: 'recruiter_approved', route: '/recruiter/ads', slug: 'recruiter_ads' },
      { role: 'recruiter_approved', route: '/recruiter/interviews', slug: 'recruiter_interviews' },
      { role: 'recruiter_approved', route: '/recruiter/settings', slug: 'recruiter_settings' },
    ];

    const recordAcrossViewports = async (page: Page, role: TestRole, screenLabel: string, slug: string, captureAllViewports: boolean) => {
      const vpList = captureAllViewports ? VIEWPORTS : [VIEWPORTS[1], VIEWPORTS[5]];
      for (const vp of vpList) {
        await page.setViewportSize({ width: vp.width, height: vp.height });
        await page.waitForTimeout(80);
        const m = await runDomChecks(page);
        const shotPath = path.join(shotDir, `${slug}__${vp.name}.png`);
        await page.screenshot({ path: shotPath, fullPage: true }).catch(() => {});
        results.push({
          role,
          screen: screenLabel,
          viewport: vp.name,
          ...m,
          screenshot: path.relative(RESULTS_DIR, shotPath).replace(/\\/g, '/'),
        });
      }
    };

    const byRole = new Map<TestRole, Array<{ route: string; slug: string }>>();
    for (const t of nonAdminTargets) {
      if (!byRole.has(t.role)) byRole.set(t.role, []);
      byRole.get(t.role)!.push({ route: t.route, slug: t.slug });
    }

    for (const [role, routes] of byRole.entries()) {
      const ctx = await createRoleContext(browser, role, url);
      const page = await ctx.newPage();
      try {
        for (const item of routes) {
          await page.goto(item.route, { waitUntil: 'domcontentloaded', timeout: 25000 });
          await page.waitForTimeout(150);
          await recordAcrossViewports(page, role, item.route, item.slug, true);
        }

        // Explicitly open One-Click Apply Modal as jobseeker & check all 7 viewports for modal height/close icon
        if (role === 'jobseeker') {
          await page.goto(`/jobs/${manifest.job_slugs?.active || 'f1-job-active'}`, { waitUntil: 'domcontentloaded' });
          const applyTrigger = page.locator('[data-csp-click="openOneClickApplyModal"], button:has-text("Apply Now"), button:has-text("One-Click Apply")').first();
          if ((await applyTrigger.count()) > 0 && (await applyTrigger.isVisible())) {
            await applyTrigger.click();
            await page.waitForTimeout(200);
            await recordAcrossViewports(page, 'jobseeker', '/jobs/[active]#oneClickApplyModal', 'modal_one_click_apply', true);
          }
        }
      } finally {
        await ctx.close();
      }
    }

    // All Admin Modules & All Tabs at all 7 viewports (and tabs at all 7 viewports)
    const adminCtx = await createRoleContext(browser, 'admin', url);
    const adminPage = await adminCtx.newPage();
    try {
      for (const modPath of ADMIN_MODULES) {
        await adminPage.goto(modPath, { waitUntil: 'domcontentloaded', timeout: 25000 });
        await adminPage.waitForTimeout(120);
        const modSlug = 'adm_' + modPath.replace(/^\/admin\/?/, '').replace(/[^a-z0-9]+/gi, '_').replace(/^_|_$/g, '');
        await recordAcrossViewports(adminPage, 'admin', modPath, modSlug, true);

        // Reset viewport to desktop to click visible tabs reliably, then snapshot all 7 viewports per tab
        await adminPage.setViewportSize({ width: 1366, height: 768 });
        const tabLoc = adminPage.locator('[role="tab"], .tab-btn, .nav-tab, .settings-tab, [data-tab], [data-bs-toggle="tab"]');
        const tCount = await tabLoc.count();
        for (let i = 0; i < tCount; i++) {
          const tEl = tabLoc.nth(i);
          if (!(await tEl.isVisible().catch(() => false))) continue;
          const label = ((await tEl.textContent()) || `tab_${i}`).trim().replace(/[^a-z0-9]+/gi, '_').slice(0, 28);
          await tEl.click({ timeout: 3000 }).catch(() => {});
          await adminPage.waitForTimeout(100);
          await recordAcrossViewports(adminPage, 'admin', `${modPath}#tab:${label}`, `${modSlug}__tab_${i}_${label}`, true);
        }
      }
    } finally {
      await adminCtx.close();
    }

    const summary = {
      generated_at: new Date().toISOString(),
      total_checks: results.length,
      horizontal_overflow_cases: results.filter((r) => r.overflowPx > 2).length,
      offscreen_cases: results.filter((r) => r.offscreenCount > 0).length,
      button_text_overflow_cases: results.filter((r) => r.buttonTextOverflowCount > 0).length,
      small_touch_target_cases: results.filter((r) => r.smallTouchTargetCount > 0).length,
      small_font_cases: results.filter((r) => r.smallFontCount > 0).length,
      header_overlap_cases: results.filter((r) => r.headerOverlapCount > 0).length,
      modal_taller_than_screen_cases: results.filter((r) => r.modalTallerThanScreenCount > 0).length,
      modal_missing_close_icon_cases: results.filter((r) => r.modalMissingCloseIconCount > 0).length,
      results,
    };

    writeRawResult('f3-responsive-results.json', summary);
    expect(results.length).toBeGreaterThan(200);
  });
});
