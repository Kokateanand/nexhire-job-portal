import { test } from '@playwright/test';
import { createRoleContext, TestRole } from './helpers/auth';
import { loadSeedManifest, writeRawResult } from './helpers/report';

interface PerfEntry {
  role: TestRole;
  path: string;
  profile: 'desktop' | 'mobile';
  runs: number;
  medianStatus: number;
  medianTtfbMs: number;
  medianDomContentLoadedMs: number;
  medianLoadMs: number;
  medianLcpMs: number;
  medianCls: number;
  medianLongTaskMs: number;
  medianRequests: number;
  medianTransferBytes: number;
  biggestAssets: Array<{ url: string; bytes: number; status: number }>;
}

function median(values: number[]): number {
  if (!values.length) return 0;
  const sorted = [...values].sort((a, b) => a - b);
  const mid = Math.floor(sorted.length / 2);
  return sorted.length % 2 === 0
    ? Number(((sorted[mid - 1] + sorted[mid]) / 2).toFixed(2))
    : Number(sorted[mid].toFixed(2));
}

const perfResults: PerfEntry[] = [];

test.describe('F1 Performance Timing & Asset Weight Checks', () => {
  test.afterAll(() => {
    writeRawResult('perf-results.json', {
      generated_at: new Date().toISOString(),
      pages_measured: perfResults.length,
      results: perfResults,
    });
  });

  test('Measure median timing, LCP/CLS/TBT proxies, request counts, and asset sizes', async ({ browser, baseURL }) => {
    const manifest = loadSeedManifest();
    const url = baseURL || 'http://127.0.0.1:8012';
    const pages: Array<{ role: TestRole; path: string }> = [
      { role: 'anonymous', path: '/' },
      { role: 'anonymous', path: '/jobs' },
      { role: 'anonymous', path: `/jobs/${manifest.job_slugs?.active || 'f1-job-active'}` },
      { role: 'anonymous', path: `/companies/${manifest.company_slugs?.approved || 'f1-approved-tech'}` },
      { role: 'anonymous', path: `/blogs/${manifest.blog?.slug || 'f1-test-career-guide'}` },
      { role: 'anonymous', path: '/login' },
      { role: 'anonymous', path: '/register' },
      { role: 'anonymous', path: '/pricing' },
      { role: 'anonymous', path: '/tools' },
      { role: 'jobseeker', path: '/seeker/dashboard' },
      { role: 'recruiter_approved', path: '/recruiter/dashboard' },
      { role: 'recruiter_approved', path: '/recruiter/jobs/create' },
      { role: 'admin', path: '/admin/dashboard' },
      { role: 'admin', path: '/admin/users' },
      { role: 'admin', path: '/admin/settings' },
    ];

    const profiles: Array<{ name: 'desktop' | 'mobile'; width: number; height: number }> = [
      { name: 'desktop', width: 1366, height: 768 },
      { name: 'mobile', width: 390, height: 844 },
    ];

    const byRole = new Map<TestRole, string[]>();
    for (const p of pages) {
      if (!byRole.has(p.role)) byRole.set(p.role, []);
      byRole.get(p.role)!.push(p.path);
    }

    for (const [role, rolePaths] of byRole.entries()) {
      const ctx = await createRoleContext(browser, role, url);
      const page = await ctx.newPage();

      await page.addInitScript(() => {
        (window as any).__perfMetrics = { lcp: 0, cls: 0, longTaskMs: 0 };
        try {
          new PerformanceObserver((list) => {
            for (const entry of list.getEntries()) {
              (window as any).__perfMetrics.lcp = entry.startTime;
            }
          }).observe({ type: 'largest-contentful-paint', buffered: true });
        } catch {}
        try {
          new PerformanceObserver((list) => {
            for (const entry of list.getEntries() as any[]) {
              if (!entry.hadRecentInput) {
                (window as any).__perfMetrics.cls += entry.value || 0;
              }
            }
          }).observe({ type: 'layout-shift', buffered: true });
        } catch {}
        try {
          new PerformanceObserver((list) => {
            for (const entry of list.getEntries()) {
              if (entry.duration > 50) {
                (window as any).__perfMetrics.longTaskMs += entry.duration - 50;
              }
            }
          }).observe({ type: 'longtask', buffered: true });
        } catch {}
      });

      try {
        for (const p of rolePaths) {
          for (const prof of profiles) {
            await page.setViewportSize({ width: prof.width, height: prof.height });
            const statuses: number[] = [];
            const ttfbs: number[] = [];
            const dcls: number[] = [];
            const loads: number[] = [];
            const lcps: number[] = [];
            const clss: number[] = [];
            const longTasks: number[] = [];
            const reqCounts: number[] = [];
            const transferTotals: number[] = [];
            let lastAssets: Array<{ url: string; bytes: number; status: number }> = [];

            for (let run = 0; run < 3; run++) {
              const assets: Array<{ url: string; bytes: number; status: number }> = [];
              const onResponse = async (resp: any) => {
                try {
                  const hdrs = resp.headers();
                  const cl = parseInt(hdrs['content-length'] || '0', 10);
                  let size = Number.isFinite(cl) && cl > 0 ? cl : 0;
                  if (size === 0) {
                    const buf = await resp.body().catch(() => null);
                    size = buf ? buf.length : 0;
                  }
                  assets.push({ url: resp.url(), bytes: size, status: resp.status() });
                } catch {}
              };

              page.on('response', onResponse);
              const navResp = await page.goto(p, { waitUntil: 'load' });
              await page.waitForTimeout(250);
              page.off('response', onResponse);

              const nav = await page.evaluate(() => {
                const n = performance.getEntriesByType('navigation')[0] as PerformanceNavigationTiming | undefined;
                const pm = (window as any).__perfMetrics || { lcp: 0, cls: 0, longTaskMs: 0 };
                return {
                  ttfb: n ? Math.max(0, n.responseStart - n.requestStart) : 0,
                  dcl: n ? Math.max(0, n.domContentLoadedEventEnd - n.startTime) : 0,
                  load: n ? Math.max(0, n.loadEventEnd - n.startTime) : 0,
                  lcp: pm.lcp || 0,
                  cls: pm.cls || 0,
                  longTaskMs: pm.longTaskMs || 0,
                };
              });

              statuses.push(navResp?.status() || 0);
              ttfbs.push(nav.ttfb);
              dcls.push(nav.dcl);
              loads.push(nav.load);
              lcps.push(nav.lcp);
              clss.push(nav.cls);
              longTasks.push(nav.longTaskMs);
              reqCounts.push(assets.length);
              transferTotals.push(assets.reduce((acc, a) => acc + a.bytes, 0));
              lastAssets = [...assets].sort((a, b) => b.bytes - a.bytes).slice(0, 5);
            }

            perfResults.push({
              role,
              path: p,
              profile: prof.name,
              runs: 3,
              medianStatus: median(statuses),
              medianTtfbMs: median(ttfbs),
              medianDomContentLoadedMs: median(dcls),
              medianLoadMs: median(loads),
              medianLcpMs: median(lcps),
              medianCls: Number(median(clss).toFixed(4)),
              medianLongTaskMs: median(longTasks),
              medianRequests: median(reqCounts),
              medianTransferBytes: median(transferTotals),
              biggestAssets: lastAssets,
            });
          }
        }
      } finally {
        await ctx.close();
      }
    }
  });
});
