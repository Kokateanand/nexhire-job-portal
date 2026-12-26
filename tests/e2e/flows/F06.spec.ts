import { test, expect, Page, Browser, BrowserContext } from '@playwright/test';
import { execFileSync } from 'node:child_process';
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
const SHOTS_DIR = path.join(ROOT_DIR, 'test-results', 'flows', 'F06', SHOT_PHASE);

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

function runTestingPhp(code: string): string {
  return execFileSync('php', ['-r', code], {
    cwd: ROOT_DIR,
    env: {
      ...process.env,
      APP_ENV: 'testing',
      DB_NAME: 'nexhire_testing',
    },
    encoding: 'utf8',
  }).trim();
}

function futureDate(daysAhead: number): string {
  const d = new Date(Date.now() + daysAhead * 86_400_000);
  return d.toISOString().slice(0, 10);
}

function pastDate(daysAgo: number): string {
  const d = new Date(Date.now() - daysAgo * 86_400_000);
  return d.toISOString().slice(0, 10);
}

async function getCsrfToken(page: Page): Promise<string> {
  return await page.evaluate(() => {
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta && meta.getAttribute('content')) return meta.getAttribute('content') || '';
    const inp = document.querySelector('input[name="_csrf_token"]') as HTMLInputElement | null;
    return inp ? inp.value : '';
  });
}

async function loginViaUi(page: Page, email: string, password: string): Promise<void> {
  await page.goto('/login', { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(2200);
  await page.locator('#login-identifier').fill(email);
  await page.locator('#password').fill(password);
  await page.locator('#userLoginForm button[type="submit"]').click();
  await page.waitForURL((u) => !u.pathname.endsWith('/login'), { timeout: 15000 });
}

async function confirmCustomModal(page: Page): Promise<void> {
  const btn = page.locator('#nexhireConfirmSubmitBtn');
  await expect(btn).toBeVisible({ timeout: 5000 });
  await btn.click();
}

async function selectUiOption(page: Page, selectSelector: string, value?: string): Promise<void> {
  const selectLoc = page.locator(selectSelector);
  const selectId = await selectLoc.getAttribute('id');
  const wrapLoc = selectId ? page.locator(`#${selectId}_custom_wrap`) : page.locator('__none__');

  const picked = await selectLoc.evaluate((el, explicitVal) => {
    const sel = el as HTMLSelectElement;
    const opts = Array.from(sel.options);
    const opt = explicitVal
      ? opts.find((o) => o.value === explicitVal)
      : opts.find((o) => o.value !== '' && !o.disabled);
    return opt ? { value: opt.value, label: (opt.textContent || '').trim() } : { value: '', label: '' };
  }, value || '');

  if (!picked.value) return;
  const targetVal = picked.value;

  if (selectId && (await wrapLoc.count()) > 0 && (await wrapLoc.isVisible())) {
    const btn = wrapLoc.locator('.custom-dropdown-btn');
    await btn.scrollIntoViewIfNeeded();
    await btn.click();
    const searchInp = wrapLoc.locator('.custom-dropdown-search-input');
    if (await searchInp.count()) {
      await searchInp.fill(picked.label);
      await page.waitForTimeout(220);
    }
    const optLoc = wrapLoc.locator(`.custom-dropdown-item[data-value="${targetVal}"]`).first();
    await expect(optLoc).toBeVisible({ timeout: 5000 });
    await optLoc.click();
  } else {
    const hasSearchableLoc = await selectLoc.evaluate((el) => !!el.closest('.loc-select-wrap')?.querySelector('.searchable-select-wrapper'));
    if (hasSearchableLoc) {
      await selectLoc.evaluate((el, val) => {
        const sel = el as HTMLSelectElement;
        sel.value = val;
        sel.dispatchEvent(new Event('change', { bubbles: true }));
      }, targetVal);
    } else {
      await selectLoc.selectOption(targetVal);
    }
  }
}

async function fillJobFormUi(
  page: Page,
  opts: {
    title: string;
    salaryMin?: string;
    salaryMax?: string;
    deadline?: string;
    description?: string;
    screeningQuestion?: string;
  }
): Promise<void> {
  await page.locator('#jobTitle').fill(opts.title);
  await selectUiOption(page, '#jobCategory');
  await page.locator('#vacancies').fill('2');

  await selectUiOption(page, '#job_state_id', 'other');
  await page.locator('#job_state_custom').fill('Karnataka');
  await page.locator('#job_district_custom').fill('Bengaluru Urban');
  if (await page.locator('#job_taluka_custom').count()) {
    await page.locator('#job_taluka_custom').fill('Bengaluru South');
  }
  await page.locator('#job_village_custom').fill('HSR Layout');
  await page.locator('#job_pincode').fill('560102');
  await page.locator('#locationText').fill('HSR Layout, Bengaluru, Karnataka, India');

  await page.locator('#recruiterSalaryMin').fill(opts.salaryMin ?? '25000');
  await page.locator('#recruiterSalaryMax').fill(opts.salaryMax ?? '55000');
  await selectUiOption(page, '#qualification');
  await page.locator('#jobDesc').fill(opts.description ?? 'Flow F06 end-to-end automated recruiter job verification listing.');

  const compName = page.locator('#compName');
  if ((await compName.inputValue()).trim() === '') await compName.fill('NexHire Test Corp');
  const compContact = page.locator('#compContact');
  if ((await compContact.inputValue()).trim() === '') await compContact.fill('QA Recruiter');
  const compPhone = page.locator('#compPhone');
  if ((await compPhone.inputValue()).trim() === '') await compPhone.fill('9811000002');
  const compEmail = page.locator('#compEmail');
  if ((await compEmail.inputValue()).trim() === '') await compEmail.fill('qa@example.test');
  const compAddr = page.locator('#compAddress');
  if ((await compAddr.inputValue()).trim() === '') await compAddr.fill('HSR Layout, Bengaluru');

  if (opts.deadline !== undefined) {
    const deadlineInput = page.locator('#jobDeadline, input[name="deadline"]').first();
    await expect(deadlineInput, 'Job form must render deadline date input').toBeVisible();
    await deadlineInput.fill(opts.deadline);
  }

  if (opts.screeningQuestion) {
    await page.locator('#btnAddQuestion').click();
    const lastRow = page.locator('#questionsContainer .question-row').last();
    await lastRow.locator('input[name$="[text]"]').fill(opts.screeningQuestion);
    await lastRow.locator('select[name$="[type]"]').selectOption('yesno');
  }
}

async function createFreeApprovedRecruiter(
  browser: Browser,
  resolvedBase: string
): Promise<{ ctx: BrowserContext; page: Page; userId: number; email: string }> {
  const uniq = `${Date.now()}${Math.floor(Math.random() * 90 + 10)}`;
  const email = `f6_free_${uniq}@example.test`;
  const mobile = `93${uniq.slice(-8)}`;
  const slug = `f6-free-comp-${uniq}`;

  const raw = runTestingPhp(`
    require 'app/Config/constants.php';
    require 'app/Config/database.php';
    require 'app/Core/Model.php';
    require 'app/Models/User.php';
    $db = getDB();
    $hash = User::hashPassword('${manifest.password}');
    $mh = hash('sha256', '${mobile}');
    $db->prepare("INSERT INTO users (full_name, email, mobile, mobile_hash, password_hash, role, status, email_verified, email_verified_at, mobile_verified, mobile_verified_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 'recruiter', 'active', 1, NOW(), 1, NOW(), NOW(), NOW())")
       ->execute(['F6 Free Recruiter ${uniq}', '${email}', '${mobile}', $mh, $hash]);
    $uid = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO companies (name, slug, company_type, official_email, industry, city, state, country, is_verified, verified_at, status, is_active, kyc_status, company_document_status, created_at, updated_at) VALUES (?, ?, 'company', ?, 'Software', 'Pune', 'Maharashtra', 'India', 1, NOW(), 'active', 1, 'verified', 'approved', NOW(), NOW())")
       ->execute(['F6 Free Company ${uniq}', '${slug}', 'hr_${uniq}@example.test']);
    $cid = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, owner_document_status, account_type, hiring_for, created_at, updated_at) VALUES (?, ?, 'approved', 'company', 'own_company', NOW(), NOW())")
       ->execute([$uid, $cid]);
    echo json_encode(['user_id' => $uid, 'company_id' => $cid]);
  `);
  const parsed = JSON.parse(raw);

  const ctx = await browser.newContext({ baseURL: resolvedBase, ignoreHTTPSErrors: true });
  const page = await ctx.newPage();
  await loginViaUi(page, email, manifest.password);
  return { ctx, page, userId: Number(parsed.user_id), email };
}

test.describe('Flow F06 — Recruiter Jobs (Post, Edit, Renew, Duplicate, Pause, Delete, Quota & KYC)', () => {
  test('1. Pending KYC recruiter sees explanation, clean brand copy, draft-only save & blocked toggle', async ({ browser, baseURL }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';
    const ctx = await createRoleContext(browser, 'recruiter_pending', resolvedBase);
    try {
      const page = await ctx.newPage();
      const mon = attachRuntimeMonitors(page);

      // 1.1 Dashboard shows KYC pending notice
      await page.goto('/recruiter/dashboard', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('#recruiter-kyc-container')).toContainText(/KYC|Verification/i);
      await expect(page.locator('a[href*="/recruiter/approval"]').first()).toBeVisible();

      // 1.2 /recruiter/jobs must explain pending KYC limits & link to /recruiter/approval
      await page.goto('/recruiter/jobs', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('body')).toContainText(/KYC/i);
      await expect(page.locator('body')).toContainText(/draft/i);
      await expect(page.locator('main a[href*="/recruiter/approval"], .dashboard-content a[href*="/recruiter/approval"], .main-content a[href*="/recruiter/approval"]').first()).toBeVisible();

      // 1.3 /recruiter/jobs/create must explain KYC draft limit cleanly without hardcoded third-party brand names
      await page.goto('/recruiter/jobs/create', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('body')).not.toContainText(/WorkIndia/i);
      await expect(page.locator('#jobPostForm button[type="submit"]').first()).toContainText(/Save as Draft.*KYC/i);

      const pendingTitle = `F6 Pending KYC Draft ${Date.now()}`;
      await fillJobFormUi(page, { title: pendingTitle, deadline: futureDate(14) });
      await page.locator('#jobPostForm button[type="submit"]').click();
      await page.waitForURL(/\/recruiter\/jobs(?:\?.*)?$/, { waitUntil: 'domcontentloaded', timeout: 15000 });

      const pendingRow = page.locator('#recruiterManageJobsTbody tr', { hasText: pendingTitle }).first();
      await expect(pendingRow).toBeVisible();
      await expect(pendingRow).toContainText(/Draft/i);

      const dbStatus = runTestingPhp(`
        require 'app/Config/constants.php'; require 'app/Config/database.php';
        $db = getDB();
        $st = $db->prepare('SELECT id, status FROM jobs WHERE title = ? AND deleted_at IS NULL LIMIT 1');
        $st->execute(['${pendingTitle}']);
        echo json_encode($st->fetch(PDO::FETCH_ASSOC) ?: []);
      `);
      const rowData = JSON.parse(dbStatus);
      expect(rowData.status).toBe('draft');

      // Direct POST toggle attempt by pending recruiter must stay draft & refuse publish
      const csrf = await getCsrfToken(page);
      const toggleRes = await page.request.post(`/recruiter/jobs/toggle/${rowData.id}`, {
        form: { _csrf_token: csrf },
        maxRedirects: 0,
      });
      expect([302, 303, 403]).toContain(toggleRes.status());
      const statusAfterToggle = runTestingPhp(`
        require 'app/Config/constants.php'; require 'app/Config/database.php';
        echo (string)getDB()->query('SELECT status FROM jobs WHERE id = ${Number(rowData.id)}')->fetchColumn();
      `);
      expect(statusAfterToggle).toBe('draft');

      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });

  test('2. Approved recruiter create draft, submit for review, 10s double-submit guard, edit & major-edit re-review', async ({ browser, baseURL }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';
    const recCtx = await createRoleContext(browser, 'recruiter_approved', resolvedBase);
    const anonCtx = await createRoleContext(browser, 'anonymous', resolvedBase);
    const admCtx = await createRoleContext(browser, 'admin', resolvedBase);

    try {
      const page = await recCtx.newPage();
      const anonPage = await anonCtx.newPage();
      const admPage = await admCtx.newPage();
      const mon = attachRuntimeMonitors(page);

      // Ensure require_job_approval = '1' during this flow check
      runTestingPhp(`
        require 'app/Config/constants.php'; require 'app/Config/database.php';
        getDB()->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group) VALUES ('require_job_approval', '1', 'jobs') ON DUPLICATE KEY UPDATE setting_value = '1'")->execute();
        if (class_exists('Cache')) Cache::flush();
      `);

      // 2.1 Manage jobs displays plan quota summary
      await page.goto('/recruiter/jobs', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('body')).toContainText(/Growth Hiring|posts used|remaining|Quota/i);

      // 2.2 Create Job negative server validation (min salary > max salary via direct POST)
      await page.goto('/recruiter/jobs/create', { waitUntil: 'domcontentloaded' });
      const csrf = await getCsrfToken(page);
      const badSalRes = await page.request.post('/recruiter/jobs/create', {
        form: {
          _csrf_token: csrf,
          title: 'F6 Invalid Salary Test',
          category_id: '1',
          description: 'Invalid salary check',
          salary_min: '90000',
          salary_max: '30000',
        },
      });
      expect(badSalRes.status()).toBeLessThan(500);
      await expect(page.goto('/recruiter/jobs/create', { waitUntil: 'domcontentloaded' }).then((r) => r?.status())).resolves.toBe(200);

      // 2.3 Create as Draft using explicit deadline + "Save as Draft" control
      const draftTitle = `F6 Draft Submit Job ${Date.now()}`;
      await fillJobFormUi(page, {
        title: draftTitle,
        deadline: futureDate(18),
        screeningQuestion: 'Do you have PHP 8.2 production experience?',
      });
      const saveDraftBtn = page.locator('#jobPostForm button[type="submit"][name="action"][value="draft"]');
      await expect(saveDraftBtn, 'Approved recruiter must have explicit Save as Draft button').toBeVisible();
      await saveDraftBtn.click();
      await page.waitForURL(/\/recruiter\/jobs(?:\?.*)?$/, { waitUntil: 'domcontentloaded', timeout: 15000 });

      const draftMeta = JSON.parse(runTestingPhp(`
        require 'app/Config/constants.php'; require 'app/Config/database.php';
        $st = getDB()->prepare('SELECT id, slug, status, deadline FROM jobs WHERE title = ? AND deleted_at IS NULL LIMIT 1');
        $st->execute(['${draftTitle}']);
        echo json_encode($st->fetch(PDO::FETCH_ASSOC) ?: []);
      `));
      expect(draftMeta.status).toBe('draft');
      expect(draftMeta.deadline).toBe(futureDate(18));

      // Public Rule #1: Anonymous visitor gets 404 on draft; owning recruiter gets 200
      const anonDraftRes = await anonPage.request.get(`/jobs/${draftMeta.slug}`);
      expect(anonDraftRes.status()).toBe(404);
      const ownerDraftRes = await page.request.get(`/jobs/${draftMeta.slug}`);
      expect(ownerDraftRes.status()).toBe(200);

      // 2.4 Edit Draft -> Submit primary button transitions draft -> pending_review
      await page.goto(`/recruiter/jobs/edit/${draftMeta.id}`, { waitUntil: 'domcontentloaded' });
      const editPrimaryBtn = page.locator('#jobPostForm button[type="submit"]:not([name="action"][value="draft"])').first();
      await editPrimaryBtn.click();
      await page.waitForURL(/\/recruiter\/jobs(?:\?.*)?$/, { waitUntil: 'domcontentloaded', timeout: 15000 });

      const afterSubmitRow = page.locator('#recruiterManageJobsTbody tr', { hasText: draftTitle }).first();
      await expect(afterSubmitRow).toContainText(/Pending Review/i);
      const lockedTitleAttr = await afterSubmitRow.locator('button[aria-label="Status Locked"]').getAttribute('title');
      expect(lockedTitleAttr || '').toMatch(/Pending.*Review/i);

      // 2.5 Approve via Admin -> test minor edit (keeps active) vs major edit (title change triggers re-review)
      await admPage.goto('/admin/jobs', { waitUntil: 'domcontentloaded' });
      const admCsrf = await getCsrfToken(admPage);
      const approveRes = await admPage.request.post(`/admin/jobs/approve/${draftMeta.id}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': admCsrf },
        form: { _csrf_token: admCsrf },
      });
      expect(approveRes.status()).toBe(200);

      // Minor edit: increase vacancies & append description -> stays active
      await page.goto(`/recruiter/jobs/edit/${draftMeta.id}`, { waitUntil: 'domcontentloaded' });
      await page.locator('#vacancies').fill('4');
      await page.locator('#jobDesc').fill('Updated minor description keeping active status intact.');
      await page.locator('#jobPostForm button[type="submit"]:not([name="action"][value="draft"])').first().click();
      await page.waitForURL(/\/recruiter\/jobs(?:\?.*)?$/, { waitUntil: 'domcontentloaded', timeout: 15000 });

      const statusAfterMinor = runTestingPhp(`
        require 'app/Config/constants.php'; require 'app/Config/database.php';
        echo (string)getDB()->query('SELECT status FROM jobs WHERE id = ${Number(draftMeta.id)}')->fetchColumn();
      `);
      expect(statusAfterMinor).toBe('active');

      // Major edit: change job title -> transitions active -> pending_review
      const renamedTitle = `${draftTitle} v2`;
      await page.goto(`/recruiter/jobs/edit/${draftMeta.id}`, { waitUntil: 'domcontentloaded' });
      await page.locator('#jobTitle').fill(renamedTitle);
      await page.locator('#jobPostForm button[type="submit"]:not([name="action"][value="draft"])').first().click();
      await page.waitForURL(/\/recruiter\/jobs(?:\?.*)?$/, { waitUntil: 'domcontentloaded', timeout: 15000 });

      const statusAfterMajor = runTestingPhp(`
        require 'app/Config/constants.php'; require 'app/Config/database.php';
        echo (string)getDB()->query('SELECT status FROM jobs WHERE id = ${Number(draftMeta.id)}')->fetchColumn();
      `);
      expect(statusAfterMajor).toBe('pending_review');

      // 2.6 Rapid double-submit 10s guard check
      await page.goto('/recruiter/jobs/create', { waitUntil: 'domcontentloaded' });
      const createCsrf = await getCsrfToken(page);
      const dupTitle = `F6 RapidGuard ${Date.now()}`;
      const fastPayload = {
        _csrf_token: createCsrf,
        title: dupTitle,
        category_id: '1',
        description: 'Testing rapid 10s double-submit deduplication guard.',
        salary_min: '25000',
        salary_max: '45000',
        qualification: 'Graduate',
        vacancies: '1',
        work_type: 'onsite',
        job_type: 'full_time',
        company_name: 'NexHire Approved Tech Pvt Ltd',
        contact_person: 'QA Recruiter',
        contact_phone: '9811000002',
        contact_email: manifest.emails.recruiter_approved,
        company_address: 'Bengaluru, Karnataka',
      };
      await Promise.all([
        page.request.post('/recruiter/jobs/create', { form: fastPayload }),
        page.request.post('/recruiter/jobs/create', { form: fastPayload }),
      ]);
      const fastCount = Number(runTestingPhp(`
        require 'app/Config/constants.php'; require 'app/Config/database.php';
        $st = getDB()->prepare('SELECT COUNT(*) FROM jobs WHERE title = ? AND deleted_at IS NULL');
        $st->execute(['${dupTitle}']);
        echo (string)$st->fetchColumn();
      `));
      expect(fastCount).toBe(1);

      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await recCtx.close();
      await anonCtx.close();
      await admCtx.close();
    }
  });

  test('3. Rejected job displays reason + resubmits cleanly; Expired job cron cascades, preserves Rule #2 open apps & renews deadline', async ({ browser, baseURL }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';
    const recCtx = await createRoleContext(browser, 'recruiter_approved', resolvedBase);
    const admCtx = await createRoleContext(browser, 'admin', resolvedBase);
    const seekCtx = await createRoleContext(browser, 'jobseeker', resolvedBase);

    try {
      const recPage = await recCtx.newPage();
      const admPage = await admCtx.newPage();
      const seekPage = await seekCtx.newPage();
      const mon = attachRuntimeMonitors(recPage);

      // 3.1 Reject workflow: create pending job -> Admin rejects with explicit reason -> Recruiter views reason & resubmits
      const rejTitle = `F6 Rejection Flow ${Date.now()}`;
      const rejReason = 'Salary band and role duties require explicit verification.';
      await recPage.goto('/recruiter/jobs/create', { waitUntil: 'domcontentloaded' });
      const recCsrf = await getCsrfToken(recPage);
      await recPage.request.post('/recruiter/jobs/create', {
        form: {
          _csrf_token: recCsrf,
          title: rejTitle,
          category_id: '1',
          description: 'Initial listing needing clearer compensation range.',
          location_text: 'Bengaluru, Karnataka',
          salary_min: '20000',
          salary_max: '35000',
          deadline: futureDate(15),
          qualification: 'Any Graduate',
          vacancies: '1',
          company_name: 'NexHire Approved Tech Pvt Ltd',
          contact_person: 'QA Recruiter',
          contact_phone: '9811000002',
          contact_email: manifest.emails.recruiter_approved,
          company_address: 'Bengaluru',
        },
      });
      const rejJobId = Number(runTestingPhp(`
        require 'app/Config/constants.php'; require 'app/Config/database.php';
        $st = getDB()->prepare('SELECT id FROM jobs WHERE title = ? AND deleted_at IS NULL LIMIT 1');
        $st->execute(['${rejTitle}']);
        echo (string)$st->fetchColumn();
      `));
      expect(rejJobId).toBeGreaterThan(0);

      await admPage.goto('/admin/jobs', { waitUntil: 'domcontentloaded' });
      const admCsrf = await getCsrfToken(admPage);
      const rejectRes = await admPage.request.post(`/admin/jobs/reject/${rejJobId}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': admCsrf },
        form: { _csrf_token: admCsrf, reason: rejReason },
      });
      expect(rejectRes.status()).toBe(200);

      // Recruiter manage-jobs must surface rejection_reason visibly
      await recPage.goto('/recruiter/jobs', { waitUntil: 'domcontentloaded' });
      const rejRow = recPage.locator('#recruiterManageJobsTbody tr', { hasText: rejTitle }).first();
      await expect(rejRow).toContainText(/Rejected/i);
      await expect(rejRow).toContainText(rejReason);

      // Recruiter edit page must display rejection alert banner + reason, then Resubmit -> pending_review
      await recPage.goto(`/recruiter/jobs/edit/${rejJobId}`, { waitUntil: 'domcontentloaded' });
      await expect(recPage.locator('body')).toContainText(rejReason);
      await recPage.locator('#jobDesc').fill('Clarified salary breakdown, compensation benefits, and full scope.');
      await recPage.locator('#jobPostForm button[type="submit"]:not([name="action"][value="draft"])').first().click();
      await recPage.waitForURL(/\/recruiter\/jobs(?:\?.*)?$/, { waitUntil: 'domcontentloaded', timeout: 15000 });

      const afterResubmit = JSON.parse(runTestingPhp(`
        require 'app/Config/constants.php'; require 'app/Config/database.php';
        echo json_encode(getDB()->query('SELECT status, rejection_reason FROM jobs WHERE id = ${rejJobId}')->fetch(PDO::FETCH_ASSOC) ?: []);
      `));
      expect(afterResubmit.status).toBe('pending_review');
      expect(afterResubmit.rejection_reason).toBeNull();

      // 3.2 Expiry + Rule #2 Open Applications + Notification Link + Deadline Renewal
      const expTitle = `F6 Expiry Renewal ${Date.now()}`;
      const expSetup = JSON.parse(runTestingPhp(`
        require 'app/Config/constants.php'; require 'app/Config/database.php';
        require 'app/Services/JobExpirationService.php';
        $db = getDB();
        $recId = (int)$db->query("SELECT id FROM users WHERE email = '${manifest.emails.recruiter_approved}' LIMIT 1")->fetchColumn();
        $compId = (int)$db->query("SELECT id FROM companies WHERE slug = 'f1-approved-tech' LIMIT 1")->fetchColumn();
        $seekId = (int)$db->query("SELECT id FROM users WHERE email = '${manifest.emails.seeker}' LIMIT 1")->fetchColumn();
        $catId = (int)($db->query("SELECT id FROM job_categories WHERE is_active = 1 LIMIT 1")->fetchColumn() ?: 1);
        $slug = 'f6-expiry-renewal-' . uniqid();
        $db->prepare("INSERT INTO jobs (company_id, recruiter_id, title, slug, description, category_id, location_text, city, salary_min, salary_max, qualification, work_type, job_type, vacancies, status, is_featured, deadline, approved_at, created_at, updated_at) VALUES (?, ?, ?, ?, 'Open role prior to deadline.', ?, 'Bengaluru, Karnataka', 'Bengaluru', 30000, 50000, 'Any Graduate', 'hybrid', 'full_time', 2, 'active', 1, '${pastDate(2)}', NOW(), NOW(), NOW())")
           ->execute([$compId, $recId, '${expTitle}', $slug, $catId]);
        $jid = (int)$db->lastInsertId();
        $db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, resume_path, cover_letter, status, applied_at, updated_at) VALUES (?, ?, 'resumes/f1_seeker_resume.pdf', 'Rule #2 pre-expiry application', 'shortlisted', NOW(), NOW())")
           ->execute([$jid, $seekId]);
        $aid = (int)$db->lastInsertId();
        $res = JobExpirationService::expirePastDeadlineJobs(date('Y-m-d'));
        $jobRow = $db->query("SELECT status, is_featured FROM jobs WHERE id = {$jid}")->fetch(PDO::FETCH_ASSOC);
        $notifLink = (string)$db->query("SELECT link FROM notifications WHERE user_id = {$recId} AND type = 'job_expired' AND title LIKE '%" . addslashes('${expTitle}') . "%' ORDER BY id DESC LIMIT 1")->fetchColumn();
        echo json_encode(['jid' => $jid, 'aid' => $aid, 'slug' => $slug, 'expired_ids' => $res['expired_job_ids'] ?? [], 'jobRow' => $jobRow, 'notifLink' => $notifLink]);
      `));

      expect(expSetup.expired_ids).toContain(expSetup.jid);
      expect(expSetup.jobRow.status).toBe('expired');
      expect(Number(expSetup.jobRow.is_featured)).toBe(0);
      // Notification link must route cleanly (e.g. /recruiter/jobs/edit/{id}), NOT 404 /recruiter/jobs/{id}
      expect(expSetup.notifLink).toContain(`/recruiter/jobs/edit/${expSetup.jid}`);

      // Rule #2: Public shows Expired banner & blocks new applications, while existing open application still loads & advances
      await seekPage.goto(`/jobs/${expSetup.slug}`, { waitUntil: 'domcontentloaded' });
      await expect(seekPage.locator('body')).toContainText(/Expired|no longer accepting/i);
      await seekPage.goto('/seeker/applications', { waitUntil: 'domcontentloaded' });
      await expect(seekPage.locator('body')).toContainText(expTitle);

      await recPage.goto(`/recruiter/applicants/${expSetup.jid}`, { waitUntil: 'domcontentloaded' });
      await expect(recPage.locator('body')).toContainText('Rule #2');
      const moveRes = await recPage.request.post('/recruiter/applicants/status', {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': recCsrf },
        form: { _csrf_token: recCsrf, application_id: String(expSetup.aid), status: 'interview', notes: 'Advancing existing open app post-expiry' },
      });
      expect(moveRes.status()).toBe(200);
      expect((await moveRes.json()).success).toBe(true);

      // Recruiter cannot directly toggle expired job without extending deadline
      const toggleExpRes = await recPage.request.post(`/recruiter/jobs/toggle/${expSetup.jid}`, {
        form: { _csrf_token: recCsrf },
        maxRedirects: 0,
      });
      expect(toggleExpRes.status()).toBe(302);
      const stillExpStatus = runTestingPhp(`
        require 'app/Config/constants.php'; require 'app/Config/database.php';
        echo (string)getDB()->query('SELECT status FROM jobs WHERE id = ${Number(expSetup.jid)}')->fetchColumn();
      `);
      expect(stillExpStatus).toBe('expired');

      // Recruiter renews expired job by setting a future deadline on Edit screen
      const newDeadline = futureDate(21);
      await recPage.goto(`/recruiter/jobs/edit/${expSetup.jid}`, { waitUntil: 'domcontentloaded' });
      await expect(recPage.locator('body')).toContainText(/Expired|deadline/i);
      await recPage.locator('#jobDeadline, input[name="deadline"]').first().fill(newDeadline);
      await recPage.locator('#jobPostForm button[type="submit"]:not([name="action"][value="draft"])').first().click();
      await recPage.waitForURL(/\/recruiter\/jobs(?:\?.*)?$/, { waitUntil: 'domcontentloaded', timeout: 15000 });

      const renewed = JSON.parse(runTestingPhp(`
        require 'app/Config/constants.php'; require 'app/Config/database.php';
        echo json_encode(getDB()->query('SELECT status, deadline FROM jobs WHERE id = ${Number(expSetup.jid)}')->fetch(PDO::FETCH_ASSOC) ?: []);
      `));
      expect(['pending_review', 'active']).toContain(renewed.status);
      expect(renewed.deadline).toBe(newDeadline);

      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await recCtx.close();
      await admCtx.close();
      await seekCtx.close();
    }
  });

  test('4. Pause/activate toggle, duplicate as draft, delete modal (X+Esc & Rule #2 archive), and Free Starter (3) quota enforcement', async ({ browser, baseURL }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';
    const recCtx = await createRoleContext(browser, 'recruiter_approved', resolvedBase);
    const anonCtx = await createRoleContext(browser, 'anonymous', resolvedBase);
    let freeSetup: { ctx: BrowserContext; page: Page; userId: number; email: string } | null = null;

    try {
      const page = await recCtx.newPage();
      const anonPage = await anonCtx.newPage();
      const mon = attachRuntimeMonitors(page);

      // Seed dedicated active job + application to safely pause, activate, duplicate & delete without mutating F1 fixtures
      const opsTitle = `F6 Ops Target ${Date.now()}`;
      const seeded = JSON.parse(runTestingPhp(`
        require 'app/Config/constants.php'; require 'app/Config/database.php';
        $db = getDB();
        $recId = (int)$db->query("SELECT id FROM users WHERE email = '${manifest.emails.recruiter_approved}' LIMIT 1")->fetchColumn();
        $compId = (int)$db->query("SELECT id FROM companies WHERE slug = 'f1-approved-tech' LIMIT 1")->fetchColumn();
        $seekId = (int)$db->query("SELECT id FROM users WHERE email = '${manifest.emails.seeker}' LIMIT 1")->fetchColumn();
        $catId = (int)($db->query("SELECT id FROM job_categories WHERE is_active = 1 LIMIT 1")->fetchColumn() ?: 1);
        $slug = 'f6-ops-target-' . uniqid();
        $db->prepare("INSERT INTO jobs (company_id, recruiter_id, title, slug, description, category_id, location_text, city, salary_min, salary_max, work_type, job_type, vacancies, status, deadline, approved_at, created_at, updated_at) VALUES (?, ?, ?, ?, 'Ops pause duplicate delete target.', ?, 'Bengaluru', 'Bengaluru', 30000, 60000, 'onsite', 'full_time', 2, 'active', '${futureDate(30)}', NOW(), NOW(), NOW())")
           ->execute([$compId, $recId, '${opsTitle}', $slug, $catId]);
        $jid = (int)$db->lastInsertId();
        $db->prepare("INSERT INTO screening_questions (job_id, question_text, question_type, is_required, sort_order) VALUES (?, 'Ready for immediate start?', 'yesno', 1, 0)")->execute([$jid]);
        $db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, resume_path, cover_letter, status, applied_at, updated_at) VALUES (?, ?, 'resumes/f1_seeker_resume.pdf', 'Archive preservation check', 'applied', NOW(), NOW())")
           ->execute([$jid, $seekId]);
        $aid = (int)$db->lastInsertId();
        echo json_encode(['jid' => $jid, 'slug' => $slug, 'aid' => $aid]);
      `));

      // 4.1 Pause & Activate toggle via UI
      await page.goto('/recruiter/jobs', { waitUntil: 'domcontentloaded' });
      const exactOpsRow = () => page.locator('#recruiterManageJobsTbody tr').filter({
        has: page.locator('td[data-label="Job Title"] a', { hasText: new RegExp(`^\\s*${opsTitle}\\s*$`) }),
      }).first();
      await expect(exactOpsRow()).toContainText(/Active/i);

      await Promise.all([
        page.waitForResponse((r) => r.url().includes('/recruiter/jobs/toggle/') && r.request().method() === 'POST'),
        exactOpsRow().locator('button[aria-label="Pause Job"]').click(),
      ]);
      await page.waitForLoadState('domcontentloaded');
      await expect(exactOpsRow()).toContainText(/Paused/i);
      await anonPage.goto(`/jobs/${seeded.slug}`, { waitUntil: 'domcontentloaded' });
      await expect(anonPage.locator('body')).toContainText(/Paused/i);

      await Promise.all([
        page.waitForResponse((r) => r.url().includes('/recruiter/jobs/toggle/') && r.request().method() === 'POST'),
        exactOpsRow().locator('button[aria-label="Activate Job"]').click(),
      ]);
      await page.waitForLoadState('domcontentloaded');
      await expect(exactOpsRow()).toContainText(/Active/i);

      // 4.2 Duplicate Job as Draft -> redirects to edit copy with cloned screening question
      await Promise.all([
        page.waitForURL(/\/recruiter\/jobs\/edit\/\d+/, { waitUntil: 'domcontentloaded', timeout: 15000 }),
        exactOpsRow().locator('button[aria-label="Duplicate Job"]').click(),
      ]);
      await expect(page.locator('#jobTitle')).toHaveValue(`Copy of ${opsTitle}`);
      await expect(page.locator('#questionsContainer input[name$="[text]"]').first()).toHaveValue('Ready for immediate start?');

      // 4.3 Delete Confirmation Modal UX (X + Esc cancel first, accurate archive copy, then confirm soft-delete preserving applications)
      await page.goto('/recruiter/jobs', { waitUntil: 'domcontentloaded' });
      const deleteBtn = exactOpsRow().locator('button[aria-label="Delete Job"]');
      const confirmModal = page.locator('#nexhireConfirmModal');
      const confirmCloseBtn = page.locator('#nexhireConfirmCloseBtn, #nexhireConfirmModal .modal-close, #nexhireConfirmModal button[aria-label*="Close"]').first();
      await assertModalCloseUX(page, deleteBtn, confirmModal, confirmCloseBtn);

      await deleteBtn.click();
      await expect(confirmModal).toBeVisible();
      await expect(confirmModal).not.toContainText(/All applicant history will be lost/i);
      await Promise.all([
        page.waitForResponse((r) => r.url().includes('/recruiter/jobs/delete/') && r.request().method() === 'POST'),
        confirmCustomModal(page),
      ]);
      await page.waitForLoadState('domcontentloaded');
      await expect(page.locator('#recruiterManageJobsTbody tr td[data-label="Job Title"] a', {
        hasText: new RegExp(`^\\s*${opsTitle}\\s*$`),
      })).toHaveCount(0);

      // Public URL returns 410 Gone, while existing application remains intact
      const afterDelPublic = await anonPage.request.get(`/jobs/${seeded.slug}`);
      expect(afterDelPublic.status()).toBe(410);
      const dbArchive = JSON.parse(runTestingPhp(`
        require 'app/Config/constants.php'; require 'app/Config/database.php';
        $db = getDB();
        $j = $db->query('SELECT status, deleted_at FROM jobs WHERE id = ${Number(seeded.jid)}')->fetch(PDO::FETCH_ASSOC);
        $a = $db->query('SELECT id, deleted_at FROM job_applications WHERE id = ${Number(seeded.aid)}')->fetch(PDO::FETCH_ASSOC);
        echo json_encode(['job' => $j, 'app' => $a]);
      `));
      expect(dbArchive.job.status).toBe('removed');
      expect(dbArchive.job.deleted_at).not.toBeNull();
      expect(dbArchive.app.deleted_at).toBeNull();

      // 4.4 Free Starter (3-job limit) -> UI quota display, 4th job blocked to /recruiter/plans, & paused/draft bypass blocked
      freeSetup = await createFreeApprovedRecruiter(browser, resolvedBase);
      const fPage = freeSetup.page;
      const freeLimit = Number(runTestingPhp(`
        require 'app/Config/constants.php'; require 'app/Config/database.php';
        echo (string)getDB()->query("SELECT COALESCE(job_post_limit, 3) FROM subscription_plans WHERE slug = 'free-starter' AND is_active = 1 LIMIT 1")->fetchColumn();
      `));
      expect(freeLimit, 'Free Starter plan must cap free job postings at 3').toBe(3);

      // Seed 3 active jobs under Free Starter user + 1 paused + 1 draft to test both create & bypass paths
      runTestingPhp(`
        require 'app/Config/constants.php'; require 'app/Config/database.php';
        $db = getDB();
        $uid = ${freeSetup.userId};
        $cid = (int)$db->query("SELECT company_id FROM recruiter_profiles WHERE user_id = {$uid} LIMIT 1")->fetchColumn();
        $catId = (int)($db->query("SELECT id FROM job_categories WHERE is_active = 1 LIMIT 1")->fetchColumn() ?: 1);
        for ($i = 1; $i <= 3; $i++) {
          $db->prepare("INSERT INTO jobs (company_id, recruiter_id, title, slug, description, category_id, location_text, salary_min, salary_max, status, approved_at, created_at, updated_at) VALUES (?, ?, ?, ?, 'Free quota active role', ?, 'Pune', 20000, 35000, 'active', NOW(), NOW(), NOW())")
             ->execute([$cid, $uid, "F6 Free Slot {$i}", "f6-free-slot-{$i}-" . uniqid(), $catId]);
        }
        $db->prepare("INSERT INTO jobs (company_id, recruiter_id, title, slug, description, category_id, location_text, salary_min, salary_max, status, created_at, updated_at) VALUES (?, ?, 'F6 Free Extra Paused', ?, 'Paused bypass probe', ?, 'Pune', 20000, 35000, 'paused', NOW(), NOW())")
           ->execute([$cid, $uid, "f6-free-paused-" . uniqid(), $catId]);
        $db->prepare("INSERT INTO jobs (company_id, recruiter_id, title, slug, description, category_id, location_text, salary_min, salary_max, status, created_at, updated_at) VALUES (?, ?, 'F6 Free Extra Draft', ?, 'Draft bypass probe', ?, 'Pune', 20000, 35000, 'draft', NOW(), NOW())")
           ->execute([$cid, $uid, "f6-free-draft-" . uniqid(), $catId]);
      `);

      await fPage.goto('/recruiter/jobs', { waitUntil: 'domcontentloaded' });
      await expect(fPage.locator('body')).toContainText(/Free Starter|3\s*\/\s*3/i);
      await expect(fPage.locator('a[href*="/recruiter/plans"]').first()).toBeVisible();

      // GET /recruiter/jobs/create redirects to /recruiter/plans when Free quota (3/3) reached
      await fPage.goto('/recruiter/jobs/create', { waitUntil: 'domcontentloaded' });
      await expect(fPage).toHaveURL(/\/recruiter\/plans/);
      await expect(fPage.locator('body')).toContainText(/limit is 3|upgrade/i);

      // Verify paused -> active & draft -> publish bypasses also fail closed on Free 3/3 limit
      const bypassIds = JSON.parse(runTestingPhp(`
        require 'app/Config/constants.php'; require 'app/Config/database.php';
        $db = getDB();
        $pId = (int)$db->query("SELECT id FROM jobs WHERE recruiter_id = ${freeSetup.userId} AND status = 'paused' LIMIT 1")->fetchColumn();
        $dId = (int)$db->query("SELECT id FROM jobs WHERE recruiter_id = ${freeSetup.userId} AND status = 'draft' LIMIT 1")->fetchColumn();
        echo json_encode(['pausedId' => $pId, 'draftId' => $dId]);
      `));
      const fCsrf = await getCsrfToken(fPage);
      const toggleBypassRes = await fPage.request.post(`/recruiter/jobs/toggle/${bypassIds.pausedId}`, {
        form: { _csrf_token: fCsrf },
        maxRedirects: 0,
      });
      expect(toggleBypassRes.status()).toBe(302);
      expect(toggleBypassRes.headers()['location'] || '').toMatch(/\/recruiter\/plans|\/recruiter\/jobs/);

      await fPage.goto(`/recruiter/jobs/edit/${bypassIds.draftId}`, { waitUntil: 'domcontentloaded' });
      await fPage.locator('#jobPostForm button[type="submit"]:not([name="action"][value="draft"])').first().click();
      await fPage.waitForURL(/\/recruiter\/(plans|jobs)/, { timeout: 15000 });
      const bypassStates = JSON.parse(runTestingPhp(`
        require 'app/Config/constants.php'; require 'app/Config/database.php';
        $db = getDB();
        echo json_encode([
          'paused' => (string)$db->query('SELECT status FROM jobs WHERE id = ' . ${Number(bypassIds.pausedId)})->fetchColumn(),
          'draft'  => (string)$db->query('SELECT status FROM jobs WHERE id = ' . ${Number(bypassIds.draftId)})->fetchColumn(),
        ]);
      `));
      expect(bypassStates.paused).toBe('paused');
      expect(bypassStates.draft).toBe('draft');

      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      if (freeSetup) {
        runTestingPhp(`
          require 'app/Config/constants.php'; require 'app/Config/database.php';
          $db = getDB();
          $uid = ${freeSetup.userId};
          $cid = (int)$db->query("SELECT company_id FROM recruiter_profiles WHERE user_id = {$uid} LIMIT 1")->fetchColumn();
          $db->prepare('DELETE FROM jobs WHERE recruiter_id = ?')->execute([$uid]);
          $db->prepare('DELETE FROM recruiter_profiles WHERE user_id = ?')->execute([$uid]);
          if ($cid > 0) $db->prepare('DELETE FROM companies WHERE id = ?')->execute([$cid]);
          $db->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
        `);
        await freeSetup.ctx.close();
      }
      await recCtx.close();
      await anonCtx.close();
    }
  });

  test('5. Cross-role RBAC (anonymous/seeker), cross-recruiter IDOR & invalid CSRF 419 checks', async ({ browser, baseURL }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';
    const anonCtx = await createRoleContext(browser, 'anonymous', resolvedBase);
    const seekCtx = await createRoleContext(browser, 'jobseeker', resolvedBase);
    const recACtx = await createRoleContext(browser, 'recruiter_approved', resolvedBase);
    const recBCtx = await browser.newContext({ baseURL: resolvedBase, ignoreHTTPSErrors: true });

    try {
      const anonPage = await anonCtx.newPage();
      const seekPage = await seekCtx.newPage();
      const recAPage = await recACtx.newPage();
      const recBPage = await recBCtx.newPage();
      await loginViaUi(recBPage, manifest.emails.recruiter_b, manifest.password);

      const jobA = JSON.parse(runTestingPhp(`
        require 'app/Config/constants.php'; require 'app/Config/database.php';
        $st = getDB()->query("SELECT id, title, status FROM jobs WHERE slug = 'f1-job-active' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        echo json_encode($st ?: []);
      `));
      expect(Number(jobA.id)).toBeGreaterThan(0);

      // Anonymous redirects to /login
      for (const pathUrl of ['/recruiter/jobs', '/recruiter/jobs/create', `/recruiter/jobs/edit/${jobA.id}`]) {
        const res = await anonPage.request.get(pathUrl, { maxRedirects: 0 });
        expect(res.status()).toBe(302);
        expect(res.headers()['location'] || '').toContain('/login');
      }

      // Seeker blocked 403
      const seekCsrf = await (async () => {
        await seekPage.goto('/seeker/dashboard', { waitUntil: 'domcontentloaded' });
        return await getCsrfToken(seekPage);
      })();
      expect((await seekPage.request.get('/recruiter/jobs', { maxRedirects: 0 })).status()).toBe(403);
      expect((await seekPage.request.get('/recruiter/jobs/create', { maxRedirects: 0 })).status()).toBe(403);
      expect((await seekPage.request.post(`/recruiter/jobs/delete/${jobA.id}`, { form: { _csrf_token: seekCsrf }, maxRedirects: 0 })).status()).toBe(403);

      // Cross-recruiter B IDOR blocked on edit, update, toggle, duplicate, delete
      await recBPage.goto('/recruiter/jobs', { waitUntil: 'domcontentloaded' });
      const bCsrf = await getCsrfToken(recBPage);

      const editGet = await recBPage.request.get(`/recruiter/jobs/edit/${jobA.id}`, { maxRedirects: 0 });
      expect(editGet.status()).toBe(302);

      for (const actionPath of [
        `/recruiter/jobs/edit/${jobA.id}`,
        `/recruiter/jobs/toggle/${jobA.id}`,
        `/recruiter/jobs/duplicate/${jobA.id}`,
        `/recruiter/jobs/delete/${jobA.id}`,
      ]) {
        const r = await recBPage.request.post(actionPath, {
          form: { _csrf_token: bCsrf, title: 'IDOR Overwrite Attempt', category_id: '1', description: 'Blocked' },
          maxRedirects: 0,
        });
        expect([302, 403, 404]).toContain(r.status());
      }

      // Confirm Job A untouched in DB
      const afterIdor = JSON.parse(runTestingPhp(`
        require 'app/Config/constants.php'; require 'app/Config/database.php';
        $st = getDB()->query("SELECT title, status, deleted_at FROM jobs WHERE id = ${Number(jobA.id)}")->fetch(PDO::FETCH_ASSOC);
        echo json_encode($st ?: []);
      `));
      expect(afterIdor.title).toBe(jobA.title);
      expect(afterIdor.status).toBe(jobA.status);
      expect(afterIdor.deleted_at).toBeNull();

      // Invalid CSRF 419 check
      await recAPage.goto('/recruiter/jobs/create', { waitUntil: 'domcontentloaded' });
      const badCsrfCreate = await recAPage.request.post('/recruiter/jobs/create', {
        form: { _csrf_token: 'invalid_f06_csrf', title: 'Should Return 419', category_id: '1', description: '419 test' },
      });
      expect(badCsrfCreate.status()).toBe(419);
      const badCsrfEdit = await recAPage.request.post(`/recruiter/jobs/edit/${jobA.id}`, {
        form: { _csrf_token: 'invalid_f06_csrf', title: 'Should Return 419', category_id: '1', description: '419 test' },
      });
      expect(badCsrfEdit.status()).toBe(419);
    } finally {
      await anonCtx.close();
      await seekCtx.close();
      await recACtx.close();
      await recBCtx.close();
    }
  });

  test('6. Full 6-viewport responsive check, Axe WCAG 2.1 AA, duplicate IDs, keyboard Tab & mobile touch targets', async ({ browser, baseURL }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';
    ensureDir(SHOTS_DIR);
    const recCtx = await createRoleContext(browser, 'recruiter_approved', resolvedBase);
    const pendCtx = await createRoleContext(browser, 'recruiter_pending', resolvedBase);

    try {
      const page = await recCtx.newPage();
      const pendPage = await pendCtx.newPage();
      const monRec = attachRuntimeMonitors(page);
      const monPend = attachRuntimeMonitors(pendPage);

      const activeId = Number(runTestingPhp(`
        require 'app/Config/constants.php'; require 'app/Config/database.php';
        echo (string)getDB()->query("SELECT id FROM jobs WHERE slug = 'f1-job-active' LIMIT 1")->fetchColumn();
      `));

      const screens: Array<{ name: string; url: string; targetPage: Page }> = [
        { name: 'manage-jobs', url: '/recruiter/jobs', targetPage: page },
        { name: 'post-job', url: '/recruiter/jobs/create', targetPage: page },
        { name: 'edit-job', url: `/recruiter/jobs/edit/${activeId}`, targetPage: page },
        { name: 'manage-jobs-pending-kyc', url: '/recruiter/jobs', targetPage: pendPage },
      ];

      for (const scr of screens) {
        for (const width of VIEWPORTS) {
          await scr.targetPage.setViewportSize({ width, height: 820 });
          await scr.targetPage.goto(scr.url, { waitUntil: 'domcontentloaded' });
          await scr.targetPage.waitForTimeout(250);

          const overflow = await scr.targetPage.evaluate(
            () => document.documentElement.scrollWidth - window.innerWidth
          );
          expect(overflow, `${scr.name} @ ${width}px overflow=${overflow}`).toBeLessThanOrEqual(2);

          await scr.targetPage.screenshot({
            path: path.join(SHOTS_DIR, `${scr.name}-${width}px.png`),
            fullPage: false,
          });

          if (width === 1366) {
            await assertNoDuplicateHtmlIds(scr.targetPage, `${scr.name}@1366`);
            await assertAxeClean(scr.targetPage, `${scr.name}@1366`, { excludeSelectors: ['.grecaptcha-badge'] });
            await assertKeyboardFocusWorks(scr.targetPage, `${scr.name}@1366`, 4);
          }

          if (width === 360 || width === 390) {
            await assertTouchTargetsAtMobile(scr.targetPage, `${scr.name}@${width}`);
          }
        }
      }

      expect(monRec.consoleErrors).toEqual([]);
      expect(monRec.pageErrors).toEqual([]);
      expect(monRec.serverErrors).toEqual([]);
      expect(monPend.consoleErrors).toEqual([]);
      expect(monPend.pageErrors).toEqual([]);
      expect(monPend.serverErrors).toEqual([]);
    } finally {
      await recCtx.close();
      await pendCtx.close();
    }
  });
});
