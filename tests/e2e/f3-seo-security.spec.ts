import { test, expect } from '@playwright/test';
import { createRoleContext, TestRole } from './helpers/auth';
import { loadSeedManifest, writeRawResult } from './helpers/report';

const SENSITIVE_PATHS = [
  '/.env',
  '/.env.testing',
  '/.env.example',
  '/hostinger_env.env',
  '/.git/HEAD',
  '/composer.json',
  '/composer.lock',
  '/package.json',
  '/database/schema.sql',
  '/hostinger_ready_database.sql',
  '/writable/logs/app.log',
  '/writable/backups/',
  '/app/Config/database.php',
  '/vendor/autoload.php',
  '/tests/e2e/routes.json',
  '/uploads/resumes/f1_seeker_resume.pdf',
];

const SECRET_PATTERNS: Array<{ name: string; re: RegExp }> = [
  { name: 'stripe_live_key', re: /\b(?:sk_live|rk_live)_[A-Za-z0-9]{16,}\b/ },
  { name: 'razorpay_live_key', re: /\brzp_live_[A-Za-z0-9]{10,}\b/ },
  { name: 'aws_access_key', re: /\bAKIA[0-9A-Z]{16}\b/ },
  { name: 'private_key_pem', re: /-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----/ },
  { name: 'db_password_leak', re: /\bDB_PASS\s*=\s*["']?[^\s"'<>]{3,}/ },
  { name: 'app_key_leak', re: /\bAPP_KEY\s*=\s*["']?[A-Za-z0-9+/=:-]{12,}/ },
  { name: 'jwt_secret_leak', re: /\bJWT_SECRET\s*=\s*["']?[^\s"'<>]{8,}/ },
];

test.describe('F3-5 Full SEO & F3-6 Security Smoke Audit', () => {
  test('Verify SEO tags, sitemaps/robots/llms, JobPosting schema, 301/404, broken links, headers, cookies, blocked paths, and secret scan', async ({ browser, baseURL }) => {
    test.setTimeout(600_000);
    const url = baseURL || 'http://127.0.0.1:8012';
    const expectedHost = new URL(url).host;
    const manifest = loadSeedManifest();

    const publicPaths = [
      '/', '/jobs', `/jobs/${manifest.job_slugs?.active || 'f1-job-active'}`,
      '/companies', `/companies/${manifest.company_slugs?.approved || 'f1-approved-tech'}`,
      '/blogs', `/blogs/${manifest.blog?.slug || 'f1-test-career-guide'}`,
      '/pricing', '/tools', '/about', '/contact', '/faqs',
      '/terms', '/privacy',
    ];

    const seoPages: any[] = [];
    const internalLinksToCheck = new Set<string>();
    const checkedJsCssUrls = new Set<string>();
    const secretLeaks: any[] = [];
    const headerFindings: any[] = [];

    const anonCtx = await createRoleContext(browser, 'anonymous', url);
    const page = await anonCtx.newPage();

    try {
      for (const p of publicPaths) {
        const resp = await page.goto(p, { waitUntil: 'domcontentloaded', timeout: 25000 });
        const status = resp?.status() || 0;
        const headers = resp?.headers() || {};
        const html = await page.content();

        // Check security headers once per representative page
        headerFindings.push({
          path: p,
          csp: Boolean(headers['content-security-policy']),
          xFrameOptions: headers['x-frame-options'] || '',
          xContentTypeOptions: headers['x-content-type-options'] || '',
          referrerPolicy: headers['referrer-policy'] || '',
          permissionsPolicy: Boolean(headers['permissions-policy']),
          coop: headers['cross-origin-opener-policy'] || '',
          xXssProtection: headers['x-xss-protection'] || '',
          hsts: Boolean(headers['strict-transport-security']),
        });

        for (const sp of SECRET_PATTERNS) {
          if (sp.re.test(html)) {
            secretLeaks.push({ source: p, pattern: sp.name });
          }
        }

        const evalRes = await page.evaluate(() => {
          const title = document.title.trim();
          const desc = (document.querySelector('meta[name="description"]')?.getAttribute('content') || '').trim();
          const canonical = (document.querySelector('link[rel="canonical"]')?.getAttribute('href') || '').trim();
          const ogTitle = (document.querySelector('meta[property="og:title"]')?.getAttribute('content') || '').trim();
          const ogDesc = (document.querySelector('meta[property="og:description"]')?.getAttribute('content') || '').trim();
          const h1Count = document.querySelectorAll('h1').length;
          const missingAltCount = Array.from(document.querySelectorAll('img')).filter((img) => !img.hasAttribute('alt')).length;

          const jsonLdValidations: any[] = [];
          for (const sc of Array.from(document.querySelectorAll('script[type="application/ld+json"]'))) {
            try {
              const parsed = JSON.parse(sc.textContent || '{}');
              const nodes = Array.isArray(parsed) ? parsed : (Array.isArray(parsed['@graph']) ? parsed['@graph'] : [parsed]);
              for (const n of nodes) {
                if (!n || !n['@type']) continue;
                const entry: any = { type: n['@type'], validJson: true };
                if (n['@type'] === 'JobPosting') {
                  entry.hasTitle = Boolean(n.title);
                  entry.hasDescription = Boolean(n.description);
                  entry.hasDatePosted = Boolean(n.datePosted);
                  entry.hasHiringOrg = Boolean(n.hiringOrganization && (n.hiringOrganization.name || typeof n.hiringOrganization === 'string'));
                  entry.hasLocation = Boolean(n.jobLocation || n.jobLocationType);
                }
                jsonLdValidations.push(entry);
              }
            } catch (err) {
              jsonLdValidations.push({ type: 'PARSE_ERROR', validJson: false });
            }
          }

          const internalHrefs: string[] = [];
          for (const a of Array.from(document.querySelectorAll('a[href]'))) {
            const raw = (a.getAttribute('href') || '').trim();
            if (!raw || raw.startsWith('#') || raw.startsWith('mailto:') || raw.startsWith('tel:') || raw.startsWith('javascript:')) continue;
            try {
              const u = new URL(raw, window.location.href);
              if (u.origin === window.location.origin) {
                internalHrefs.push(u.pathname + u.search);
              }
            } catch {}
          }

          const assets: string[] = [];
          for (const el of Array.from(document.querySelectorAll('script[src], link[rel="stylesheet"][href]'))) {
            const s = el.getAttribute('src') || el.getAttribute('href') || '';
            if (s) {
              try {
                const u = new URL(s, window.location.href);
                if (u.origin === window.location.origin) assets.push(u.pathname);
              } catch {}
            }
          }

          return { title, desc, canonical, ogTitle, ogDesc, h1Count, missingAltCount, jsonLdValidations, internalHrefs, assets };
        });

        for (const h of evalRes.internalHrefs) {
          // Skip logout and destructive links
          if (!h.includes('/logout')) internalLinksToCheck.add(h);
        }
        for (const a of evalRes.assets) checkedJsCssUrls.add(a);

        seoPages.push({
          path: p,
          status,
          hasTitle: evalRes.title.length > 0,
          hasDescription: evalRes.desc.length > 0,
          h1Count: evalRes.h1Count,
          hasCanonical: evalRes.canonical.length > 0,
          canonicalHostOk: !evalRes.canonical || evalRes.canonical.includes(expectedHost),
          hasOgTitle: evalRes.ogTitle.length > 0,
          hasOgDesc: evalRes.ogDesc.length > 0,
          missingAltCount: evalRes.missingAltCount,
          jsonLdValidations: evalRes.jsonLdValidations,
        });
      }

      // Scan served local JS/CSS bundles for secret leaks
      for (const assetPath of checkedJsCssUrls) {
        const res = await anonCtx.request.get(assetPath).catch(() => null);
        if (res && res.status() === 200) {
          const body = await res.text();
          for (const sp of SECRET_PATTERNS) {
            if (sp.re.test(body)) {
              secretLeaks.push({ source: assetPath, pattern: sp.name });
            }
          }
        }
      }

      // SEO endpoints: robots.txt, sitemap.xml, llms.txt, .well-known/llms.txt, redirects, real 404
      const endpoints: Record<string, any> = {};
      for (const ep of ['/robots.txt', '/sitemap.xml', '/llms.txt', '/.well-known/llms.txt', '/nonexistent-f3-404-check']) {
        const res = await anonCtx.request.get(ep, { maxRedirects: 0 });
        const txt = await res.text();
        endpoints[ep] = {
          status: res.status(),
          bytes: txt.length,
          containsExpectedHost: txt.includes(expectedHost),
          containsSitemapRef: txt.toLowerCase().includes('sitemap'),
          preview: txt.slice(0, 220),
        };
      }

      // Check 301 redirect behavior on local server for trailing slash & legacy .php
      const redirectProbes: Record<string, any> = {};
      for (const rp of ['/jobs/', '/index.php', '/login.php']) {
        const r = await anonCtx.request.get(rp, { maxRedirects: 0 });
        redirectProbes[rp] = {
          status: r.status(),
          location: r.headers()['location'] || '',
        };
      }

      // Check internal links found across public pages for broken (>= 400 or 5xx) responses
      const brokenLinks: Array<{ href: string; status: number }> = [];
      let checkedInternalCount = 0;
      for (const href of Array.from(internalLinksToCheck).slice(0, 120)) {
        const res = await anonCtx.request.get(href, { maxRedirects: 0 }).catch(() => null);
        checkedInternalCount++;
        const st = res ? res.status() : 0;
        // 302 redirect to /login for seeker/recruiter-only links is auth gate, not broken 404/500
        if (st >= 400 || st === 0) {
          brokenLinks.push({ href, status: st });
        }
      }

      // Sensitive blocked files check
      const blockedPathResults: any[] = [];
      for (const sp of SENSITIVE_PATHS) {
        const res = await anonCtx.request.get(sp, { maxRedirects: 0 }).catch(() => null);
        const st = res ? res.status() : 0;
        blockedPathResults.push({
          path: sp,
          status: st,
          blocked: st === 403 || st === 404,
        });
      }

      // Private pages noindex check
      const privateNoindex: any[] = [];
      for (const [role, privPath] of [
        ['anonymous', '/login'],
        ['anonymous', '/register'],
        ['jobseeker', '/seeker/dashboard'],
        ['recruiter_approved', '/recruiter/dashboard'],
        ['admin', '/admin/dashboard'],
      ] as Array<[TestRole, string]>) {
        const rCtx = await createRoleContext(browser, role, url);
        const rPage = await rCtx.newPage();
        try {
          const resp = await rPage.goto(privPath, { waitUntil: 'domcontentloaded' });
          const xRobots = resp?.headers()['x-robots-tag'] || '';
          const metaRobots = (await rPage.locator('meta[name="robots"]').getAttribute('content').catch(() => '')) || '';
          const cookies = await rCtx.cookies();
          const sessCookie = cookies.find((c) => /nexhire_session|phpsessid/i.test(c.name));
          privateNoindex.push({
            role,
            path: privPath,
            status: resp?.status() || 0,
            xRobotsTag: xRobots,
            metaRobots,
            hasNoindex: /noindex/i.test(xRobots) || /noindex/i.test(metaRobots),
            sessionCookie: sessCookie
              ? { name: sessCookie.name, httpOnly: sessCookie.httpOnly, sameSite: sessCookie.sameSite, secure: sessCookie.secure }
              : null,
          });
        } finally {
          await rCtx.close();
        }
      }

      writeRawResult('f3-seo-security-results.json', {
        generated_at: new Date().toISOString(),
        expected_host: expectedHost,
        seo_pages: seoPages,
        endpoints,
        redirect_probes: redirectProbes,
        internal_links_checked: checkedInternalCount,
        broken_internal_links: brokenLinks,
        private_noindex_and_cookies: privateNoindex,
        security_headers_sample: headerFindings[0] || null,
        blocked_sensitive_paths: blockedPathResults,
        js_css_assets_scanned: checkedJsCssUrls.size,
        secret_leaks: secretLeaks,
        owasp_zap_passive: 'NOT TESTED (OWASP ZAP not installed locally)',
        tls_check: 'NOT TESTED (bin/tls_check.php does not exist)',
      });

      expect(seoPages.length).toBeGreaterThan(0);
    } finally {
      await anonCtx.close();
    }
  });
});
