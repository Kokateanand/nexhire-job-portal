import { test, expect, Page, Browser, BrowserContext } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import { createRoleContext } from '../helpers/auth';
import { loadSeedManifest, ROOT_DIR } from '../helpers/report';
import {
  assertAxeClean,
  assertKeyboardFocusWorks,
  assertModalCloseUX,
  assertNoDuplicateHtmlIds,
  assertTouchTargetsAtMobile,
} from '../helpers/completeness';

const manifest = loadSeedManifest();
const VIEWPORTS = [360, 390, 768, 1024, 1366, 1920] as const;
const SHOT_PHASE = process.env.PW_SHOT_PHASE === 'before' ? 'before' : 'after';
const SHOTS_DIR = path.join(ROOT_DIR, 'test-results', 'flows', 'F04', SHOT_PHASE);

function ensureDir(dirPath: string): void {
  fs.mkdirSync(dirPath, { recursive: true });
}

function attachRuntimeMonitors(page: Page) {
  const consoleErrors: string[] = [];
  const pageErrors: string[] = [];
  const serverErrors: string[] = [];

  page.on('console', (msg) => {
    if (msg.type() === 'error') {
      const text = msg.text();
      if (!/net::ERR_NETWORK_CHANGED|net::ERR_ABORTED/i.test(text)) {
        consoleErrors.push(text);
      }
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

async function loginViaUi(page: Page, email: string, password: string): Promise<void> {
  await page.goto('/login', { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(2200);
  await page.locator('#login-identifier').fill(email);
  await page.locator('#password').fill(password);
  await page.locator('#userLoginForm button[type="submit"]').click();
  await page.waitForURL((u) => !u.pathname.endsWith('/login'), { timeout: 15000 });
}

async function loginFreshUserContext(
  browser: Browser,
  baseURL: string,
  email: string
): Promise<{ ctx: BrowserContext; page: Page }> {
  const ctx = await browser.newContext({ baseURL, ignoreHTTPSErrors: true });
  const page = await ctx.newPage();
  await loginViaUi(page, email, manifest.password);
  return { ctx, page };
}

async function createTestJobAsRecruiter(
  browser: Browser,
  baseURL: string,
  opts: { title: string; applyUrl?: string; screeningQuestion?: string }
): Promise<{ id: number; slug: string }> {
  let createdJobId = 0;
  let createdJobSlug = '';
  const recCtx = await createRoleContext(browser, 'recruiter_approved', baseURL);
  try {
    const recPage = await recCtx.newPage();
    await recPage.goto('/recruiter/jobs/create', { waitUntil: 'domcontentloaded' });
    const recCsrf = await getCsrfToken(recPage);

    const formData: Record<string, string> = {
      _csrf_token: recCsrf,
      title: opts.title,
      category_id: '1',
      job_type: 'full_time',
      work_type: opts.applyUrl ? 'remote' : 'hybrid',
      vacancies: '2',
      location_country: 'Outside India',
      location_text: 'Remote Global',
      exp_type: 'any',
      salary_min: '600000',
      salary_max: '1200000',
      qualification: 'Graduate',
      description: 'End-to-end QA verification role created dynamically during Flow F04.',
      apply_url: opts.applyUrl || '',
      company_name: 'NexHire Approved Tech Pvt Ltd',
      contact_person: 'Recruiter QA',
      contact_phone: '9811000002',
      contact_email: manifest.emails.recruiter_approved,
      company_address: 'Bengaluru, Karnataka',
    };
    if (opts.screeningQuestion) {
      formData.questions_submitted = '1';
      formData['questions[0][text]'] = opts.screeningQuestion;
      formData['questions[0][type]'] = 'number';
      formData['questions[0][required]'] = '1';
    }

    const postRes = await recPage.request.post('/recruiter/jobs/create', { form: formData });
    expect(postRes.status()).toBeLessThan(400);

    await recPage.goto('/recruiter/jobs', { waitUntil: 'domcontentloaded' });
    const row = recPage.locator(`tr:has-text("${opts.title}")`).first();
    const jobHref = (await row.locator('a', { hasText: opts.title }).first().getAttribute('href').catch(() => null)) || '';
    const editHref = (await row.locator('a[href*="/recruiter/jobs/edit/"]').first().getAttribute('href').catch(() => null)) || '';
    const mId = editHref.match(/\/recruiter\/jobs\/edit\/(\d+)/) || jobHref.match(/\/(\d+)(?:[/?#]|$)/);
    createdJobId = mId ? Number(mId[1]) : 0;
    const slugMatch = jobHref.match(/\/jobs\/([^/?#]+)/);
    createdJobSlug = slugMatch ? slugMatch[1] : String(createdJobId);
    expect(createdJobId, `Created recruiter job ID must be extracted (title=${opts.title})`).toBeGreaterThan(0);

    const rowTxt = (await row.textContent()) || '';
    if (/pending/i.test(rowTxt)) {
      const admCtx = await createRoleContext(browser, 'admin', baseURL);
      try {
        const admPage = await admCtx.newPage();
        await admPage.goto('/admin/jobs', { waitUntil: 'domcontentloaded' });
        const adminRow = admPage.locator(`#admin-job-row-${createdJobId}`);
        await expect(adminRow).toBeVisible();
        const approveRespPromise = admPage.waitForResponse((r) =>
          r.url().includes(`/admin/jobs/approve/${createdJobId}`)
        );
        await adminRow.locator('button[aria-label="Approve"]').click();
        const approveResp = await approveRespPromise;
        expect(approveResp.status()).toBe(200);
        await expect(adminRow.locator('.job-status-badge')).toContainText(/Active/i);
      } finally {
        await admCtx.close();
      }
    }
  } finally {
    await recCtx.close();
  }
  return { id: createdJobId, slug: createdJobSlug };
}

async function getCsrfToken(page: Page): Promise<string> {
  return await page.evaluate(() => {
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta && meta.getAttribute('content')) return meta.getAttribute('content') || '';
    const inp = document.querySelector('input[name="_csrf_token"]') as HTMLInputElement | null;
    return inp ? inp.value : '';
  });
}

async function getApplyFormSecurityFields(page: Page): Promise<{
  _csrf_token: string;
  _form_ts: string;
  _form_sig: string;
  _form_key: string;
}> {
  const fallbackCsrf = await getCsrfToken(page);
  return await page.evaluate((metaCsrf) => {
    const form = document.querySelector('#oneClickApplyForm') as HTMLFormElement | null;
    const val = (name: string) => {
      const inp = form?.querySelector(`input[name="${name}"]`) as HTMLInputElement | null;
      return inp?.value || '';
    };
    return {
      _csrf_token: val('_csrf_token') || metaCsrf,
      _form_ts: val('_form_ts'),
      _form_sig: val('_form_sig'),
      _form_key: val('_form_key') || 'job_apply',
    };
  }, fallbackCsrf);
}

async function confirmCustomModal(page: Page): Promise<void> {
  const btn = page.locator('#nexhireConfirmSubmitBtn');
  await expect(btn).toBeVisible({ timeout: 5000 });
  await btn.click();
}

function buildMinimalPdfBuffer(tag: string): Buffer {
  const body = `%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R >>\nendobj\n4 0 obj\n<< /Length ${28 + tag.length} >>\nstream\nBT /F1 12 Tf 72 720 Td (${tag}) Tj ET\nendstream\nendobj\nxref\n0 5\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \n0000000199 00000 n \ntrailer\n<< /Size 5 /Root 1 0 R >>\nstartxref\n295\n%%EOF\n`;
  return Buffer.from(body, 'utf8');
}

function buildMinimalPngBuffer(): Buffer {
  return Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
    'base64'
  );
}

test.describe('Flow F04 — Job Search, Save, Alert & Apply (Seeker)', () => {
  test('1. Search/filter, bookmark save & unsave lifecycle, and blocking non-active/blocked job bookmarks', async ({ browser, baseURL, page }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';
    const mon = attachRuntimeMonitors(page);

    const { ctx: sCtx, page: sPage } = await loginFreshUserContext(browser, resolvedBase, manifest.emails.seeker);
    let blockApplied = false;
    try {
      const csrfInit = await (async () => {
        await sPage.goto('/seeker/saved-jobs', { waitUntil: 'domcontentloaded' });
        return getCsrfToken(sPage);
      })();
      await sPage.request.post(`/seeker/unblock-company/${manifest.companies.approved}`, {
        form: { _csrf_token: csrfInit },
        maxRedirects: 0,
      });

      // 1.1 Search & work-type filter on /jobs
      await sPage.goto('/jobs?search=Senior+PHP&work_type=hybrid', { waitUntil: 'domcontentloaded' });
      await expect(sPage.locator(`a[href*="/jobs/${manifest.job_slugs.active}"]`).first()).toBeVisible();

      // 1.2 Bookmark job from /jobs card -> verify persists on /seeker/saved-jobs and /jobseeker/saved-jobs -> unsave
      const saveBtn = sPage.locator(`.btn-save-job[data-job-id="${manifest.jobs.active}"]`).first();
      await expect(saveBtn).toBeVisible();
      const saveRespPromise = sPage.waitForResponse((r) => r.url().includes(`/seeker/save-job/${manifest.jobs.active}`));
      await saveBtn.click();
      const saveResp = await saveRespPromise;
      expect(saveResp.status()).toBe(200);
      expect((await saveResp.json()).success).toBe(true);

      await sPage.goto('/seeker/saved-jobs', { waitUntil: 'domcontentloaded' });
      await expect(sPage.locator(`#saved-card-${manifest.jobs.active}`)).toBeVisible();

      await sPage.goto('/jobseeker/saved-jobs', { waitUntil: 'domcontentloaded' });
      await expect(sPage.locator(`#saved-card-${manifest.jobs.active}`)).toBeVisible();

      // Unsave via UI modal
      const unsaveRespPromise = sPage.waitForResponse((r) => r.url().includes(`/seeker/unsave-job/${manifest.jobs.active}`));
      await sPage.locator(`#saved-card-${manifest.jobs.active} .btn-unsave-job`).click();
      await confirmCustomModal(sPage);
      const unsaveResp = await unsaveRespPromise;
      expect(unsaveResp.status()).toBe(200);
      await expect(sPage.locator(`#saved-card-${manifest.jobs.active}`)).toHaveCount(0);

      // 1.3 Negative bookmark checks (BUG #1 pre-fix): non-active jobs & blocked companies MUST NOT be saveable!
      await sPage.goto('/seeker/saved-jobs', { waitUntil: 'domcontentloaded' });
      const csrf = await getCsrfToken(sPage);

      for (const badKey of ['draft', 'pending_review', 'paused', 'expired', 'closed', 'removed'] as const) {
        const badSaveRes = await sPage.request.post(`/seeker/save-job/${manifest.jobs[badKey]}`, {
          headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
          form: { _csrf_token: csrf },
        });
        expect(
          badSaveRes.status(),
          `Saving ${badKey} job #${manifest.jobs[badKey]} must be rejected cleanly`
        ).toBeGreaterThanOrEqual(400);
        const badJson = await badSaveRes.json();
        expect(badJson.success).toBe(false);
      }

      // Block approved company -> saving its active job MUST fail!
      const blkRes = await sPage.request.post(`/seeker/block-company/${manifest.companies.approved}`, {
        form: { _csrf_token: csrf },
        maxRedirects: 0,
      });
      expect([200, 302]).toContain(blkRes.status());
      blockApplied = true;

      const blkSaveRes = await sPage.request.post(`/seeker/save-job/${manifest.jobs.active}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
        form: { _csrf_token: csrf },
      });
      expect(blkSaveRes.status(), 'Saving job from blocked company must be rejected').toBeGreaterThanOrEqual(400);
      expect((await blkSaveRes.json()).success).toBe(false);
    } finally {
      if (blockApplied) {
        const csrfCleanup = await getCsrfToken(sPage).catch(() => '');
        if (csrfCleanup) {
          await sPage.request.post(`/seeker/unblock-company/${manifest.companies.approved}`, {
            form: { _csrf_token: csrfCleanup },
            maxRedirects: 0,
          }).catch(() => {});
        }
      }
      await sCtx.close();
    }

    expect(mon.consoleErrors).toEqual([]);
    expect(mon.pageErrors).toEqual([]);
    expect(mon.serverErrors).toEqual([]);
  });

  test('2. One-Click Apply happy & negative rules (invalid resume, duplicate, closed/paused/expired/removed, own-job, blocked)', async ({ browser, baseURL, request }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';
    const uniq = Date.now();
    const targetJob = await createTestJobAsRecruiter(browser, resolvedBase, {
      title: `F4 Apply Target Role ${uniq}`,
    });
    const { ctx: sCtx, page: sPage } = await loginFreshUserContext(browser, resolvedBase, manifest.emails.seeker_b);
    const monS = attachRuntimeMonitors(sPage);
    let blockApplied = false;

    try {
      await sPage.goto(`/jobs/${targetJob.slug}`, { waitUntil: 'domcontentloaded' });
      const secTarget = await getApplyFormSecurityFields(sPage);

      // 2.1 Invalid .txt resume rejected before apply
      await sPage.waitForTimeout(2300);
      const badResumeApply = await sPage.request.post(`/seeker/apply/${targetJob.id}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': secTarget._csrf_token },
        multipart: {
          ...secTarget,
          quick_apply: '1',
          resume: {
            name: 'bad_resume.txt',
            mimeType: 'text/plain',
            buffer: Buffer.from('plain text fake resume', 'utf8'),
          },
        },
      });
      expect(badResumeApply.status()).toBe(400);

      // 2.2 Happy One-Click Apply via modal with uploaded PDF
      await sPage.goto(`/jobs/${targetJob.slug}`, { waitUntil: 'domcontentloaded' });
      await sPage.locator('button[data-csp-click="openOneClickApplyModal"]').first().click();
      await expect(sPage.locator('#oneClickApplyModal')).toBeVisible();

      await sPage.locator('#applyResumeFile').setInputFiles({
        name: 'f4_candidate_resume.pdf',
        mimeType: 'application/pdf',
        buffer: buildMinimalPdfBuffer('F4-APPLY-CV'),
      });
      await sPage.waitForTimeout(2300);

      const applyRespPromise = sPage.waitForResponse((r) => r.url().includes(`/seeker/apply/${targetJob.id}`));
      await sPage.locator('#submitOneClickBtn').click();
      const applyResp = await applyRespPromise;
      expect(applyResp.status()).toBe(200);
      const applyJson = await applyResp.json();
      expect(applyJson.success).toBe(true);
      await expect(sPage.locator('#applySuccessSplash')).toBeVisible();

      // Reload confirms "Already Applied"
      await sPage.goto(`/jobs/${targetJob.slug}`, { waitUntil: 'domcontentloaded' });
      await expect(sPage.locator('button:has-text("Already Applied")').first()).toBeVisible();

      // Navigate to unapplied job to obtain fresh job_apply bot-trap tokens
      await sPage.goto(`/jobs/${manifest.job_slugs.active}`, { waitUntil: 'domcontentloaded' });
      const secActive = await getApplyFormSecurityFields(sPage);
      await sPage.waitForTimeout(2300);

      // 2.3 Duplicate application rejected cleanly (400)
      const dupRes = await sPage.request.post(`/seeker/apply/${targetJob.id}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': secActive._csrf_token },
        form: {
          ...secActive,
          quick_apply: '1',
        },
      });
      expect(dupRes.status()).toBe(400);
      expect(String((await dupRes.json()).error || '')).toMatch(/already applied/i);

      // 2.4 Applying to draft/paused/expired/closed/removed rejected even when sending file upload
      for (const badStatusKey of ['draft', 'paused', 'expired', 'closed', 'removed'] as const) {
        const badApply = await sPage.request.post(`/seeker/apply/${manifest.jobs[badStatusKey]}`, {
          headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': secActive._csrf_token },
          multipart: {
            ...secActive,
            quick_apply: '1',
            resume: {
              name: `ignored_${badStatusKey}.pdf`,
              mimeType: 'application/pdf',
              buffer: buildMinimalPdfBuffer(`NO-${badStatusKey}`),
            },
          },
        });
        expect(badApply.status(), `Apply to ${badStatusKey} job must be rejected`).toBeGreaterThanOrEqual(400);
        expect((await badApply.json()).success).toBe(false);
      }

      // 2.5 Blocked company job apply rejected
      await sPage.request.post(`/seeker/block-company/${manifest.companies.approved}`, {
        form: { _csrf_token: secActive._csrf_token },
        maxRedirects: 0,
      });
      blockApplied = true;
      const blkApply = await sPage.request.post(`/seeker/apply/${manifest.jobs.active}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': secActive._csrf_token },
        form: {
          ...secActive,
          quick_apply: '1',
        },
      });
      expect(blkApply.status()).toBe(400);
      expect(String((await blkApply.json()).error || '')).toMatch(/blocked/i);

      // 2.6 Anonymous user cannot POST apply
      const anonApply = await request.post(`/seeker/apply/${manifest.jobs.active}`, {
        maxRedirects: 0,
        form: { quick_apply: '1' },
      });
      expect([302, 401, 403, 419]).toContain(anonApply.status());

      // 2.7 Recruiter role blocked on seeker apply route
      const recCtx = await browser.newContext({ baseURL: resolvedBase, ignoreHTTPSErrors: true });
      try {
        const recPage = await recCtx.newPage();
        await loginViaUi(recPage, manifest.emails.recruiter_approved, manifest.password);
        await recPage.goto('/recruiter/dashboard', { waitUntil: 'domcontentloaded' });
        const recCsrf = await getCsrfToken(recPage);
        const ownApply = await recPage.request.post(`/seeker/apply/${manifest.jobs.active}`, {
          headers: { 'X-Requested-With': 'XMLHttpRequest' },
          maxRedirects: 0,
          form: { _csrf_token: recCsrf, quick_apply: '1' },
        });
        expect([302, 403]).toContain(ownApply.status());
      } finally {
        await recCtx.close();
      }
    } finally {
      if (blockApplied) {
        const csrfCleanup = await getCsrfToken(sPage).catch(() => '');
        if (csrfCleanup) {
          await sPage.request.post(`/seeker/unblock-company/${manifest.companies.approved}`, {
            form: { _csrf_token: csrfCleanup },
            maxRedirects: 0,
          }).catch(() => {});
        }
      }
      await sCtx.close();
    }

    expect(monS.consoleErrors).toEqual([]);
    expect(monS.pageErrors).toEqual([]);
    expect(monS.serverErrors).toEqual([]);
  });

  test('3. F04 search, saved jobs & applications responsive audit across 6 viewports (360..1920px)', async ({ page }) => {
    const mon = attachRuntimeMonitors(page);
    await loginViaUi(page, manifest.emails.seeker, manifest.password);

    const targets = [
      { name: 'jobs-search', url: '/jobs' },
      { name: 'job-details', url: `/jobs/${manifest.job_slugs.active}` },
      { name: 'saved-jobs', url: '/seeker/saved-jobs' },
      { name: 'applications', url: '/seeker/applications' },
    ];

    ensureDir(SHOTS_DIR);

    for (const width of VIEWPORTS) {
      const height = width <= 420 ? 800 : 900;
      await page.setViewportSize({ width, height });
      for (const t of targets) {
        await page.goto(t.url, { waitUntil: 'load' });
        await page.evaluate(() => (document as any).fonts?.ready);
        const metrics = await page.evaluate(() => ({
          scrollW: document.documentElement.scrollWidth,
          innerW: window.innerWidth,
        }));
        expect(
          metrics.scrollW,
          `Horizontal overflow on ${t.url} at ${width}px (scrollWidth=${metrics.scrollW}, innerWidth=${metrics.innerW})`
        ).toBeLessThanOrEqual(metrics.innerW + 2);

        if (width === 1366) {
          await assertNoDuplicateHtmlIds(page, `F04:${t.url}`);
          await assertAxeClean(page, `F04:${t.url}`);
          await assertKeyboardFocusWorks(page, `F04:${t.url}`);
        }
        if (width === 360) {
          await assertTouchTargetsAtMobile(page, `F04:${t.url}`);
        }

        await page.screenshot({
          path: path.join(SHOTS_DIR, `${t.name}-${width}px.png`),
          fullPage: false,
        });
      }
    }

    expect(mon.consoleErrors).toEqual([]);
    expect(mon.pageErrors).toEqual([]);
    expect(mon.serverErrors).toEqual([]);
  });

  test('4. Screening question validation & External Apply (/seeker/apply-external) blocked/URL security guards', async ({ browser, baseURL }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';
    const uniq = Date.now();
    const jobTitle = `F4 External & Screener Role ${uniq}`;
    const createdJob = await createTestJobAsRecruiter(browser, resolvedBase, {
      title: jobTitle,
      applyUrl: 'https://careers.example.test/jobs/f4-apply',
      screeningQuestion: 'How many years of PHP experience do you have?',
    });
    const createdJobId = createdJob.id;

    // Now test as seeded seeker_b against the newly approved external + screening job
    const { ctx: sCtx, page: sPage } = await loginFreshUserContext(browser, resolvedBase, manifest.emails.seeker_b);
    const mon = attachRuntimeMonitors(sPage);
    let blockApplied = false;
    try {
      await sPage.goto('/seeker/dashboard', { waitUntil: 'domcontentloaded' });
      const csrf = await getCsrfToken(sPage);
      await sPage.request.post(`/seeker/unblock-company/${manifest.companies.approved}`, {
        form: { _csrf_token: csrf },
        maxRedirects: 0,
      });

      // 3.1 Job without external URL returns 404 JSON
      const noExtRes = await sPage.request.get(`/seeker/apply-external/${manifest.jobs.active}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        maxRedirects: 0,
      });
      expect(noExtRes.status()).toBe(404);

      // 3.2 Blocked company external apply MUST fail (BUG #2 pre-fix!)
      await sPage.request.post(`/seeker/block-company/${manifest.companies.approved}`, {
        form: { _csrf_token: csrf },
        maxRedirects: 0,
      });
      blockApplied = true;
      const blkExtRes = await sPage.request.get(`/seeker/apply-external/${createdJobId}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        maxRedirects: 0,
      });
      expect(
        blkExtRes.status(),
        'Blocked company external apply MUST be rejected cleanly before recording application'
      ).toBeGreaterThanOrEqual(400);
      expect((await blkExtRes.json()).success).toBe(false);

      // Unblock company -> verify required screening question blocks missing answers before applying
      await sPage.request.post(`/seeker/unblock-company/${manifest.companies.approved}`, {
        form: { _csrf_token: csrf },
        maxRedirects: 0,
      });
      blockApplied = false;

      await sPage.goto(`/jobs/${manifest.job_slugs.active}`, { waitUntil: 'domcontentloaded' });
      const secCreated = await getApplyFormSecurityFields(sPage);
      await sPage.waitForTimeout(2300);
      const missingQRes = await sPage.request.post(`/seeker/apply/${createdJobId}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': secCreated._csrf_token },
        multipart: {
          ...secCreated,
          quick_apply: '1',
          resume: {
            name: 'f4_screener.pdf',
            mimeType: 'application/pdf',
            buffer: buildMinimalPdfBuffer('F4-SCREENER'),
          },
        },
      });
      expect(missingQRes.status()).toBe(400);
      expect(String((await missingQRes.json()).error || '')).toMatch(/screening questions/i);

      // 3.3 Valid external apply succeeds & redirects/returns external URL
      const okExtRes = await sPage.request.get(`/seeker/apply-external/${createdJobId}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        maxRedirects: 0,
      });
      expect(okExtRes.status()).toBe(200);
      const okExtJson = await okExtRes.json();
      expect(okExtJson.success).toBe(true);
      expect(okExtJson.apply_url).toBe('https://careers.example.test/jobs/f4-apply');
    } finally {
      if (blockApplied) {
        const csrfCleanup = await getCsrfToken(sPage).catch(() => '');
        if (csrfCleanup) {
          await sPage.request.post(`/seeker/unblock-company/${manifest.companies.approved}`, {
            form: { _csrf_token: csrfCleanup },
            maxRedirects: 0,
          }).catch(() => {});
        }
      }
      await sCtx.close();
    }

    expect(mon.consoleErrors).toEqual([]);
    expect(mon.pageErrors).toEqual([]);
    expect(mon.serverErrors).toEqual([]);
  });

  test('5. Applications tracking, Details modal, Proof screenshot upload + IDOR & Withdraw lifecycle', async ({ browser, baseURL }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';
    const uniq = `${Date.now()}${Math.floor(Math.random() * 90 + 10)}`;
    const trackEmail = `f4_track_${uniq}@example.test`;
    const trackMobile = `93${uniq.slice(-8)}`;
    const admCtx = await createRoleContext(browser, 'admin', resolvedBase);
    try {
      const admPage = await admCtx.newPage();
      await admPage.goto('/admin/users', { waitUntil: 'domcontentloaded' });
      const admCsrf = await getCsrfToken(admPage);
      const cRes = await admPage.request.post('/admin/users/create', {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': admCsrf },
        form: {
          _csrf_token: admCsrf,
          full_name: `F4 Tracker ${uniq}`,
          email: trackEmail,
          mobile: trackMobile,
          role: 'jobseeker',
          status: 'active',
          mark_verified: '1',
          password: manifest.password,
          confirm_password: manifest.password,
        },
      });
      expect(cRes.status()).toBeLessThan(400);
    } finally {
      await admCtx.close();
    }

    const activeSlug = manifest.job_slugs.active;
    const { ctx: sCtx, page: sPage } = await loginFreshUserContext(browser, resolvedBase, trackEmail);
    const mon = attachRuntimeMonitors(sPage);

    try {
      // Submit application via UI modal first on active seeded job
      await sPage.goto(`/jobs/${activeSlug}`, { waitUntil: 'domcontentloaded' });
      const trackJobTitle = ((await sPage.locator('h1').first().textContent()) || '').trim();
      const applyBtn = sPage.locator('button[data-csp-click="openOneClickApplyModal"]').first();
      const trackJob = { id: Number(manifest.jobs.active), slug: activeSlug };
      await applyBtn.click();
      await expect(sPage.locator('#oneClickApplyModal')).toBeVisible();
      await sPage.locator('#applyResumeFile').setInputFiles({
        name: 'f4_track_cv.pdf',
        mimeType: 'application/pdf',
        buffer: buildMinimalPdfBuffer('F4-TRACK-CV'),
      });
      await sPage.waitForTimeout(2200);
      await sPage.locator('#submitOneClickBtn').click();
      await expect(sPage.locator('#applySuccessSplash')).toBeVisible();

      // Visit /seeker/applications & /jobseeker/applications alias
      await sPage.goto('/jobseeker/applications', { waitUntil: 'domcontentloaded' });
      await expect(sPage.locator('body')).toContainText(trackJobTitle);

      await sPage.goto('/seeker/applications', { waitUntil: 'domcontentloaded' });
      const row = sPage.locator(`tr[data-app-id]:has-text("${trackJobTitle}")`).first();
      await expect(row).toBeVisible();
      const appId = (await row.getAttribute('data-app-id')) || '';
      expect(appId).toMatch(/^\d+$/);

      // Details modal opens & closes cleanly via both X button and Escape
      await assertModalCloseUX(
        sPage,
        row.locator('button[data-csp-click="viewNotes"]'),
        sPage.locator('#notesModal'),
        sPage.locator('#notesModal button[data-csp-click="closeModal"]').first()
      );

      // Verify CSRF 419 guard on /seeker/apply/{id} rejects cleanly
      const csrfFailRes = await sPage.request.post(`/seeker/apply/${trackJob.id}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        form: { _csrf_token: 'invalid_csrf_token_for_419_check', quick_apply: '1' },
      });
      expect(csrfFailRes.status()).toBe(419);

      // Proof screenshot invalid file fails, valid PNG succeeds & loads via /secure-document/screenshots/...
      await row.locator('button[data-csp-click="openScreenshotModal"]').click();
      await expect(sPage.locator('#screenshotModal')).toBeVisible();
      await sPage.locator('#screenshotFileInput').setInputFiles({
        name: 'invalid_proof.txt',
        mimeType: 'text/plain',
        buffer: Buffer.from('not an image', 'utf8'),
      });
      const badProofRespPromise = sPage.waitForResponse((r) => r.url().includes('/seeker/applications/screenshot'));
      await sPage.locator('#btnSubmitScreenshot').click();
      const badProofResp = await badProofRespPromise;
      expect(badProofResp.status()).toBe(400);
      await expect(sPage.locator('#screenshotFeedback')).toContainText(/failed|not allowed|invalid/i);
      const expected400Idx = mon.consoleErrors.findIndex((msg) => /status of 400/i.test(msg));
      if (expected400Idx >= 0) {
        mon.consoleErrors.splice(expected400Idx, 1);
      }

      await sPage.locator('#screenshotFileInput').setInputFiles({
        name: 'f4_proof.png',
        mimeType: 'image/png',
        buffer: buildMinimalPngBuffer(),
      });
      const proofRespPromise = sPage.waitForResponse((r) => r.url().includes('/seeker/applications/screenshot'));
      await sPage.locator('#btnSubmitScreenshot').click();
      const proofResp = await proofRespPromise;
      expect(proofResp.status()).toBe(200);
      const proofJson = await proofResp.json();
      expect(proofJson.success).toBe(true);

      await sPage.goto('/seeker/applications', { waitUntil: 'domcontentloaded' });
      const viewProofLink = sPage.locator(`#app-row-${appId} a[href*="secure-document/screenshots"]`).first();
      await expect(viewProofLink).toBeVisible();
      const proofHref = (await viewProofLink.getAttribute('href')) || '';
      const ownerProofDl = await sPage.request.get(proofHref);
      expect(ownerProofDl.status()).toBe(200);

      // Cross-seeker IDOR on screenshot upload & proof document access & withdraw
      const sbCtx = await browser.newContext({ baseURL: resolvedBase, ignoreHTTPSErrors: true });
      try {
        const sbPage = await sbCtx.newPage();
        await loginViaUi(sbPage, manifest.emails.seeker, manifest.password);
        await sbPage.goto('/seeker/applications', { waitUntil: 'domcontentloaded' });
        const sbCsrf = await getCsrfToken(sbPage);

        const idorProof = await sbPage.request.post('/seeker/applications/screenshot', {
          headers: { 'X-Requested-With': 'XMLHttpRequest' },
          form: { _csrf_token: sbCsrf, application_id: appId },
        });
        expect(idorProof.status()).toBe(404);

        const idorDoc = await sbPage.request.get(proofHref, { maxRedirects: 0 });
        expect([302, 403, 404]).toContain(idorDoc.status());

        await sbPage.request.post(`/seeker/applications/withdraw/${appId}`, {
          form: { _csrf_token: sbCsrf, withdrawal_reason: 'IDOR attempt' },
        });
      } finally {
        await sbCtx.close();
      }

      // Verify #withdrawModal closes cleanly via both X and Escape before submitting withdrawal
      await sPage.goto('/seeker/applications', { waitUntil: 'domcontentloaded' });
      await assertModalCloseUX(
        sPage,
        sPage.locator(`#app-row-${appId} button[data-csp-click="openWithdrawModal"]`),
        sPage.locator('#withdrawModal'),
        sPage.locator('#withdrawModal button[data-csp-click="closeWithdrawModal"]').first()
      );
      await expect(sPage.locator(`#app-row-${appId}`)).toHaveCount(1);

      // Withdraw via #withdrawModal UI -> transitions to Withdrawn & prevents reapply
      await sPage.locator(`#app-row-${appId} button[data-csp-click="openWithdrawModal"]`).click();
      await expect(sPage.locator('#withdrawModal')).toBeVisible();
      const reasonSel = sPage.locator('#withdrawForm select[name="withdrawal_reason"]');
      if (await reasonSel.isVisible()) {
        await reasonSel.selectOption('Accepted another job offer');
      } else {
        const reasonWrap = reasonSel.locator('xpath=following-sibling::div[contains(@class,"custom-dropdown-wrap")][1]');
        await reasonWrap.locator('.custom-dropdown-btn').click();
        await reasonWrap.locator('.custom-dropdown-item').filter({ hasText: /Accepted another job offer/i }).first().click();
      }
      await sPage.locator('#withdrawForm textarea[name="withdrawal_notes"]').fill('Withdrawn cleanly during Flow F04 E2E.');
      await Promise.all([
        sPage.waitForLoadState('domcontentloaded'),
        sPage.locator('#withdrawForm button[type="submit"]').click(),
      ]);

      await expect(sPage.locator(`#status-badge-${appId}`)).toContainText(/Withdrawn/i);
      await expect(sPage.locator(`#app-row-${appId} button[data-csp-click="openWithdrawModal"]`)).toHaveCount(0);

      // Re-apply after withdrawal strictly blocked (fetch signed form security fields from an unapplied job)
      await sPage.goto(`/jobs/${manifest.job_slugs.active}`, { waitUntil: 'domcontentloaded' });
      const secReapply = await getApplyFormSecurityFields(sPage);
      await sPage.waitForTimeout(2300);
      const reapplyRes = await sPage.request.post(`/seeker/apply/${trackJob.id}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': secReapply._csrf_token },
        form: {
          ...secReapply,
          quick_apply: '1',
        },
      });
      expect(reapplyRes.status()).toBe(400);
      expect(String((await reapplyRes.json()).error || '')).toMatch(/withdrawn/i);
    } finally {
      await sCtx.close();
    }

    expect(mon.consoleErrors).toEqual([]);
    expect(mon.pageErrors).toEqual([]);
    expect(mon.serverErrors).toEqual([]);
  });
});
