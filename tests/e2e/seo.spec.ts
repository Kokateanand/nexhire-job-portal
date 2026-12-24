import { test, expect } from '@playwright/test';
import { createRoleContext, TestRole } from './helpers/auth';
import { loadSeedManifest, writeRawResult } from './helpers/report';

interface SeoPageAudit {
  path: string;
  role: TestRole;
  status: number;
  title: string;
  description: string;
  h1Count: number;
  canonical: string;
  robotsMeta: string;
  xRobotsTag: string;
  ogTitle: string;
  ogDescription: string;
  missingAltCount: number;
  jsonLdTypes: string[];
}

const seoAudits: SeoPageAudit[] = [];
const extraChecks: Record<string, any> = {};

test.describe('F1 Technical SEO Verification', () => {
  test.afterAll(() => {
    writeRawResult('seo-results.json', {
      generated_at: new Date().toISOString(),
      pages_checked: seoAudits.length,
      extra_checks: extraChecks,
      pages: seoAudits,
    });
  });

  test('Check public SEO metadata, JobPosting JSON-LD, noindex on private pages, robots/sitemap/404', async ({ browser, baseURL }) => {
    const manifest = loadSeedManifest();
    const url = baseURL || 'http://127.0.0.1:8012';
    const publicTargets = [
      '/',
      '/about',
      '/contact',
      '/pricing',
      '/companies',
      `/companies/${manifest.company_slugs?.approved || 'f1-approved-tech'}`,
      '/jobs',
      `/jobs/${manifest.job_slugs?.active || 'f1-job-active'}`,
      '/blogs',
      `/blogs/${manifest.blog?.slug || 'f1-test-career-guide'}`,
      '/tools',
      '/faqs',
    ];

    const anonCtx = await createRoleContext(browser, 'anonymous', url);
    const anonPage = await anonCtx.newPage();
    try {
      for (const p of publicTargets) {
        const resp = await anonPage.goto(p, { waitUntil: 'domcontentloaded' });
        const status = resp?.status() || 0;
        const xRobotsTag = resp?.headers()['x-robots-tag'] || '';
        const info = await anonPage.evaluate(() => {
          const title = document.title.trim();
          const desc = (document.querySelector('meta[name="description"]')?.getAttribute('content') || '').trim();
          const canonical = (document.querySelector('link[rel="canonical"]')?.getAttribute('href') || '').trim();
          const robotsMeta = (document.querySelector('meta[name="robots"]')?.getAttribute('content') || '').trim();
          const ogTitle = (document.querySelector('meta[property="og:title"]')?.getAttribute('content') || '').trim();
          const ogDescription = (document.querySelector('meta[property="og:description"]')?.getAttribute('content') || '').trim();
          const h1Count = document.querySelectorAll('h1').length;
          const missingAltCount = Array.from(document.querySelectorAll('img')).filter((img) => !img.hasAttribute('alt')).length;
          const jsonLdTypes: string[] = [];
          for (const sc of Array.from(document.querySelectorAll('script[type="application/ld+json"]'))) {
            try {
              const parsed = JSON.parse(sc.textContent || '{}');
              const arr = Array.isArray(parsed) ? parsed : (Array.isArray(parsed['@graph']) ? parsed['@graph'] : [parsed]);
              for (const node of arr) {
                if (node && node['@type']) {
                  jsonLdTypes.push(String(node['@type']));
                }
              }
            } catch {
              jsonLdTypes.push('INVALID_JSON_LD');
            }
          }
          return { title, desc, canonical, robotsMeta, ogTitle, ogDescription, h1Count, missingAltCount, jsonLdTypes };
        });

        seoAudits.push({
          path: p,
          role: 'anonymous',
          status,
          title: info.title,
          description: info.desc,
          h1Count: info.h1Count,
          canonical: info.canonical,
          robotsMeta: info.robotsMeta,
          xRobotsTag,
          ogTitle: info.ogTitle,
          ogDescription: info.ogDescription,
          missingAltCount: info.missingAltCount,
          jsonLdTypes: info.jsonLdTypes,
        });
      }

      // Check robots.txt, sitemap.xml, llms.txt, real 404
      for (const endpoint of ['/robots.txt', '/sitemap.xml', '/llms.txt', '/nonexistent-f1-seo-check-404']) {
        const res = await anonCtx.request.get(endpoint, { maxRedirects: 0 });
        const body = await res.text();
        extraChecks[endpoint] = {
          status: res.status(),
          bytes: body.length,
          preview: body.slice(0, 200),
        };
      }
    } finally {
      await anonCtx.close();
    }

    // Private noindex checks
    const privateChecks: Array<{ role: TestRole; path: string }> = [
      { role: 'jobseeker', path: '/seeker/dashboard' },
      { role: 'recruiter_approved', path: '/recruiter/dashboard' },
      { role: 'admin', path: '/admin/dashboard' },
    ];
    for (const pc of privateChecks) {
      const ctx = await createRoleContext(browser, pc.role, url);
      const page = await ctx.newPage();
      try {
        const resp = await page.goto(pc.path, { waitUntil: 'domcontentloaded' });
        const xRobotsTag = resp?.headers()['x-robots-tag'] || '';
        const robotsMeta = (await page.locator('meta[name="robots"]').getAttribute('content').catch(() => '')) || '';
        seoAudits.push({
          path: pc.path,
          role: pc.role,
          status: resp?.status() || 0,
          title: await page.title(),
          description: '',
          h1Count: await page.locator('h1').count(),
          canonical: '',
          robotsMeta,
          xRobotsTag,
          ogTitle: '',
          ogDescription: '',
          missingAltCount: 0,
          jsonLdTypes: [],
        });
      } finally {
        await ctx.close();
      }
    }

    expect(extraChecks['/nonexistent-f1-seo-check-404']?.status).toBe(404);
  });
});
