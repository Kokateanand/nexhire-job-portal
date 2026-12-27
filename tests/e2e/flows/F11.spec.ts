import { test, expect, Page, Locator, Browser, BrowserContext } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { generateTotp } from '../helpers/auth';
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
const SHOTS_DIR = path.join(ROOT_DIR, 'test-results', 'flows', 'F11', SHOT_PHASE);

const TINY_PNG_BUFFER = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
  'base64'
);

function ensureDir(dirPath: string): void {
  fs.mkdirSync(dirPath, { recursive: true });
}

async function selectDropdown(selectLoc: Locator, value: string): Promise<void> {
  const customWrap = selectLoc.locator('xpath=following-sibling::div[contains(@class,"custom-dropdown-wrap")][1]');
  if ((await customWrap.count()) > 0 && (await customWrap.isVisible())) {
    await customWrap.locator('.custom-dropdown-btn').click();
    await customWrap.locator(`.custom-dropdown-item[data-value="${value}"]`).click();
  } else {
    await selectLoc.selectOption(value);
  }
}

function attachRuntimeMonitors(page: Page) {
  const consoleErrors: string[] = [];
  const pageErrors: string[] = [];
  const serverErrors: string[] = [];

  page.on('console', (msg) => {
    if (msg.type() === 'error') {
      const text = msg.text();
      const locUrl = msg.location()?.url || '';
      if (
        !/net::ERR_NETWORK_CHANGED|net::ERR_ABORTED/i.test(text) &&
        !(/Failed to load resource/i.test(text) && /\/secure-document\//i.test(locUrl))
      ) {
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

async function loginAdminUi(
  page: Page,
  email = manifest.emails.admin,
  password = manifest.password,
  totpSecret = manifest.admin_totp
): Promise<void> {
  await page.goto('/admin-login', { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(2300);
  await page.locator('#admin-identifier').fill(email);
  await page.locator('#password').fill(password);
  await Promise.all([
    page.waitForURL(/\/(login\/2fa|admin\/)/, { timeout: 12000 }).catch(() => {}),
    page.locator('#adminLoginSubmitBtn').click(),
  ]);
  await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});
  if (/\/login\/2fa/.test(page.url()) && totpSecret) {
    let code = generateTotp(totpSecret);
    await page.locator('#totp_code').fill(code);
    await page.locator('form[action*="/login/2fa"] button[type="submit"]').click();
    await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});
    if (/\/login\/2fa/.test(page.url())) {
      // Clock boundary tolerance: retry adjacent slice if near 30s tick
      code = generateTotp(totpSecret, 30, 1);
      await page.locator('#totp_code').fill(code);
      await page.locator('form[action*="/login/2fa"] button[type="submit"]').click();
      await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});
    }
  }
  await page.waitForURL(/\/admin\//, { timeout: 15000 });
}

async function loginStandardUserUi(page: Page, email: string, password = manifest.password): Promise<void> {
  await page.goto('/login', { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(2300);
  const captchaBox = page.locator('#captcha-checkbox');
  if ((await captchaBox.count()) > 0 && (await captchaBox.first().isVisible())) {
    await captchaBox.first().click();
    await page.waitForTimeout(300);
  }
  await page.locator('#login-identifier, input[name="identifier"]').first().fill(email);
  await page.locator('#password, input[name="password"]').first().fill(password);
  await Promise.all([
    page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
    page.locator('button[type="submit"]').first().click(),
  ]);
}

function cleanupF11EntitiesPhp(): void {
  runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();
$uStmt = $db->query("SELECT id FROM users WHERE email LIKE 'f11_%'");
$uids = $uStmt ? $uStmt->fetchAll(PDO::FETCH_COLUMN) : [];
$cStmt = $db->query("SELECT id FROM companies WHERE slug LIKE 'f11-%' OR name LIKE 'F11 %'");
$cids = $cStmt ? $cStmt->fetchAll(PDO::FETCH_COLUMN) : [];

if (!empty($uids)) {
    $ph = implode(',', array_fill(0, count($uids), '?'));
    foreach ([
        "DELETE FROM fraud_reports WHERE reporter_id IN ($ph) OR reported_user_id IN ($ph)",
        "DELETE FROM ad_bookings WHERE user_id IN ($ph)",
        "DELETE FROM job_applications WHERE jobseeker_id IN ($ph)",
        "DELETE FROM jobs WHERE recruiter_id IN ($ph)",
        "DELETE FROM notifications WHERE user_id IN ($ph)",
        "DELETE FROM activity_log WHERE user_id IN ($ph) OR (entity_type = 'user' AND entity_id IN ($ph))",
        "DELETE FROM recruiter_profiles WHERE user_id IN ($ph)",
        "DELETE FROM jobseeker_profiles WHERE user_id IN ($ph)",
        "DELETE FROM password_resets WHERE email LIKE 'f11_%'",
    ] as $sql) {
        try {
            $cnt = substr_count($sql, '($ph)');
            $bind = [];
            for ($i = 0; $i < $cnt; $i++) { $bind = array_merge($bind, $uids); }
            $stmt = $db->prepare($sql);
            $stmt->execute($bind ?: $uids);
        } catch (\\Throwable $e) {}
    }
}
if (!empty($cids)) {
    $ph = implode(',', array_fill(0, count($cids), '?'));
    foreach ([
        "DELETE FROM fraud_reports WHERE reported_company_id IN ($ph)",
        "DELETE FROM jobs WHERE company_id IN ($ph)",
        "DELETE FROM activity_log WHERE entity_type = 'company' AND entity_id IN ($ph)",
        "DELETE FROM companies WHERE id IN ($ph)",
    ] as $sql) {
        try {
            $stmt = $db->prepare($sql);
            $stmt->execute($cids);
        } catch (\\Throwable $e) {}
    }
}
if (!empty($uids)) {
    $ph = implode(',', array_fill(0, count($uids), '?'));
    $db->prepare("DELETE FROM users WHERE id IN ($ph)")->execute($uids);
}
echo 'cleaned';
`);
}

function writePrivateDoc(folder: 'owner' | 'company', filename: string): string {
  const dir = path.join(ROOT_DIR, 'writable', 'uploads', 'documents', folder);
  fs.mkdirSync(dir, { recursive: true });
  const abs = path.join(dir, filename);
  fs.writeFileSync(abs, TINY_PNG_BUFFER);
  return `${folder}/${filename}`;
}

test.describe('Flow F11 — Admin Users, Governance, Companies, KYC & Fraud', () => {
  test.beforeAll(() => {
    cleanupF11EntitiesPhp();
  });

  test.afterAll(() => {
    cleanupF11EntitiesPhp();
  });

  test('1. Admin Users KPIs, filters, Create User validation/409, one-time credentials & sub-admin guard', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(240000);
    const uniq = `${Date.now()}${Math.floor(Math.random() * 90 + 10)}`;
    const seekerEmail = `f11_created_${uniq}@example.test`;
    const seekerMob = `97${uniq.slice(-8)}`;
    const modAdminEmail = `f11_modadmin_${uniq}@example.test`;
    const modAdminMob = `96${uniq.slice(-8)}`;

    // Seed a moderator-tier sub-admin to test privilege boundary cleanly
    runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
require_once 'app/Core/Crypto.php';
require_once 'app/Core/Model.php';
require_once 'app/Models/User.php';
$um = new User();
$um->create([
    'full_name' => 'F11 Moderator Admin',
    'email' => '${modAdminEmail}',
    'mobile' => '${modAdminMob}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'admin',
    'admin_tier' => 'moderator',
    'status' => 'active',
    'email_verified' => 1,
    'mobile_verified' => 1,
    'two_factor_enabled' => 1,
    'two_factor_secret' => '${manifest.admin_totp}',
]);
`);

    const ctx = await browser.newContext({ baseURL: baseURL || 'http://localhost:8000', ignoreHTTPSErrors: true });
    ctx.setDefaultTimeout(15000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await loginAdminUi(page);
      await page.goto('/admin/users', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('#adminUsersKpiGrid')).toBeVisible();

      // KPI filter & search verification
      await page.locator('#adminUsersKpiGrid a[href*="role=recruiter"]').click();
      await page.waitForURL(/\/admin\/users\?role=recruiter/);
      await page.locator('#filterSearch').fill(manifest.emails.recruiter_approved);
      await page.locator('form.users-filter-grid button[type="submit"]').click();
      await expect(page.locator('table tbody')).toContainText(manifest.emails.recruiter_approved);

      // Clear filter
      await page.locator('form.users-filter-grid a:has-text("Clear")').click();
      await page.waitForURL(/\/admin\/users$/);

      // Open Create User modal + Escape close check
      await page.locator('#btnOpenCreateUserModal').click();
      await expect(page.locator('#createUserModal')).toBeVisible({ timeout: 6000 });
      await page.keyboard.press('Escape');
      if (SHOT_PHASE === 'after') {
        await expect(page.locator('#createUserModal')).toBeHidden();
      }
      if (await page.locator('#createUserModal').isHidden()) {
        await page.locator('#btnOpenCreateUserModal').click();
      }
      await expect(page.locator('#createUserModal')).toBeVisible();

      // Failure Path 1.1: Weak/self-name password or mismatched confirm rejected with 422
      await page.locator('#createFullName').fill('F11 Validation Test');
      await page.locator('#createEmail').fill(`f11_badpw_${uniq}@example.test`);
      await page.locator('#createMobile').fill(`95${uniq.slice(-8)}`);
      await page.locator('#createPassword').fill('ValidPass#2026');
      await page.locator('#createConfirmPassword').fill('MismatchPass#2026');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#createUserForm button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).toContainText(/match|Confirm Password/i);

      // Failure Path 1.2: Duplicate email rejected (409 -> error flash)
      await page.locator('#btnOpenCreateUserModal').click();
      await page.locator('#createFullName').fill('F11 Duplicate User');
      await page.locator('#createEmail').fill(manifest.emails.seeker);
      await page.locator('#createMobile').fill(`94${uniq.slice(-8)}`);
      await page.locator('#createAutoGenPass').check();
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#createUserForm button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).toContainText(/already exists/i);

      // Happy Path 1.3: Create JobSeeker with auto_generate_password -> redirect + one-time banner visible once -> disappears on reload!
      await page.locator('#btnOpenCreateUserModal').click();
      await page.locator('#createFullName').fill('F11 Created Candidate');
      await page.locator('#createEmail').fill(seekerEmail);
      await page.locator('#createMobile').fill(seekerMob);
      await selectDropdown(page.locator('#createRole'), 'jobseeker');
      await page.locator('#createJobTitle').fill('QA Systems Analyst');
      if (!(await page.locator('#createAutoGenPass').isChecked())) {
        await page.locator('#createAutoGenPass').check();
      }
      await Promise.all([
        page.waitForURL(/\/admin\/users\/\d+/, { timeout: 15000 }),
        page.locator('#createUserForm button[type="submit"]').click(),
      ]);
      await expect(page.locator('#oneTimeCredentialsCard')).toBeVisible();
      await expect(page.locator('#oneTimePassValue')).not.toBeEmpty();
      const generatedPw = (await page.locator('#oneTimePassValue').innerText()).trim();
      expect(generatedPw.length).toBeGreaterThanOrEqual(12);

      // Reload MUST clear one-time credentials card automatically
      await page.reload({ waitUntil: 'domcontentloaded' });
      await expect(page.locator('#oneTimeCredentialsCard')).toHaveCount(0);

      // Moderator sub-admin CANNOT create an admin account (403)
      const modCtx = await browser.newContext({ baseURL: baseURL || 'http://localhost:8000', ignoreHTTPSErrors: true });
      const modPage = await modCtx.newPage();
      try {
        await loginAdminUi(modPage, modAdminEmail, manifest.password, manifest.admin_totp);
        await modPage.goto('/admin/users', { waitUntil: 'domcontentloaded' });
        await expect(modPage.locator('#createRole option[value="admin"]')).toHaveCount(0);
        const modCsrf = await getCsrfToken(modPage);
        const escRes = await modCtx.request.post('/admin/users/create', {
          headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': modCsrf },
          form: {
            csrf_token: modCsrf,
            full_name: 'F11 Forbidden Admin',
            email: `f11_esc_${uniq}@example.test`,
            mobile: `93${uniq.slice(-8)}`,
            role: 'admin',
            status: 'active',
            auto_generate_password: '1',
          },
        });
        expect(escRes.status()).toBe(403);
      } finally {
        await modCtx.close();
      }

      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });

  test('2. User detail edit, password reset, verify, disable 2FA, suspend cascade (Rule #16), bulk, soft delete/restore & governance', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(240000);
    const uniq = `${Date.now()}${Math.floor(Math.random() * 90 + 10)}`;
    const recEmail = `f11_rec_life_${uniq}@example.test`;
    const bulk1Email = `f11_bulk1_${uniq}@example.test`;
    const bulk2Email = `f11_bulk2_${uniq}@example.test`;
    const finAdminEmail = `f11_finadmin_${uniq}@example.test`;
    const base = baseURL || 'http://localhost:8000';

    const seededJson = runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
require_once 'app/Core/Crypto.php';
require_once 'app/Core/Model.php';
require_once 'app/Models/User.php';
$db = getDB();
$um = new User();
$recId = $um->create([
    'full_name' => 'F11 Lifecycle Recruiter',
    'email' => '${recEmail}',
    'mobile' => '91${uniq.slice(-8)}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'recruiter',
    'status' => 'active',
    'email_verified' => 0,
    'mobile_verified' => 0,
    'two_factor_enabled' => 1,
    'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
]);
$db->prepare("INSERT INTO companies (name, slug, status, is_active, is_verified, verified_at) VALUES ('F11 Cascade Corp', 'f11-cascade-corp-${uniq}', 'active', 1, 1, NOW())")->execute();
$compId = (int)$db->lastInsertId();
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, owner_document_status, account_type) VALUES (?, ?, 'approved', 'company')")->execute([$recId, $compId]);
$db->prepare("INSERT INTO jobs (recruiter_id, company_id, title, slug, status, deadline) VALUES (?, ?, 'F11 Cascade Active Job', 'f11-cascade-job-${uniq}', 'active', DATE_ADD(CURDATE(), INTERVAL 10 DAY))")->execute([$recId, $compId]);
$jobId = (int)$db->lastInsertId();
// Ensure an ad package exists or reuse first
$pkgId = (int)$db->query("SELECT id FROM ad_packages ORDER BY id ASC LIMIT 1")->fetchColumn();
$plId = (int)$db->query("SELECT id FROM ad_placements ORDER BY id ASC LIMIT 1")->fetchColumn();
if ($pkgId > 0 && $plId > 0) {
    $db->prepare("INSERT INTO ad_bookings (booking_reference, user_id, placement_id, package_id, campaign_name, campaign_objective, ad_type, promoted_type, promoted_id, status, price_paid, gst_amount, total_amount, start_date, end_date) VALUES ('AD-F11-2-${uniq}', ?, ?, ?, 'F11 Cascade Campaign', 'applications', 'sponsored_job', 'job', ?, 'active', 500, 90, 590, NOW(), DATE_ADD(NOW(), INTERVAL 7 DAY))")->execute([$recId, $plId, $pkgId, $jobId]);
}

$b1Id = $um->create([
    'full_name' => 'F11 Bulk Candidate One',
    'email' => '${bulk1Email}',
    'mobile' => '90${uniq.slice(-8)}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'jobseeker',
    'status' => 'active',
    'email_verified' => 1,
    'mobile_verified' => 1,
]);
$b2Id = $um->create([
    'full_name' => 'F11 Bulk Candidate Two',
    'email' => '${bulk2Email}',
    'mobile' => '89${uniq.slice(-8)}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'jobseeker',
    'status' => 'active',
    'email_verified' => 1,
    'mobile_verified' => 1,
]);
$finId = $um->create([
    'full_name' => 'F11 Scoped SubAdmin',
    'email' => '${finAdminEmail}',
    'mobile' => '88${uniq.slice(-8)}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'admin',
    'admin_tier' => 'super_admin',
    'status' => 'active',
    'email_verified' => 1,
    'mobile_verified' => 1,
    'two_factor_enabled' => 1,
    'two_factor_secret' => '${manifest.admin_totp}',
]);
echo json_encode(['recId' => $recId, 'compId' => $compId, 'jobId' => $jobId, 'b1Id' => $b1Id, 'b2Id' => $b2Id, 'finId' => $finId]);
`);
    const ids = JSON.parse(seededJson) as { recId: number; compId: number; jobId: number; b1Id: number; b2Id: number; finId: number };

    // Log recruiter in first (pre-suspension) to verify live session invalidation when admin suspends (Rule #16)
    const recCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    recCtx.setDefaultTimeout(15000);
    const recPage = await recCtx.newPage();
    // Temporarily verify rec can reach /login/2fa and bypass 2FA after admin disables 2FA
    await loginStandardUserUi(recPage, recEmail, manifest.password);
    // Log in with 2FA TOTP so recruiter has an active live session!
    if (/\/login\/2fa/.test(recPage.url())) {
      await recPage.locator('#totp_code').fill(generateTotp('JBSWY3DPEHPK3PXP'));
      await Promise.all([
        recPage.waitForLoadState('networkidle').catch(() => {}),
        recPage.locator('form[action*="/login/2fa"] button[type="submit"]').click(),
      ]);
    }
    await recPage.goto('/recruiter/dashboard', { waitUntil: 'domcontentloaded' });
    await expect(recPage).toHaveURL(/\/recruiter\/dashboard/);

    const admCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    admCtx.setDefaultTimeout(15000);
    const page = await admCtx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await loginAdminUi(page);
      await page.goto(`/admin/users/${ids.recId}`, { waitUntil: 'domcontentloaded' });
      await expect(page.locator('#editUserDetailsForm')).toBeVisible();

      // 2.1 Verify Email & Mobile + Emergency 2FA Reset
      await page.locator(`form[action*="/admin/users/verify/${ids.recId}"] button[type="submit"]`).click();
      await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});
      await page.locator(`form[action*="/admin/users/disable-2fa/${ids.recId}"] button[type="submit"]`).click();
      await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});

      const verAnd2fa = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$row = getDB()->query("SELECT email_verified, mobile_verified, two_factor_enabled FROM users WHERE id = ${ids.recId}")->fetch(PDO::FETCH_ASSOC);
echo json_encode($row);
`));
      expect(Number(verAnd2fa.email_verified)).toBe(1);
      expect(Number(verAnd2fa.mobile_verified)).toBe(1);
      expect(Number(verAnd2fa.two_factor_enabled)).toBe(0);

      // 2.2 Failure Path: Update details with duplicate email -> 409 / error flash
      await page.locator('#editEmail').fill(manifest.emails.seeker);
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#editUserDetailsForm button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).toContainText(/already owns email/i);
      // Restore email input and update bio cleanly
      await page.locator('#editEmail').fill(recEmail);
      await page.locator('#editBio').fill('F11 verified recruiter bio update.');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#editUserDetailsForm button[type="submit"]').click(),
      ]);
      await expect(page.locator('#editBio')).toHaveValue('F11 verified recruiter bio update.');

      // 2.3 Suspend recruiter via Edit Details & verify Rule #16 Cascade
      await selectDropdown(page.locator('#statusSelect'), 'suspended');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#editUserDetailsForm button[type="submit"]').click(),
      ]);

      const cascadeState = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();
$u = $db->query("SELECT status, session_version FROM users WHERE id = ${ids.recId}")->fetch(PDO::FETCH_ASSOC);
$j = $db->query("SELECT status FROM jobs WHERE id = ${ids.jobId}")->fetchColumn();
$ad = $db->query("SELECT status FROM ad_bookings WHERE promoted_type = 'job' AND promoted_id = ${ids.jobId} ORDER BY id DESC LIMIT 1")->fetchColumn();
echo json_encode(['user' => $u, 'job' => $j, 'ad' => $ad]);
`));
      expect(cascadeState.user.status).toBe('suspended');
      expect(Number(cascadeState.user.session_version)).toBeGreaterThanOrEqual(2);
      expect(['paused', 'removed']).toContain(cascadeState.job);
      if (cascadeState.ad) {
        expect(['cancelled', 'paused', 'rejected_refunded']).toContain(cascadeState.ad);
      }

      // Verify existing recruiter browser session was invalidated immediately!
      await recPage.goto('/recruiter/dashboard', { waitUntil: 'domcontentloaded' });
      await expect(recPage).toHaveURL(/\/login/);

      // 2.4 Failure Path: Permanent Delete with wrong confirmation email rejected (422)
      await page.locator('details summary:has-text("Permanent Deletion")').click();
      await page.locator('#confirmPermanentEmail').fill('wrong-email@example.test');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('form[action*="/admin/users/delete/"] input[value="permanent"]').locator('..').locator('button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).toContainText(/exact email address/i);

      // 2.5 Soft-Delete + Restore lifecycle via Danger Zone
      await Promise.all([
        page.waitForURL(/\/admin\/users/, { timeout: 15000 }),
        page.locator('form[action*="/admin/users/delete/"] input[value="soft"]').locator('..').locator('button[type="submit"]').click(),
      ]);
      // Deleted user hidden from default /admin/users, visible in ?status=deleted
      await page.goto(`/admin/users?search=${encodeURIComponent(recEmail)}`, { waitUntil: 'domcontentloaded' });
      if ((await page.locator('table tbody').count()) > 0) {
        await expect(page.locator('table tbody')).not.toContainText(recEmail);
      } else {
        await expect(page.locator('body')).toContainText(/no users found/i);
      }
      await page.goto(`/admin/users?status=deleted&search=${encodeURIComponent(recEmail)}`, { waitUntil: 'domcontentloaded' });
      await expect(page.locator('table tbody')).toContainText(recEmail);
      // Restore user directly from ?status=deleted table
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator(`form[action*="/admin/users/restore/${ids.recId}"] button[type="submit"]`).click(),
      ]);
      await expect(page.locator('body')).toContainText(/restored/i);

      // 2.6 Bulk suspend on Bulk1 & Bulk2 via /admin/users UI (confirm modal)
      await page.goto('/admin/users?search=F11+Bulk+Candidate', { waitUntil: 'domcontentloaded' });
      await page.locator(`.user-row-checkbox[value="${ids.b1Id}"]`).check();
      await page.locator(`.user-row-checkbox[value="${ids.b2Id}"]`).check();
      await expect(page.locator('#bulkUsersForm')).toBeVisible();
      await selectDropdown(page.locator('#bulkActionSelect'), 'suspend');
      await page.locator('#btnApplyBulkAction').click();
      await expect(page.locator('#bulkConfirmModal')).toBeVisible();
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#btnProceedBulkConfirm').click(),
      ]);
      await expect(page.locator('body')).toContainText(/Bulk action completed: 2/i);

      // 2.7 Governance Tier update: switch f11_finadmin -> finance_admin & verify /admin/users returns 403!
      await page.goto(`/admin/users/${ids.finId}`, { waitUntil: 'domcontentloaded' });
      await selectDropdown(page.locator('#adminTierSelect'), 'finance_admin');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#userGovernanceForm button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).toContainText(/governance|sidebar visibility updated/i);

      const finCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      const finPage = await finCtx.newPage();
      try {
        await loginAdminUi(finPage, finAdminEmail, manifest.password, manifest.admin_totp);
        const deniedRes = await finCtx.request.get('/admin/users', { maxRedirects: 0 });
        expect([302, 403]).toContain(deniedRes.status());
      } finally {
        await finCtx.close();
      }

      // 2.8 Self-downgrade / Self-lockout guard check on Super Admin's own detail page
      const superId = Number(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
echo getDB()->query("SELECT id FROM users WHERE LOWER(email) = '${manifest.emails.admin}'")->fetchColumn();
`));
      const adminCsrf = await getCsrfToken(page);
      const selfSuspendRes = await admCtx.request.post('/admin/users/status', {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': adminCsrf },
        form: { csrf_token: adminCsrf, user_id: String(superId), status: 'suspended', role: 'admin' },
      });
      expect([400, 403]).toContain(selfSuspendRes.status());

      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await recCtx.close();
      await admCtx.close();
    }
  });

  test('3. Admin Companies & KYC Verification Center (Rule #15/#18, Audit Trail, Edit Status BUG-F11-01, Modal A11y BUG-F11-02)', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(240000);
    const uniq = `${Date.now()}${Math.floor(Math.random() * 90 + 10)}`;
    const kycRec1Email = `f11_kyc1_${uniq}@example.test`;
    const kycRec2Email = `f11_kyc2_${uniq}@example.test`;
    const delRecEmail = `f11_delrec_${uniq}@example.test`;
    const candEmail = `f11_appcand_${uniq}@example.test`;

    const ownerFile = `f11_owner_${uniq}.png`;
    const compFile = `f11_comp_${uniq}.png`;
    const ownerRel = writePrivateDoc('owner', ownerFile);
    const compRel = writePrivateDoc('company', compFile);

    const seededJson = runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
require_once 'app/Core/Crypto.php';
require_once 'app/Core/Model.php';
require_once 'app/Models/User.php';
$db = getDB();
$um = new User();

// Recruiter 1: Pending owner doc with real uploaded owner PNG + active company
$r1 = $um->create([
    'full_name' => 'F11 Owner Pending',
    'email' => '${kycRec1Email}',
    'mobile' => '87${uniq.slice(-8)}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'recruiter',
    'status' => 'pending',
    'email_verified' => 1,
    'mobile_verified' => 1,
]);
$db->prepare("INSERT INTO companies (name, slug, city, state, country, status, is_active, is_verified, company_document_status) VALUES ('F11 Owner Pending Labs', 'f11-owner-pending-${uniq}', 'Pune', 'Maharashtra', 'India', 'active', 1, 0, 'not_submitted')")->execute();
$c1 = (int)$db->lastInsertId();
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, owner_document_path, owner_document_status, account_type) VALUES (?, ?, '${ownerRel}', 'pending', 'company')")->execute([$r1, $c1]);

// Recruiter 2: Approved owner, pending company document + active job + active ad (to test reject cascade + BUG-F11-01 log visibility)
$r2 = $um->create([
    'full_name' => 'F11 Company Doc Pending',
    'email' => '${kycRec2Email}',
    'mobile' => '86${uniq.slice(-8)}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'recruiter',
    'status' => 'active',
    'email_verified' => 1,
    'mobile_verified' => 1,
]);
$db->prepare("INSERT INTO companies (name, slug, city, state, country, status, is_active, is_verified, company_document_path, company_document_status) VALUES ('F11 Company Doc Corp', 'f11-comp-doc-${uniq}', 'Mumbai', 'Maharashtra', 'India', 'active', 1, 0, '${compRel}', 'pending')")->execute();
$c2 = (int)$db->lastInsertId();
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, owner_document_status, account_type) VALUES (?, ?, 'approved', 'company')")->execute([$r2, $c2]);
$db->prepare("INSERT INTO jobs (recruiter_id, company_id, title, slug, status, deadline) VALUES (?, ?, 'F11 CompDoc Active Job', 'f11-compdoc-job-${uniq}', 'active', DATE_ADD(CURDATE(), INTERVAL 10 DAY))")->execute([$r2, $c2]);
$j2 = (int)$db->lastInsertId();

// Recruiter 3 + Company with job application (to verify soft-archive keeps applicant data & hides public jobs)
$r3 = $um->create([
    'full_name' => 'F11 Archive Owner',
    'email' => '${delRecEmail}',
    'mobile' => '85${uniq.slice(-8)}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'recruiter',
    'status' => 'active',
    'email_verified' => 1,
    'mobile_verified' => 1,
]);
$db->prepare("INSERT INTO companies (name, slug, city, state, country, status, is_active, is_verified) VALUES ('F11 Archive Target Co', 'f11-archive-co-${uniq}', 'Pune', 'Maharashtra', 'India', 'active', 1, 1)")->execute();
$c3 = (int)$db->lastInsertId();
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, owner_document_status, account_type) VALUES (?, ?, 'approved', 'company')")->execute([$r3, $c3]);
$db->prepare("INSERT INTO jobs (recruiter_id, company_id, title, slug, status, deadline) VALUES (?, ?, 'F11 Archive Job', 'f11-archive-job-${uniq}', 'active', DATE_ADD(CURDATE(), INTERVAL 10 DAY))")->execute([$r3, $c3]);
$j3 = (int)$db->lastInsertId();

$candId = $um->create([
    'full_name' => 'F11 Archive Applicant',
    'email' => '${candEmail}',
    'mobile' => '84${uniq.slice(-8)}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'jobseeker',
    'status' => 'active',
    'email_verified' => 1,
    'mobile_verified' => 1,
]);
$db->prepare("INSERT INTO jobseeker_profiles (user_id, profile_headline) VALUES (?, 'Applicant')")->execute([$candId]);
$db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, status, applied_at) VALUES (?, ?, 'applied', NOW())")->execute([$j3, $candId]);

echo json_encode(['r1' => $r1, 'c1' => $c1, 'r2' => $r2, 'c2' => $c2, 'j2' => $j2, 'r3' => $r3, 'c3' => $c3, 'j3' => $j3, 'candId' => $candId]);
`);
    const ids = JSON.parse(seededJson) as Record<string, number>;

    const base = baseURL || 'http://localhost:8000';
    const admCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    admCtx.setDefaultTimeout(15000);
    const page = await admCtx.newPage();
    const mon = attachRuntimeMonitors(page);
    const nativeDialogs: string[] = [];
    page.on('dialog', async (d) => {
      nativeDialogs.push(d.message());
      await d.dismiss();
    });

    try {
      await loginAdminUi(page);
      await page.goto('/admin/companies?status=all&per_page=100', { waitUntil: 'domcontentloaded' });
      await expect(page.locator(`#row-recruiter-${ids.r1}`)).toBeVisible();
      await expect(page.locator(`#row-recruiter-${ids.r2}`)).toBeVisible();

      // 3.1 Review Recruiter 1 Owner Doc -> Request Changes -> verify notes & notification (Rule #15/#18)
      await page.locator(`#row-recruiter-${ids.r1} button:has-text("Review")`).first().click();
      await expect(page.locator('#reviewDocModal')).toBeVisible();
      if (SHOT_PHASE === 'after') {
        await expect(page.locator('#reviewDocModal')).toHaveAttribute('role', 'dialog');
        await expect(page.locator('#reviewDocModal')).toHaveAttribute('aria-modal', 'true');
      }

      // Apply preset & submit Request Changes
      await selectDropdown(page.locator('#presetTemplates'), 'blurry');
      await expect(page.locator('#reviewNotes')).toHaveValue(/blurry/i);
      await page.locator('#btnRequestChangesAction').click();
      await page.waitForTimeout(800);
      if (SHOT_PHASE === 'after') {
        expect(nativeDialogs).toEqual([]);
      }

      const r1Changes = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();
$rp = $db->query("SELECT owner_document_status, owner_document_notes FROM recruiter_profiles WHERE user_id = ${ids.r1}")->fetch(PDO::FETCH_ASSOC);
$notif = $db->query("SELECT COUNT(*) FROM notifications WHERE user_id = ${ids.r1}")->fetchColumn();
echo json_encode(['rp' => $rp, 'notif' => (int)$notif]);
`));
      expect(r1Changes.rp.owner_document_status).toBe('changes_requested');
      expect(r1Changes.rp.owner_document_notes).toMatch(/blurry/i);
      expect(r1Changes.notif).toBeGreaterThanOrEqual(1);

      // Reset r1 back to pending and Approve via Review Modal
      runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
getDB()->prepare("UPDATE recruiter_profiles SET owner_document_status = 'pending' WHERE user_id = ?")->execute([${ids.r1}]);
`);
      await page.reload({ waitUntil: 'domcontentloaded' });
      await page.locator(`#row-recruiter-${ids.r1} button:has-text("Review")`).first().click();
      await expect(page.locator('#reviewDocModal')).toBeVisible();
      await page.locator('#approveForm button[type="submit"]').click();
      await page.waitForTimeout(800);

      const r1Approved = runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();
echo $db->query("SELECT CONCAT(u.status, ':', rp.owner_document_status) FROM users u JOIN recruiter_profiles rp ON rp.user_id = u.id WHERE u.id = ${ids.r1}")->fetchColumn();
`);
      expect(r1Approved).toBe('active:approved');

      // 3.2 Failure Path: Repeat verify on already-approved r1 returns JSON error cleanly without crashing or native alert!
      const csrfComp = await getCsrfToken(page);
      const dupAppRes = await admCtx.request.post(`/admin/recruiter/approve/${ids.r1}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfComp },
        form: { csrf_token: csrfComp },
      });
      expect(dupAppRes.status()).toBe(400);
      const dupJson = await dupAppRes.json();
      expect(dupJson.success).toBe(false);

      // 3.3 Reject Recruiter 2 Company Document -> verifies paused job cascade + BUG-F11-01 Audit Trail visibility
      await page.reload({ waitUntil: 'domcontentloaded' });
      const r2CompReview = page.locator(`#row-recruiter-${ids.r2} button[data-csp-arg0="company"]`);
      await r2CompReview.click();
      await expect(page.locator('#reviewDocModal')).toBeVisible();
      await page.locator('#reviewNotes').fill('F11 Rejection: Expired GST certificate');
      await page.locator('#btnRejectAction').click();
      await page.waitForTimeout(800);

      const c2RejState = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();
$c = $db->query("SELECT company_document_status, company_document_notes, is_verified FROM companies WHERE id = ${ids.c2}")->fetch(PDO::FETCH_ASSOC);
$j = $db->query("SELECT status FROM jobs WHERE id = ${ids.j2}")->fetchColumn();
echo json_encode(['company' => $c, 'jobStatus' => $j]);
`));
      expect(c2RejState.company.company_document_status).toBe('rejected');
      expect(c2RejState.company.company_document_notes).toContain('Expired GST');
      expect(Number(c2RejState.company.is_verified)).toBe(0);
      expect(c2RejState.jobStatus).toBe('paused');

      // Audit Trail (?status=log) MUST show company_rejected alongside recruiter_approved (BUG-F11-01)
      await page.goto('/admin/companies?status=log', { waitUntil: 'domcontentloaded' });
      if (SHOT_PHASE === 'after') {
        await expect(page.locator('body')).toContainText(`#${ids.c2} (company)`);
      }

      // 3.4 BUG-F11-01 Check: Edit Company Modal uses company status ('active'/'inactive'/'pending', NEVER invalid 'suspended'!)
      // Reset r1 status to 'pending' while company c1 stays 'active'
      runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
getDB()->prepare("UPDATE users SET status = 'pending' WHERE id = ?")->execute([${ids.r1}]);
`);
      await page.goto('/admin/companies?status=all&per_page=100', { waitUntil: 'domcontentloaded' });
      await page.locator(`#row-recruiter-${ids.r1} button[title="Edit Company Details"]`).click();
      await expect(page.locator('#editCompanyModal')).toBeVisible();
      if (SHOT_PHASE === 'after') {
        await expect(page.locator('#editCompStatus')).toHaveValue('active');
        await expect(page.locator('#editCompStatus option[value="suspended"]')).toHaveCount(0);
        await expect(page.locator('#editCompStatus option[value="inactive"]')).toHaveCount(1);
      }
      await page.locator('#editCompName').fill('F11 Owner Pending Labs Updated');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#editCompanyForm button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).toContainText('F11 Owner Pending Labs Updated');
      const updatedC1Status = runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
echo getDB()->query("SELECT status FROM companies WHERE id = ${ids.c1}")->fetchColumn();
`);
      if (SHOT_PHASE === 'after') {
        expect(updatedC1Status).toBe('active');
      }

      // 3.5 Delete Company c3 via #nexhireConfirmModal -> archives company & job while preserving job_applications!
      await page.locator(`#row-recruiter-${ids.r3} form[action*="/admin/companies/delete/${ids.c3}"] button[type="submit"]`).click();
      const confirmOk = page.locator('#nexhireConfirmSubmitBtn');
      await expect(confirmOk).toBeVisible();
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        confirmOk.click(),
      ]);
      const delCheck = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();
$compDeleted = $db->query("SELECT deleted_at FROM companies WHERE id = ${ids.c3}")->fetchColumn();
$jobStatus = $db->query("SELECT status FROM jobs WHERE id = ${ids.j3}")->fetchColumn();
$appCount = (int)$db->query("SELECT COUNT(*) FROM job_applications WHERE job_id = ${ids.j3}")->fetchColumn();
echo json_encode(['compDeleted' => !empty($compDeleted), 'jobStatus' => $jobStatus, 'appCount' => $appCount]);
`));
      expect(delCheck.compDeleted).toBe(true);
      expect(delCheck.jobStatus).toBe('removed');
      expect(delCheck.appCount).toBe(1);

      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      try { fs.unlinkSync(path.join(ROOT_DIR, 'writable', 'uploads', 'documents', 'owner', ownerFile)); } catch {}
      try { fs.unlinkSync(path.join(ROOT_DIR, 'writable', 'uploads', 'documents', 'company', compFile)); } catch {}
      await admCtx.close();
    }
  });

  test('4. Admin Fraud Reports, enforcement cascade (Rule #16 user & company scopes), cross-role RBAC & CSRF 419', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(240000);
    const uniq = `${Date.now()}${Math.floor(Math.random() * 90 + 10)}`;
    const fRec1Email = `f11_frec1_${uniq}@example.test`;
    const fRec2Email = `f11_frec2_${uniq}@example.test`;
    const fCandEmail = `f11_fcand_${uniq}@example.test`;
    const base = baseURL || 'http://localhost:8000';

    const seededJson = runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
require_once 'app/Core/Crypto.php';
require_once 'app/Core/Model.php';
require_once 'app/Models/User.php';
$db = getDB();
$um = new User();

$candId = $um->create([
    'full_name' => 'F11 Fraud Reporter',
    'email' => '${fCandEmail}',
    'mobile' => '83${uniq.slice(-8)}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'jobseeker',
    'status' => 'active',
    'email_verified' => 1,
    'mobile_verified' => 1,
]);

// Target 1: Company scope (company + job + application + ad)
$r1 = $um->create([
    'full_name' => 'F11 Scam Employer',
    'email' => '${fRec1Email}',
    'mobile' => '82${uniq.slice(-8)}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'recruiter',
    'status' => 'active',
    'email_verified' => 1,
    'mobile_verified' => 1,
]);
$db->prepare("INSERT INTO companies (name, slug, status, is_active, is_verified) VALUES ('F11 Scam Corp', 'f11-scam-corp-${uniq}', 'active', 1, 1)")->execute();
$c1 = (int)$db->lastInsertId();
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, owner_document_status, account_type) VALUES (?, ?, 'approved', 'company')")->execute([$r1, $c1]);
$db->prepare("INSERT INTO jobs (recruiter_id, company_id, title, slug, status, deadline) VALUES (?, ?, 'F11 Fake Fee Job', 'f11-scam-job-${uniq}', 'active', DATE_ADD(CURDATE(), INTERVAL 10 DAY))")->execute([$r1, $c1]);
$j1 = (int)$db->lastInsertId();
$db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, status, applied_at) VALUES (?, ?, 'applied', NOW())")->execute([$j1, $candId]);
$pkgId = (int)$db->query("SELECT id FROM ad_packages ORDER BY id ASC LIMIT 1")->fetchColumn();
$plId = (int)$db->query("SELECT id FROM ad_placements ORDER BY id ASC LIMIT 1")->fetchColumn();
if ($pkgId > 0 && $plId > 0) {
    $db->prepare("INSERT INTO ad_bookings (booking_reference, user_id, placement_id, package_id, campaign_name, campaign_objective, ad_type, promoted_type, promoted_id, status, price_paid, gst_amount, total_amount, start_date, end_date) VALUES ('AD-F11-C-${uniq}', ?, ?, ?, 'F11 Scam Co Campaign', 'applications', 'sponsored_job', 'job', ?, 'active', 500, 90, 590, NOW(), DATE_ADD(NOW(), INTERVAL 7 DAY))")->execute([$r1, $plId, $pkgId, $j1]);
}
$db->prepare("INSERT INTO fraud_reports (report_reference, reporter_id, target_type, target_id, reported_user_id, reported_company_id, reported_job_id, category, description, status) VALUES ('FR-F11-C-${uniq}', ?, 'company', ?, ?, ?, ?, 'money_demand', 'F11 report company scope test', 'open')")->execute([$candId, $c1, $r1, $c1, $j1]);
$rep1Id = (int)$db->lastInsertId();

// Target 2: User scope WITHOUT reported_job_id (tests BUG-F11-03 user-level active job/ad cascade)
$r2 = $um->create([
    'full_name' => 'F11 UserScope Scam',
    'email' => '${fRec2Email}',
    'mobile' => '81${uniq.slice(-8)}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'recruiter',
    'status' => 'active',
    'email_verified' => 1,
    'mobile_verified' => 1,
]);
$db->prepare("INSERT INTO companies (name, slug, status, is_active, is_verified) VALUES ('F11 UserScope Co', 'f11-userscope-co-${uniq}', 'active', 1, 1)")->execute();
$c2 = (int)$db->lastInsertId();
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, owner_document_status, account_type) VALUES (?, ?, 'approved', 'company')")->execute([$r2, $c2]);
$db->prepare("INSERT INTO jobs (recruiter_id, company_id, title, slug, status, deadline) VALUES (?, ?, 'F11 UserScope Active Job', 'f11-userscope-job-${uniq}', 'active', DATE_ADD(CURDATE(), INTERVAL 10 DAY))")->execute([$r2, $c2]);
$j2 = (int)$db->lastInsertId();
if ($pkgId > 0 && $plId > 0) {
    $db->prepare("INSERT INTO ad_bookings (booking_reference, user_id, placement_id, package_id, campaign_name, campaign_objective, ad_type, promoted_type, promoted_id, status, price_paid, gst_amount, total_amount, start_date, end_date) VALUES ('AD-F11-U-${uniq}', ?, ?, ?, 'F11 UserScope Campaign', 'applications', 'sponsored_job', 'job', ?, 'active', 500, 90, 590, NOW(), DATE_ADD(NOW(), INTERVAL 7 DAY))")->execute([$r2, $plId, $pkgId, $j2]);
}
$db->prepare("INSERT INTO fraud_reports (report_reference, reporter_id, target_type, target_id, reported_user_id, reported_company_id, reported_job_id, category, description, status) VALUES ('FR-F11-U-${uniq}', ?, 'user', ?, ?, NULL, NULL, 'harassment', 'F11 report user scope without job_id', 'open')")->execute([$candId, $r2, $r2]);
$rep2Id = (int)$db->lastInsertId();

echo json_encode(['candId' => $candId, 'r1' => $r1, 'c1' => $c1, 'j1' => $j1, 'rep1Id' => $rep1Id, 'r2' => $r2, 'c2' => $c2, 'j2' => $j2, 'rep2Id' => $rep2Id]);
`);
    const ids = JSON.parse(seededJson) as Record<string, number>;

    // Log scam recruiter 1 in first so we verify live session kill upon enforcement
    const scamCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    const scamPage = await scamCtx.newPage();
    await loginStandardUserUi(scamPage, fRec1Email, manifest.password);
    await scamPage.goto('/recruiter/dashboard', { waitUntil: 'domcontentloaded' });
    await expect(scamPage).toHaveURL(/\/recruiter\/dashboard/);

    const admCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    admCtx.setDefaultTimeout(15000);
    const page = await admCtx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await loginAdminUi(page);
      await page.goto('/admin/fraud-reports?status=open&per_page=100', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('body')).toContainText('F11 report company scope test');

      // 4.1 Update Report 1 status -> investigating
      const statusForm1 = page.locator(`form[action*="/admin/fraud-reports/status/${ids.rep1Id}"]`);
      await selectDropdown(statusForm1.locator('select[name="status"]'), 'investigating');
      await statusForm1.locator('input[name="admin_notes"]').fill('Escalated to Trust team');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        statusForm1.locator('button[type="submit"]').click(),
      ]);

      await page.goto('/admin/fraud-reports?status=investigating&per_page=100', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('body')).toContainText('Escalated to Trust team');

      // 4.2 Enforce Report 1: suspend company scope via #nexhireConfirmModal (Rule #16)
      const enfForm1 = page.locator(`form[action*="/admin/fraud-reports/enforce/${ids.rep1Id}"]`);
      await selectDropdown(enfForm1.locator('select[name="action"]'), 'suspend');
      await selectDropdown(enfForm1.locator('select[name="scope"]'), 'company');
      await enfForm1.locator('input[name="admin_notes"]').fill('Confirmed advance-fee scam');
      await enfForm1.locator('button[type="submit"]').click();
      const enfConfirm1 = page.locator('#nexhireConfirmSubmitBtn');
      await expect(enfConfirm1).toBeVisible();
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        enfConfirm1.click(),
      ]);
      await expect(page.locator('body')).toContainText(/suspended|Enforcement action 'suspend' applied/i);

      const postEnf1 = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();
echo json_encode([
  'repStatus' => $db->query("SELECT status FROM fraud_reports WHERE id = ${ids.rep1Id}")->fetchColumn(),
  'userStatus' => $db->query("SELECT status FROM users WHERE id = ${ids.r1}")->fetchColumn(),
  'compActive' => (int)$db->query("SELECT is_active FROM companies WHERE id = ${ids.c1}")->fetchColumn(),
  'jobStatus' => $db->query("SELECT status FROM jobs WHERE id = ${ids.j1}")->fetchColumn(),
  'adStatus' => $db->query("SELECT status FROM ad_bookings WHERE promoted_type = 'job' AND promoted_id = ${ids.j1} ORDER BY id DESC LIMIT 1")->fetchColumn(),
  'candNotifs' => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = ${ids.candId}")->fetchColumn(),
]);
`));
      expect(postEnf1.repStatus).toBe('resolved');
      expect(postEnf1.userStatus).toBe('suspended');
      expect(postEnf1.compActive).toBe(0);
      expect(postEnf1.jobStatus).toBe('removed');
      if (postEnf1.adStatus) expect(postEnf1.adStatus).toBe('cancelled');
      expect(postEnf1.candNotifs).toBeGreaterThanOrEqual(2); // reporter resolved + candidate job removal

      // Live scam recruiter session must be locked out immediately
      await scamPage.goto('/recruiter/dashboard', { waitUntil: 'domcontentloaded' });
      await expect(scamPage).toHaveURL(/\/login/);

      // 4.3 Enforce Report 2: ban user scope WITHOUT reported_job_id -> must ALSO cascade user active jobs & ads (BUG-F11-03)
      await page.goto('/admin/fraud-reports?status=open&per_page=100', { waitUntil: 'domcontentloaded' });
      const enfForm2 = page.locator(`form[action*="/admin/fraud-reports/enforce/${ids.rep2Id}"]`);
      await selectDropdown(enfForm2.locator('select[name="action"]'), 'ban');
      await selectDropdown(enfForm2.locator('select[name="scope"]'), 'user');
      await enfForm2.locator('input[name="admin_notes"]').fill('Repeat offender banned');
      await enfForm2.locator('button[type="submit"]').click();
      const enfConfirm2 = page.locator('#nexhireConfirmSubmitBtn');
      await expect(enfConfirm2).toBeVisible();
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        enfConfirm2.click(),
      ]);

      const postEnf2 = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();
echo json_encode([
  'userStatus' => $db->query("SELECT status FROM users WHERE id = ${ids.r2}")->fetchColumn(),
  'jobStatus' => $db->query("SELECT status FROM jobs WHERE id = ${ids.j2}")->fetchColumn(),
  'adStatus' => $db->query("SELECT status FROM ad_bookings WHERE promoted_type = 'job' AND promoted_id = ${ids.j2} ORDER BY id DESC LIMIT 1")->fetchColumn(),
]);
`));
      expect(postEnf2.userStatus).toBe('banned');
      if (SHOT_PHASE === 'after') {
        expect(['paused', 'removed']).toContain(postEnf2.jobStatus);
        if (postEnf2.adStatus) expect(postEnf2.adStatus).toBe('cancelled');
      }

      // 4.4 Bad CSRF (419) + Invalid Status failure path + Cross-role RBAC (Anonymous -> 302, Seeker/Recruiter -> 403)
      const badCsrfStatus = await admCtx.request.post(`/admin/fraud-reports/enforce/${ids.rep1Id}`, {
        maxRedirects: 0,
        form: { csrf_token: 'invalid_csrf_token_f11', action: 'dismiss' },
      });
      expect(badCsrfStatus.status()).toBe(419);

      const csrfAdm = await getCsrfToken(page);
      const invalidStatusRes = await admCtx.request.post(`/admin/fraud-reports/status/${ids.rep1Id}`, {
        maxRedirects: 0,
        form: { csrf_token: csrfAdm, status: 'nonexistent_status' },
      });
      expect([302, 400, 422]).toContain(invalidStatusRes.status());

      // Anonymous denied
      const anonCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      try {
        for (const p of ['/admin/users', '/admin/companies', '/admin/fraud-reports']) {
          const r = await anonCtx.request.get(p, { maxRedirects: 0 });
          expect(r.status()).toBe(302);
          expect(r.headers()['location'] || '').toContain('/admin-login');
        }
      } finally {
        await anonCtx.close();
      }

      // Seeker denied 403
      const seekCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      const seekPage = await seekCtx.newPage();
      try {
        await loginStandardUserUi(seekPage, manifest.emails.seeker, manifest.password);
        for (const p of ['/admin/users', '/admin/companies', '/admin/fraud-reports']) {
          const r = await seekCtx.request.get(p, { maxRedirects: 0 });
          expect([302, 403]).toContain(r.status());
          if (r.status() === 302) {
            expect(r.headers()['location'] || '').not.toContain('/admin/');
          }
        }
      } finally {
        await seekCtx.close();
      }

      // Recruiter denied 403
      const rCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      const rPage = await rCtx.newPage();
      try {
        await loginStandardUserUi(rPage, manifest.emails.recruiter_approved, manifest.password);
        for (const p of ['/admin/users', '/admin/companies', '/admin/fraud-reports']) {
          const r = await rCtx.request.get(p, { maxRedirects: 0 });
          expect([302, 403]).toContain(r.status());
        }
      } finally {
        await rCtx.close();
      }

      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await scamCtx.close();
      await admCtx.close();
    }
  });

  test('5. Multi-viewport (360..1920px) completeness, Axe AA, touch targets, duplicate IDs, Tab focus & before/after screenshots', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(300000);
    ensureDir(SHOTS_DIR);
    const base = baseURL || 'http://localhost:8000';
    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await loginAdminUi(page);

      const sampleUserId = Number(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
echo getDB()->query("SELECT id FROM users WHERE LOWER(email) = '${manifest.emails.recruiter_approved}' LIMIT 1")->fetchColumn();
`));

      const screens = [
        { key: 'admin_users', path: '/admin/users' },
        { key: 'admin_user_detail', path: `/admin/users/${sampleUserId}` },
        { key: 'admin_companies', path: '/admin/companies?status=all' },
        { key: 'admin_fraud_reports', path: '/admin/fraud-reports' },
        { key: 'admin_companies_log', path: '/admin/companies?status=log' },
      ];

      for (const s of screens) {
        for (const w of VIEWPORTS) {
          const h = w <= 390 ? 844 : w === 768 ? 1024 : 900;
          await page.setViewportSize({ width: w, height: h });
          await page.goto(s.path, { waitUntil: 'domcontentloaded' });
          await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});
          await page.waitForTimeout(150);

          await page.screenshot({ path: path.join(SHOTS_DIR, `${s.key}_${w}.png`), fullPage: false });

          const overflow = await page.evaluate(
            () => document.documentElement.scrollWidth - window.innerWidth
          );
          expect(overflow, `Horizontal overflow on ${s.path} at ${w}px`).toBeLessThanOrEqual(2);

          await assertNoDuplicateHtmlIds(page, `${s.key}@${w}`);

          if (w <= 390) {
            await assertTouchTargetsAtMobile(page, `${s.key}@${w}`);
          }
          if (w === 360 || w === 1366) {
            await assertAxeClean(page, `${s.key}@${w}`);
            await assertKeyboardFocusWorks(page);
          }
        }
      }

      // Verify Companies Review Modal & Edit Modal cleanly at 360px & 1366px
      await page.setViewportSize({ width: 1366, height: 900 });
      await page.goto('/admin/companies?status=all', { waitUntil: 'domcontentloaded' });
      const editBtn = page.locator('button[data-csp-click="openEditCompanyModal"]').first();
      if ((await editBtn.count()) > 0) {
        await editBtn.click();
        await expect(page.locator('#editCompanyModal')).toBeVisible();
        await page.screenshot({ path: path.join(SHOTS_DIR, `admin_companies_edit_modal_1366.png`), fullPage: false });
        await assertAxeClean(page, 'admin_companies_edit_modal@1366');
        await page.keyboard.press('Escape');
        if (SHOT_PHASE === 'after') {
          await expect(page.locator('#editCompanyModal')).toBeHidden();
        }
      }

      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });
});
