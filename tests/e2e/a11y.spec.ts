import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { createRoleContext, TestRole } from './helpers/auth';
import { loadSeedManifest, writeRawResult } from './helpers/report';

interface A11yPageReport {
  role: TestRole;
  path: string;
  criticalCount: number;
  seriousCount: number;
  moderateCount: number;
  minorCount: number;
  violations: Array<{
    id: string;
    impact: string;
    description: string;
    nodes: number;
    targets: string[];
  }>;
}

const a11yReports: A11yPageReport[] = [];

test.describe('F1 Accessibility Audit (axe-core WCAG 2.1 AA)', () => {
  test.afterAll(() => {
    writeRawResult('a11y-results.json', {
      generated_at: new Date().toISOString(),
      pages_checked: a11yReports.length,
      critical_total: a11yReports.reduce((a, b) => a + b.criticalCount, 0),
      serious_total: a11yReports.reduce((a, b) => a + b.seriousCount, 0),
      pages: a11yReports,
    });
  });

  test('Audit key public and authenticated pages with axe-core', async ({ browser, baseURL }) => {
    const manifest = loadSeedManifest();
    const url = baseURL || 'http://127.0.0.1:8012';
    const targets: Array<{ role: TestRole; route: string }> = [
      { role: 'anonymous', route: '/' },
      { role: 'anonymous', route: '/jobs' },
      { role: 'anonymous', route: `/jobs/${manifest.job_slugs?.active || 'f1-job-active'}` },
      { role: 'anonymous', route: '/login' },
      { role: 'anonymous', route: '/register' },
      { role: 'jobseeker', route: '/seeker/dashboard' },
      { role: 'recruiter_approved', route: '/recruiter/dashboard' },
      { role: 'admin', route: '/admin/dashboard' },
    ];

    const byRole = new Map<TestRole, string[]>();
    for (const t of targets) {
      if (!byRole.has(t.role)) byRole.set(t.role, []);
      byRole.get(t.role)!.push(t.route);
    }

    for (const [role, routes] of byRole.entries()) {
      const ctx = await createRoleContext(browser, role, url);
      const page = await ctx.newPage();
      try {
        for (const r of routes) {
          await page.goto(r, { waitUntil: 'domcontentloaded' });
          await page.waitForTimeout(300);

          const res = await new AxeBuilder({ page })
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
            .analyze();

          const mapped = res.violations.map((v) => ({
            id: v.id,
            impact: v.impact || 'minor',
            description: v.description,
            nodes: v.nodes.length,
            targets: v.nodes.slice(0, 5).map((n) => n.target.join(' ')),
          }));

          a11yReports.push({
            role,
            path: r,
            criticalCount: mapped.filter((m) => m.impact === 'critical').length,
            seriousCount: mapped.filter((m) => m.impact === 'serious').length,
            moderateCount: mapped.filter((m) => m.impact === 'moderate').length,
            minorCount: mapped.filter((m) => m.impact === 'minor').length,
            violations: mapped,
          });
        }
      } finally {
        await ctx.close();
      }
    }

    expect(a11yReports.length).toBeGreaterThan(0);
  });
});
