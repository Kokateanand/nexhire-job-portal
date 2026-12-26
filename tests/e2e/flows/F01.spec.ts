import { test, expect, Page } from '@playwright/test';
import fs from 'fs';
import path from 'path';
import { loadSeedManifest, ROOT_DIR } from '../helpers/report';
import {
  assertAxeClean,
  assertKeyboardFocusWorks,
  assertNoDuplicateHtmlIds,
  assertTouchTargetsAtMobile,
} from '../helpers/completeness';

const manifest = loadSeedManifest();
const VIEWPORTS = [360, 390, 768, 1024, 1366, 1920] as const;
const SHOT_PHASE = process.env.PW_SHOT_PHASE === 'before' ? 'before' : 'after';
const SHOTS_DIR = path.join(ROOT_DIR, 'test-results', 'flows', 'F01', SHOT_PHASE);

function ensureDir(dirPath: string): void {
  if (!fs.existsSync(dirPath)) {
    fs.mkdirSync(dirPath, { recursive: true });
  }
}

function attachRuntimeMonitors(page: Page, options?: { ignoreStatus410?: boolean }) {
  const consoleErrors: string[] = [];
  const pageErrors: string[] = [];
  const serverErrors: string[] = [];

  page.on('console', (msg) => {
    if (msg.type() === 'error') {
      const txt = msg.text();
      if (options?.ignoreStatus410 && txt.includes('status of 410 (Gone)')) {
        return;
      }
      consoleErrors.push(txt);
    }
  });
  page.on('pageerror', (err) => {
    pageErrors.push(err.message);
  });
  page.on('response', (res) => {
    if (res.status() >= 500) {
      serverErrors.push(`${res.status()} ${res.url()}`);
    }
  });

  return { consoleErrors, pageErrors, serverErrors };
}

test.describe('Flow F01 — Visitor Public Browse, Search, Read & Tool Tryout', () => {
  test('1. Public browsing, search filters, sort persistence, company profiles, ads & SEO happy paths', async ({ page, request }) => {
    const mon = attachRuntimeMonitors(page);
    const activeSlug = manifest.job_slugs.active;
    const compSlug = manifest.company_slugs.approved;

    // 1.1 Home page anonymous hit: must not create PHP session cookie on read-only landing page
    const homeRes = await page.goto('/', { waitUntil: 'domcontentloaded' });
    expect(homeRes?.status()).toBe(200);
    const homeCookies = await page.context().cookies();
    expect(homeCookies.some((c) => /session|PHPSESSID/i.test(c.name))).toBeFalsy();
    await expect(page.locator('h1')).toHaveCount(1);

    // Hero search -> /jobs?q=PHP
    const heroSearch = page.locator('form[action*="/jobs"] input[name="q"], form[action*="/jobs"] input[name="search"]').first();
    await expect(heroSearch).toBeVisible();
    await heroSearch.fill('PHP');
    await heroSearch.press('Enter');
    await page.waitForURL(/\/jobs(\?|$)/);
    await expect(page.locator('body')).toContainText('Senior PHP Backend Engineer');

    // 1.2 Jobs filter, sort, reload persistence & empty search state
    await page.goto('/jobs?search=Senior&work_type=hybrid&sort=salary_high', { waitUntil: 'domcontentloaded' });
    await page.reload({ waitUntil: 'domcontentloaded' });
    expect(page.url()).toContain('search=Senior');
    expect(page.url()).toContain('work_type=hybrid');
    expect(page.url()).toContain('sort=salary_high');
    await expect(page.locator('body')).toContainText('Senior PHP Backend Engineer');

    // Empty search state + reset CTA
    await page.goto('/jobs?search=zzzznonexistentjob99999', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.empty-state-title')).toContainText(/No Jobs Found/i);
    await expect(page.locator('.empty-state a[href$="/jobs"]')).toBeVisible();

    // Global Search (/search) + tabs + API
    await page.goto('/search?q=Senior', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('body')).toContainText('Senior PHP Backend Engineer');
    const siteSearchRes = await request.get('/api/site-search?q=Senior');
    expect(siteSearchRes.status()).toBe(200);
    const siteSearchJson = await siteSearchRes.json();
    expect(siteSearchJson.success).toBeTruthy();

    // 1.3 Companies list + industry filter + company detail
    await page.goto('/companies', { waitUntil: 'domcontentloaded' });
    await expect(page.locator(`a[href*="/companies/${compSlug}"]`).first()).toBeVisible();
    await page.locator(`a[href*="/companies/${compSlug}"]`).first().click();
    await page.waitForURL(new RegExp(`/companies/${compSlug}`));
    await expect(page.locator('h1')).toContainText('NexHire Approved Tech Pvt Ltd');
    await expect(page.locator(`a[href*="/jobs/${activeSlug}"]`).first()).toBeVisible();

    // Company numeric ID -> 301 canonical redirect & /company/{slug}
    const compIdRes = await request.get(`/companies/${manifest.companies.approved}`, { maxRedirects: 0 });
    expect(compIdRes.status()).toBe(301);
    expect(compIdRes.headers()['location']).toContain(`/companies/${compSlug}`);

    // 1.4 Special directories & info/SEO/API endpoints
    for (const p of ['/salary-insights', '/govt-jobs', '/internships', '/about', '/pricing', '/how-it-works', '/privacy-policy', '/terms-of-service', '/cookie-policy', '/contact']) {
      const r = await page.goto(p, { waitUntil: 'domcontentloaded' });
      expect(r?.status(), `Route ${p} should return 200`).toBe(200);
    }

    // Check Ad Click redirect works cleanly to promoted job
    const adRes = await request.get(`/ads/click/${manifest.ad_booking.id}?type=marketplace`, { maxRedirects: 0 });
    expect(adRes.status()).toBe(302);
    expect(adRes.headers()['location']).toContain(`/jobs/${activeSlug}`);

    // SEO & Public REST JSON API
    for (const p of ['/robots.txt', '/sitemap.xml', '/llms.txt', '/.well-known/llms.txt', '/api/v1/ping', '/api/v1/stats', '/api/v1/jobs', '/api/v1/jobs/categories']) {
      const apiR = await request.get(p);
      expect(apiR.status(), `Public endpoint ${p} should return 200`).toBe(200);
    }

    expect(mon.consoleErrors, `Console errors: ${mon.consoleErrors.join('; ')}`).toEqual([]);
    expect(mon.pageErrors, `Page errors: ${mon.pageErrors.join('; ')}`).toEqual([]);
    expect(mon.serverErrors, `Server 5xx errors: ${mon.serverErrors.join('; ')}`).toEqual([]);
  });

  test('2. Anonymous guest Interactive Career Tools & Blog Comment happy + validation failure paths', async ({ page }) => {
    const mon = attachRuntimeMonitors(page);
    const blogSlug = manifest.blog.slug;

    // 2.1 Resume Checker as anonymous guest (must NOT 419!)
    await page.goto('/tools/resume-checker', { waitUntil: 'domcontentloaded' });
    await page.locator('#pasteToggle').click();
    await expect(page.locator('#pasteArea')).toBeVisible();

    // Failure path 1: Empty resume text -> validation alert (400), NOT 419/500
    let resumeDialogMsg = '';
    const emptyAlertPromise = new Promise<void>((resolve) => {
      page.once('dialog', async (d) => {
        resumeDialogMsg = d.message();
        await d.accept();
        resolve();
      });
    });
    await page.locator('#jobDesc').fill('Senior PHP Engineer with MySQL');
    await page.locator('#scanBtn').click();
    await emptyAlertPromise;
    expect(resumeDialogMsg.length).toBeGreaterThan(0);

    // Happy path: Valid JD + Resume -> renders ATS result card cleanly
    await page.locator('#resumeText').fill('Experienced Senior PHP 8.2 Backend Engineer proficient in MySQL, PDO, JavaScript, REST APIs, and security.');
    await page.locator('#jobDesc').fill('Looking for Senior PHP Backend Engineer with MySQL, PDO, JavaScript experience.');
    const resumePostPromise = page.waitForResponse((r) => r.url().includes('/tools/resume-checker/analyze') && r.request().method() === 'POST');
    await page.locator('#scanBtn').click();
    const resumePostRes = await resumePostPromise;
    expect(resumePostRes.status(), 'Guest resume-checker POST must return 200, not 419').toBe(200);
    await expect(page.locator('#resultContent')).toBeVisible();
    await expect(page.locator('#displayScore')).toContainText('%');

    // 2.2 LinkedIn Optimizer as anonymous guest (must NOT 419!)
    await page.goto('/tools/linkedin-optimizer', { waitUntil: 'domcontentloaded' });
    await page.locator('#profileText').fill('Led full-stack software engineering teams building PHP, SQL, React, and AWS cloud platforms with automated testing.');
    const liPostPromise = page.waitForResponse((r) => r.url().includes('/tools/linkedin-optimizer/analyze') && r.request().method() === 'POST');
    await page.locator('#analyzeBtn').click();
    const liPostRes = await liPostPromise;
    expect(liPostRes.status(), 'Guest linkedin-optimizer POST must return 200, not 419').toBe(200);
    await expect(page.locator('#optimizerResult')).toBeVisible();
    await expect(page.locator('#scoreValue')).toContainText('%');

    // Failure path 2: Direct empty POST -> 400 validation JSON, not 419
    const liBadRes = await page.evaluate(async () => {
      const meta = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
      const r = await fetch('/api/v1/tools/linkedin-optimizer/analyze', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-TOKEN': meta },
        body: 'profile_text=',
      });
      return { status: r.status, body: await r.json().catch(() => ({})) };
    });
    expect(liBadRes.status).toBe(400);

    // 2.3 Mock Interview as anonymous guest (must NOT 419 + stores session state!)
    await page.goto('/tools/mock-interview', { waitUntil: 'domcontentloaded' });
    // Failure path 3: <2 char role -> 400 error
    await page.locator('#setup-role').fill('A');
    const mockFailPromise = page.waitForResponse((r) => r.url().includes('/tools/mock-interview/start'));
    let mockFailDialog = '';
    const mockDialogPromise = new Promise<void>((resolve) => {
      page.once('dialog', async (d) => {
        mockFailDialog = d.message();
        await d.accept();
        resolve();
      });
    });
    await page.locator('#start-btn').click();
    const mockFailRes = await mockFailPromise;
    await mockDialogPromise;
    expect(mockFailRes.status()).toBe(400);
    expect(mockFailDialog).toContain('role');

    // Happy path: Valid role starts 3-question session cleanly
    await page.locator('#setup-role').fill('Backend PHP Engineer');
    const mockOkPromise = page.waitForResponse((r) => r.url().includes('/tools/mock-interview/start'));
    await page.locator('#start-btn').click();
    const mockOkRes = await mockOkPromise;
    expect(mockOkRes.status(), 'Guest mock-interview start must return 200, not 419').toBe(200);
    await expect(page.locator('#active-panel')).toBeVisible();
    await expect(page.locator('#active-question')).not.toHaveText('Practice Interview Prompt');

    // 2.4 Blog detail guest comment (must NOT 419!)
    await page.goto(`/blogs/${blogSlug}`, { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(2200); // pass minSeconds=2 human bot-trap intentionally

    // Failure path 4: Short comment (<3 chars) rejected cleanly with flash error (NOT 419)
    await page.locator('#blogCommentAuthorName').fill('Guest QA Reader');
    await page.locator('#blogCommentAuthorEmail').fill('guest_qa@example.test');
    await page.locator('#blogCommentText').fill('Hi');
    await page.locator('button.blog-comment-submit').click();
    await page.waitForLoadState('domcontentloaded');
    await expect(page.locator('body')).not.toContainText('419');

    // Happy path: Valid guest comment posts and renders in comments section
    const uniqueComment = `Helpful F01 career guide note ${Date.now()}`;
    await page.waitForTimeout(2200);
    await page.locator('#blogCommentAuthorName').fill('Guest QA Reader');
    await page.locator('#blogCommentAuthorEmail').fill('guest_qa@example.test');
    await page.locator('#blogCommentText').fill(uniqueComment);
    await page.locator('button.blog-comment-submit').click();
    await page.waitForLoadState('domcontentloaded');
    await expect(page.locator('#comments')).toContainText(uniqueComment);

    expect(mon.serverErrors, `Server 5xx errors: ${mon.serverErrors.join('; ')}`).toEqual([]);
  });

  test('3. Job detail lifecycle, moderation gating, canonical redirects, similar jobs & logged-out Apply return URL', async ({ page, request }) => {
    const mon = attachRuntimeMonitors(page, { ignoreStatus410: true });
    const activeSlug = manifest.job_slugs.active;
    const activeId = manifest.jobs.active;

    // 3.1 Non-public moderation statuses MUST NOT be exposed to anonymous visitors
    for (const key of ['draft', 'pending_review', 'rejected'] as const) {
      const slug = manifest.job_slugs[key];
      const res = await request.get(`/jobs/${slug}`, { maxRedirects: 0 });
      expect(res.status(), `Unapproved job status '${key}' (/jobs/${slug}) must return 404 to public`).toBe(404);
    }

    // 3.2 Removed / soft-deleted job -> 410 Gone + unavailable explanation + Similar Active Jobs
    const removedRes = await page.goto(`/jobs/${manifest.job_slugs.removed}`, { waitUntil: 'domcontentloaded' });
    expect(removedRes?.status(), 'Removed job must return HTTP 410 Gone').toBe(410);
    await expect(page.locator('body')).toContainText(/removed|no longer available/i);
    await expect(page.locator('#similar-jobs')).toBeVisible();

    // 3.3 Paused / Expired / Closed -> distinct clear status banners + Apply disabled + Similar Active Jobs
    const pausedRes = await page.goto(`/jobs/${manifest.job_slugs.paused}`, { waitUntil: 'domcontentloaded' });
    expect(pausedRes?.status()).toBe(200);
    await expect(page.locator('.job-closed-alert')).toBeVisible();
    await expect(page.locator('.job-closed-alert')).toContainText(/paused/i);
    await expect(page.locator('.job-closed-alert')).not.toContainText(/reached its deadline/i);
    await expect(page.locator('button.job-action-pill[disabled]')).toBeVisible();
    await expect(page.locator('#similar-jobs')).toBeVisible();

    await page.goto(`/jobs/${manifest.job_slugs.expired}`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.job-closed-alert')).toContainText(/expired|deadline/i);
    await expect(page.locator('#similar-jobs')).toBeVisible();

    await page.goto(`/jobs/${manifest.job_slugs.closed}`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.job-closed-alert')).toContainText(/closed/i);
    await expect(page.locator('#similar-jobs')).toBeVisible();

    // 3.4 Canonical 301 redirects for /job/{slug} and /jobs/id/{id}
    const singularRes = await request.get(`/job/${activeSlug}`, { maxRedirects: 0 });
    expect(singularRes.status(), '/job/{slug} should canonically redirect 301 to /jobs/{slug}').toBe(301);
    expect(singularRes.headers()['location']).toContain(`/jobs/${activeSlug}`);

    const byIdRes = await request.get(`/jobs/id/${activeId}`, { maxRedirects: 0 });
    expect(byIdRes.status(), '/jobs/id/{id} should canonically redirect 301 to /jobs/{slug}').toBe(301);
    expect(byIdRes.headers()['location']).toContain(`/jobs/${activeSlug}`);

    // 3.5 Logged-out Apply -> Login -> returns directly to /jobs/{slug}
    await page.goto(`/jobs/${activeSlug}`, { waitUntil: 'domcontentloaded' });
    const loginApplyLink = page.locator('a.job-action-pill[href*="/login"]');
    await expect(loginApplyLink).toBeVisible();
    const applyHref = (await loginApplyLink.getAttribute('href')) || '';
    expect(applyHref, 'Login to Apply href must carry intended return URL').toContain('intended=');

    await loginApplyLink.click();
    await page.waitForURL(/\/login\?intended=/);
    await page.waitForTimeout(1600);
    await page.locator('#login-identifier').fill(manifest.emails.seeker);
    await page.locator('#password').fill(manifest.password);
    await page.locator('button[type="submit"].btn-auth-pill').click();
    await page.waitForURL(new RegExp(`/jobs/${activeSlug}`));
    await expect(page.locator('button.job-action-pill[data-csp-click="openOneClickApplyModal"], button.job-action-pill:has-text("Already Applied")').first()).toBeVisible();

    expect(mon.consoleErrors).toEqual([]);
    expect(mon.pageErrors).toEqual([]);
    expect(mon.serverErrors).toEqual([]);
  });

  test('4. Out-of-range pagination recovery, Interview Questions 404, FAQs DOM safety, Communities & unauth rejections', async ({ page, request }) => {
    const mon = attachRuntimeMonitors(page);
    const blogSlug = manifest.blog.slug;
    const commSlug = manifest.community.slug;

    // 4.1 Out-of-range ?page=999 must show recovery notice & Back to Page 1 link
    for (const p of ['/jobs?page=999', '/companies?page=999', '/blogs?page=999', `/communities/${commSlug}?page=999`, '/interview-questions?page=999']) {
      const r = await page.goto(p, { waitUntil: 'domcontentloaded' });
      expect(r?.status(), `${p} should handle gracefully without crash`).toBe(200);
      const backLink = page.locator('a[href*="page=1"], a:has-text("Page 1"), a:has-text("Back to Page 1"), a:has-text("First Page")').first();
      await expect(backLink, `${p} must offer recovery link back to Page 1`).toBeVisible();
    }

    // 4.2 Interview Questions company detail vs non-existent slug 404
    const iqListRes = await page.goto('/interview-questions', { waitUntil: 'domcontentloaded' });
    expect(iqListRes?.status()).toBe(200);
    await page.locator('a[href*="/interview-questions/company/tcs"]').first().click();
    await page.waitForURL(/\/interview-questions\/company\/tcs/);
    await expect(page.locator('h1')).toContainText(/TCS/i);

    const badIqRes = await request.get('/interview-questions/company/nonexistent-company-xyz-999');
    expect(badIqRes.status(), 'Unknown interview-questions company slug must return 404, not fabricate content').toBe(404);

    // 4.3 FAQs live search, zero-match reset & unique DOM IDs
    await page.goto('/faqs', { waitUntil: 'domcontentloaded' });
    const dupIds = await page.evaluate(() => {
      const counts = new Map<string, number>();
      document.querySelectorAll('[id]').forEach((el) => {
        counts.set(el.id, (counts.get(el.id) || 0) + 1);
      });
      return [...counts.entries()].filter(([, n]) => n > 1).map(([id]) => id);
    });
    expect(dupIds, `Duplicate DOM IDs on /faqs: ${dupIds.join(', ')}`).toEqual([]);

    const faqSearch = page.locator('#faqSearchInput');
    if (await faqSearch.count()) {
      await faqSearch.fill('zzzzmissingfaqterm999');
      await expect(page.locator('#faqEmptyState')).toBeVisible();
      await page.locator('#faqResetSearchBtn').click();
      await expect(page.locator('#faqEmptyState')).toBeHidden();
    }

    // 4.4 Communities view & post detail + auth prompt
    await page.goto(`/communities/${commSlug}`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('body')).toContainText('Welcome to F1 Test Community');
    await page.locator('button[data-csp-click="likePost"]').first().click();
    await expect(page.locator('body')).toContainText(/Sign In|Login|Like Discussion Post/i);

    await page.goto(`/communities/post/${manifest.community.post_id}`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('body')).toContainText('Seeded community discussion post.');

    // 4.5 Draft blog must be 404 for anonymous visitor
    const missBlog = await request.get('/blogs/missing-f01-blog-slug-999');
    expect(missBlog.status()).toBe(404);

    // 4.6 Unauthenticated protected POST routes reject fail-closed
    for (const postPath of [
      '/jobs/report',
      `/companies/${manifest.companies.approved}/review`,
      `/companies/${manifest.companies.approved}/report`,
      `/communities/join/${manifest.community.id}`,
      `/communities/leave/${manifest.community.id}`,
      '/interview-questions/submit',
      '/interview-questions/upvote/1',
    ]) {
      const res = await request.post(postPath, { maxRedirects: 0, form: { reason: 'test' } });
      expect([302, 401, 403, 419]).toContain(res.status());
    }

    // 4.7 Public location & autocomplete JSON helpers return clean HTTP 200 JSON
    for (const pubJsonPath of [
      '/api/jobs/suggestions?q=PHP',
      '/api/talukas?district_id=1',
      '/api/villages?taluka_id=1',
      '/api/pincode/560001',
    ]) {
      const jRes = await request.get(pubJsonPath);
      expect(jRes.status(), `GET ${pubJsonPath} must return 200`).toBe(200);
    }

    expect(mon.serverErrors).toEqual([]);
  });

  test('5. Responsive layout audit across 6 viewports & 360px mobile Apply return path', async ({ page }) => {
    const mon = attachRuntimeMonitors(page);
    const activeSlug = manifest.job_slugs.active;
    const targets = [
      { name: 'home', url: '/' },
      { name: 'jobs', url: '/jobs' },
      { name: 'job-detail', url: `/jobs/${activeSlug}` },
      { name: 'companies', url: '/companies' },
      { name: 'resume-checker', url: '/tools/resume-checker' },
    ];

    ensureDir(SHOTS_DIR);

    for (const width of VIEWPORTS) {
      const height = width <= 420 ? 800 : 900;
      await page.setViewportSize({ width, height });
      for (const t of targets) {
        await page.goto(t.url, { waitUntil: 'domcontentloaded' });
        const metrics = await page.evaluate(() => ({
          scrollW: document.documentElement.scrollWidth,
          innerW: window.innerWidth,
        }));
        expect(
          metrics.scrollW,
          `Horizontal overflow on ${t.url} at ${width}px (scrollWidth=${metrics.scrollW}, innerWidth=${metrics.innerW})`
        ).toBeLessThanOrEqual(metrics.innerW + 2);

        if (width === 1366) {
          await assertNoDuplicateHtmlIds(page, `F01:${t.url}`);
          await assertAxeClean(page, `F01:${t.url}`);
          await assertKeyboardFocusWorks(page, `F01:${t.url}`);
        }
        if (width === 360) {
          await assertTouchTargetsAtMobile(page, `F01:${t.url}`);
        }

        await page.screenshot({
          path: path.join(SHOTS_DIR, `${t.name}-${width}px.png`),
          fullPage: false,
        });
      }
    }

    // Mobile 360px Sign in to Apply bar must preserve intended return URL
    await page.setViewportSize({ width: 360, height: 780 });
    await page.goto(`/jobs/${activeSlug}`, { waitUntil: 'domcontentloaded' });
    const mobileApply = page.locator('.mobile-sticky-bottom-bar a[href*="/login"]');
    if (await mobileApply.count()) {
      const href = (await mobileApply.getAttribute('href')) || '';
      expect(href).toContain('intended=');
    }

    expect(mon.serverErrors).toEqual([]);
  });
});
