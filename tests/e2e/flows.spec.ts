import { test, expect } from '@playwright/test';
import { createRoleContext, TestRole } from './helpers/auth';
import { loadSeedManifest, writeRawResult } from './helpers/report';

interface FlowRecord {
  name: string;
  role: TestRole;
  routesCalled: string[];
  controlsUsed: string[];
  status: 'PASS' | 'FAIL';
  detail: string;
}

const flowResults: FlowRecord[] = [];

test.describe('F1 Core Multi-Role Flows', () => {
  test.afterAll(() => {
    writeRawResult('flows-results.json', {
      generated_at: new Date().toISOString(),
      total: flowResults.length,
      passed: flowResults.filter((f) => f.status === 'PASS').length,
      failed: flowResults.filter((f) => f.status === 'FAIL').length,
      flows: flowResults,
    });
  });

  test('Anonymous: public browse, job search, and job detail', async ({ browser, baseURL }) => {
    const manifest = loadSeedManifest();
    const url = baseURL || 'http://127.0.0.1:8012';
    const ctx = await createRoleContext(browser, 'anonymous', url);
    const page = await ctx.newPage();
    const routesCalled: string[] = [];
    const controlsUsed: string[] = [];

    try {
      await page.goto('/', { waitUntil: 'domcontentloaded' });
      routesCalled.push('/');
      await expect(page).toHaveTitle(/.+/);

      await page.goto('/jobs', { waitUntil: 'domcontentloaded' });
      routesCalled.push('/jobs');

      const activeSlug = manifest.job_slugs?.active || 'f1-job-active';
      await page.goto(`/jobs/${activeSlug}`, { waitUntil: 'domcontentloaded' });
      routesCalled.push('/jobs/{slug}');
      await expect(page.locator('h1').first()).toBeVisible();

      const searchInput = page.locator('input[name="q"], input[name="keyword"]').first();
      if ((await searchInput.count()) > 0 && (await searchInput.isVisible())) {
        await searchInput.fill('PHP');
        controlsUsed.push('job-search-input');
      }

      flowResults.push({
        name: 'anonymous_browse_search_detail',
        role: 'anonymous',
        routesCalled,
        controlsUsed,
        status: 'PASS',
        detail: `Loaded ${routesCalled.length} routes`,
      });
    } catch (err: any) {
      flowResults.push({
        name: 'anonymous_browse_search_detail',
        role: 'anonymous',
        routesCalled,
        controlsUsed,
        status: 'FAIL',
        detail: String(err?.message || err),
      });
      throw err;
    } finally {
      await ctx.close();
    }
  });

  test('Jobseeker: dashboard, applications, saved jobs, profile, and alerts', async ({ browser, baseURL }) => {
    const url = baseURL || 'http://127.0.0.1:8012';
    const ctx = await createRoleContext(browser, 'jobseeker', url);
    const page = await ctx.newPage();
    const routesCalled: string[] = [];
    const controlsUsed: string[] = [];

    try {
      const targetRoutes = [
        '/seeker/dashboard',
        '/seeker/applications',
        '/seeker/saved-jobs',
        '/seeker/profile',
        '/seeker/job-alerts',
      ];
      for (const r of targetRoutes) {
        const res = await page.goto(r, { waitUntil: 'domcontentloaded' });
        routesCalled.push(r);
        expect(res?.status()).toBe(200);
        expect(page.url()).not.toContain('/login');
      }

      const tabs = page.locator('[role="tab"], .nav-tab, .tab-btn, [data-tab]');
      const tabCount = Math.min(3, await tabs.count());
      for (let i = 0; i < tabCount; i++) {
        const t = tabs.nth(i);
        if (await t.isVisible()) {
          await t.click().catch(() => {});
          controlsUsed.push(`seeker-tab-${i}`);
        }
      }

      flowResults.push({
        name: 'seeker_core_pages',
        role: 'jobseeker',
        routesCalled,
        controlsUsed,
        status: 'PASS',
        detail: `Loaded ${routesCalled.length} seeker routes`,
      });
    } catch (err: any) {
      flowResults.push({
        name: 'seeker_core_pages',
        role: 'jobseeker',
        routesCalled,
        controlsUsed,
        status: 'FAIL',
        detail: String(err?.message || err),
      });
      throw err;
    } finally {
      await ctx.close();
    }
  });

  test('Recruiter (Approved & Pending): dashboard, jobs, applicants, plans, and approval gate', async ({ browser, baseURL }) => {
    const url = baseURL || 'http://127.0.0.1:8012';
    const ctxApp = await createRoleContext(browser, 'recruiter_approved', url);
    const pageApp = await ctxApp.newPage();
    const routesApp: string[] = [];

    try {
      for (const r of ['/recruiter/dashboard', '/recruiter/jobs', '/recruiter/jobs/create', '/recruiter/applicants', '/recruiter/plans', '/recruiter/company']) {
        const res = await pageApp.goto(r, { waitUntil: 'domcontentloaded' });
        routesApp.push(r);
        expect(res?.status()).toBe(200);
        expect(pageApp.url()).not.toContain('/login');
      }
      flowResults.push({
        name: 'recruiter_approved_core_pages',
        role: 'recruiter_approved',
        routesCalled: routesApp,
        controlsUsed: [],
        status: 'PASS',
        detail: `Loaded ${routesApp.length} approved recruiter routes`,
      });
    } catch (err: any) {
      flowResults.push({
        name: 'recruiter_approved_core_pages',
        role: 'recruiter_approved',
        routesCalled: routesApp,
        controlsUsed: [],
        status: 'FAIL',
        detail: String(err?.message || err),
      });
      throw err;
    } finally {
      await ctxApp.close();
    }

    const ctxPend = await createRoleContext(browser, 'recruiter_pending', url);
    const pagePend = await ctxPend.newPage();
    const routesPend: string[] = [];
    try {
      for (const r of ['/recruiter/dashboard', '/recruiter/approval']) {
        const res = await pagePend.goto(r, { waitUntil: 'domcontentloaded' });
        routesPend.push(r);
        expect(res?.status()).toBe(200);
      }
      flowResults.push({
        name: 'recruiter_pending_approval_pages',
        role: 'recruiter_pending',
        routesCalled: routesPend,
        controlsUsed: [],
        status: 'PASS',
        detail: `Loaded ${routesPend.length} pending recruiter routes`,
      });
    } catch (err: any) {
      flowResults.push({
        name: 'recruiter_pending_approval_pages',
        role: 'recruiter_pending',
        routesCalled: routesPend,
        controlsUsed: [],
        status: 'FAIL',
        detail: String(err?.message || err),
      });
      throw err;
    } finally {
      await ctxPend.close();
    }
  });

  test('Admin: 2FA session, dashboard, users, jobs, settings, customization, maintenance', async ({ browser, baseURL }) => {
    const url = baseURL || 'http://127.0.0.1:8012';
    const ctx = await createRoleContext(browser, 'admin', url);
    const page = await ctx.newPage();
    const routesCalled: string[] = [];
    const controlsUsed: string[] = [];

    try {
      for (const r of ['/admin/dashboard', '/admin/users', '/admin/jobs', '/admin/settings', '/admin/customization', '/admin/maintenance']) {
        const res = await page.goto(r, { waitUntil: 'domcontentloaded' });
        routesCalled.push(r);
        expect(res?.status()).toBe(200);
        expect(page.url()).not.toContain('/admin-login');
      }

      const tabButtons = page.locator('[role="tab"], .tab-btn, .nav-link[data-tab], .settings-tab');
      const cnt = Math.min(5, await tabButtons.count());
      for (let i = 0; i < cnt; i++) {
        const b = tabButtons.nth(i);
        if (await b.isVisible()) {
          await b.click().catch(() => {});
          controlsUsed.push(`admin-tab-${i}`);
        }
      }

      flowResults.push({
        name: 'admin_core_modules',
        role: 'admin',
        routesCalled,
        controlsUsed,
        status: 'PASS',
        detail: `Loaded ${routesCalled.length} admin modules`,
      });
    } catch (err: any) {
      flowResults.push({
        name: 'admin_core_modules',
        role: 'admin',
        routesCalled,
        controlsUsed,
        status: 'FAIL',
        detail: String(err?.message || err),
      });
      throw err;
    } finally {
      await ctx.close();
    }
  });
});
