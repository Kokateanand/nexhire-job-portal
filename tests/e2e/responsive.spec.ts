import { test } from '@playwright/test';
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

interface ResponsiveFinding {
  role: TestRole;
  path: string;
  viewport: string;
  horizontalOverflowPx: number;
  offscreenCount: number;
  buttonTextOverflowCount: number;
  smallTouchTargetCount: number;
  smallFontCount: number;
  headerOverlapCount: number;
  screenshot: string;
}

const findings: ResponsiveFinding[] = [];

test.describe('F1 Multi-Viewport Responsive Checks & Visual Baseline', () => {
  test.afterAll(() => {
    writeRawResult('responsive-results.json', {
      generated_at: new Date().toISOString(),
      total_checks: findings.length,
      with_horizontal_overflow: findings.filter((f) => f.horizontalOverflowPx > 2).length,
      findings,
    });
  });

  test('Capture screenshots and layout checks across key role routes', async ({ browser, baseURL }) => {
    const manifest = loadSeedManifest();
    const url = baseURL || 'http://127.0.0.1:8012';
    const shotDir = ensureResultsDir('screenshots/responsive');
    const targets: Array<{ role: TestRole; route: string; slug: string }> = [
      { role: 'anonymous', route: '/', slug: 'home' },
      { role: 'anonymous', route: '/jobs', slug: 'jobs' },
      { role: 'anonymous', route: `/jobs/${manifest.job_slugs?.active || 'f1-job-active'}`, slug: 'job-detail' },
      { role: 'anonymous', route: '/login', slug: 'login' },
      { role: 'jobseeker', route: '/seeker/dashboard', slug: 'seeker-dashboard' },
      { role: 'recruiter_approved', route: '/recruiter/dashboard', slug: 'recruiter-dashboard' },
      { role: 'admin', route: '/admin/dashboard', slug: 'admin-dashboard' },
      { role: 'admin', route: '/admin/settings', slug: 'admin-settings' },
    ];

    const byRole = new Map<TestRole, Array<{ route: string; slug: string }>>();
    for (const t of targets) {
      if (!byRole.has(t.role)) byRole.set(t.role, []);
      byRole.get(t.role)!.push({ route: t.route, slug: t.slug });
    }

    for (const [role, routes] of byRole.entries()) {
      const ctx = await createRoleContext(browser, role, url);
      const page = await ctx.newPage();
      try {
        for (const item of routes) {
          for (const vp of VIEWPORTS) {
            await page.setViewportSize({ width: vp.width, height: vp.height });
            await page.goto(item.route, { waitUntil: 'domcontentloaded' });
            await page.waitForTimeout(250);

            const metrics = await page.evaluate(() => {
              const docEl = document.documentElement;
              const overflowPx = Math.max(0, Math.round(docEl.scrollWidth - window.innerWidth));
              let offscreenCount = 0;
              let buttonTextOverflowCount = 0;
              let smallTouchTargetCount = 0;
              let smallFontCount = 0;
              let headerOverlapCount = 0;

              const isMobile = window.innerWidth <= 768;
              const header = document.querySelector('header, .navbar, .topbar, .admin-topbar');
              const headerRect = header ? header.getBoundingClientRect() : null;

              for (const el of Array.from(document.querySelectorAll('a, button, input, select, textarea, h1, h2, p'))) {
                const style = window.getComputedStyle(el);
                if (style.display === 'none' || style.visibility === 'hidden' || style.opacity === '0') continue;
                const r = el.getBoundingClientRect();
                if (r.width === 0 || r.height === 0) continue;

                if (r.right > window.innerWidth + 2 || r.left < -2) {
                  offscreenCount++;
                }

                const fontPx = parseFloat(style.fontSize || '14');
                if (fontPx > 0 && fontPx < 12 && (el.textContent || '').trim().length > 0) {
                  smallFontCount++;
                }

                if (el.tagName === 'BUTTON' || el.classList.contains('btn')) {
                  if (el.scrollWidth > el.clientWidth + 4) {
                    buttonTextOverflowCount++;
                  }
                }

                if (isMobile && (el.tagName === 'BUTTON' || el.tagName === 'A' || el.tagName === 'INPUT')) {
                  if (r.height < 44 && r.width < 44) {
                    smallTouchTargetCount++;
                  }
                }

                if (headerRect && headerRect.height > 0 && headerRect.top === 0 && el.tagName === 'H1') {
                  if (r.top < headerRect.bottom - 2 && r.bottom > headerRect.top) {
                    headerOverlapCount++;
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
              };
            });

            const shotName = `${item.slug}__${vp.name}.png`;
            const shotPath = path.join(shotDir, shotName);
            await page.screenshot({ path: shotPath, fullPage: true });

            findings.push({
              role,
              path: item.route,
              viewport: vp.name,
              horizontalOverflowPx: metrics.overflowPx,
              offscreenCount: metrics.offscreenCount,
              buttonTextOverflowCount: metrics.buttonTextOverflowCount,
              smallTouchTargetCount: metrics.smallTouchTargetCount,
              smallFontCount: metrics.smallFontCount,
              headerOverlapCount: metrics.headerOverlapCount,
              screenshot: path.relative(RESULTS_DIR, shotPath).replace(/\\/g, '/'),
            });
          }
        }
      } finally {
        await ctx.close();
      }
    }
  });
});
