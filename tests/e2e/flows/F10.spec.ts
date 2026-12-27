import { test, expect, Page, Browser, BrowserContext } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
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
const SHOTS_DIR = path.join(ROOT_DIR, 'test-results', 'flows', 'F10', SHOT_PHASE);

const TINY_PNG_BASE64 =
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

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

function runTestingPhp(scriptBody: string): string {
  const cleanEnv = { ...process.env };
  delete cleanEnv.NEXHIRE_THROWAWAY_DB;
  return execFileSync('php', [], {
    cwd: ROOT_DIR,
    input: `<?php\n${scriptBody}`,
    env: {
      ...cleanEnv,
      APP_ENV: 'testing',
      DB_NAME: 'nexhire_testing',
    },
    encoding: 'utf8',
  }).trim();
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
  await page.waitForTimeout(2300);
  const captchaBox = page.locator('#captcha-checkbox');
  if ((await captchaBox.count()) > 0 && (await captchaBox.first().isVisible())) {
    await captchaBox.first().click();
    await page.waitForTimeout(300);
  }
  await page.locator('input[name="identifier"]').fill(email);
  await page.locator('input[name="password"]').fill(password);
  await Promise.all([
    page.waitForLoadState('networkidle').catch(() => {}),
    page.locator('button[type="submit"]').click(),
  ]);
}

async function openF10User(browser: Browser, email: string, baseURL?: string): Promise<{ context: BrowserContext; page: Page }> {
  const url = baseURL || 'http://127.0.0.1:8012';
  const context = await browser.newContext({ baseURL: url, ignoreHTTPSErrors: true });
  const page = await context.newPage();
  await loginViaUi(page, email, manifest.password);
  return { context, page };
}

interface F10Fixtures {
  ownerUid: number;
  ownerEmail: string;
  ownerCompId: number;
  kycUid: number;
  kycEmail: string;
  kycCompId: number;
  kycRejUid: number;
  kycRejEmail: string;
  inviteeUid: number;
  inviteeEmail: string;
  interviewerUid: number;
  interviewerEmail: string;
  revokableSeatEmail: string;
  jobId: number;
}

let fx: F10Fixtures;

function setupF10Fixtures(): F10Fixtures {
  const raw = runTestingPhp(`
    require 'app/Config/constants.php';
    require 'app/Config/database.php';
    $pdo = getDB();
    $passHash = password_hash(${JSON.stringify(manifest.password)}, PASSWORD_BCRYPT);

    // Deterministic cleanup of prior F10 fixtures
    $pdo->exec("DELETE FROM job_applications WHERE job_id IN (SELECT id FROM jobs WHERE title LIKE 'F10 %')");
    $pdo->exec("DELETE FROM jobs WHERE title LIKE 'F10 %'");
    $pdo->exec("DELETE FROM company_team_members WHERE email LIKE 'f10_%@example.test'");
    $pdo->exec("DELETE FROM user_subscriptions WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f10_%@example.test')");
    $pdo->exec("DELETE FROM recruiter_profiles WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f10_%@example.test')");
    $pdo->exec("DELETE FROM companies WHERE slug LIKE 'f10-comp-%'");
    $pdo->exec("DELETE FROM users WHERE email LIKE 'f10_%@example.test'");

    $growthId = (int)${manifest.plans['growth-hiring']};
    $catId = (int)$pdo->query("SELECT id FROM job_categories LIMIT 1")->fetchColumn();
    $locRow = $pdo->query("SELECT d.id AS did, d.state_id AS sid, s.name AS sname, d.name AS dname FROM districts d JOIN states s ON s.id = d.state_id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $stateId = (int)($locRow['sid'] ?? 1);
    $distId  = (int)($locRow['did'] ?? 1);
    $stateName = (string)($locRow['sname'] ?? 'Maharashtra');
    $distName  = (string)($locRow['dname'] ?? 'Mumbai');

    // Enable team collaboration
    $pdo->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES ('company_team_enabled', '1') ON DUPLICATE KEY UPDATE setting_value = '1'")->execute();
    $pdo->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES ('company_team_default_max_seats', '5') ON DUPLICATE KEY UPDATE setting_value = '5'")->execute();
    if (file_exists('app/Core/Cache.php')) {
        require_once 'app/Core/Cache.php';
        Cache::flush();
    }

    // 1. Owner recruiter with verified company + prefilled location + Growth plan + 1 job
    $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified, created_at, updated_at) VALUES ('F10 Company Owner', 'f10_owner@example.test', ?, 'recruiter', 'active', 1, NOW(), NOW())")
        ->execute([$passHash]);
    $ownerUid = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO companies (name, slug, industry, description, is_verified, company_document_status, status, is_active, state_id, district_id, state, district, city, pincode, created_at, updated_at) VALUES ('F10 Enterprise Hub', 'f10-comp-owner', 'Technology', 'Verified F10 company.', 1, 'approved', 'active', 1, ?, ?, ?, ?, 'Mumbai', '400051', NOW(), NOW())")
        ->execute([$stateId, $distId, $stateName, $distName]);
    $ownerCompId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO recruiter_profiles (user_id, company_id, account_type, owner_document_status, created_at, updated_at) VALUES (?, ?, 'company', 'approved', NOW(), NOW())")
        ->execute([$ownerUid, $ownerCompId]);
    $pdo->prepare("INSERT INTO user_subscriptions (user_id, plan_id, starts_at, ends_at, status, is_trial, auto_renew, plan_name, plan_price, job_post_limit, resume_view_limit) VALUES (?, ?, DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_ADD(NOW(), INTERVAL 29 DAY), 'active', 0, 1, 'Growth Hiring', 1999.00, 25, 250)")
        ->execute([$ownerUid, $growthId]);
    $pdo->prepare("INSERT INTO company_team_members (company_id, user_id, invited_by, email, full_name, team_role, status, invited_at, accepted_at) VALUES (?, ?, ?, 'f10_owner@example.test', 'F10 Company Owner', 'owner', 'active', NOW(), NOW())")
        ->execute([$ownerCompId, $ownerUid, $ownerUid]);

    $pdo->prepare("INSERT INTO jobs (recruiter_id, company_id, category_id, title, slug, description, job_type, work_type, location_text, salary_min, salary_max, status, deadline, views_count, created_at, updated_at) VALUES (?, ?, ?, 'F10 Cloud Platform Architect', ?, 'F10 job for analytics & reports.', 'full_time', 'remote', 'Mumbai', 1800000, 2800000, 'active', DATE_ADD(CURDATE(), INTERVAL 40 DAY), 42, NOW(), NOW())")
        ->execute([$ownerUid, $ownerCompId, $catId, 'f10-cloud-architect-' . time()]);
    $jobId = (int)$pdo->lastInsertId();

    // 2. Unverified KYC recruiter (not_submitted)
    $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified, created_at, updated_at) VALUES ('F10 KYC Applicant', 'f10_kyc@example.test', ?, 'recruiter', 'active', 1, NOW(), NOW())")
        ->execute([$passHash]);
    $kycUid = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO companies (name, slug, industry, description, is_verified, company_document_status, status, is_active, created_at, updated_at) VALUES ('F10 KYC Pending Corp', 'f10-comp-kyc', 'FinTech', 'Awaiting KYC upload.', 0, 'not_submitted', 'active', 1, NOW(), NOW())")
        ->execute();
    $kycCompId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO recruiter_profiles (user_id, company_id, account_type, owner_document_status, created_at, updated_at) VALUES (?, ?, 'company', 'not_submitted', NOW(), NOW())")
        ->execute([$kycUid, $kycCompId]);

    // 3. Rejected / changes_requested KYC recruiter
    $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified, created_at, updated_at) VALUES ('F10 Rejected KYC', 'f10_kyc_rej@example.test', ?, 'recruiter', 'active', 1, NOW(), NOW())")
        ->execute([$passHash]);
    $kycRejUid = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO companies (name, slug, industry, description, is_verified, company_document_status, company_document_notes, status, is_active, created_at, updated_at) VALUES ('F10 Rejected Corp', 'f10-comp-rej', 'SaaS', 'Rejected KYC.', 0, 'changes_requested', 'Missing GSTIN header', 'active', 1, NOW(), NOW())")
        ->execute();
    $kycRejCompId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO recruiter_profiles (user_id, company_id, account_type, owner_document_status, owner_document_notes, created_at, updated_at) VALUES (?, ?, 'company', 'rejected', 'Blurry PAN scan — re-upload clearly', NOW(), NOW())")
        ->execute([$kycRejUid, $kycRejCompId]);

    // 4. Independent recruiter account waiting to accept invite
    $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified, created_at, updated_at) VALUES ('F10 Invitee Recruiter', 'f10_invitee@example.test', ?, 'recruiter', 'active', 1, NOW(), NOW())")
        ->execute([$passHash]);
    $inviteeUid = (int)$pdo->lastInsertId();

    // 5. Active interviewer seat inside F10 Owner company (restricted from company edit, team mgmt, billing exports)
    $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified, created_at, updated_at) VALUES ('F10 Restricted Interviewer', 'f10_interviewer@example.test', ?, 'recruiter', 'active', 1, NOW(), NOW())")
        ->execute([$passHash]);
    $intUid = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO recruiter_profiles (user_id, company_id, account_type, owner_document_status, created_at, updated_at) VALUES (?, ?, 'company', 'approved', NOW(), NOW())")
        ->execute([$intUid, $ownerCompId]);
    $pdo->prepare("INSERT INTO company_team_members (company_id, user_id, invited_by, email, full_name, team_role, status, invited_at, accepted_at) VALUES (?, ?, ?, 'f10_interviewer@example.test', 'F10 Restricted Interviewer', 'interviewer', 'active', NOW(), NOW())")
        ->execute([$ownerCompId, $intUid, $ownerUid]);

    echo json_encode([
        'ownerUid'           => $ownerUid,
        'ownerEmail'         => 'f10_owner@example.test',
        'ownerCompId'        => $ownerCompId,
        'kycUid'             => $kycUid,
        'kycEmail'           => 'f10_kyc@example.test',
        'kycCompId'          => $kycCompId,
        'kycRejUid'          => $kycRejUid,
        'kycRejEmail'        => 'f10_kyc_rej@example.test',
        'inviteeUid'         => $inviteeUid,
        'inviteeEmail'       => 'f10_invitee@example.test',
        'interviewerUid'     => $intUid,
        'interviewerEmail'   => 'f10_interviewer@example.test',
        'revokableSeatEmail' => 'f10_seat_pending@example.test',
        'jobId'              => $jobId,
    ]);
  `);
  return JSON.parse(raw) as F10Fixtures;
}

function cleanupF10Fixtures(): void {
  runTestingPhp(`
    require 'app/Config/database.php';
    $pdo = getDB();
    $pdo->exec("DELETE FROM job_applications WHERE job_id IN (SELECT id FROM jobs WHERE title LIKE 'F10 %')");
    $pdo->exec("DELETE FROM jobs WHERE title LIKE 'F10 %'");
    $pdo->exec("DELETE FROM company_team_members WHERE email LIKE 'f10_%@example.test'");
    $pdo->exec("DELETE FROM user_subscriptions WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f10_%@example.test')");
    $pdo->exec("DELETE FROM recruiter_profiles WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f10_%@example.test')");
    $pdo->exec("DELETE FROM companies WHERE slug LIKE 'f10-comp-%'");
    $pdo->exec("DELETE FROM users WHERE email LIKE 'f10_%@example.test'");
  `);
}

async function measureLayout(page: Page) {
  return await page.evaluate(() => ({
    scrollWidth: Math.round(document.documentElement.scrollWidth),
    clientWidth: Math.round(document.documentElement.clientWidth),
  }));
}

test.describe('Flow F10 — Company Profile, KYC, Team & Reports', () => {
  test.beforeAll(() => {
    ensureDir(SHOTS_DIR);
    fx = setupF10Fixtures();
  });

  test.afterAll(() => {
    cleanupF10Fixtures();
  });

  test('1. Company Profile CRUD, PAN/GSTIN Validation, Logo Upload & Non-Owner Read-Only Notice', async ({ browser, baseURL }) => {
    const { context, page } = await openF10User(browser, fx.ownerEmail, baseURL);
    const mon = attachRuntimeMonitors(page);

    try {
      await page.goto('/recruiter/company', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('#dashboard-tab-content')).toContainText('Company Profile');

      // Invalid GSTIN fails validation cleanly
      await page.locator('#gstin').fill('INVALID123');
      await Promise.all([
        page.waitForURL((u) => u.pathname.endsWith('/recruiter/company'), { timeout: 10000 }),
        page.locator('button[type="submit"]:has-text("Save Company Profile")').click(),
      ]);
      await expect(page.locator('body')).toContainText(/Invalid GSTIN format/i);

      // Valid company update + logo upload
      const pngBuf = Buffer.from(TINY_PNG_BASE64, 'base64');
      await page.locator('#legalName').fill('F10 Enterprise Legal Pvt Ltd');
      await page.locator('#compWebsite').fill('https://f10enterprise.example.test');
      await page.locator('#gstin').fill('27ABCDE1234F1Z5');
      await page.locator('#pan').fill('ABCDE1234F');
      await page.locator('#compLogo').setInputFiles({ name: 'f10-logo.png', mimeType: 'image/png', buffer: pngBuf });
      await Promise.all([
        page.waitForURL((u) => u.pathname.endsWith('/recruiter/company'), { timeout: 10000 }),
        page.locator('button[type="submit"]:has-text("Save Company Profile")').click(),
      ]);
      await expect(page.locator('body')).toContainText(/profile updated successfully/i);

      const savedComp = JSON.parse(runTestingPhp(`
        require_once 'app/Config/constants.php';
        require_once 'app/Config/database.php';
        require_once 'app/Core/Crypto.php';
        $row = getDB()->query("SELECT legal_name, gstin, pan, website, logo_path FROM companies WHERE id = ${fx.ownerCompId}")->fetch(PDO::FETCH_ASSOC);
        $row = \\App\\Core\\Crypto::decryptRow($row, ['gstin' => 'companies.gstin', 'pan' => 'companies.pan'], false);
        echo json_encode($row);
      `));
      expect(savedComp.legal_name).toBe('F10 Enterprise Legal Pvt Ltd');
      expect(savedComp.gstin).toBe('27ABCDE1234F1Z5');
      expect(savedComp.pan).toBe('ABCDE1234F');
      expect(savedComp.logo_path).toBeTruthy();

      expect(mon.consoleErrors, `Console errors: ${mon.consoleErrors.join('; ')}`).toEqual([]);
      expect(mon.pageErrors, `Page errors: ${mon.pageErrors.join('; ')}`).toEqual([]);
      expect(mon.serverErrors, `5xx errors: ${mon.serverErrors.join('; ')}`).toEqual([]);
    } finally {
      await context.close();
    }

    // Non-manage_company interviewer sees read-only notice on /recruiter/company (BUG-F10-01)
    const { context: intCtx, page: intPage } = await openF10User(browser, fx.interviewerEmail, baseURL);
    try {
      await intPage.goto('/recruiter/company', { waitUntil: 'domcontentloaded' });
      await expect(intPage.locator('#dashboard-tab-content')).toContainText(/read-only|do not have permission/i);
    } finally {
      await intCtx.close();
    }
  });

  test('2. KYC Lifecycle, PJAX Drag-Drop Init, Inline Validation (No Alert), Notes & Export Gate (Rule #15, BUG-F10-02)', async ({ browser, baseURL }) => {
    // 2a. Rejected / Changes Requested KYC notes visible and resubmittable
    const { context: rejCtx, page: rejPage } = await openF10User(browser, fx.kycRejEmail, baseURL);
    try {
      await rejPage.goto('/recruiter/approval', { waitUntil: 'domcontentloaded' });
      const txt = await rejPage.locator('#dashboard-tab-content').innerText();
      expect(txt).toContain('Blurry PAN scan');
      expect(txt).toContain('Missing GSTIN header');
      await expect(rejPage.locator('button[type="submit"]:has-text("Submit Documents")')).toBeVisible();
    } finally {
      await rejCtx.close();
    }

    // 2b. Unapproved KYC -> PJAX tab nav to /recruiter/approval, inline invalid upload (no native alert), valid PNG upload -> pending
    const { context: kycCtx, page: kycPage } = await openF10User(browser, fx.kycEmail, baseURL);
    const dialogs: string[] = [];
    kycPage.on('dialog', (d) => {
      dialogs.push(d.message());
      d.dismiss().catch(() => {});
    });

    try {
      // Blocked export when KYC not approved (Rule #15)
      const unapprovedExport = await kycPage.request.get('/recruiter/reports/export?type=jobs&format=csv', { maxRedirects: 0 });
      expect([302, 403]).toContain(unapprovedExport.status());

      // Navigate via Dashboard -> PJAX sidebar link to /recruiter/approval (BUG-F10-02)
      await kycPage.goto('/recruiter/dashboard', { waitUntil: 'domcontentloaded' });
      await kycPage.locator('.sidebar-nav a[href$="/recruiter/approval"], aside a[href$="/recruiter/approval"]').first().click();
      await kycPage.waitForURL((u) => u.pathname.endsWith('/recruiter/approval'), { timeout: 10000 });
      await expect(kycPage.locator('#ownerDragDropZone')).toBeVisible();

      // Verify click handler bound even under PJAX
      const [fc] = await Promise.all([
        kycPage.waitForEvent('filechooser', { timeout: 5000 }),
        kycPage.locator('#ownerDragDropZone').click(),
      ]);
      await fc.setFiles({ name: 'bad.txt', mimeType: 'text/plain', buffer: Buffer.from('not an image') });
      expect(dialogs, 'Should use inline/toast error instead of window.alert()').toEqual([]);
      await expect(kycPage.locator('body')).toContainText(/Invalid file format/i, { timeout: 5000 });

      // Upload valid owner + company PNG documents -> pending & notifies Admins
      const pngBuf = Buffer.from(TINY_PNG_BASE64, 'base64');
      await kycPage.locator('#ownerDoc').setInputFiles({ name: 'pan-card.png', mimeType: 'image/png', buffer: pngBuf });
      await kycPage.locator('#companyDoc').setInputFiles({ name: 'gst-cert.png', mimeType: 'image/png', buffer: pngBuf });
      await Promise.all([
        kycPage.waitForURL((u) => u.pathname.endsWith('/recruiter/approval'), { timeout: 10000 }),
        kycPage.locator('button[type="submit"]:has-text("Submit Documents")').click(),
      ]);
      await expect(kycPage.locator('#dashboard-tab-content')).toContainText(/Under Review/i);

      const kycDb = JSON.parse(runTestingPhp(`
        require 'app/Config/database.php';
        $pdo = getDB();
        $rp = $pdo->query("SELECT owner_document_status, owner_document_path FROM recruiter_profiles WHERE user_id = ${fx.kycUid}")->fetch(PDO::FETCH_ASSOC);
        $co = $pdo->query("SELECT company_document_status, company_document_path FROM companies WHERE id = ${fx.kycCompId}")->fetch(PDO::FETCH_ASSOC);
        echo json_encode(['rp' => $rp, 'co' => $co]);
      `));
      expect(kycDb.rp.owner_document_status).toBe('pending');
      expect(kycDb.co.company_document_status).toBe('pending');
    } finally {
      await kycCtx.close();
    }
  });

  test('3. Team Seats: Invite, /team/invite/accept, Role Update, Resend, Revoke & Axe Button Labels (BUG-F10-03)', async ({ browser, baseURL }) => {
    const { context: ownCtx, page: ownPage } = await openF10User(browser, fx.ownerEmail, baseURL);
    let inviteToken = '';

    try {
      await ownPage.goto('/recruiter/team', { waitUntil: 'domcontentloaded' });
      await ownPage.locator('#teamInviteFullName').fill('F10 Invitee Recruiter');
      await ownPage.locator('#teamInviteEmail').fill(fx.inviteeEmail);
      const roleWrap = ownPage.locator('#teamInviteRole_custom_wrap');
      if ((await roleWrap.count()) > 0) {
        await roleWrap.locator('.custom-dropdown-btn').click();
        await roleWrap.locator('.custom-dropdown-item[data-value="hiring_manager"]').click();
      } else {
        await ownPage.locator('#teamInviteRole').selectOption('hiring_manager');
      }
      await Promise.all([
        ownPage.waitForURL((u) => u.pathname.endsWith('/recruiter/team'), { timeout: 10000 }),
        ownPage.locator('form[action$="/recruiter/team/invite"] button[type="submit"]').click(),
      ]);

      inviteToken = runTestingPhp(`require 'app/Config/database.php'; echo getDB()->query("SELECT invite_token FROM company_team_members WHERE company_id = ${fx.ownerCompId} AND email = " . getDB()->quote(${JSON.stringify(fx.inviteeEmail)}) . " LIMIT 1")->fetchColumn();`);
      expect(inviteToken.length).toBeGreaterThanOrEqual(20);

      // Invite second pending email to verify Copy Link, Resend & Icon button aria-labels
      await ownPage.locator('#teamInviteFullName').fill('F10 Pending Seat');
      await ownPage.locator('#teamInviteEmail').fill(fx.revokableSeatEmail);
      await Promise.all([
        ownPage.waitForURL((u) => u.pathname.endsWith('/recruiter/team'), { timeout: 10000 }),
        ownPage.locator('form[action$="/recruiter/team/invite"] button[type="submit"]').click(),
      ]);

      // Axe clean check on /recruiter/team with active + pending + owner rows (catches missing aria-label on Save/Resend/Revoke!)
      await assertAxeClean(ownPage, 'team-with-rows');

      // Resend invite button works
      await Promise.all([
        ownPage.waitForURL((u) => u.pathname.endsWith('/recruiter/team'), { timeout: 10000 }),
        ownPage.locator('form[action*="/recruiter/team/resend/"] button[type="submit"]').first().click(),
      ]);
      await expect(ownPage.locator('body')).toContainText(/Invitation resent/i);
    } finally {
      await ownCtx.close();
    }

    // Invitee logs in and accepts /team/invite/accept/{token}
    const { context: invCtx, page: invPage } = await openF10User(browser, fx.inviteeEmail, baseURL);
    try {
      await invPage.goto(`/team/invite/accept/${inviteToken}`, { waitUntil: 'domcontentloaded' });
      expect(invPage.url()).toContain('/recruiter/team');
      await expect(invPage.locator('#dashboard-tab-content')).toContainText('F10 Invitee Recruiter');
      const linkedComp = Number(runTestingPhp(`require 'app/Config/database.php'; echo (int)getDB()->query("SELECT company_id FROM recruiter_profiles WHERE user_id = ${fx.inviteeUid}")->fetchColumn();`));
      expect(linkedComp).toBe(fx.ownerCompId);
    } finally {
      await invCtx.close();
    }

    // Owner updates invitee role & revokes seat cleanly
    const { context: own2Ctx, page: own2Page } = await openF10User(browser, fx.ownerEmail, baseURL);
    try {
      await own2Page.goto('/recruiter/team', { waitUntil: 'domcontentloaded' });
      const invSeatId = runTestingPhp(`require 'app/Config/database.php'; echo (int)getDB()->query("SELECT id FROM company_team_members WHERE company_id = ${fx.ownerCompId} AND email = " . getDB()->quote(${JSON.stringify(fx.inviteeEmail)}) . " LIMIT 1")->fetchColumn();`);
      await own2Page.locator(`form[action$="/recruiter/team/role/${invSeatId}"] select[name="team_role"]`).selectOption('admin');
      await Promise.all([
        own2Page.waitForURL((u) => u.pathname.endsWith('/recruiter/team'), { timeout: 10000 }),
        own2Page.locator(`form[action$="/recruiter/team/role/${invSeatId}"] button[type="submit"]`).click(),
      ]);
      const updatedRole = runTestingPhp(`require 'app/Config/database.php'; echo getDB()->query("SELECT team_role FROM company_team_members WHERE id = ${invSeatId}")->fetchColumn();`);
      expect(updatedRole).toBe('admin');

      await own2Page.locator(`form[action$="/recruiter/team/remove/${invSeatId}"] button[type="submit"]`).click();
      await expect(own2Page.locator('#nexhireConfirmSubmitBtn')).toBeVisible({ timeout: 5000 });
      await Promise.all([
        own2Page.waitForURL((u) => u.pathname.endsWith('/recruiter/team'), { timeout: 10000 }),
        own2Page.locator('#nexhireConfirmSubmitBtn').click(),
      ]);
      const revokedStatus = runTestingPhp(`require 'app/Config/database.php'; echo getDB()->query("SELECT status FROM company_team_members WHERE id = ${invSeatId}")->fetchColumn();`);
      expect(revokedStatus).toBe('revoked');
    } finally {
      await own2Ctx.close();
    }
  });

  test('4. Reports Tabs, Analytics, CSV Export, Billing Report Guard (BUG-F10-01), Cross-Role RBAC & CSRF 419', async ({ browser, baseURL }) => {
    const url = baseURL || 'http://127.0.0.1:8012';

    // 4a. Owner navigates reports tabs + analytics + CSV export
    const { context: ownCtx, page: ownPage } = await openF10User(browser, fx.ownerEmail, baseURL);
    try {
      for (const tab of ['summary', 'jobs', 'applications', 'activity']) {
        await ownPage.goto(`/recruiter/reports?tab=${tab}`, { waitUntil: 'domcontentloaded' });
        await expect(ownPage.locator('#dashboard-tab-content')).toContainText('Employer Performance Reports');
      }
      await ownPage.goto('/recruiter/analytics', { waitUntil: 'domcontentloaded' });
      await expect(ownPage.locator('#dashboard-tab-content')).toContainText('F10 Cloud Platform Architect');

      const csvRes = await ownPage.request.get('/recruiter/reports/export?type=jobs&format=csv');
      expect(csvRes.status()).toBe(200);
      expect(csvRes.headers()['content-type'] || '').toContain('text/csv');
      expect(await csvRes.text()).toContain('F10 Cloud Platform Architect');

      // Invalid CSRF -> 419 on F10 mutation endpoints
      const badComp = await ownPage.request.post('/recruiter/company', { form: { name: 'Hacked Co', _csrf_token: 'bad_tok' } });
      expect(badComp.status()).toBe(419);
      const badInvite = await ownPage.request.post('/recruiter/team/invite', { form: { email: 'x@example.test', _csrf_token: 'bad_tok' } });
      expect(badInvite.status()).toBe(419);
    } finally {
      await ownCtx.close();
    }

    // 4b. Anonymous -> 302 /login; Jobseeker -> 403
    const anonCtx = await browser.newContext({ baseURL: url, ignoreHTTPSErrors: true });
    try {
      for (const p of ['/recruiter/company', '/recruiter/approval', '/recruiter/team', '/recruiter/reports', '/recruiter/analytics']) {
        const res = await anonCtx.request.get(p, { maxRedirects: 0 });
        expect([302, 401, 403]).toContain(res.status());
      }
    } finally {
      await anonCtx.close();
    }

    const { context: skCtx, page: skPage } = await openF10User(browser, manifest.emails.seeker, baseURL);
    try {
      for (const p of ['/recruiter/company', '/recruiter/approval', '/recruiter/team', '/recruiter/reports']) {
        const res = await skPage.request.get(p, { maxRedirects: 0 });
        expect(res.status()).toBe(403);
      }
    } finally {
      await skCtx.close();
    }

    // 4c. Interviewer blocked from billing report export (BUG-F10-01), company update & team invites
    const { context: intCtx, page: intPage } = await openF10User(browser, fx.interviewerEmail, baseURL);
    try {
      const intCsrf = await getCsrfToken(intPage);
      const bilExp = await intPage.request.get('/recruiter/reports/export?type=billing&format=csv', { maxRedirects: 0 });
      expect([302, 403], 'Interviewer must not export billing reports').toContain(bilExp.status());
      if (bilExp.status() === 302) {
        expect(bilExp.headers()['location'] || '').toContain('/recruiter/dashboard');
      }

      await intPage.request.post('/recruiter/company', { form: { name: 'Interviewer Overwrite Co', _csrf_token: intCsrf }, maxRedirects: 0 });
      const compNameNow = runTestingPhp(`require 'app/Config/database.php'; echo getDB()->query("SELECT name FROM companies WHERE id = ${fx.ownerCompId}")->fetchColumn();`);
      expect(compNameNow).toBe('F10 Enterprise Hub');
    } finally {
      await intCtx.close();
    }
  });

  test('5. Multi-Viewport Responsive (360..1920px), Axe AA, Touch >=44px, Dup-IDs & Keyboard Tab', async ({ browser, baseURL }) => {
    test.setTimeout(300000);
    const { context, page } = await openF10User(browser, fx.ownerEmail, baseURL);
    const mon = attachRuntimeMonitors(page);

    try {
      const screens = [
        { name: '01-company-profile', path: '/recruiter/company' },
        { name: '02-kyc-approval', path: '/recruiter/approval' },
        { name: '03-team-seats', path: '/recruiter/team' },
        { name: '04-reports-summary', path: '/recruiter/reports?tab=summary' },
        { name: '05-job-analytics', path: '/recruiter/analytics' },
      ];

      for (const scr of screens) {
        for (const width of VIEWPORTS) {
          await page.setViewportSize({ width, height: 844 });
          await page.goto(scr.path, { waitUntil: 'domcontentloaded' });
          await page.waitForTimeout(150);

          const dims = await measureLayout(page);
          expect(dims.scrollWidth, `${scr.name} @ ${width}px overflow (${dims.scrollWidth}>${dims.clientWidth})`).toBeLessThanOrEqual(dims.clientWidth + 1);

          await assertNoDuplicateHtmlIds(page, `${scr.name}@${width}`);
          await assertAxeClean(page, `${scr.name}@${width}`);
          if (width <= 390) {
            await assertTouchTargetsAtMobile(page, `${scr.name}@${width}`);
          }
          if (width === 1366) {
            await assertKeyboardFocusWorks(page, `${scr.name}@${width}`);
          }

          await page.screenshot({ path: path.join(SHOTS_DIR, `${scr.name}-${width}.png`), fullPage: true });
        }
      }

      expect(mon.consoleErrors, `Console errors: ${mon.consoleErrors.join('; ')}`).toEqual([]);
      expect(mon.pageErrors, `Page errors: ${mon.pageErrors.join('; ')}`).toEqual([]);
      expect(mon.serverErrors, `5xx errors: ${mon.serverErrors.join('; ')}`).toEqual([]);
    } finally {
      await context.close();
    }
  });
});
