import { test, expect, Page, Browser, BrowserContext } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import { createRoleContext, generateTotp } from '../helpers/auth';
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
const SHOTS_DIR = path.join(ROOT_DIR, 'test-results', 'flows', 'F03', SHOT_PHASE);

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

async function loginViaUi(page: Page, email: string, password: string, remember = false): Promise<void> {
  await page.goto('/login', { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(2200);
  await page.locator('#login-identifier').fill(email);
  await page.locator('#password').fill(password);
  const rememberBox = page.locator('#remember-me');
  if (remember && !(await rememberBox.isChecked())) {
    await rememberBox.check();
  } else if (!remember && (await rememberBox.isChecked())) {
    await rememberBox.uncheck();
  }
  await page.locator('#userLoginForm button[type="submit"]').click();
  await page.waitForURL((u) => !u.pathname.endsWith('/login'), { timeout: 15000 });
}

async function confirmCustomModal(page: Page): Promise<void> {
  const btn = page.locator('#nexhireConfirmSubmitBtn');
  await expect(btn).toBeVisible({ timeout: 5000 });
  await Promise.all([
    page.waitForLoadState('domcontentloaded'),
    btn.click(),
  ]);
}

async function waitForConfirmEngine(page: Page): Promise<void> {
  await page.waitForFunction(() => typeof (window as any).confirmModal === 'function', undefined, { timeout: 10000 });
}

async function getCsrfToken(page: Page): Promise<string> {
  return await page.evaluate(() => {
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta && meta.getAttribute('content')) return meta.getAttribute('content') || '';
    const inp = document.querySelector('input[name="_csrf_token"]') as HTMLInputElement | null;
    return inp ? inp.value : '';
  });
}

function buildMinimalPdfBuffer(tag: string): Buffer {
  const body = `%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R >>\nendobj\n4 0 obj\n<< /Length ${28 + tag.length} >>\nstream\nBT /F1 12 Tf 72 720 Td (${tag}) Tj ET\nendstream\nendobj\nxref\n0 5\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \n0000000199 00000 n \ntrailer\n<< /Size 5 /Root 1 0 R >>\nstartxref\n295\n%%EOF\n`;
  return Buffer.from(body, 'utf8');
}

async function newAuthContext(browser: Browser, baseURL: string, roleEmail: string, password: string): Promise<{ ctx: BrowserContext; page: Page }> {
  const ctx = await browser.newContext({ baseURL, ignoreHTTPSErrors: true });
  const page = await ctx.newPage();
  await loginViaUi(page, roleEmail, password);
  return { ctx, page };
}

test.describe('Flow F03 — Seeker Onboarding, Profile, Resume & Privacy', () => {
  test('1. Role & IDOR access control across seeker endpoints', async ({ browser, baseURL, request }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';

    // 1.1 Anonymous redirects on seeker-protected pages
    for (const p of ['/seeker/profile', '/seeker/settings', '/seeker/export-data', '/seeker/job-alerts', '/seeker/blocked-companies', '/seeker/profile-views']) {
      const res = await request.get(p, { maxRedirects: 0 });
      expect([302, 401, 403], `Anonymous GET ${p} must be blocked`).toContain(res.status());
    }

    // 1.2 Recruiter cannot access seeker routes
    const { ctx: recCtx, page: recPage } = await newAuthContext(browser, resolvedBase, manifest.emails.recruiter_approved, manifest.password);
    try {
      const res = await recPage.request.get('/seeker/profile', { maxRedirects: 0 });
      expect([302, 403], 'Recruiter must not access /seeker/profile').toContain(res.status());
      const resExp = await recPage.request.get('/seeker/export-data', { maxRedirects: 0 });
      expect([302, 403], 'Recruiter must not access /seeker/export-data').toContain(resExp.status());
    } finally {
      await recCtx.close();
    }

    // 1.3 Cross-seeker IDOR guard on education deletion
    const { ctx: seekerBCtx, page: seekerBPage } = await newAuthContext(browser, resolvedBase, manifest.emails.seeker_b, manifest.password);
    let seekerBEduId = '';
    try {
      await seekerBPage.goto('/seeker/profile#education', { waitUntil: 'domcontentloaded' });
      const uniqDeg = `F3 IDOR BTech ${Date.now()}`;
      await seekerBPage.locator('#degree').fill(uniqDeg);
      await seekerBPage.locator('#institution').fill('IDOR Guard University');
      await Promise.all([
        seekerBPage.waitForLoadState('domcontentloaded'),
        seekerBPage.locator('#tab-education form[action*="/seeker/profile/education"] button[type="submit"]').last().click(),
      ]);
      await seekerBPage.goto('/seeker/profile#education', { waitUntil: 'domcontentloaded' });
      const delForm = seekerBPage.locator('form[action*="/seeker/profile/education/delete/"]').first();
      const action = (await delForm.getAttribute('action')) || '';
      const m = action.match(/delete\/(\d+)/);
      seekerBEduId = m ? m[1] : '';
      expect(seekerBEduId).toMatch(/^\d+$/);

      // Now seeker A tries deleting seeker B's education ID
      const { ctx: seekerACtx, page: seekerAPage } = await newAuthContext(browser, resolvedBase, manifest.emails.seeker, manifest.password);
      try {
        await seekerAPage.goto('/seeker/profile', { waitUntil: 'domcontentloaded' });
        const csrfA = await getCsrfToken(seekerAPage);
        await seekerAPage.request.post(`/seeker/profile/education/delete/${seekerBEduId}`, {
          form: { _csrf_token: csrfA },
          maxRedirects: 0,
        });
      } finally {
        await seekerACtx.close();
      }

      // Confirm seeker B's education row still exists untouched!
      await seekerBPage.goto('/seeker/profile#education', { waitUntil: 'domcontentloaded' });
      await expect(seekerBPage.locator(`form[action$="/seeker/profile/education/delete/${seekerBEduId}"]`)).toHaveCount(1);
    } finally {
      await seekerBCtx.close();
    }
  });

  test('2. Preferences, Personal/Profile sections, Validation, Optimistic Lock (409), Resume upload/safe-remove & Privacy downloads', async ({ browser, baseURL, page, request }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';
    const mon = attachRuntimeMonitors(page);

    await loginViaUi(page, manifest.emails.seeker, manifest.password);

    // 2.1 Preferences save persists selected category & work type
    await page.goto('/seeker/preferences', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#pagePreferencesForm')).toBeVisible();
    const firstCatCard = page.locator('#pageCategoryGrid input[type="checkbox"]').first();
    if (!(await firstCatCard.isChecked())) {
      await firstCatCard.click({ force: true });
    }
    await Promise.all([
      page.waitForLoadState('domcontentloaded'),
      page.locator('#pagePreferencesForm button[type="submit"][value="preferences"]').click(),
    ]);
    await expect(page).toHaveURL(/\/seeker\/dashboard|\/seeker\/preferences|\/seeker\/job-alerts/);

    // 2.2 Profile validation failures: DOB < 18, invalid URL, optimistic lock 409 conflict
    await page.goto('/seeker/profile', { waitUntil: 'domcontentloaded' });
    const csrf = await getCsrfToken(page);

    const under18Res = await page.request.post('/seeker/profile/personal', {
      form: {
        _csrf_token: csrf,
        full_name: 'Underage Rejection Check',
        date_of_birth: '2015-01-01',
        gender: 'male',
      },
    });
    const under18Body = await under18Res.text();
    expect(under18Body).toMatch(/18 years/i);

    const badUrlRes = await page.request.post('/seeker/profile/personal', {
      form: {
        _csrf_token: csrf,
        full_name: 'Bad Url Attempt',
        date_of_birth: '1996-05-14',
        gender: 'male',
        linkedin_url: 'javascript:alert(1)',
      },
    });
    const badUrlBody = await badUrlRes.text();
    expect(badUrlBody).toMatch(/valid|http|url/i);

    const staleLockRes = await page.request.post('/seeker/profile/personal', {
      headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
      form: {
        _csrf_token: csrf,
        full_name: 'Stale Lock Attempt',
        date_of_birth: '1996-05-14',
        gender: 'male',
        expected_updated_at: '2001-01-01 00:00:00',
      },
    });
    expect(staleLockRes.status()).toBe(409);
    const staleText = await staleLockRes.text();
    expect(staleText).toMatch(/updated in another tab|reload/i);

    // 2.3 Valid Personal + About + Skills + Experience + Career Prefs + Privacy save
    await page.locator('#dob').fill('1996-05-14');
    const genderSel = page.locator('#gender');
    if (await genderSel.isVisible()) {
      await genderSel.selectOption('male');
    } else {
      const genderWrap = genderSel.locator('xpath=following-sibling::div[contains(@class,"custom-dropdown-wrap")][1]');
      await genderWrap.locator('.custom-dropdown-btn').click();
      await genderWrap.locator('.custom-dropdown-item').filter({ hasText: /^Male$/i }).first().click();
    }
    await Promise.all([
      page.waitForLoadState('domcontentloaded'),
      page.locator('#tab-personal button[type="submit"]').click(),
    ]);

    await page.locator('.profile-tab[data-tab="about"]').click();
    await expect(page.locator('#tab-about')).toBeVisible();
    await page.locator('#headline').fill('Senior PHP Engineer | Flow F03 Tested');
    await page.locator('#summary').fill('Experienced backend and MySQL architect verified during Flow F03 profile update.');
    await page.locator('#linkedinUrl').fill('https://linkedin.com/in/f03-verified-dev');
    await Promise.all([
      page.waitForLoadState('domcontentloaded'),
      page.locator('#tab-about button[type="submit"]').click(),
    ]);

    await page.goto('/seeker/profile#skills', { waitUntil: 'domcontentloaded' });
    await page.locator('#skillsContainer input[name="skill_name[]"]').first().fill('PHP 8.2');
    await Promise.all([
      page.waitForLoadState('domcontentloaded'),
      page.locator('#skillsForm button[type="submit"]').click(),
    ]);

    await page.locator('.profile-tab[data-tab="privacy"]').click();
    await expect(page.locator('#tab-privacy')).toBeVisible();
    const visCb = page.locator('#tab-privacy input[name="is_visible_to_recruiters"]');
    const hideCb = page.locator('#tab-privacy input[name="hide_contact_info"]');
    if (!(await visCb.isChecked())) {
      await visCb.locator('xpath=ancestor::label[1]').click();
    }
    if (!(await hideCb.isChecked())) {
      await hideCb.locator('xpath=ancestor::label[1]').click();
    }
    await Promise.all([
      page.waitForLoadState('domcontentloaded'),
      page.locator('#tab-privacy button[type="submit"]').click(),
    ]);
    await page.goto('/seeker/profile#privacy', { waitUntil: 'domcontentloaded' });
    await page.locator('.profile-tab[data-tab="privacy"]').click();
    await expect(page.locator('#tab-privacy input[name="hide_contact_info"]')).toBeChecked();

    // 2.4 Resume upload invalid type rejected, valid PDF uploaded -> apply -> removeResume preserves applied file!
    // Use fresh disposable candidate so this section is 100% idempotent across repeated test runs.
    const cvUniq = `${Date.now()}${Math.floor(Math.random() * 90 + 10)}`;
    const cvEmail = `f3_cv_${cvUniq}@example.test`;
    const cvMobile = `94${cvUniq.slice(-8)}`;
    const { ctx: cvCtx, page: cvPage } = await browser.newContext({ baseURL: resolvedBase, ignoreHTTPSErrors: true })
      .then(async (ctx) => ({ ctx, page: await ctx.newPage() }));
    let appliedFilename = '';
    try {
      await cvPage.goto('/register', { waitUntil: 'domcontentloaded' });
      await cvPage.waitForTimeout(2200);
      await cvPage.locator('label[for="workStatusFresher"]').click();
      await cvPage.locator('#fullName').fill(`F3 Resume Tester ${cvUniq}`);
      await cvPage.locator('#email').fill(cvEmail);
      await cvPage.locator('#mobile').fill(cvMobile);
      await cvPage.locator('#currentCityInput').fill('Bengaluru');
      await cvPage.locator('#password').fill(manifest.password);
      await cvPage.locator('#confirmPassword').fill(manifest.password);
      await cvPage.locator('#candidateSubmitBtn').click();
      await cvPage.waitForURL(/\/verify-otp/);
      const cvOtp = (await cvPage.locator('#dev-otp-banner').getAttribute('data-otp')) || '';
      expect(cvOtp).toMatch(/^\d{6}$/);
      const cvOtpBoxes = cvPage.locator('.otp-input');
      for (let i = 0; i < 6; i++) {
        await cvOtpBoxes.nth(i).fill(cvOtp[i]);
      }
      await cvPage.locator('form[action*="/verify-otp"] button[type="submit"]').click();
      await cvPage.waitForURL(/\/seeker\/(dashboard|preferences)/);

      await cvPage.goto('/seeker/profile', { waitUntil: 'domcontentloaded' });
      const csrfCv = await getCsrfToken(cvPage);
      const badUploadRes = await cvPage.request.post('/seeker/profile/resume', {
        multipart: {
          _csrf_token: csrfCv,
          resume: {
            name: 'malicious_note.txt',
            mimeType: 'text/plain',
            buffer: Buffer.from('not a pdf resume', 'utf8'),
          },
        },
      });
      const badHtml = await badUploadRes.text();
      expect(badHtml).toMatch(/not allowed|Invalid|PDF|rejected/i);

      const appliedResumeName = `f3_applied_cv_${cvUniq}.pdf`;
      await Promise.all([
        cvPage.waitForLoadState('domcontentloaded'),
        cvPage.locator('#resumeInput').setInputFiles({
          name: appliedResumeName,
          mimeType: 'application/pdf',
          buffer: buildMinimalPdfBuffer('F3-APPLIED-CV'),
        }),
      ]);

      const dlLink = cvPage.locator('a[href*="/resume/download/"]').first();
      await expect(dlLink).toBeVisible();
      const appliedHref = (await dlLink.getAttribute('href')) || '';
      appliedFilename = path.basename(appliedHref.split('?')[0]);
      expect(appliedFilename).toMatch(/\.pdf$/i);

      const ownerDl = await cvPage.request.get(appliedHref);
      expect(ownerDl.status()).toBe(200);
      expect((await ownerDl.body()).toString('utf8')).toContain('%PDF-1.4');

      // Apply to f1-job-recruiter-b using this resume
      await cvPage.goto(`/jobs/${manifest.job_slugs.recruiter_b}`, { waitUntil: 'domcontentloaded' });
      await cvPage.locator('button[data-csp-click="openOneClickApplyModal"]').first().click();
      await expect(cvPage.locator('#oneClickApplyModal')).toBeVisible();
      const reqFields = cvPage.locator('#oneClickApplyModal [required]');
      const reqCount = await reqFields.count();
      for (let i = 0; i < reqCount; i++) {
        const f = reqFields.nth(i);
        const tag = await f.evaluate((el) => el.tagName.toLowerCase());
        if (tag === 'select') {
          const opts = await f.locator('option').allTextContents();
          if (opts.length > 1) await f.selectOption({ index: 1 });
        } else {
          const type = (await f.getAttribute('type')) || 'text';
          await f.fill(type === 'number' ? '5' : 'Yes');
        }
      }
      // CaptchaService::checkBotTraps('job_apply', 2) requires >=2s between page render and submission
      await cvPage.waitForTimeout(2300);
      const applyRespPromise = cvPage.waitForResponse((r) => r.url().includes(`/seeker/apply/${manifest.jobs.recruiter_b}`));
      await cvPage.locator('#submitOneClickBtn').click();
      const applyResp = await applyRespPromise;
      expect(applyResp.status()).toBeLessThan(400);

      // Remove resume from seeker profile -> DB resume_path cleared, BUT applied resume file MUST remain downloadable for recruiter_b!
      await cvPage.goto('/seeker/profile', { waitUntil: 'domcontentloaded' });
      await waitForConfirmEngine(cvPage);
      await cvPage.locator('form[action*="/seeker/profile/resume/remove"] button[type="submit"]').click();
      await confirmCustomModal(cvPage);
      await cvPage.goto('/seeker/profile', { waitUntil: 'domcontentloaded' });
      await expect(cvPage.locator('form[action*="/seeker/profile/resume/remove"]')).toHaveCount(0);

      const { ctx: recBCtx, page: recBPage } = await newAuthContext(browser, resolvedBase, manifest.emails.recruiter_b, manifest.password);
      try {
        const preservedRes = await recBPage.request.get(`/resume/download/${appliedFilename}`);
        expect(
          preservedRes.status(),
          'Resume file referenced by submitted job application MUST remain downloadable after profile removeResume()'
        ).toBe(200);
      } finally {
        await recBCtx.close();
      }

      // Upload a fresh UNREFERENCED resume and remove it -> disk file SHOULD be unlinked cleanly
      await cvPage.goto('/seeker/profile', { waitUntil: 'domcontentloaded' });
      await Promise.all([
        cvPage.waitForLoadState('domcontentloaded'),
        cvPage.locator('#resumeInput').setInputFiles({
          name: `f3_temp_cv_${cvUniq}.pdf`,
          mimeType: 'application/pdf',
          buffer: buildMinimalPdfBuffer('F3-TEMP-CV'),
        }),
      ]);
      const tempHref = (await cvPage.locator('a[href*="/resume/download/"]').first().getAttribute('href')) || '';
      const tempFilename = path.basename(tempHref.split('?')[0]);
      await waitForConfirmEngine(cvPage);
      await cvPage.locator('form[action*="/seeker/profile/resume/remove"] button[type="submit"]').click();
      await confirmCustomModal(cvPage);
      const unlinkedRes = await cvPage.request.get(`/resume/download/${tempFilename}`, { maxRedirects: 0 });
      expect([302, 403, 404]).toContain(unlinkedRes.status());
      const unlinkedFollow = await cvPage.request.get(`/resume/download/${tempFilename}`);
      expect(await unlinkedFollow.text()).not.toContain('%PDF-1.4');
    } finally {
      await cvCtx.close();
    }

    // 2.5 Cross-role privacy download matrix using seeker_b's private resume
    const { ctx: sbCtx, page: sbPage } = await newAuthContext(browser, resolvedBase, manifest.emails.seeker_b, manifest.password);
    let sbPrivateFile = '';
    try {
      await sbPage.goto('/seeker/profile', { waitUntil: 'domcontentloaded' });
      await Promise.all([
        sbPage.waitForLoadState('domcontentloaded'),
        sbPage.locator('#resumeInput').setInputFiles({
          name: `f3_sb_priv_${Date.now()}.pdf`,
          mimeType: 'application/pdf',
          buffer: buildMinimalPdfBuffer('SB-PRIV-CV'),
        }),
      ]);
      const sbHref = (await sbPage.locator('a[href*="/resume/download/"]').first().getAttribute('href')) || '';
      sbPrivateFile = path.basename(sbHref.split('?')[0]);

      await sbPage.locator('.profile-tab[data-tab="privacy"]').click();
      await expect(sbPage.locator('#tab-privacy')).toBeVisible();
      const sbVis = sbPage.locator('#tab-privacy input[name="is_visible_to_recruiters"]');
      if (await sbVis.isChecked()) {
        await sbVis.locator('xpath=ancestor::label[1]').click();
      }
      await Promise.all([
        sbPage.waitForLoadState('domcontentloaded'),
        sbPage.locator('#tab-privacy button[type="submit"]').click(),
      ]);
      await sbPage.goto('/seeker/profile#privacy', { waitUntil: 'domcontentloaded' });
      await sbPage.locator('.profile-tab[data-tab="privacy"]').click();
      await expect(sbPage.locator('#tab-privacy input[name="is_visible_to_recruiters"]')).not.toBeChecked();

      // Anonymous denied
      const anonDl = await request.get(`/resume/download/${sbPrivateFile}`, { maxRedirects: 0 });
      expect([302, 401, 403]).toContain(anonDl.status());

      // Cross-seeker IDOR denied
      const crossSeekerDl = await page.request.get(`/resume/download/${sbPrivateFile}`, { maxRedirects: 0 });
      expect([302, 403, 404]).toContain(crossSeekerDl.status());
      const crossSeekerBody = await (await page.request.get(`/resume/download/${sbPrivateFile}`)).text();
      expect(crossSeekerBody).not.toContain('%PDF-1.4');

      // Unverified recruiter denied
      const { ctx: pendCtx, page: pendPage } = await newAuthContext(browser, resolvedBase, manifest.emails.recruiter_pending, manifest.password);
      try {
        const pendDl = await pendPage.request.get(`/resume/download/${sbPrivateFile}`, { maxRedirects: 0 });
        expect([302, 403, 404]).toContain(pendDl.status());
        expect(await (await pendPage.request.get(`/resume/download/${sbPrivateFile}`)).text()).not.toContain('%PDF-1.4');
      } finally {
        await pendCtx.close();
      }

      // Verified recruiter denied when profile hidden & not applicant to their job
      const { ctx: appCtx, page: appPage } = await newAuthContext(browser, resolvedBase, manifest.emails.recruiter_approved, manifest.password);
      try {
        const privRecDl = await appPage.request.get(`/resume/download/${sbPrivateFile}`, { maxRedirects: 0 });
        expect([302, 403, 404]).toContain(privRecDl.status());
        expect(await (await appPage.request.get(`/resume/download/${sbPrivateFile}`)).text()).not.toContain('%PDF-1.4');
      } finally {
        await appCtx.close();
      }

      // Seeker B owner still allowed!
      const ownerSbDl = await sbPage.request.get(`/resume/download/${sbPrivateFile}`);
      expect(ownerSbDl.status()).toBe(200);
    } finally {
      await sbCtx.close();
    }

    expect(mon.consoleErrors).toEqual([]);
    expect(mon.pageErrors).toEqual([]);
    expect(mon.serverErrors).toEqual([]);
  });

  test('3. Blocked companies hide employer jobs from /jobs & search API, unblock restores them', async ({ page }) => {
    const mon = attachRuntimeMonitors(page);
    await loginViaUi(page, manifest.emails.seeker, manifest.password);

    // Ensure clean unblocked baseline before blocking approved company
    await page.goto('/seeker/blocked-companies', { waitUntil: 'domcontentloaded' });
    const preUnblock = page.locator(`form[action*="/seeker/unblock-company/${manifest.companies.approved}"] button[type="submit"]`);
    if (await preUnblock.count()) {
      await Promise.all([
        page.waitForLoadState('domcontentloaded'),
        preUnblock.click(),
      ]);
    }

    // Ensure baseline active job IS visible before blocking approved company
    const baselineApi = await page.request.get('/api/jobs/search?q=F1');
    expect(baselineApi.status()).toBe(200);
    const baseJson = await baselineApi.json();
    const baseSlugs = (baseJson.jobs || []).map((j: any) => j.slug);
    expect(baseSlugs).toContain(manifest.job_slugs.active);

    // Block approved company via UI on company detail page
    await page.goto(`/companies/${manifest.company_slugs.approved}`, { waitUntil: 'domcontentloaded' });
    const blockBtn = page.locator(`form[action*="/seeker/block-company/${manifest.companies.approved}"] button[type="submit"]`);
    if (await blockBtn.count()) {
      await waitForConfirmEngine(page);
      await blockBtn.click();
      await confirmCustomModal(page);
    }

    // Confirm company listed under /seeker/blocked-companies
    await page.goto('/seeker/blocked-companies', { waitUntil: 'domcontentloaded' });
    await expect(page.locator(`form[action*="/seeker/unblock-company/${manifest.companies.approved}"]`)).toHaveCount(1);

    // CRITICAL CHECK: Blocked company jobs MUST disappear from /jobs HTML and /api/jobs/search JSON
    await page.goto('/jobs?search=F1', { waitUntil: 'domcontentloaded' });
    await expect(page.locator(`a[href*="/jobs/${manifest.job_slugs.active}"]`)).toHaveCount(0);

    const blockedApi = await page.request.get('/api/jobs/search?q=F1');
    expect(blockedApi.status()).toBe(200);
    const blockedJson = await blockedApi.json();
    const blockedSlugs = (blockedJson.jobs || []).map((j: any) => j.slug);
    expect(blockedSlugs, 'Blocked company job slug must not appear in /api/jobs/search').not.toContain(manifest.job_slugs.active);

    // Unblock via /seeker/blocked-companies UI -> job returns to feed
    await page.goto('/seeker/blocked-companies', { waitUntil: 'domcontentloaded' });
    await Promise.all([
      page.waitForLoadState('domcontentloaded'),
      page.locator(`form[action*="/seeker/unblock-company/${manifest.companies.approved}"] button[type="submit"]`).click(),
    ]);

    const restoredApi = await page.request.get('/api/jobs/search?q=F1');
    const restoredJson = await restoredApi.json();
    const restoredSlugs = (restoredJson.jobs || []).map((j: any) => j.slug);
    expect(restoredSlugs).toContain(manifest.job_slugs.active);

    expect(mon.consoleErrors).toEqual([]);
    expect(mon.pageErrors).toEqual([]);
    expect(mon.serverErrors).toEqual([]);
  });

  test('4. Job alerts CRUD + duplicate prevention and Resume Builder CRUD + IDOR', async ({ browser, baseURL, page }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';
    const mon = attachRuntimeMonitors(page);
    await loginViaUi(page, manifest.emails.seeker, manifest.password);

    // 4.1 Job alerts failure (empty criteria via UI Clear button), create, duplicate rejection, toggle & delete
    await page.goto('/seeker/job-alerts', { waitUntil: 'load' });
    const clearBtn = page.getByRole('button', { name: /Clear to Any Location/i });
    if (await clearBtn.count()) {
      await clearBtn.click();
    }
    await page.evaluate(() => {
      ['alertStateSelect', 'alertDistrictSelect', 'createAlertCategoryId', 'createAlertJobType', 'createAlertWorkType'].forEach((id) => {
        const el = document.getElementById(id) as HTMLSelectElement | null;
        if (el) el.value = '';
      });
    });
    await Promise.all([
      page.waitForLoadState('domcontentloaded'),
      page.locator('#createAlertForm button[type="submit"]').click(),
    ]);
    await expect(page.locator('body')).toContainText(/specify at least one criterion/i);

    const alertKw = `F3 Architect ${Date.now()}`;
    await page.locator('#createAlertKeywords').fill(alertKw);
    await Promise.all([
      page.waitForLoadState('domcontentloaded'),
      page.locator('#createAlertForm button[type="submit"]').click(),
    ]);
    await expect(page.locator('body')).toContainText(alertKw);

    // Duplicate identical alert rejected
    await page.locator('#createAlertKeywords').fill(alertKw);
    await Promise.all([
      page.waitForLoadState('domcontentloaded'),
      page.locator('#createAlertForm button[type="submit"]').click(),
    ]);
    await expect(page.locator('body')).toContainText(/already exists/i);

    // Delete created alert cleanly
    await waitForConfirmEngine(page);
    const deleteAlertBtn = page.locator('form[action*="/seeker/job-alerts/delete/"] button[type="submit"]').first();
    await deleteAlertBtn.click();
    await confirmCustomModal(page);

    // 4.2 Resume Builder CRUD + cross-seeker IDOR check
    page.on('dialog', async (d) => {
      await d.accept();
    });
    const rbListPromise = page.waitForResponse((r) => r.url().includes('/resumes/list'));
    await page.goto('/seeker/resume-builder', { waitUntil: 'domcontentloaded' });
    await rbListPromise;
    const rbTitle = `F3 Builder CV ${Date.now()}`;
    await page.locator('#resumeSelector').selectOption('new');
    await expect(page.locator('#resumeTitleInput')).toBeVisible();
    await page.locator('#resumeTitleInput').fill(rbTitle);
    await page.locator('#infoHeadline').fill('Principal Backend Engineer');

    const saveRespPromise = page.waitForResponse((r) => r.url().includes('/resumes/save'));
    await page.locator('button[data-csp-click="saveCurrentResume"]').click();
    const saveResp = await saveRespPromise;
    expect(saveResp.status()).toBe(200);
    const saveData = await saveResp.json();
    const savedResumeId = Number(saveData.id);
    expect(savedResumeId).toBeGreaterThan(0);

    // Cross-seeker IDOR: seeker_b cannot fetch or delete saved resume
    const { ctx: sbCtx, page: sbPage } = await newAuthContext(browser, resolvedBase, manifest.emails.seeker_b, manifest.password);
    try {
      const idorGet = await sbPage.request.get(`/seeker/resumes/get/${savedResumeId}`);
      expect(idorGet.status()).toBe(404);
    } finally {
      await sbCtx.close();
    }

    // Delete saved resume cleanly
    const csrfRb = await getCsrfToken(page);
    const delRb = await page.request.post(`/seeker/resumes/delete/${savedResumeId}`, {
      form: { _csrf_token: csrfRb },
    });
    expect(delRb.status()).toBe(200);

    expect(mon.consoleErrors).toEqual([]);
    expect(mon.pageErrors).toEqual([]);
    expect(mon.serverErrors).toEqual([]);
  });

  test('5. Settings, Password change, 2FA, GDPR export & Account Deletion revokes remember-me + login', async ({ browser, baseURL, page }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';
    const mon = attachRuntimeMonitors(page);
    const uniq = `${Date.now()}${Math.floor(Math.random() * 90 + 10)}`;
    const email = `f3_life_${uniq}@example.test`;
    const mobile = `97${uniq.slice(-8)}`;
    const pass1 = 'F3LifePass#2026!';
    const pass2 = 'F3LifePassNew#2026!';

    // Register & verify fresh throwaway seeker so shared seeded f1_seeker stays intact
    await page.goto('/register', { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(2200);
    await page.locator('label[for="workStatusFresher"]').click();
    await page.locator('#fullName').fill(`F3 Lifecycle ${uniq}`);
    await page.locator('#email').fill(email);
    await page.locator('#mobile').fill(mobile);
    await page.locator('#currentCityInput').fill('Pune');
    await page.locator('#password').fill(pass1);
    await page.locator('#confirmPassword').fill(pass1);
    await page.locator('#candidateSubmitBtn').click();
    await page.waitForURL(/\/verify-otp/);
    const regOtp = (await page.locator('#dev-otp-banner').getAttribute('data-otp')) || '';
    expect(regOtp).toMatch(/^\d{6}$/);
    const otpBoxes = page.locator('.otp-input');
    for (let i = 0; i < 6; i++) {
      await otpBoxes.nth(i).fill(regOtp[i]);
    }
    await page.locator('form[action*="/verify-otp"] button[type="submit"]').click();
    await page.waitForURL(/\/seeker\/(dashboard|preferences)/);

    // Log out and log back in WITH Remember Me enabled
    await page.goto('/logout', { waitUntil: 'domcontentloaded' });
    await page.locator('form[action*="/logout"] button[type="submit"]').click();
    await page.waitForURL(/\/login/);
    await loginViaUi(page, email, pass1, true);
    const cookiesBeforeDelete = await page.context().cookies();
    const rememberCookie = cookiesBeforeDelete.find((c) => c.name === 'nexhire_remember');
    expect(rememberCookie?.value).toBeTruthy();

    // Visit profile views, API profile views, and fraud reports
    await page.goto('/seeker/profile-views', { waitUntil: 'domcontentloaded' });
    const pvApi = await page.request.get('/api/seeker/profile-views');
    expect(pvApi.status()).toBe(200);
    await page.goto('/seeker/fraud-reports', { waitUntil: 'domcontentloaded' });

    // Visit settings & check GDPR export redacts sensitive fields
    await page.goto('/seeker/settings', { waitUntil: 'domcontentloaded' });
    const expRes = await page.request.get('/seeker/export-data');
    expect(expRes.status()).toBe(200);
    const expJson = await expRes.json();
    expect(expJson.user?.email).toBe(email);
    expect(expJson.user?.password_hash).toBeUndefined();
    expect(expJson.user?.two_factor_secret).toBeUndefined();
    expect(expJson.user?.remember_token).toBeUndefined();

    // Security Profile must never render raw enc2: ciphertext in Mobile Number
    const settingsText = await page.locator('body').innerText();
    expect(settingsText).not.toContain('enc2:');

    // 2FA setup, activate & disable cleanly
    const totpForm = page.locator('form[action*="/seeker/settings/2fa/enable"]');
    const totpSecret = (await totpForm.locator('xpath=ancestor::div[1]//code').first().textContent())?.trim() || '';
    expect(totpSecret.length).toBeGreaterThanOrEqual(16);
    await totpForm.locator('input[name="code"]').fill(generateTotp(totpSecret));
    await totpForm.locator('button[type="submit"]').click();
    await page.waitForLoadState('domcontentloaded');
    await expect(page.locator('body')).toContainText(/Active & Protected/i);
    await waitForConfirmEngine(page);
    await page.locator('form[action*="/seeker/settings/2fa/disable"] input[name="password"]').fill(pass1);
    await page.locator('form[action*="/seeker/settings/2fa/disable"] button[type="submit"]').click();
    await confirmCustomModal(page);
    await expect(page.locator('body')).toContainText(/Disabled/i);

    // Password change: send dev OTP & update password
    const pwdForm = page.locator('form[action*="/seeker/settings/password"]:not([action*="send-otp"])');
    await pwdForm.locator('input[name="current_password"]').fill(pass1);
    await pwdForm.locator('input[name="new_password"]').fill(pass2);
    await pwdForm.locator('input[name="confirm_password"]').fill(pass2);
    await page.locator('#btnSeekerSendOtp').click();
    const otpMsgBox = pwdForm.locator('div').filter({ hasText: /DEV CODE:/i }).last();
    await expect(otpMsgBox).toBeVisible({ timeout: 10000 });
    const otpTxt = (await otpMsgBox.textContent()) || '';
    const mOtp = otpTxt.match(/DEV CODE:\s*(\d{6})/i);
    expect(mOtp?.[1]).toMatch(/^\d{6}$/);

    // Invalid OTP fails cleanly first
    await pwdForm.locator('input[name="otp_code"]').fill('000000');
    await Promise.all([
      page.waitForLoadState('domcontentloaded'),
      pwdForm.locator('button[type="submit"]').click(),
    ]);
    await expect(page.locator('body')).toContainText(/Invalid|expired|OTP/i);

    // Re-fill & submit valid OTP
    const pwdFormAfter = page.locator('form[action*="/seeker/settings/password"]:not([action*="send-otp"])');
    await pwdFormAfter.locator('input[name="current_password"]').fill(pass1);
    await pwdFormAfter.locator('input[name="new_password"]').fill(pass2);
    await pwdFormAfter.locator('input[name="confirm_password"]').fill(pass2);
    await pwdFormAfter.locator('input[name="otp_code"]').fill(mOtp![1]);
    await Promise.all([
      page.waitForLoadState('domcontentloaded'),
      pwdFormAfter.locator('button[type="submit"]').click(),
    ]);

    // Refresh remember cookie with updated password
    await page.goto('/logout', { waitUntil: 'domcontentloaded' });
    await page.locator('form[action*="/logout"] button[type="submit"]').click();
    await page.waitForURL(/\/login/);
    await loginViaUi(page, email, pass2, true);
    const liveRemember = (await page.context().cookies()).find((c) => c.name === 'nexhire_remember');
    expect(liveRemember?.value).toBeTruthy();

    // Delete account cleanly via UI modal (wait for networkidle so initial realtime sync finishes cleanly before session destroy)
    await page.goto('/seeker/settings', { waitUntil: 'networkidle' });
    await waitForConfirmEngine(page);
    await page.locator('form[action*="/seeker/settings/delete"] button[type="submit"]').click();
    await confirmCustomModal(page);
    await expect(page).toHaveURL(/\/$/);

    // CRITICAL BUG CHECK: Stale nexhire_remember cookie alone MUST NOT log back into deleted account!
    const freshCtx = await browser.newContext({ baseURL: resolvedBase, ignoreHTTPSErrors: true });
    try {
      await freshCtx.addCookies([{
        name: 'nexhire_remember',
        value: liveRemember!.value,
        domain: new URL(resolvedBase).hostname,
        path: '/',
        httpOnly: true,
        sameSite: 'Lax',
      }]);
      const checkRes = await freshCtx.request.get('/seeker/dashboard', { maxRedirects: 0 });
      expect(
        [302, 401, 403],
        'Deleted seeker account must not auto-authenticate via stale remember_token cookie'
      ).toContain(checkRes.status());
    } finally {
      await freshCtx.close();
    }

    // Re-login with deleted credentials must also fail
    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(2200);
    await page.locator('#login-identifier').fill(email);
    await page.locator('#password').fill(pass2);
    await page.locator('#userLoginForm button[type="submit"]').click();
    await expect(page).toHaveURL(/\/login/);

    expect(mon.consoleErrors).toEqual([]);
    expect(mon.pageErrors).toEqual([]);
    expect(mon.serverErrors).toEqual([]);
  });

  test('6. Seeker screens responsive & runtime audit across 6 viewports (360..1920px)', async ({ page }) => {
    const mon = attachRuntimeMonitors(page);
    await loginViaUi(page, manifest.emails.seeker, manifest.password);

    const targets = [
      { name: 'dashboard', url: '/seeker/dashboard' },
      { name: 'profile', url: '/seeker/profile' },
      { name: 'preferences', url: '/seeker/preferences' },
      { name: 'resume-builder', url: '/seeker/resume-builder' },
      { name: 'ai-tools', url: '/seeker/ai-tools' },
      { name: 'ai-tailor-wizard', url: '/seeker/ai-tailor-wizard' },
      { name: 'job-alerts', url: '/seeker/job-alerts' },
      { name: 'blocked-companies', url: '/seeker/blocked-companies' },
      { name: 'profile-views', url: '/seeker/profile-views' },
      { name: 'settings', url: '/seeker/settings' },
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
          await assertNoDuplicateHtmlIds(page, `F03:${t.url}`);
          await assertAxeClean(page, `F03:${t.url}`);
          await assertKeyboardFocusWorks(page, `F03:${t.url}`);
        }
        if (width === 360) {
          await assertTouchTargetsAtMobile(page, `F03:${t.url}`);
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

  test('7. AI Career Suite, Tailor Wizard & async resume upload-parse status polling', async ({ browser, baseURL }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';
    const ctx = await createRoleContext(browser, 'jobseeker', resolvedBase);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      // 7.1 /seeker/ai-tools tabs, validation, cover letter, tailor & interview prep
      await page.goto('/seeker/ai-tools', { waitUntil: 'domcontentloaded' });
      const csrf = await getCsrfToken(page);

      // Empty cover letter & tailor submit rejected cleanly with 400 JSON
      const emptyClRes = await page.request.post('/api/v1/seeker/ai-tools/generate-cover-letter', {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
        form: { _csrf_token: csrf, job_title: '', company_name: '' },
      });
      expect(emptyClRes.status()).toBe(400);

      const emptyTailorRes = await page.request.post('/api/v1/seeker/ai-tools/tailor-resume', {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
        form: { _csrf_token: csrf, job_title: '', job_desc: '' },
      });
      expect(emptyTailorRes.status()).toBe(400);

      // Tab: AI Cover Letter -> generate populated letter
      await page.locator('.ai-tab-btn[data-csp-arg0="cover"]').click();
      await expect(page.locator('#ai-tab-cover')).toBeVisible();
      await page.locator('#targetJobTitle').fill('Senior PHP Engineer');
      await page.locator('#targetCompanyName').fill('NexHire Systems');
      const clPromise = page.waitForResponse((r) => r.url().includes('/generate-cover-letter'));
      await page.locator('#coverLetterForm button[type="submit"]').click();
      expect((await clPromise).status()).toBe(200);
      await expect(page.locator('#coverLetterResult')).not.toHaveValue('');

      // Tab: Resume Tailoring -> generates keywords & summary
      await page.locator('.ai-tab-btn[data-csp-arg0="tailor"]').click();
      await expect(page.locator('#ai-tab-tailor')).toBeVisible();
      await page.locator('#tailorJobTitle').fill('Backend PHP Engineer');
      await page.locator('#tailorDesc').fill('Requires REST APIs, SQL Database, Unit Testing, CI/CD, and Docker experience.');
      const tailorPromise = page.waitForResponse((r) => r.url().includes('/tailor-resume'));
      await page.locator('#tailorForm button[type="submit"]').click();
      expect((await tailorPromise).status()).toBe(200);
      await expect(page.locator('#tailorSummaryResult')).not.toHaveValue('');
      await expect(page.locator('#tailorKeywords')).toContainText(/REST APIs/i);

      // Tab: Interview Practice -> renders prep questions
      await page.locator('.ai-tab-btn[data-csp-arg0="prep"]').click();
      await expect(page.locator('#ai-tab-prep')).toBeVisible();
      const prepPromise = page.waitForResponse((r) => r.url().includes('/generate-interview-prep'));
      await page.locator('#ai-tab-prep button[data-csp-click="triggerPrep"]').click();
      expect((await prepPromise).status()).toBe(200);
      await expect(page.locator('#prepResultContainer')).toContainText(/Q1/i);

      // 7.2 /seeker/ai-tailor-wizard step guards, import-url SSRF rejection & XSS-safe skills
      await page.goto('/seeker/ai-tailor-wizard', { waitUntil: 'domcontentloaded' });
      const ssrfRes = await page.request.post('/api/v1/seeker/ai-tools/import-url', {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
        form: { _csrf_token: csrf, url: 'http://127.0.0.1/secret' },
      });
      const ssrfJson = await ssrfRes.json();
      expect(ssrfJson.success).toBe(false);
      expect(String(ssrfJson.error || '')).toMatch(/restricted|invalid/i);

      await page.locator('#wizardJobTitle').fill('Platform PHP Architect');
      await page.locator('#wizardJobDesc').fill('Design resilient PHP 8.2 APIs and MySQL queries.');
      await page.locator('#wizardJobSkills').fill('PHP, <img src=x onerror=window.__aiXss=1>');
      await page.locator('#step-content-1 button[data-csp-arg0="2"]').click();
      await expect(page.locator('#step-content-2')).toBeVisible();

      const wizPromise = page.waitForResponse((r) => r.url().includes('/tailor-for-job'));
      await page.locator('#step-content-2 button[data-csp-arg0="3"]').click();
      expect((await wizPromise).status()).toBe(200);
      await expect(page.locator('#wizardEnhanceContent')).toBeVisible({ timeout: 10000 });
      expect(await page.evaluate(() => (window as any).__aiXss || 0)).toBe(0);

      // 7.3 Async upload-parse & parse-status/{id} polling + invalid magic bytes & IDOR guards
      const badUploadRes = await page.request.post('/api/v1/seeker/resumes/upload-parse', {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        multipart: {
          _csrf_token: csrf,
          resume: {
            name: 'fake_resume.pdf',
            mimeType: 'application/pdf',
            buffer: Buffer.from('MZ\x90\x00not a pdf executable payload', 'utf8'),
          },
        },
      });
      expect(badUploadRes.status()).toBe(400);

      const streamBody = 'BT /F1 12 Tf 72 720 Td (John Doe Senior PHP Developer PHP MySQL REST API Git 5 years experience) Tj ET';
      const minPdf = Buffer.from(
        '%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n' +
        '2 0 obj<</Type/Pages/Count 1/Kids[3 0 R]>>endobj\n' +
        '3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 612 792]/Contents 4 0 R>>endobj\n' +
        `4 0 obj<</Length ${streamBody.length}>>\nstream\n${streamBody}\nendstream\nendobj\n` +
        'trailer<</Size 5/Root 1 0 R>>\n%%EOF\n',
        'utf8'
      );
      const okUploadRes = await page.request.post('/api/v1/seeker/resumes/upload-parse', {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-Async-Parse': '1' },
        multipart: {
          _csrf_token: csrf,
          async: '1',
          resume: {
            name: `f3_async_cv_${Date.now()}.pdf`,
            mimeType: 'application/pdf',
            buffer: minPdf,
          },
        },
      });
      expect([200, 202]).toContain(okUploadRes.status());
      const upJson = await okUploadRes.json();
      expect(upJson.success).toBe(true);
      const parseJobId = Number(upJson.job_id || 0);
      expect(parseJobId).toBeGreaterThan(0);

      if (upJson.async && upJson.poll_url) {
        const pollPath = new URL(upJson.poll_url, resolvedBase).pathname;
        let finalStatus = '';
        for (let attempt = 0; attempt < 15; attempt++) {
          const pollRes = await page.request.get(pollPath, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
          });
          expect(pollRes.status()).toBe(200);
          const pData = await pollRes.json();
          finalStatus = String(pData.status || '');
          if (finalStatus === 'completed' || finalStatus === 'failed') {
            break;
          }
          await page.waitForTimeout(300);
        }
        expect(['completed', 'failed']).toContain(finalStatus);
      }

      // Cross-seeker IDOR on parse-status/{id} -> 404; recruiter -> 403/302
      const { ctx: sbCtx, page: sbPage } = await newAuthContext(browser, resolvedBase, manifest.emails.seeker_b, manifest.password);
      try {
        const sbRes = await sbPage.request.get(`/api/resumes/parse-status/${parseJobId}`, {
          headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });
        expect(sbRes.status()).toBe(404);
      } finally {
        await sbCtx.close();
      }

      const recCtx = await createRoleContext(browser, 'recruiter_approved', resolvedBase);
      try {
        const recAi = await recCtx.request.get('/seeker/ai-tools', { maxRedirects: 0 });
        expect([302, 403]).toContain(recAi.status());
      } finally {
        await recCtx.close();
      }
    } finally {
      await ctx.close();
    }

    expect(mon.consoleErrors).toEqual([]);
    expect(mon.pageErrors).toEqual([]);
    expect(mon.serverErrors).toEqual([]);
  });
});
