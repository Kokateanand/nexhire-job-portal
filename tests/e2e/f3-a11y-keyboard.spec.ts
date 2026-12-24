import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { createRoleContext, TestRole } from './helpers/auth';
import { loadSeedManifest, writeRawResult } from './helpers/report';

const ALL_PAGES_FOR_A11Y: Array<{ role: TestRole; paths: string[] }> = [
  {
    role: 'anonymous',
    paths: ['/', '/jobs', '/pricing', '/tools', '/about', '/contact', '/faqs', '/companies', '/blogs', '/login', '/register', '/forgot-password'],
  },
  {
    role: 'jobseeker',
    paths: ['/seeker/dashboard', '/seeker/profile', '/seeker/applications', '/seeker/saved-jobs', '/seeker/job-alerts', '/seeker/settings', '/messages', '/notifications'],
  },
  {
    role: 'recruiter_approved',
    paths: ['/recruiter/dashboard', '/recruiter/jobs', '/recruiter/jobs/create', '/recruiter/applicants', '/recruiter/company', '/recruiter/plans', '/recruiter/ads', '/recruiter/interviews', '/recruiter/settings'],
  },
  {
    role: 'admin',
    paths: [
      '/admin/dashboard', '/admin/users', '/admin/jobs', '/admin/jobs/create', '/admin/scrapers',
      '/admin/companies', '/admin/teams', '/admin/categories', '/admin/locations', '/admin/reviews',
      '/admin/fraud-reports', '/admin/ads', '/admin/cms/blogs', '/admin/cms/blogs/create',
      '/admin/cms/faqs', '/admin/menus', '/admin/cms/pages', '/admin/seo/dashboard', '/admin/seo/pages',
      '/admin/seo/redirects', '/admin/seo/audit', '/admin/seo/sitemap', '/admin/seo/robots',
      '/admin/media', '/admin/communities', '/admin/interview-questions', '/admin/chatbot-feedback',
      '/admin/email-queue', '/admin/job-alerts', '/admin/messages-monitor', '/admin/reports',
      '/admin/hiring-reports', '/admin/subscriptions', '/admin/payments/attention', '/admin/referrals',
      '/admin/activity-log', '/admin/llm', '/admin/data-exchange', '/admin/customization',
      '/admin/settings', '/admin/maintenance', '/admin/updates', '/admin/system-logs',
      '/admin/profile', '/admin/security', '/admin/contact-messages',
    ],
  },
];

test.describe('F3-4 Full Axe-Core Accessibility & Keyboard Navigation Audit', () => {
  test('Run axe-core WCAG 2.1 AA across all pages & keyboard-only navigation on login, apply, post job, checkout', async ({ browser, baseURL }) => {
    test.setTimeout(900_000);
    const url = baseURL || 'http://127.0.0.1:8012';
    const manifest = loadSeedManifest();
    const pages: any[] = [];
    const criticalAndSerious: any[] = [];

    for (const group of ALL_PAGES_FOR_A11Y) {
      const rolePaths = [...group.paths];
      if (group.role === 'anonymous') {
        rolePaths.push(`/jobs/${manifest.job_slugs?.active || 'f1-job-active'}`);
        rolePaths.push(`/companies/${manifest.company_slugs?.approved || 'f1-approved-tech'}`);
        rolePaths.push(`/blogs/${manifest.blog?.slug || 'f1-test-career-guide'}`);
      }
      const ctx = await createRoleContext(browser, group.role, url);
      const page = await ctx.newPage();
      try {
        for (const p of rolePaths) {
          await page.goto(p, { waitUntil: 'domcontentloaded', timeout: 25000 });
          await page.waitForTimeout(150);
          const res = await new AxeBuilder({ page })
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
            .analyze();

          const mapped = res.violations.map((v) => ({
            id: v.id,
            impact: v.impact || 'minor',
            description: v.description,
            helpUrl: v.helpUrl,
            nodes: v.nodes.length,
            targets: v.nodes.slice(0, 5).map((n) => n.target.join(' ')),
          }));
          const crit = mapped.filter((m) => m.impact === 'critical');
          const ser = mapped.filter((m) => m.impact === 'serious');

          pages.push({
            role: group.role,
            path: p,
            criticalCount: crit.length,
            seriousCount: ser.length,
            moderateCount: mapped.filter((m) => m.impact === 'moderate').length,
            minorCount: mapped.filter((m) => m.impact === 'minor').length,
          });
          for (const item of [...crit, ...ser]) {
            criticalAndSerious.push({ role: group.role, path: p, ...item });
          }
        }
      } finally {
        await ctx.close();
      }
    }

    // Keyboard-only Flow Tests (no mouse clicks)
    const keyboardTests: any[] = [];

    // 1. Keyboard Login (/login)
    {
      const ctx = await createRoleContext(browser, 'anonymous', url);
      const page = await ctx.newPage();
      let passed = false;
      let detail = '';
      try {
        await page.goto('/login', { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(2100);
        let reachedEmail = false;
        for (let i = 0; i < 40; i++) {
          await page.keyboard.press('Tab');
          const name = await page.evaluate(() => document.activeElement?.getAttribute('name') || '');
          if (name === 'email') {
            reachedEmail = true;
            break;
          }
        }
        if (reachedEmail) {
          await page.keyboard.type('f1_seeker@example.test');
          await page.keyboard.press('Tab');
          const pwdActive = await page.evaluate(() => document.activeElement?.getAttribute('name') || '');
          if (pwdActive === 'password') {
            await page.keyboard.type('TestPass#2026!');
            // Tab to submit or press Enter in password field
            await Promise.all([
              page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 10000 }).catch(() => null),
              page.keyboard.press('Enter'),
            ]);
            passed = page.url().includes('/seeker');
            detail = `landed=${page.url()}`;
          } else {
            detail = `expected password next, got ${pwdActive}`;
          }
        } else {
          detail = 'Tab loop did not reach email input within 40 presses';
        }
      } catch (e: any) {
        detail = String(e?.message || e);
      } finally {
        await ctx.close();
      }
      keyboardTests.push({ flow: 'login', status: passed ? 'PASS' : 'FAIL', detail });
    }

    // 2. Keyboard Apply (/jobs/f1-job-active as jobseeker)
    {
      const ctx = await createRoleContext(browser, 'jobseeker', url);
      const page = await ctx.newPage();
      let passed = false;
      let detail = '';
      try {
        await page.goto(`/jobs/${manifest.job_slugs?.active || 'f1-job-active'}`, { waitUntil: 'domcontentloaded' });
        let reachedTrigger = false;
        for (let i = 0; i < 120; i++) {
          await page.keyboard.press('Tab');
          const match = await page.evaluate(() => {
            const ae = document.activeElement;
            if (!ae) return false;
            const csp = ae.getAttribute('data-csp-click') || '';
            const txt = (ae.textContent || '').toLowerCase();
            return csp === 'openOneClickApplyModal' || txt.includes('apply now') || txt.includes('one-click apply');
          });
          if (match) {
            reachedTrigger = true;
            break;
          }
        }
        if (reachedTrigger) {
          await page.keyboard.press('Enter');
          await page.waitForTimeout(300);
          const modalOpen = await page.locator('#oneClickApplyModal').evaluate((el) => {
            const st = getComputedStyle(el);
            return st.display !== 'none' && st.visibility !== 'hidden';
          }).catch(() => false);
          let tabInsideModal = 0;
          if (modalOpen) {
            for (let k = 0; k < 15; k++) {
              await page.keyboard.press('Tab');
              const inModal = await page.evaluate(() => Boolean(document.activeElement?.closest('#oneClickApplyModal')));
              if (inModal) tabInsideModal++;
            }
          }
          passed = modalOpen && tabInsideModal > 0;
          detail = `trigger_via_tab=${reachedTrigger}, modal_open=${modalOpen}, focus_hits_in_modal=${tabInsideModal}`;
        } else {
          detail = 'Apply trigger not reached via Tab within 120 steps';
        }
      } catch (e: any) {
        detail = String(e?.message || e);
      } finally {
        await ctx.close();
      }
      keyboardTests.push({ flow: 'apply', status: passed ? 'PASS' : 'FAIL', detail });
    }

    // 3. Keyboard Post Job (/recruiter/jobs/create as recruiter_approved)
    {
      const ctx = await createRoleContext(browser, 'recruiter_approved', url);
      const page = await ctx.newPage();
      let passed = false;
      let detail = '';
      try {
        await page.goto('/recruiter/jobs/create', { waitUntil: 'domcontentloaded' });
        const focusChain: string[] = [];
        for (let i = 0; i < 80; i++) {
          await page.keyboard.press('Tab');
          const idOrName = await page.evaluate(() => {
            const ae = document.activeElement;
            if (!ae || ae === document.body) return '';
            return ae.getAttribute('name') || ae.getAttribute('id') || ae.tagName;
          });
          if (idOrName) focusChain.push(idOrName);
        }
        const uniqueFocused = new Set(focusChain);
        const reachedTitle = focusChain.includes('title');
        const reachedSubmit = focusChain.some((x) => x.toLowerCase().includes('submit') || x === 'BUTTON');
        passed = reachedTitle && uniqueFocused.size >= 8;
        detail = `reached_title=${reachedTitle}, unique_focusables=${uniqueFocused.size}, has_submit=${reachedSubmit}`;
      } catch (e: any) {
        detail = String(e?.message || e);
      } finally {
        await ctx.close();
      }
      keyboardTests.push({ flow: 'post_job', status: passed ? 'PASS' : 'FAIL', detail });
    }

    // 4. Keyboard Checkout (/recruiter/plans -> select plan as recruiter_approved)
    {
      const ctx = await createRoleContext(browser, 'recruiter_approved', url);
      const page = await ctx.newPage();
      let passed = false;
      let detail = '';
      try {
        await page.goto('/recruiter/plans', { waitUntil: 'domcontentloaded' });
        let reachedPlanBtn = false;
        for (let i = 0; i < 90; i++) {
          await page.keyboard.press('Tab');
          const isPlanAction = await page.evaluate(() => {
            const ae = document.activeElement as HTMLElement | null;
            if (!ae) return false;
            const form = ae.closest('form');
            const action = form?.getAttribute('action') || '';
            return (ae.tagName === 'BUTTON' || ae.getAttribute('type') === 'submit') && (action.includes('subscribe') || action.includes('checkout'));
          });
          if (isPlanAction) {
            reachedPlanBtn = true;
            break;
          }
        }
        if (reachedPlanBtn) {
          await Promise.all([
            page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 10000 }).catch(() => null),
            page.keyboard.press('Enter'),
          ]);
          const destUrl = page.url();
          let checkoutFocused = 0;
          for (let k = 0; k < 20; k++) {
            await page.keyboard.press('Tab');
            const ok = await page.evaluate(() => Boolean(document.activeElement && document.activeElement !== document.body));
            if (ok) checkoutFocused++;
          }
          passed = destUrl.includes('/recruiter/') && checkoutFocused > 0;
          detail = `checkout_url=${destUrl}, focus_controls=${checkoutFocused}`;
        } else {
          detail = 'Plan subscribe button not reached via Tab';
        }
      } catch (e: any) {
        detail = String(e?.message || e);
      } finally {
        await ctx.close();
      }
      keyboardTests.push({ flow: 'checkout', status: passed ? 'PASS' : 'FAIL', detail });
    }

    writeRawResult('f3-a11y-results.json', {
      generated_at: new Date().toISOString(),
      pages_checked: pages.length,
      critical_total: pages.reduce((a, b) => a + b.criticalCount, 0),
      serious_total: pages.reduce((a, b) => a + b.seriousCount, 0),
      moderate_total: pages.reduce((a, b) => a + b.moderateCount, 0),
      minor_total: pages.reduce((a, b) => a + b.minorCount, 0),
      critical_and_serious_findings: criticalAndSerious,
      keyboard_tests: keyboardTests,
      pages,
    });

    expect(pages.length).toBeGreaterThan(20);
  });
});
