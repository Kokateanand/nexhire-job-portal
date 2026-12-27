import { test, expect, Page, Locator } from '@playwright/test';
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
const SHOTS_DIR = path.join(ROOT_DIR, 'test-results', 'flows', 'F13', SHOT_PHASE);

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
      if (/Failed to load resource: the server responded with a status of 404/.test(text)) return;
      if (/Failed to load resource: the server responded with a status of (400|403|409|410|419)/.test(text)) return;
      consoleErrors.push(text);
    }
  });
  page.on('pageerror', (err) => pageErrors.push(String(err)));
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

function cleanupF13EntitiesPhp(): void {
  runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();

$uStmt = $db->query("SELECT id FROM users WHERE email LIKE 'f13_%'");
$uids = $uStmt ? $uStmt->fetchAll(PDO::FETCH_COLUMN) : [];
$cStmt = $db->query("SELECT id FROM companies WHERE slug LIKE 'f13-%' OR name LIKE 'F13 %'");
$cids = $cStmt ? $cStmt->fetchAll(PDO::FETCH_COLUMN) : [];
$jStmt = $db->query("SELECT id FROM jobs WHERE slug LIKE 'f13-%' OR title LIKE 'F13 %'");
$jids = $jStmt ? $jStmt->fetchAll(PDO::FETCH_COLUMN) : [];

foreach ([
    "DELETE FROM ad_booking_status_history WHERE booking_id IN (SELECT id FROM ad_bookings WHERE booking_reference LIKE 'F13-%')",
    "DELETE FROM ad_bookings WHERE booking_reference LIKE 'F13-%'",
    "DELETE FROM ad_blocked_dates WHERE reason LIKE 'F13 %'",
    "DELETE FROM ad_packages WHERE name LIKE 'F13 %'",
    "DELETE FROM ad_placements WHERE slug LIKE 'f13_%'",
    "DELETE FROM ads WHERE title LIKE 'F13 %'",
    "DELETE FROM hiring_records WHERE candidate_name LIKE 'F13 %'",
    "DELETE FROM coupons WHERE code LIKE 'F13%'",
] as $sql) {
    try { $db->exec($sql); } catch (\\Throwable $e) {}
}

if (!empty($jids)) {
    $ph = implode(',', array_fill(0, count($jids), '?'));
    try { $db->prepare("DELETE FROM job_applications WHERE job_id IN ($ph)")->execute($jids); } catch (\\Throwable $e) {}
    try { $db->prepare("DELETE FROM jobs WHERE id IN ($ph)")->execute($jids); } catch (\\Throwable $e) {}
}

if (!empty($uids)) {
    $ph = implode(',', array_fill(0, count($uids), '?'));
    foreach ([
        "DELETE FROM notifications WHERE user_id IN ($ph)",
        "DELETE FROM activity_log WHERE user_id IN ($ph)",
        "DELETE FROM user_subscriptions WHERE user_id IN ($ph)",
        "DELETE FROM payments WHERE user_id IN ($ph)",
        "DELETE FROM recruiter_profiles WHERE user_id IN ($ph)",
        "DELETE FROM users WHERE id IN ($ph)",
    ] as $sql) {
        try { $db->prepare($sql)->execute($uids); } catch (\\Throwable $e) {}
    }
}

try { $db->exec("DELETE FROM payments WHERE transaction_id LIKE 'TXN-F13-%'"); } catch (\\Throwable $e) {}
try { $db->exec("DELETE FROM subscription_plans WHERE slug LIKE 'f13-%' OR name LIKE 'F13 %'"); } catch (\\Throwable $e) {}

if (!empty($cids)) {
    $ph = implode(',', array_fill(0, count($cids), '?'));
    try { $db->prepare("DELETE FROM jobs WHERE company_id IN ($ph)")->execute($cids); } catch (\\Throwable $e) {}
    try { $db->prepare("DELETE FROM companies WHERE id IN ($ph)")->execute($cids); } catch (\\Throwable $e) {}
}

if (file_exists('app/Core/Cache.php')) {
    require_once 'app/Core/Cache.php';
    Cache::flush();
}
echo 'cleaned';
`);
}

test.describe('Flow F13 — Admin Billing, Plans, Coupons, Refunds & Ads', () => {
  test.beforeAll(() => {
    cleanupF13EntitiesPhp();
  });

  test.afterAll(() => {
    cleanupF13EntitiesPhp();
  });

  test('1. Admin Subscriptions & Plans CRUD, duplicate slug & cache flush (BUG-F13-01), Refund approve/reject & quota reversal (Rules #8 & #18)', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(240000);
    const uniq = `${Date.now()}${Math.floor(Math.random() * 90 + 10)}`;
    const recAEmail = `f13_reca_${uniq}@example.test`;
    const recBEmail = `f13_recb_${uniq}@example.test`;
    const base = baseURL || 'http://localhost:8000';

    const seeded = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
require_once 'app/Core/Crypto.php';
require_once 'app/Core/Model.php';
require_once 'app/Models/User.php';
$db = getDB();
$um = new User();

$planId = (int)$db->query("SELECT id FROM subscription_plans WHERE is_active = 1 AND deleted_at IS NULL AND price > 0 ORDER BY id ASC LIMIT 1")->fetchColumn();
$planName = (string)$db->query("SELECT name FROM subscription_plans WHERE id = {$planId}")->fetchColumn();

$recA = $um->create([
    'full_name' => 'F13 Refund Approve Recruiter',
    'email' => '${recAEmail}',
    'mobile' => '98${uniq.slice(-8)}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'recruiter',
    'status' => 'active',
    'email_verified' => 1,
    'mobile_verified' => 1,
]);
$recB = $um->create([
    'full_name' => 'F13 Refund Reject Recruiter',
    'email' => '${recBEmail}',
    'mobile' => '97${uniq.slice(-8)}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'recruiter',
    'status' => 'active',
    'email_verified' => 1,
    'mobile_verified' => 1,
]);

// Recruiter A: active paid subscription with refund_requested
$db->prepare("INSERT INTO payments (user_id, amount, currency, status, payment_method, transaction_id, gateway, entity_type, created_at) VALUES (?, 1999.00, 'INR', 'paid', 'razorpay', 'TXN-F13-A-${uniq}', 'razorpay', 'subscription', NOW())")->execute([$recA]);
$payA = (int)$db->lastInsertId();
$db->prepare("INSERT INTO user_subscriptions (user_id, plan_id, payment_id, status, starts_at, ends_at, auto_renew, jobs_posted, resumes_viewed, refund_requested, refund_status, cancel_reason) VALUES (?, ?, ?, 'active', NOW(), DATE_ADD(NOW(), INTERVAL 30 DAY), 1, 1, 1, 1, 'requested', 'F13 requested refund approve')")->execute([$recA, $planId, $payA]);
$subA = (int)$db->lastInsertId();
$db->prepare("UPDATE payments SET subscription_id = ? WHERE id = ?")->execute([$subA, $payA]);

// Recruiter B: requested refund to test rejectRefund + already-refunded record for state guard
$db->prepare("INSERT INTO payments (user_id, amount, currency, status, payment_method, transaction_id, gateway, entity_type, created_at) VALUES (?, 1999.00, 'INR', 'paid', 'razorpay', 'TXN-F13-B-${uniq}', 'razorpay', 'subscription', NOW())")->execute([$recB]);
$payB = (int)$db->lastInsertId();
$db->prepare("INSERT INTO user_subscriptions (user_id, plan_id, payment_id, status, starts_at, ends_at, auto_renew, jobs_posted, resumes_viewed, refund_requested, refund_status, cancel_reason) VALUES (?, ?, ?, 'cancelled', DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_ADD(NOW(), INTERVAL 29 DAY), 0, 0, 0, 1, 'requested', 'F13 reject refund test')")->execute([$recB, $planId, $payB]);
$subB = (int)$db->lastInsertId();
$db->prepare("UPDATE payments SET subscription_id = ? WHERE id = ?")->execute([$subB, $payB]);

$db->prepare("INSERT INTO payments (user_id, amount, currency, status, refunded_amount, payment_method, transaction_id, gateway, entity_type, created_at) VALUES (?, 999.00, 'INR', 'refunded', 999.00, 'razorpay', 'TXN-F13-DONE-${uniq}', 'razorpay', 'subscription', NOW())")->execute([$recB]);
$payDone = (int)$db->lastInsertId();
$db->prepare("INSERT INTO user_subscriptions (user_id, plan_id, payment_id, status, starts_at, ends_at, auto_renew, refund_requested, refund_status) VALUES (?, ?, ?, 'cancelled', DATE_SUB(NOW(), INTERVAL 5 DAY), DATE_ADD(NOW(), INTERVAL 25 DAY), 0, 1, 'refunded')")->execute([$recB, $planId, $payDone]);
$subAlreadyRefunded = (int)$db->lastInsertId();

echo json_encode([
    'planId' => $planId,
    'planName' => $planName,
    'recA' => $recA,
    'payA' => $payA,
    'subA' => $subA,
    'recB' => $recB,
    'payB' => $payB,
    'subB' => $subB,
    'subAlreadyRefunded' => $subAlreadyRefunded,
]);
`));

    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    ctx.setDefaultTimeout(15000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await loginAdminUi(page);
      await page.goto('/admin/subscriptions?per_page=100', { waitUntil: 'domcontentloaded' });
      const csrf = await getCsrfToken(page);

      // 1.1 Switch to Plans tab, verify #planModal accessibility & close button
      await page.locator('#btn-plans').click();
      await expect(page.locator('#tab-content-plans')).toBeVisible();
      await page.locator('button[data-csp-click="openAddPlanModal"]').click();
      await expect(page.locator('#planModal')).toBeVisible();
      if (SHOT_PHASE === 'after') {
        await expect(page.locator('#planModal')).toHaveAttribute('role', 'dialog');
        await expect(page.locator('#planModal')).toHaveAttribute('aria-modal', 'true');
        await page.keyboard.press('Escape');
        await expect(page.locator('#planModal')).toBeHidden();
        await page.locator('button[data-csp-click="openAddPlanModal"]').click();
        await expect(page.locator('#planModal')).toBeVisible();
      }

      // 1.2 Plan failure paths: negative price + duplicate plan slug (BUG-F13-01: must NEVER 500!)
      const negPlanRes = await ctx.request.post('/admin/plans/add', {
        maxRedirects: 0,
        form: { csrf_token: csrf, name: `F13 BadNeg ${uniq}`, price: '-50', duration_days: '30' },
      });
      expect(negPlanRes.status()).toBe(302);

      const dupPlanRes = await ctx.request.post('/admin/plans/add', {
        maxRedirects: 0,
        form: { csrf_token: csrf, name: seeded.planName, price: '999', duration_days: '30' },
      });
      expect(dupPlanRes.status()).toBe(302);

      // 1.3 Happy path: Create Plan -> Edit via UI -> Toggle -> Active delete block -> Archive Delete
      const planTitle = `F13 Tier ${uniq}`;
      const planEdited = `F13 Tier Pro ${uniq}`;
      await page.locator('#field-name').fill(planTitle);
      await page.locator('#field-price').fill('3499.00');
      await page.locator('#field-duration').fill('45');
      await page.locator('#field-job-limit').fill('12');
      await page.locator('#field-resume-limit').fill('80');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#planForm button[type="submit"]').click(),
      ]);

      await page.locator('#btn-plans').click();
      const planRow = page.locator('#tab-content-plans table tbody tr', { hasText: planTitle });
      await expect(planRow).toBeVisible();

      // Verify Plan cache invalidated if Recruiter visits /recruiter/plans on after
      if (SHOT_PHASE === 'after') {
        const cacheEmpty = runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Core/Cache.php';
echo Cache::get('active_subscription_plans') === null ? 'NULL' : 'STALE';
`);
        expect(cacheEmpty).toBe('NULL');
      }

      // Edit Plan
      await planRow.locator('button[data-csp-click="openEditPlanModal"]').click();
      await expect(page.locator('#planModal')).toBeVisible();
      await page.locator('#field-name').fill(planEdited);
      await page.locator('#field-price').fill('3999.00');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#planForm button[type="submit"]').click(),
      ]);
      await page.locator('#btn-plans').click();
      const editedPlanRow = page.locator('#tab-content-plans table tbody tr', { hasText: planEdited });
      await expect(editedPlanRow).toBeVisible();

      // Toggle Plan Status
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        editedPlanRow.locator('form[action*="/admin/plans/toggle/"] button[type="submit"]').click(),
      ]);
      await page.locator('#btn-plans').click();
      await expect(page.locator('#tab-content-plans table tbody tr', { hasText: planEdited })).toContainText(/Inactive/i);

      // Delete Plan (soft-delete) via #nexhireConfirmSubmitBtn
      await page.locator('#tab-content-plans table tbody tr', { hasText: planEdited }).locator('form[action*="/admin/plans/delete/"] button[type="submit"]').click();
      await expect(page.locator('#nexhireConfirmSubmitBtn')).toBeVisible();
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#nexhireConfirmSubmitBtn').click(),
      ]);
      await page.locator('#btn-plans').click();
      await expect(page.locator('#tab-content-plans table tbody')).not.toContainText(planEdited);

      // Active-subscriber plan delete block
      const delActivePlanRes = await ctx.request.post(`/admin/plans/delete/${seeded.planId}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
        form: { csrf_token: csrf },
      });
      expect(delActivePlanRes.status()).toBe(400);

      // 1.4 Toggle Auto-Renew, Approve Refund (payA -> refunded + quota reversal + notification), Reject Refund (subB -> rejected + guard against subAlreadyRefunded)
      await page.locator('#btn-logs').click();
      const rowA = page.locator('#tab-content-logs table tbody tr', { hasText: recAEmail });
      await expect(rowA).toBeVisible();

      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        rowA.locator('form[action*="/admin/subscriptions/toggle-autorenew/"] button[type="submit"]').click(),
      ]);

      // Approve Refund on Recruiter A
      const rowA2 = page.locator('#tab-content-logs table tbody tr', { hasText: recAEmail });
      await rowA2.locator(`form[action*="/admin/payments/refund/${seeded.payA}"] button[type="submit"]`).click();
      await expect(page.locator('#nexhireConfirmSubmitBtn')).toBeVisible();
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#nexhireConfirmSubmitBtn').click(),
      ]);

      const refundDb = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
require_once 'app/Services/RecruiterSubscriptionService.php';
$db = getDB();
$quota = RecruiterSubscriptionService::getSubscriptionQuota(${seeded.recA});
echo json_encode([
    'payStatus' => $db->query("SELECT status FROM payments WHERE id = ${seeded.payA}")->fetchColumn(),
    'refundedAmt' => (float)$db->query("SELECT refunded_amount FROM payments WHERE id = ${seeded.payA}")->fetchColumn(),
    'subStatus' => $db->query("SELECT status FROM user_subscriptions WHERE id = ${seeded.subA}")->fetchColumn(),
    'subRefStatus' => $db->query("SELECT refund_status FROM user_subscriptions WHERE id = ${seeded.subA}")->fetchColumn(),
    'planName' => $quota['plan_name'] ?? '',
    'notifCount' => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = ${seeded.recA} AND title LIKE '%Refund%'")->fetchColumn(),
]);
`));
      expect(refundDb.payStatus).toBe('refunded');
      expect(refundDb.refundedAmt).toBe(1999);
      expect(refundDb.subStatus).toBe('cancelled');
      expect(refundDb.subRefStatus).toBe('refunded');
      expect(refundDb.planName).toBe('Free Starter');
      if (SHOT_PHASE === 'after') {
        expect(refundDb.notifCount).toBeGreaterThanOrEqual(1);
      }

      // Reject Refund on Recruiter B + verify already-refunded state guard
      const rowB = page.locator('#tab-content-logs table tbody tr', { hasText: recBEmail }).first();
      await rowB.locator(`form[action*="/admin/subscriptions/reject-refund/${seeded.subB}"] button[type="submit"]`).click();
      await expect(page.locator('#nexhireConfirmSubmitBtn')).toBeVisible();
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#nexhireConfirmSubmitBtn').click(),
      ]);

      // Attempt to reject an ALREADY refunded subscription must not overwrite refund_status = 'refunded'
      if (SHOT_PHASE === 'after') {
        await ctx.request.post(`/admin/subscriptions/reject-refund/${seeded.subAlreadyRefunded}`, {
          maxRedirects: 0,
          form: { csrf_token: csrf },
        });
        const guardedStatus = runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
echo getDB()->query("SELECT refund_status FROM user_subscriptions WHERE id = ${seeded.subAlreadyRefunded}")->fetchColumn();
`);
        expect(guardedStatus).toBe('refunded');
      }

      // 1.5 Webhooks Audit tab & Subscriptions CSV export
      await page.locator('#btn-webhooks').click();
      await expect(page.locator('#tab-content-webhooks')).toBeVisible();

      const exportRes = await ctx.request.get('/admin/subscriptions/export?type=subscriptions&format=csv');
      expect(exportRes.status()).toBe(200);
      expect(exportRes.headers()['content-type'] || '').toContain('text/csv');

      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });

  test('2. Admin Coupons CRUD & Live Recruiter Checkout Effect (BUG-F13-02, Rule #6)', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(180000);
    const uniq = `${Date.now()}`.slice(-6);
    const couponCode = `F13SAVE${uniq}`;
    const base = baseURL || 'http://localhost:8000';

    const planId = Number(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
echo (int)getDB()->query("SELECT id FROM subscription_plans WHERE is_active = 1 AND deleted_at IS NULL AND price > 0 ORDER BY id ASC LIMIT 1")->fetchColumn();
`));

    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    ctx.setDefaultTimeout(15000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    const recCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    recCtx.setDefaultTimeout(15000);
    const recPage = await recCtx.newPage();

    try {
      await loginAdminUi(page);
      await page.goto('/admin/subscriptions', { waitUntil: 'domcontentloaded' });
      const csrf = await getCsrfToken(page);

      // 2.1 Invalid coupon guards (malformed / 0% / inverted dates)
      for (const badForm of [
        { csrf_token: csrf, code: '!!BAD!!', discount_percent: '20' },
        { csrf_token: csrf, code: `F13ZERO${uniq}`, discount_percent: '0' },
        { csrf_token: csrf, code: `F13OVER${uniq}`, discount_percent: '150' },
      ]) {
        const res = await ctx.request.post('/admin/coupons/add', { maxRedirects: 0, form: badForm });
        expect(res.status()).toBe(302);
      }

      if (SHOT_PHASE === 'after') {
        await ctx.request.post('/admin/coupons/add', {
          maxRedirects: 0,
          form: {
            csrf_token: csrf,
            code: `F13INV${uniq}`,
            discount_percent: '20',
            starts_at: '2030-12-31',
            expires_at: '2030-01-01',
          },
        });
        const invExists = runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
echo (int)getDB()->query("SELECT COUNT(*) FROM coupons WHERE code = 'F13INV${uniq}'")->fetchColumn();
`);
        expect(invExists).toBe('0');
      }

      // 2.2 Create coupon via UI -> Edit via #editCouponModal -> verify on Recruiter Checkout -> Toggle inactive -> Delete
      await page.locator('#btn-coupons').click();
      await expect(page.locator('#tab-content-coupons')).toBeVisible();
      await page.locator('#couponCode').fill(couponCode);
      await page.locator('#couponDiscountPercent').fill('25');
      await page.locator('#couponMaxUses').fill('5');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#tab-content-coupons form[action*="/admin/coupons/add"] button[type="submit"]').click(),
      ]);

      await page.locator('#btn-coupons').click();
      const cRow = page.locator('#tab-content-coupons table tbody tr', { hasText: couponCode });
      await expect(cRow).toBeVisible();

      // Edit Coupon via #editCouponModal
      await cRow.locator('button[data-csp-click="openEditCouponModal"]').click();
      await expect(page.locator('#editCouponModal')).toBeVisible();
      if (SHOT_PHASE === 'after') {
        await expect(page.locator('#editCouponModal')).toHaveAttribute('role', 'dialog');
        await expect(page.locator('#editCouponModal')).toHaveAttribute('aria-modal', 'true');
        await page.keyboard.press('Escape');
        await expect(page.locator('#editCouponModal')).toBeHidden();
        await cRow.locator('button[data-csp-click="openEditCouponModal"]').click();
        await expect(page.locator('#editCouponModal')).toBeVisible();
      }
      await page.locator('#edit-coupon-discount').fill('40');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#editCouponForm button[type="submit"]').click(),
      ]);
      await page.locator('#btn-coupons').click();
      await expect(page.locator('#tab-content-coupons table tbody tr', { hasText: couponCode })).toContainText('40% Off');

      // 2.3 Verify live Recruiter Checkout applies 40% coupon, then rejects after Admin deactivation!
      await loginStandardUserUi(recPage, manifest.emails.recruiter_approved, manifest.password);
      await recPage.goto(`/recruiter/plans`, { waitUntil: 'domcontentloaded' });
      const recCsrf = await getCsrfToken(recPage);
      const valOkRes = await recCtx.request.post('/api/coupons/validate', {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': recCsrf },
        form: { csrf_token: recCsrf, plan_id: String(planId), code: couponCode },
      });
      expect(valOkRes.status()).toBe(200);
      const valOkJson = await valOkRes.json();
      expect(valOkJson.success).toBe(true);
      expect(Number(valOkJson.discount_percent)).toBe(40);

      // Admin deactivates coupon
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#tab-content-coupons table tbody tr', { hasText: couponCode }).locator('form[action*="/admin/coupons/toggle/"] button[type="submit"]').click(),
      ]);
      const valOffRes = await recCtx.request.post('/api/coupons/validate', {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': recCsrf },
        form: { csrf_token: recCsrf, plan_id: String(planId), code: couponCode },
      });
      const valOffJson = await valOffRes.json();
      expect(valOffJson.success).toBe(false);

      // Delete coupon via #nexhireConfirmSubmitBtn
      await page.locator('#btn-coupons').click();
      await page.locator('#tab-content-coupons table tbody tr', { hasText: couponCode }).locator('form[action*="/admin/coupons/delete/"] button[type="submit"]').click();
      await expect(page.locator('#nexhireConfirmSubmitBtn')).toBeVisible();
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#nexhireConfirmSubmitBtn').click(),
      ]);
      await page.locator('#btn-coupons').click();
      await expect(page.locator('#tab-content-coupons table tbody')).not.toContainText(couponCode);

      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await recCtx.close();
      await ctx.close();
    }
  });

  test('3. Admin Payments Attention Queue (Reconcile/Dismiss/Retry) & Reports Hub + Hiring Reports + Exports', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(180000);
    const uniq = `${Date.now()}${Math.floor(Math.random() * 90 + 10)}`;
    const candEmail = `f13_cand_${uniq}@example.test`;
    const base = baseURL || 'http://localhost:8000';

    const seeded = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
require_once 'app/Core/Crypto.php';
require_once 'app/Core/Model.php';
require_once 'app/Models/User.php';
$db = getDB();
$um = new User();

$uid = $um->create([
    'full_name' => 'F13 Attention User',
    'email' => '${candEmail}',
    'mobile' => '95${uniq.slice(-8)}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'recruiter',
    'status' => 'active',
    'email_verified' => 1,
    'mobile_verified' => 1,
]);

// Stale pending payment needing attention
$db->prepare("INSERT INTO payments (user_id, amount, currency, status, payment_method, transaction_id, gateway, entity_type, needs_attention, attention_reason, created_at) VALUES (?, 999.00, 'INR', 'pending', 'razorpay', 'TXN-F13-PEND-${uniq}', 'razorpay', 'subscription', 1, 'F13 stale pending order', DATE_SUB(NOW(), INTERVAL 25 MINUTE))")->execute([$uid]);
$payPend = (int)$db->lastInsertId();

// Failed refund payment to dismiss / retry
$db->prepare("INSERT INTO payments (user_id, amount, currency, status, payment_method, transaction_id, gateway, entity_type, needs_attention, attention_reason, refund_error, created_at) VALUES (?, 1499.00, 'INR', 'paid', 'razorpay', 'TXN-F13-ATT-${uniq}', 'razorpay', 'subscription', 1, 'F13 flag review test', 'Transient error', NOW())")->execute([$uid]);
$payFlag = (int)$db->lastInsertId();

// Sample hiring record for Hiring Reports
$recApproved = (int)$db->query("SELECT id FROM users WHERE role = 'recruiter' ORDER BY id ASC LIMIT 1")->fetchColumn();
$db->prepare("INSERT INTO hiring_records (job_id, company_id, candidate_id, recruiter_id, application_id, candidate_name, job_title, company_name, offered_salary, hired_date, status) VALUES (1, 1, ?, ?, 1, 'F13 Hired Dev ${uniq}', 'F13 Senior Role', 'F1 Approved Tech', 95000.00, CURDATE(), 'joined')")->execute([$uid, $recApproved]);

echo json_encode(['uid' => $uid, 'payPend' => $payPend, 'payFlag' => $payFlag]);
`));

    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    ctx.setDefaultTimeout(15000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await loginAdminUi(page);

      // 3.1 Payments Needing Attention actions
      await page.goto('/admin/payments/attention', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('body')).toContainText(`TXN-F13-PEND-${uniq}`);
      await expect(page.locator('body')).toContainText(`TXN-F13-ATT-${uniq}`);

      const flagRow = page.locator('table tbody tr', { hasText: `TXN-F13-ATT-${uniq}` });
      await flagRow.locator(`form[action*="/admin/payments/resolve/${seeded.payFlag}"] button[type="submit"]`).click();
      await expect(page.locator('#nexhireConfirmSubmitBtn')).toBeVisible();
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#nexhireConfirmSubmitBtn').click(),
      ]);
      await expect(page.locator('body')).not.toContainText(`TXN-F13-ATT-${uniq}`);

      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('form[action*="/admin/payments/reconcile-all"] button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).toContainText(/Reconciliation checked/i);

      // 3.2 Reports Hub tabs & Financial Filters + Exports
      for (const tab of ['summary', 'users', 'jobs', 'recruiters', 'applications', 'activity', 'financial']) {
        await page.goto(`/admin/reports?tab=${tab}`, { waitUntil: 'domcontentloaded' });
        await expect(page.locator('body')).not.toContainText(/Fatal error|Uncaught/i);
      }
      await page.goto('/admin/reports?tab=financial&status=paid', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('body')).toContainText(/Gross Revenue|Net Profit|Total Refunds/i);

      const repCsv = await ctx.request.get('/admin/reports/export?type=financial&format=csv');
      expect(repCsv.status()).toBe(200);
      expect(repCsv.headers()['content-type'] || '').toContain('text/csv');

      // 3.3 Hiring Reports + Export
      await page.goto('/admin/hiring-reports?status=joined', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('body')).toContainText(`F13 Hired Dev ${uniq}`);
      const hireCsv = await ctx.request.get('/admin/hiring-reports/export?type=hiring&format=csv');
      expect(hireCsv.status()).toBe(200);

      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });

  test('4. Admin Ads Hub approval, reject+refund, suspend/terminate, PJAX repeat-load guard (BUG-F13-04), CSRF 419 & RBAC (Rules #14 & #18)', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(240000);
    const uniq = `${Date.now()}${Math.floor(Math.random() * 90 + 10)}`;
    const recAdEmail = `f13_recad_${uniq}@example.test`;
    const modEmail = `f13_mod_${uniq}@example.test`;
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
$plId = (int)$db->query("SELECT id FROM ad_placements WHERE is_active = 1 ORDER BY id ASC LIMIT 1")->fetchColumn();
$pkgId = (int)$db->query("SELECT id FROM ad_packages WHERE is_active = 1 ORDER BY id ASC LIMIT 1")->fetchColumn();

$recAd = $um->create([
    'full_name' => 'F13 Advertiser Recruiter',
    'email' => '${recAdEmail}',
    'mobile' => '94${uniq.slice(-8)}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'recruiter',
    'status' => 'active',
    'email_verified' => 1,
    'mobile_verified' => 1,
]);
$db->prepare("INSERT INTO companies (name, slug, status, is_active, is_verified, company_document_status) VALUES ('F13 Ads Corp ${uniq}', 'f13-ads-corp-${uniq}', 'active', 1, 0, 'pending')")->execute();
$compId = (int)$db->lastInsertId();
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, owner_document_status, account_type) VALUES (?, ?, 'approved', 'company')")->execute([$recAd, $compId]);
$db->prepare("INSERT INTO jobs (recruiter_id, company_id, category_id, title, slug, description, job_type, work_type, status, deadline) VALUES (?, ?, ?, 'F13 Promoted Job', 'f13-promoted-job-${uniq}', 'Sponsored listing', 'full_time', 'remote', 'active', DATE_ADD(CURDATE(), INTERVAL 15 DAY))")->execute([$recAd, $compId, $catId]);
$jobId = (int)$db->lastInsertId();

// Paid booking 1: Approve flow
$db->prepare("INSERT INTO payments (user_id, amount, currency, status, payment_method, transaction_id, gateway, entity_type, created_at) VALUES (?, 1178.82, 'INR', 'paid', 'razorpay', 'TXN-F13-AD1-${uniq}', 'razorpay', 'ad_booking', NOW())")->execute([$recAd]);
$pay1 = (int)$db->lastInsertId();
$db->prepare("INSERT INTO ad_bookings (booking_reference, user_id, placement_id, package_id, ad_type, promoted_type, promoted_id, campaign_name, headline, description_text, destination_url, start_date, end_date, price_paid, gst_amount, total_amount, status, payment_id, created_at) VALUES ('F13-BK-APP-${uniq}', ?, ?, ?, 'sponsored_job', 'job', ?, 'F13 Approve Campaign', 'F13 Approve Headline', 'Campaign desc', '/jobs/f13-promoted-job-${uniq}', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 3 DAY), 999.00, 179.82, 1178.82, 'paid_pending_review', ?, NOW())")->execute([$recAd, $plId, $pkgId, $jobId, $pay1]);
$bkApprove = (int)$db->lastInsertId();

// Paid booking 2: Reject & Refund flow
$db->prepare("INSERT INTO payments (user_id, amount, currency, status, payment_method, transaction_id, gateway, entity_type, created_at) VALUES (?, 1178.82, 'INR', 'paid', 'razorpay', 'TXN-F13-AD2-${uniq}', 'razorpay', 'ad_booking', NOW())")->execute([$recAd]);
$pay2 = (int)$db->lastInsertId();
$db->prepare("INSERT INTO ad_bookings (booking_reference, user_id, placement_id, package_id, ad_type, promoted_type, promoted_id, campaign_name, headline, description_text, destination_url, start_date, end_date, price_paid, gst_amount, total_amount, status, payment_id, created_at) VALUES ('F13-BK-REJ-${uniq}', ?, ?, ?, 'sponsored_job', 'job', ?, 'F13 Reject Campaign', 'F13 Reject Headline', 'Campaign desc', '/jobs/f13-promoted-job-${uniq}', DATE_ADD(CURDATE(), INTERVAL 1 DAY), DATE_ADD(CURDATE(), INTERVAL 4 DAY), 999.00, 179.82, 1178.82, 'paid_pending_review', ?, NOW())")->execute([$recAd, $plId, $pkgId, $jobId, $pay2]);
$bkReject = (int)$db->lastInsertId();

// Scoped support moderator without billing or ads access
$modId = $um->create([
    'full_name' => 'F13 Scoped Support',
    'email' => '${modEmail}',
    'mobile' => '93${uniq.slice(-8)}',
    'password_hash' => User::hashPassword('${manifest.password}'),
    'role' => 'admin',
    'admin_tier' => 'support_admin',
    'status' => 'active',
    'email_verified' => 1,
    'mobile_verified' => 1,
    'two_factor_enabled' => 1,
    'two_factor_secret' => '${manifest.admin_totp}',
]);

echo json_encode([
    'recAd' => $recAd,
    'jobId' => $jobId,
    'plId' => $plId,
    'bkApprove' => $bkApprove,
    'bkReject' => $bkReject,
    'pay2' => $pay2,
    'modId' => $modId,
]);
`));

    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    ctx.setDefaultTimeout(15000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await loginAdminUi(page);

      // 4.1 PJAX repeat navigation guard (catches BUG-F13-04 const ADS_CUR_SYM SyntaxError on /admin/ads!)
      await page.goto('/admin/ads', { waitUntil: 'domcontentloaded' });
      const dashLink = page.locator('aside a[href*="/admin/dashboard"]').first();
      const adsLink = page.locator('aside a[href*="/admin/ads"]').first();
      if ((await dashLink.isVisible().catch(() => false)) && (await adsLink.isVisible().catch(() => false))) {
        await dashLink.click();
        await page.waitForURL(/\/admin\/dashboard/, { timeout: 10000 });
        await adsLink.click();
        await page.waitForURL(/\/admin\/ads/, { timeout: 10000 });
      }
      if (SHOT_PHASE === 'after') {
        expect(mon.pageErrors).toEqual([]);
      }

      // 4.2 Preview Modal (#adminPreviewModal) & History Modal (#historyModal)
      const rowApp = page.locator('#tab-moderation table tbody tr', { hasText: `F13-BK-APP-${uniq}` });
      await expect(rowApp).toBeVisible();
      await rowApp.locator('button[data-csp-click="openAdminPreviewModal"]').click();
      await expect(page.locator('#adminPreviewModal')).toBeVisible();
      if (SHOT_PHASE === 'after') {
        await expect(page.locator('#adminPreviewModal')).toHaveAttribute('role', 'dialog');
        await expect(page.locator('#adminPreviewModal')).toHaveAttribute('aria-modal', 'true');
        await page.keyboard.press('Escape');
        await expect(page.locator('#adminPreviewModal')).toBeHidden();
      } else {
        await page.locator('button[data-csp-click="closeAdminPreviewModal"]').first().click();
      }

      await rowApp.locator('button[data-csp-click="openHistoryModal"]').click();
      await expect(page.locator('#historyModal')).toBeVisible();
      if (SHOT_PHASE === 'after') {
        await expect(page.locator('#historyModal')).toHaveAttribute('role', 'dialog');
        await expect(page.locator('#historyModal')).toHaveAttribute('aria-modal', 'true');
        await page.keyboard.press('Escape');
        await expect(page.locator('#historyModal')).toBeHidden();
      } else {
        await page.locator('button[data-csp-click="closeHistoryModal"]').first().click();
      }

      // 4.3 Approve pending ad booking -> Active + jobs.is_featured = 1 + Recruiter notification
      await rowApp.locator(`form[action*="/admin/ads/approve/${seeded.bkApprove}"] button[type="submit"]`).click();
      await expect(page.locator('#nexhireConfirmSubmitBtn')).toBeVisible();
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#nexhireConfirmSubmitBtn').click(),
      ]);

      const appDb = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();
echo json_encode([
    'bkStatus' => $db->query("SELECT status FROM ad_bookings WHERE id = ${seeded.bkApprove}")->fetchColumn(),
    'featured' => (int)$db->query("SELECT is_featured FROM jobs WHERE id = ${seeded.jobId}")->fetchColumn(),
    'notif' => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = ${seeded.recAd} AND title = 'Ad Campaign Approved'")->fetchColumn(),
]);
`));
      expect(appDb.bkStatus).toBe('active');
      expect(appDb.featured).toBe(1);
      expect(appDb.notif).toBeGreaterThanOrEqual(1);

      // 4.4 Reject pending ad booking via #rejectModal -> rejected_refunded + payments refunded + recruiter notification (Rule #14 & #18)
      const rowRej = page.locator('#tab-moderation table tbody tr', { hasText: `F13-BK-REJ-${uniq}` });
      await expect(rowRej).toBeVisible();
      await rowRej.locator('button[data-csp-click="openRejectModal"]').click();
      await expect(page.locator('#rejectModal')).toBeVisible();
      if (SHOT_PHASE === 'after') {
        await expect(page.locator('#rejectModal')).toHaveAttribute('role', 'dialog');
        await expect(page.locator('#rejectModal')).toHaveAttribute('aria-modal', 'true');
      }
      await page.locator('#rejectForm textarea[name="rejection_reason"]').fill(`F13 Policy Violation ${uniq}`);
      await page.locator('#rejectForm textarea[name="admin_notes"]').fill('Internal QA rejection test');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#rejectForm button[type="submit"]').click(),
      ]);

      const rejDb = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();
echo json_encode([
    'bkStatus' => $db->query("SELECT status FROM ad_bookings WHERE id = ${seeded.bkReject}")->fetchColumn(),
    'bkReason' => $db->query("SELECT rejection_reason FROM ad_bookings WHERE id = ${seeded.bkReject}")->fetchColumn(),
    'payStatus' => $db->query("SELECT status FROM payments WHERE id = ${seeded.pay2}")->fetchColumn(),
    'refundedAmt' => (float)$db->query("SELECT refunded_amount FROM payments WHERE id = ${seeded.pay2}")->fetchColumn(),
    'notif' => (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = ${seeded.recAd} AND title LIKE '%Rejected & Refunded%'")->fetchColumn(),
]);
`));
      expect(rejDb.bkStatus).toBe('rejected_refunded');
      expect(rejDb.bkReason).toContain(`F13 Policy Violation ${uniq}`);
      expect(rejDb.payStatus).toBe('refunded');
      expect(rejDb.refundedAmt).toBe(1178.82);
      expect(rejDb.notif).toBeGreaterThanOrEqual(1);

      // 4.5 Terminate Active Campaign + House Banner Ad XSS URL block + Create/Delete House Banner + Export CSV
      await page.locator('button[data-csp-click="showTab"][data-csp-arg0="tab-active"]').click();
      const actRow = page.locator('#tab-active table tbody tr', { hasText: `F13-BK-APP-${uniq}` });
      await expect(actRow).toBeVisible();
      await actRow.locator(`form[action*="/admin/ads/cancel/${seeded.bkApprove}"] button[type="submit"]`).click();
      await expect(page.locator('#nexhireConfirmSubmitBtn')).toBeVisible();
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#nexhireConfirmSubmitBtn').click(),
      ]);

      const csrf = await getCsrfToken(page);
      const xssAdRes = await ctx.request.post('/admin/ads/add', {
        maxRedirects: 0,
        form: { csrf_token: csrf, title: `F13 XSS Ad ${uniq}`, placement: 'banner', ad_type: 'image', link_url: 'javascript:alert(1)' },
      });
      expect(xssAdRes.status()).toBe(302);
      const xssCreated = runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
echo (int)getDB()->query("SELECT COUNT(*) FROM ads WHERE title = 'F13 XSS Ad ${uniq}'")->fetchColumn();
`);
      expect(xssCreated).toBe('0');

      const adExpRes = await ctx.request.get('/admin/ads/export');
      expect(adExpRes.status()).toBe(200);
      expect(adExpRes.headers()['content-type'] || '').toContain('text/csv');

      // 4.6 CSRF 419 check
      for (const [ep, form] of [
        ['/admin/plans/add', { csrf_token: 'bad_f13', name: 'Bad' }],
        ['/admin/coupons/add', { csrf_token: 'bad_f13', code: 'BAD99' }],
        ['/admin/ads/add', { csrf_token: 'bad_f13', title: 'Bad Ad' }],
        [`/admin/payments/refund/${seeded.pay2}`, { csrf_token: 'bad_f13' }],
      ] as const) {
        const r = await ctx.request.post(ep, { maxRedirects: 0, form });
        expect(r.status()).toBe(419);
      }

      // 4.7 Cross-role & Tier RBAC: support_admin / Seeker / Recruiter blocked (403); Anonymous -> 302 /admin-login
      const modCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      const modPage = await modCtx.newPage();
      try {
        await loginAdminUi(modPage, modEmail, manifest.password, manifest.admin_totp);
        for (const p of ['/admin/subscriptions', '/admin/payments/attention', '/admin/ads']) {
          const r = await modCtx.request.get(p, { maxRedirects: 0 });
          expect([302, 403]).toContain(r.status());
        }
      } finally {
        await modCtx.close();
      }

      const anonCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      try {
        for (const p of ['/admin/subscriptions', '/admin/payments/attention', '/admin/ads', '/admin/reports']) {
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
        for (const p of ['/admin/subscriptions', '/admin/payments/attention', '/admin/ads']) {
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
        { key: 'admin_subscriptions', path: '/admin/subscriptions' },
        { key: 'admin_payments_attention', path: '/admin/payments/attention' },
        { key: 'admin_ads', path: '/admin/ads' },
        { key: 'admin_reports_financial', path: '/admin/reports?tab=financial' },
        { key: 'admin_hiring_reports', path: '/admin/hiring-reports' },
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
