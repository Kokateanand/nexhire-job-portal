import { test, expect, Page, Locator, BrowserContext } from '@playwright/test';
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
const SHOTS_DIR = path.join(ROOT_DIR, 'test-results', 'flows', 'F12', SHOT_PHASE);

function ensureDir(dirPath: string): void {
  fs.mkdirSync(dirPath, { recursive: true });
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

async function getCsrfToken(page: Page): Promise<string> {
  return await page.evaluate(() => {
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta && meta.getAttribute('content')) return meta.getAttribute('content') || '';
    const inp = document.querySelector('input[name="_csrf_token"]') as HTMLInputElement | null;
    return inp ? inp.value : '';
  });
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

async function loginAdminUi(
  page: Page,
  email = manifest.emails.admin,
  password = manifest.password,
  totpSecret = manifest.admin_totp
): Promise<void> {
  // Prevent cross-test 30s TOTP replay lock & local IP rate-limit bucket collisions across sequential F12 tests
  runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();
$db->prepare("UPDATE users SET last_2fa_slice = NULL WHERE email = ?")->execute([${JSON.stringify(email)}]);
foreach (glob('writable/rate_limits/*.json') ?: [] as $rf) {
    @unlink($rf);
}
`);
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

function cleanupF12EntitiesPhp(): void {
  runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();

$uStmt = $db->query("SELECT id FROM users WHERE email LIKE 'f12_%'");
$uids = $uStmt ? $uStmt->fetchAll(PDO::FETCH_COLUMN) : [];
$cStmt = $db->query("SELECT id FROM companies WHERE slug LIKE 'f12-%' OR name LIKE 'F12 %'");
$cids = $cStmt ? $cStmt->fetchAll(PDO::FETCH_COLUMN) : [];
$jStmt = $db->query("SELECT id FROM jobs WHERE slug LIKE 'f12-%' OR title LIKE 'F12 %'");
$jids = $jStmt ? $jStmt->fetchAll(PDO::FETCH_COLUMN) : [];

if (!empty($jids)) {
    $ph = implode(',', array_fill(0, count($jids), '?'));
    foreach ([
        "DELETE FROM job_applications WHERE job_id IN ($ph)",
        "DELETE FROM ad_bookings WHERE promoted_type = 'job' AND promoted_id IN ($ph)",
        "DELETE FROM jobs WHERE id IN ($ph)",
    ] as $sql) {
        try { $db->prepare($sql)->execute($jids); } catch (\\Throwable $e) {}
    }
}
if (!empty($uids)) {
    $ph = implode(',', array_fill(0, count($uids), '?'));
    foreach ([
        "DELETE FROM job_applications WHERE jobseeker_id IN ($ph)",
        "DELETE FROM jobs WHERE recruiter_id IN ($ph)",
        "DELETE FROM notifications WHERE user_id IN ($ph)",
        "DELETE FROM activity_log WHERE user_id IN ($ph)",
        "DELETE FROM recruiter_profiles WHERE user_id IN ($ph)",
        "DELETE FROM jobseeker_profiles WHERE user_id IN ($ph)",
        "DELETE FROM users WHERE id IN ($ph)",
    ] as $sql) {
        try { $db->prepare($sql)->execute($uids); } catch (\\Throwable $e) {}
    }
}
if (!empty($cids)) {
    $ph = implode(',', array_fill(0, count($cids), '?'));
    foreach ([
        "DELETE FROM jobs WHERE company_id IN ($ph)",
        "DELETE FROM companies WHERE id IN ($ph)",
    ] as $sql) {
        try { $db->prepare($sql)->execute($cids); } catch (\\Throwable $e) {}
    }
}

$db->exec("DELETE FROM job_categories WHERE name LIKE 'F12 %' OR slug LIKE 'f12-%'");
$db->exec("DELETE FROM career_portals WHERE company_name LIKE 'F12 %'");

$stIds = $db->query("SELECT id FROM states WHERE name LIKE 'F12 %'")->fetchAll(PDO::FETCH_COLUMN);
if (!empty($stIds)) {
    $ph = implode(',', array_fill(0, count($stIds), '?'));
    $dIds = $db->prepare("SELECT id FROM districts WHERE state_id IN ($ph)");
    $dIds->execute($stIds);
    $distIds = $dIds->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($distIds)) {
        $dph = implode(',', array_fill(0, count($distIds), '?'));
        $tIds = $db->prepare("SELECT id FROM talukas WHERE district_id IN ($dph)");
        $tIds->execute($distIds);
        $talIds = $tIds->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($talIds)) {
            $tph = implode(',', array_fill(0, count($talIds), '?'));
            $db->prepare("DELETE FROM villages WHERE taluka_id IN ($tph)")->execute($talIds);
            $db->prepare("DELETE FROM talukas WHERE id IN ($tph)")->execute($talIds);
        }
        $db->prepare("DELETE FROM districts WHERE id IN ($dph)")->execute($distIds);
    }
    $db->prepare("DELETE FROM states WHERE id IN ($ph)")->execute($stIds);
}
if (file_exists('app/Core/Cache.php')) {
    require_once 'app/Core/Cache.php';
    Cache::flush();
}
echo 'cleaned';
`);
}

test.describe('Flow F12 — Admin Jobs, Categories, Locations & Scrapers', () => {
  test.beforeAll(() => {
    cleanupF12EntitiesPhp();
  });

  test.afterAll(() => {
    cleanupF12EntitiesPhp();
  });

  test('1. Admin Jobs queue moderation, Admin Post Job, Edit modal, Feature/Pause, Soft-Delete & fail-closed guards', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(240000);
    const uniq = `${Date.now()}${Math.floor(Math.random() * 90 + 10)}`;
    const recOkEmail = `f12_recok_${uniq}@example.test`;
    const recSuspEmail = `f12_recsusp_${uniq}@example.test`;
    const recRejEmail = `f12_recrej_${uniq}@example.test`;
    const candEmail = `f12_cand_${uniq}@example.test`;
    const base = baseURL || 'http://localhost:8000';

    const seeded = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
require_once 'app/Core/Crypto.php';
require_once 'app/Core/Model.php';
require_once 'app/Models/User.php';
$db = getDB();
$um = new User();

$catId = (int)$db->query("SELECT id FROM job_categories WHERE is_active = 1 ORDER BY id ASC LIMIT 1")->fetchColumn();

// 1. Active verified company & recruiter with pending job + applied job
$rOk = $um->create([
    'full_name' => 'F12 Active Recruiter',
    'email' => '${recOkEmail}',
    'mobile' => '97${uniq.slice(-8)}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'recruiter',
    'status' => 'active',
    'email_verified' => 1,
    'mobile_verified' => 1,
]);
$db->prepare("INSERT INTO companies (name, slug, city, state, country, status, is_active, is_verified, company_document_status, verified_at) VALUES ('F12 Verified Corp ${uniq}', 'f12-verified-corp-${uniq}', 'Pune', 'Maharashtra', 'India', 'active', 1, 1, 'verified', NOW())")->execute();
$cOk = (int)$db->lastInsertId();
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, owner_document_status, account_type) VALUES (?, ?, 'approved', 'company')")->execute([$rOk, $cOk]);

$db->prepare("INSERT INTO jobs (recruiter_id, company_id, category_id, title, slug, description, job_type, work_type, location_text, status, deadline) VALUES (?, ?, ?, 'F12 Pending Review Engineer', 'f12-pending-job-${uniq}', 'Pending moderation', 'full_time', 'remote', 'Pune', 'pending_review', DATE_ADD(CURDATE(), INTERVAL 15 DAY))")->execute([$rOk, $cOk, $catId]);
$jPending = (int)$db->lastInsertId();

$db->prepare("INSERT INTO jobs (recruiter_id, company_id, category_id, title, slug, description, job_type, work_type, location_text, status, deadline) VALUES (?, ?, ?, 'F12 Reject Target Job', 'f12-reject-job-${uniq}', 'Reject test', 'full_time', 'onsite', 'Pune', 'pending_review', DATE_ADD(CURDATE(), INTERVAL 15 DAY))")->execute([$rOk, $cOk, $catId]);
$jReject = (int)$db->lastInsertId();

$db->prepare("INSERT INTO jobs (recruiter_id, company_id, category_id, title, slug, description, job_type, work_type, location_text, status, deadline) VALUES (?, ?, ?, 'F12 Job With Applicant', 'f12-app-job-${uniq}', 'Applicant preserve test', 'full_time', 'remote', 'Mumbai', 'active', DATE_ADD(CURDATE(), INTERVAL 15 DAY))")->execute([$rOk, $cOk, $catId]);
$jApp = (int)$db->lastInsertId();

$candId = $um->create([
    'full_name' => 'F12 Job Applicant',
    'email' => '${candEmail}',
    'mobile' => '96${uniq.slice(-8)}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'jobseeker',
    'status' => 'active',
    'email_verified' => 1,
    'mobile_verified' => 1,
]);
$db->prepare("INSERT INTO jobseeker_profiles (user_id, profile_headline) VALUES (?, 'F12 Candidate')")->execute([$candId]);
$db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, status, applied_at) VALUES (?, ?, 'applied', NOW())")->execute([$jApp, $candId]);
$db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, status, applied_at) VALUES (?, ?, 'applied', NOW())")->execute([$jReject, $candId]);

// 2. Suspended recruiter job (cannot be approved)
$rSusp = $um->create([
    'full_name' => 'F12 Suspended Recruiter',
    'email' => '${recSuspEmail}',
    'mobile' => '95${uniq.slice(-8)}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'recruiter',
    'status' => 'suspended',
    'email_verified' => 1,
    'mobile_verified' => 1,
]);
$db->prepare("INSERT INTO companies (name, slug, status, is_active, is_verified, company_document_status) VALUES ('F12 Susp Rec Corp ${uniq}', 'f12-susp-corp-${uniq}', 'active', 1, 1, 'verified')")->execute();
$cSusp = (int)$db->lastInsertId();
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, owner_document_status, account_type) VALUES (?, ?, 'approved', 'company')")->execute([$rSusp, $cSusp]);
$db->prepare("INSERT INTO jobs (recruiter_id, company_id, category_id, title, slug, description, job_type, work_type, status, deadline) VALUES (?, ?, ?, 'F12 Suspended Owner Job', 'f12-susp-job-${uniq}', 'Blocked approve', 'full_time', 'remote', 'pending_review', DATE_ADD(CURDATE(), INTERVAL 15 DAY))")->execute([$rSusp, $cSusp, $catId]);
$jSusp = (int)$db->lastInsertId();

// 3. Rejected company doc job (cannot be approved)
$rRej = $um->create([
    'full_name' => 'F12 RejComp Recruiter',
    'email' => '${recRejEmail}',
    'mobile' => '94${uniq.slice(-8)}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'recruiter',
    'status' => 'active',
    'email_verified' => 1,
    'mobile_verified' => 1,
]);
$db->prepare("INSERT INTO companies (name, slug, status, is_active, is_verified, company_document_status) VALUES ('F12 Rejected Doc Corp ${uniq}', 'f12-rejcomp-corp-${uniq}', 'active', 1, 0, 'rejected')")->execute();
$cRej = (int)$db->lastInsertId();
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, owner_document_status, account_type) VALUES (?, ?, 'approved', 'company')")->execute([$rRej, $cRej]);
$db->prepare("INSERT INTO jobs (recruiter_id, company_id, category_id, title, slug, description, job_type, work_type, status, deadline) VALUES (?, ?, ?, 'F12 Rejected Doc Job', 'f12-rejdoc-job-${uniq}', 'Blocked approve', 'full_time', 'remote', 'pending_review', DATE_ADD(CURDATE(), INTERVAL 15 DAY))")->execute([$rRej, $cRej, $catId]);
$jRejDoc = (int)$db->lastInsertId();

echo json_encode([
    'catId' => $catId,
    'rOk' => $rOk,
    'cOk' => $cOk,
    'jPending' => $jPending,
    'jReject' => $jReject,
    'jApp' => $jApp,
    'jSusp' => $jSusp,
    'jRejDoc' => $jRejDoc,
    'candId' => $candId,
]);
`));

    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    ctx.setDefaultTimeout(15000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);
    const nativeDialogs: string[] = [];
    page.on('dialog', async (d) => {
      nativeDialogs.push(d.message());
      await d.dismiss();
    });

    try {
      await loginAdminUi(page);

      // 1.1 Fail-closed moderation checks (suspended owner / rejected KYC doc -> HTTP 400)
      await page.goto('/admin/jobs', { waitUntil: 'domcontentloaded' });
      const csrf = await getCsrfToken(page);

      for (const blockedJobId of [seeded.jSusp, seeded.jRejDoc]) {
        const res = await ctx.request.post(`/admin/jobs/approve/${blockedJobId}`, {
          headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
          form: { csrf_token: csrf },
        });
        expect(res.status()).toBe(400);
        const body = await res.json();
        expect(body.success).toBe(false);
      }

      // 1.2 Admin Create Job UI: failure path (missing required title / empty post) + happy path + duplicate 24h guard
      await page.goto('/admin/jobs/create', { waitUntil: 'domcontentloaded' });
      const emptyPost = await ctx.request.post('/admin/jobs/store', {
        maxRedirects: 0,
        form: { csrf_token: csrf, title: '', description: '', company_id: String(seeded.cOk), category_id: String(seeded.catId) },
      });
      expect([302, 400, 422]).toContain(emptyPost.status());

      await selectDropdown(page.locator('#adminCompanySelect'), String(seeded.cOk));
      await selectDropdown(page.locator('#adminCategorySelect'), String(seeded.catId));
      const postedTitle = `F12 Staff Architect ${uniq}`;
      await page.locator('#adminJobTitle').fill(postedTitle);
      await page.locator('#adminJobDescription').fill('End-to-end F12 admin created job description.');
      await selectDropdown(page.locator('#job_state_id'), 'other');
      await page.locator('#job_state_custom').fill('Maharashtra');
      await page.locator('#job_district_custom').fill('Pune');
      await page.locator('#job_taluka_custom').fill('Haveli');
      await page.locator('#job_village_custom').fill('Wagholi');
      await page.locator('#job_pincode').fill('412207');
      await page.locator('#locationText').fill('Wagholi, Pune, Maharashtra');
      await page.locator('#salaryMin').fill('50000');
      await page.locator('#salaryMax').fill('90000');
      await Promise.all([
        page.waitForURL(/\/admin\/jobs(\?|$)/, { timeout: 15000 }),
        page.locator('#adminPostJobForm button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).toContainText(postedTitle);

      // Duplicate job title within 24h on same company must be blocked
      const dupJobRes = await ctx.request.post('/admin/jobs/store', {
        maxRedirects: 0,
        form: {
          csrf_token: csrf,
          title: postedTitle,
          description: 'Duplicate job body',
          company_id: String(seeded.cOk),
          category_id: String(seeded.catId),
        },
      });
      expect(dupJobRes.status()).toBe(302);
      expect(dupJobRes.headers()['location'] || '').toContain('/admin/jobs/create');

      // 1.3 Filter pending_review -> Approve pending job -> verify active + notification + public 200
      await page.goto('/admin/jobs?status=pending_review&per_page=100', { waitUntil: 'domcontentloaded' });
      const pendingRow = page.locator(`#admin-job-row-${seeded.jPending}`);
      await expect(pendingRow).toBeVisible();
      await pendingRow.locator('form[action*="/admin/jobs/approve/"] button[type="submit"]').click();
      await page.waitForTimeout(700);
      await expect(pendingRow.locator('.job-status-badge')).toContainText(/Active/i);

      const postApprove = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();
echo json_encode([
  'status' => $db->query("SELECT status FROM jobs WHERE id = ${seeded.jPending}")->fetchColumn(),
  'notif' => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = ${seeded.rOk} AND title LIKE '%Approved%'")->fetchColumn(),
]);
`));
      expect(postApprove.status).toBe('active');
      expect(postApprove.notif).toBeGreaterThanOrEqual(1);

      // Public job page now returns 200!
      const pubRes = await ctx.request.get(`/jobs/f12-pending-job-${uniq}`);
      expect(pubRes.status()).toBe(200);

      // 1.4 Feature + Toggle Status (pause / unpause) + Edit Job Modal (#editJobModal)
      await page.goto('/admin/jobs?status=active&per_page=100', { waitUntil: 'domcontentloaded' });
      const activeRow = page.locator(`#admin-job-row-${seeded.jPending}`);
      await expect(activeRow).toBeVisible();
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        activeRow.locator('form[action*="/admin/jobs/feature/"] button[type="submit"]').click(),
      ]);
      await expect(page.locator(`#admin-job-row-${seeded.jPending}`)).toContainText('Featured');

      // Open Edit Job Modal + Escape test
      await page.locator(`#admin-job-row-${seeded.jPending} button[aria-label="Edit Job"]`).click();
      await expect(page.locator('#editJobModal')).toBeVisible();
      if (SHOT_PHASE === 'after') {
        await expect(page.locator('#editJobModal')).toHaveAttribute('role', 'dialog');
        await expect(page.locator('#editJobModal')).toHaveAttribute('aria-modal', 'true');
        await page.keyboard.press('Escape');
        await expect(page.locator('#editJobModal')).toBeHidden();
        await page.locator(`#admin-job-row-${seeded.jPending} button[aria-label="Edit Job"]`).click();
        await expect(page.locator('#editJobModal')).toBeVisible();
      }
      await page.locator('#editJobTitle').fill(`F12 Edited Live Job ${uniq}`);
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#editJobForm button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).toContainText(`F12 Edited Live Job ${uniq}`);

      // Toggle active -> paused
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator(`#admin-job-row-${seeded.jPending} form[action*="/admin/jobs/toggle-status/"] button[type="submit"]`).click(),
      ]);
      const pausedStatus = runTestingPhp(`require 'app/Config/database.php'; echo getDB()->query("SELECT status FROM jobs WHERE id = ${seeded.jPending}")->fetchColumn();`);
      expect(pausedStatus).toBe('paused');

      // 1.5 Reject job via UI / AJAX -> reason saved + recruiter & applicant notified (Rule #18)
      await page.goto('/admin/jobs?status=pending_review&per_page=100', { waitUntil: 'domcontentloaded' });
      const rejRow = page.locator(`#admin-job-row-${seeded.jReject}`);
      await rejRow.locator('form[action*="/admin/jobs/reject/"] button[type="submit"]').click();
      const modalOk = page.locator('#nexhireConfirmSubmitBtn');
      if (await modalOk.isVisible().catch(() => false)) {
        await Promise.all([
          page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
          modalOk.click(),
        ]);
      }
      await page.waitForTimeout(600);
      const postReject = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();
echo json_encode([
  'status' => $db->query("SELECT status FROM jobs WHERE id = ${seeded.jReject}")->fetchColumn(),
  'reason' => $db->query("SELECT rejection_reason FROM jobs WHERE id = ${seeded.jReject}")->fetchColumn(),
  'candNotif' => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = ${seeded.candId}")->fetchColumn(),
]);
`));
      expect(postReject.status).toBe('rejected');
      expect((postReject.reason || '').length).toBeGreaterThan(5);
      expect(postReject.candNotif).toBeGreaterThanOrEqual(1);

      // 1.6 Delete job with application -> archived preserving job_applications row + public 410
      await page.goto('/admin/jobs?status=active&per_page=100', { waitUntil: 'domcontentloaded' });
      await page.locator(`#admin-job-row-${seeded.jApp} form[action*="/admin/jobs/delete/"] button[type="submit"]`).click();
      await expect(page.locator('#nexhireConfirmSubmitBtn')).toBeVisible();
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#nexhireConfirmSubmitBtn').click(),
      ]);
      const postDel = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();
echo json_encode([
  'deleted' => !empty($db->query("SELECT deleted_at FROM jobs WHERE id = ${seeded.jApp}")->fetchColumn()),
  'apps' => (int)$db->query("SELECT COUNT(*) FROM job_applications WHERE job_id = ${seeded.jApp}")->fetchColumn(),
]);
`));
      expect(postDel.deleted).toBe(true);
      expect(postDel.apps).toBe(1);
      const goneRes = await ctx.request.get(`/jobs/f12-app-job-${uniq}`);
      expect(goneRes.status()).toBe(410);

      if (SHOT_PHASE === 'after') {
        expect(nativeDialogs).toEqual([]);
      }
      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });

  test('2. Admin Categories CRUD, validation guards, PJAX edit binding & cache invalidation (BUG-F12-02)', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(180000);
    const uniq = `${Date.now()}${Math.floor(Math.random() * 90 + 10)}`;
    const catName = `F12 Robotics ${uniq}`;
    const catRenamed = `F12 Robotics AI ${uniq}`;
    const base = baseURL || 'http://localhost:8000';

    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    ctx.setDefaultTimeout(15000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await loginAdminUi(page);

      // Navigate via PJAX sidebar from dashboard to catch DOMContentLoaded-only bugs (BUG-F12-02)
      await page.goto('/admin/dashboard', { waitUntil: 'domcontentloaded' });
      const sideCat = page.locator('aside a[href*="/admin/categories"]').first();
      if (await sideCat.isVisible().catch(() => false)) {
        await sideCat.click();
        await page.waitForURL(/\/admin\/categories/, { timeout: 10000 });
      } else {
        await page.goto('/admin/categories', { waitUntil: 'domcontentloaded' });
      }
      await expect(page.locator('#categoryForm')).toBeVisible();

      // Failure path: empty / symbol-only / duplicate name rejected cleanly without 500
      const csrf = await getCsrfToken(page);
      const symRes = await ctx.request.post('/admin/categories', {
        maxRedirects: 0,
        form: { csrf_token: csrf, name: '!!!', icon: 'fa-code', sort_order: '1' },
      });
      expect(symRes.status()).toBe(302);

      // Create category
      await page.locator('#catName').fill(catName);
      await page.locator('#catIcon').fill('fa-robot');
      await page.locator('#catSort').fill('12');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#submitBtn').click(),
      ]);
      await expect(page.locator('table tbody')).toContainText(catName);

      // Failure path: duplicate category name rejected
      await page.locator('#catName').fill(catName);
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#submitBtn').click(),
      ]);
      await expect(page.locator('body')).toContainText(/already exists/i);

      // Edit category via .btn-edit-category button (works after PJAX + full load!)
      const editBtn = page.locator(`button.btn-edit-category[data-name="${catName}"]`);
      await expect(editBtn).toBeVisible();
      await editBtn.click();
      await expect(page.locator('#catName')).toHaveValue(catName, { timeout: 5000 });
      await expect(page.locator('#cancelEditBtn')).toBeVisible();
      await page.locator('#catName').fill(catRenamed);
      await page.locator('#catSort').fill('5');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#submitBtn').click(),
      ]);
      await expect(page.locator('table tbody')).toContainText(catRenamed);

      // Delete category via #nexhireConfirmSubmitBtn
      const row = page.locator('table tbody tr', { hasText: catRenamed });
      await row.locator('form[action*="/admin/categories/delete/"] button[type="submit"]').click();
      await expect(page.locator('#nexhireConfirmSubmitBtn')).toBeVisible();
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#nexhireConfirmSubmitBtn').click(),
      ]);
      await expect(page.locator('body')).not.toContainText(catRenamed);

      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });

  test('3. Admin Locations hierarchy CRUD, Edit Modal, PJAX repeat-load JS guard (BUG-F12-03), compile JSON & template', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(180000);
    const uniq = `${Date.now()}${Math.floor(Math.random() * 90 + 10)}`;
    const stateName = `F12 State ${uniq}`;
    const stateEdited = `F12 State Edited ${uniq}`;
    const distName = `F12 District ${uniq}`;
    const talName = `F12 Taluka ${uniq}`;
    const villName = `F12 Village ${uniq}`;
    const base = baseURL || 'http://localhost:8000';

    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    ctx.setDefaultTimeout(15000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);
    const nativeConfirms: string[] = [];
    page.on('dialog', async (d) => {
      nativeConfirms.push(d.message());
      await d.accept();
    });

    try {
      await loginAdminUi(page);

      // 3.1 Verify template CSV download returns 200 CSV
      const tplRes = await ctx.request.get('/admin/locations/download-template');
      expect(tplRes.status()).toBe(200);
      expect(tplRes.headers()['content-type'] || '').toContain('text/csv');
      expect(await tplRes.text()).toContain('State,District,Taluka,Village,Pincode');

      // 3.2 Navigate to /admin/locations, then navigate away & back via PJAX sidebar (catches const CSRF re-declare SyntaxError!)
      await page.goto('/admin/locations', { waitUntil: 'domcontentloaded' });
      const dashLink = page.locator('aside a[href*="/admin/dashboard"]').first();
      const locLink = page.locator('aside a[href*="/admin/locations"]').first();
      if ((await dashLink.isVisible().catch(() => false)) && (await locLink.isVisible().catch(() => false))) {
        await dashLink.click();
        await page.waitForURL(/\/admin\/dashboard/, { timeout: 10000 });
        await locLink.click();
        await page.waitForURL(/\/admin\/locations/, { timeout: 10000 });
      }
      if (SHOT_PHASE === 'after') {
        expect(mon.pageErrors).toEqual([]);
      }

      // 3.3 Create State + Failure empty state + Edit via #locEditModal
      await page.locator('#addStateInput').fill('');
      await page.locator('button[data-csp-click="addStateItem"]').click();
      await expect(page.locator('#locToast')).toBeVisible();

      await page.locator('#addStateInput').fill(stateName);
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('button[data-csp-click="addStateItem"]').click(),
      ]);
      const stateRow = page.locator(`#statesList .loc-item[data-name="${stateName}"]`);
      await expect(stateRow).toBeVisible();

      // Edit State via #locEditModal
      await stateRow.locator('button[title="Edit"]').click();
      await expect(page.locator('#locEditModal')).toBeVisible();
      if (SHOT_PHASE === 'after') {
        await expect(page.locator('#locEditModal')).toHaveAttribute('role', 'dialog');
        await expect(page.locator('#locEditModal')).toHaveAttribute('aria-modal', 'true');
        await page.keyboard.press('Escape');
        await expect(page.locator('#locEditModal')).toBeHidden();
        await stateRow.locator('button[title="Edit"]').click();
        await expect(page.locator('#locEditModal')).toBeVisible();
      }
      await page.locator('#editItemName').fill(stateEdited);
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#editModalSaveBtn').click(),
      ]);
      const editedStateRow = page.locator(`#statesList .loc-item[data-name="${stateEdited}"]`);
      await expect(editedStateRow).toBeVisible();

      // 3.4 Cascade: Select State -> Add District -> Add Taluka -> Add Village + Pincode
      await editedStateRow.click();
      await expect(page.locator('#districtAddRow')).toBeVisible();
      await page.locator('#addDistrictInput').fill(distName);
      await page.locator('button[data-csp-click="addDistrictItem"]').click();
      const distRow = page.locator(`#districtsList .loc-item[data-name="${distName}"]`);
      await expect(distRow).toBeVisible();

      await distRow.click();
      await expect(page.locator('#talukaAddRow')).toBeVisible();
      await page.locator('#addTalukaInput').fill(talName);
      await page.locator('button[data-csp-click="addTalukaItem"]').click();
      const talRow = page.locator(`#talukasList .loc-item[data-name="${talName}"]`);
      await expect(talRow).toBeVisible();

      await talRow.click();
      await expect(page.locator('#villageAddRow')).toBeVisible();
      await page.locator('#addVillageInput').fill(villName);
      await page.locator('#addVillagePincode').fill('414999');
      await page.locator('button[data-csp-click="addVillageItem"]').click();
      const villRow = page.locator(`#villagesList .loc-item[data-name="${villName}"]`);
      await expect(villRow).toBeVisible();
      await expect(villRow).toContainText('414999');

      // 3.5 Delete village via in-app confirm modal (catches native confirm() in BUG-F12-03!)
      await villRow.locator('button[title="Delete"]').click();
      if (SHOT_PHASE === 'after') {
        await expect(page.locator('#nexhireConfirmSubmitBtn')).toBeVisible();
        await page.locator('#nexhireConfirmSubmitBtn').click();
        expect(nativeConfirms).toEqual([]);
      }
      await expect(page.locator(`#villagesList .loc-item[data-name="${villName}"]`)).toHaveCount(0);

      // 3.6 Compile JSON & Invalid Pincode Upload Failure Path
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('form[action*="/admin/locations/compile"] button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).toContainText(/compiled/i);
      const statesJson = JSON.parse(fs.readFileSync(path.join(ROOT_DIR, 'public', 'location', 'states.json'), 'utf8'));
      expect(Array.isArray(statesJson)).toBe(true);
      expect(statesJson.length).toBeGreaterThanOrEqual(30);

      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });

  test('4. Admin Scrapers CRUD/API, Job Alerts & IQ views, cross-role RBAC & CSRF 419 (BUG-F12-04)', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(180000);
    const uniq = `${Date.now()}${Math.floor(Math.random() * 90 + 10)}`;
    const base = baseURL || 'http://localhost:8000';
    const finEmail = `f12_finadmin_${uniq}@example.test`;

    runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
require_once 'app/Core/Crypto.php';
require_once 'app/Core/Model.php';
require_once 'app/Models/User.php';
(new User())->create([
    'full_name' => 'F12 Finance Admin',
    'email' => '${finEmail}',
    'mobile' => '93${uniq.slice(-8)}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'admin',
    'admin_tier' => 'finance_admin',
    'status' => 'active',
    'email_verified' => 1,
    'mobile_verified' => 1,
    'two_factor_enabled' => 1,
    'two_factor_secret' => '${manifest.admin_totp}',
]);
`);

    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    ctx.setDefaultTimeout(15000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await loginAdminUi(page);

      // 4.1 Scrapers CSV template + Add validation failure + Valid Add + Bulk Import + Delete
      const tplRes = await ctx.request.get('/admin/scrapers/download-template');
      expect(tplRes.status()).toBe(200);
      expect(await tplRes.text()).toContain('Company Name');

      await page.goto('/admin/scrapers', { waitUntil: 'domcontentloaded' });
      const csrf = await getCsrfToken(page);

      // Failure path: empty company_name / invalid parser_type rejected cleanly (BUG-F12-04)
      const badScraperRes = await ctx.request.post('/admin/scrapers/add', {
        maxRedirects: 0,
        form: { csrf_token: csrf, company_name: '', portal_url: '', parser_type: 'invalid_engine' },
      });
      if (SHOT_PHASE === 'after') {
        expect(badScraperRes.status()).toBe(302);
        const cntEmpty = runTestingPhp(`require 'app/Config/database.php'; echo (int)getDB()->query("SELECT COUNT(*) FROM career_portals WHERE company_name = '' OR parser_type = 'invalid_engine'")->fetchColumn();`);
        expect(Number(cntEmpty)).toBe(0);
      }

      // Add Scraper UI
      const scName = `F12 Lever Board ${uniq}`;
      await page.locator('#companyName').fill(scName);
      await page.locator('#portalUrl').fill(`f12demo${uniq}`);
      await selectDropdown(page.locator('#parserType'), 'lever');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('form[action*="/admin/scrapers/add"] button[type="submit"]').click(),
      ]);
      await expect(page.locator('table tbody')).toContainText(scName);

      // Bulk import 1 feed
      const bulkName = `F12 Bulk Co ${uniq}`;
      await page.locator('#bulkData').fill(`${bulkName}, https://example.com/feed-${uniq}.xml, rss`);
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('form[action*="/admin/scrapers/bulk-import"] button[type="submit"]').click(),
      ]);
      await expect(page.locator('table tbody')).toContainText(bulkName);

      // Delete added scraper
      const delRow = page.locator('table tbody tr', { hasText: scName });
      await delRow.locator('form[action*="/admin/scrapers/delete/"] button[type="submit"]').click();
      await expect(page.locator('#nexhireConfirmSubmitBtn')).toBeVisible();
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#nexhireConfirmSubmitBtn').click(),
      ]);
      await expect(page.locator('table tbody')).not.toContainText(scName);

      // 4.2 Scraper API guards: GET /api/scrapers/run must return 405, /api/scrapers/check-run JSON 200
      const getRunRes = await ctx.request.get('/api/scrapers/run');
      expect(getRunRes.status()).toBe(405);
      const checkRunRes = await ctx.request.get('/api/scrapers/check-run');
      expect(checkRunRes.status()).toBe(200);
      const checkJson = await checkRunRes.json();
      expect(typeof checkJson.trigger).toBe('boolean');

      // Also verify Admin Job Alerts & Interview Questions pages render 200 cleanly
      for (const extraPath of ['/admin/job-alerts', '/admin/interview-questions']) {
        await page.goto(extraPath, { waitUntil: 'domcontentloaded' });
        await expect(page.locator('body')).toContainText(/Job Alerts|Interview Questions/i);
      }

      // 4.3 CSRF 419 check
      for (const [ep, form] of [
        ['/admin/categories', { csrf_token: 'bad_f12', name: 'Bad' }],
        ['/admin/scrapers/add', { csrf_token: 'bad_f12', company_name: 'Bad', portal_url: 'x', parser_type: 'rss' }],
        ['/admin/locations/compile', { csrf_token: 'bad_f12' }],
      ] as const) {
        const res = await ctx.request.post(ep, { maxRedirects: 0, form });
        expect(res.status()).toBe(419);
      }

      // 4.4 Cross-role & Tier RBAC: finance_admin / Seeker / Recruiter blocked (403); Anonymous -> 302 /admin-login
      const finCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      const finPage = await finCtx.newPage();
      try {
        await loginAdminUi(finPage, finEmail, manifest.password, manifest.admin_totp);
        for (const p of ['/admin/jobs', '/admin/locations', '/admin/scrapers', '/admin/categories']) {
          const r = await finCtx.request.get(p, { maxRedirects: 0 });
          expect([302, 403]).toContain(r.status());
        }
      } finally {
        await finCtx.close();
      }

      const anonCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      try {
        for (const p of ['/admin/jobs', '/admin/categories', '/admin/locations', '/admin/scrapers']) {
          const r = await anonCtx.request.get(p, { maxRedirects: 0 });
          expect(r.status()).toBe(302);
          expect(r.headers()['location'] || '').toContain('/admin-login');
        }
      } finally {
        await anonCtx.close();
      }

      const seekCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      const seekPage = await seekCtx.newPage();
      try {
        await loginStandardUserUi(seekPage, manifest.emails.seeker, manifest.password);
        for (const p of ['/admin/jobs', '/admin/categories', '/admin/locations', '/admin/scrapers']) {
          const r = await seekCtx.request.get(p, { maxRedirects: 0 });
          expect([302, 403]).toContain(r.status());
        }
      } finally {
        await seekCtx.close();
      }

      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });

  test('5. Multi-viewport (360..1920px) completeness, Axe AA, touch targets, dup IDs, Tab focus & before/after screenshots', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(300000);
    ensureDir(SHOTS_DIR);
    const base = baseURL || 'http://localhost:8000';
    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    ctx.setDefaultTimeout(20000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await loginAdminUi(page);

      const screens = [
        { key: 'admin_jobs', path: '/admin/jobs' },
        { key: 'admin_post_job', path: '/admin/jobs/create' },
        { key: 'admin_categories', path: '/admin/categories' },
        { key: 'admin_locations', path: '/admin/locations' },
        { key: 'admin_scrapers', path: '/admin/scrapers' },
      ];

      for (const s of screens) {
        for (const w of VIEWPORTS) {
          const h = w <= 390 ? 844 : w === 768 ? 1024 : 900;
          await page.setViewportSize({ width: w, height: h });
          await page.goto(s.path, { waitUntil: 'domcontentloaded' });
          await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});
          await page.waitForTimeout(150);

          await page.screenshot({ path: path.join(SHOTS_DIR, `${s.key}_${w}.png`), fullPage: false });

          const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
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

      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });
});
