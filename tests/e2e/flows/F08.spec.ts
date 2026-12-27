import { test, expect, Page, Browser, BrowserContext } from '@playwright/test';
import crypto from 'node:crypto';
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
const SHOTS_DIR = path.join(ROOT_DIR, 'test-results', 'flows', 'F08', SHOT_PHASE);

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
  return execFileSync('php', [], {
    cwd: ROOT_DIR,
    input: `<?php\n${scriptBody}`,
    env: {
      ...process.env,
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

async function openF8User(browser: Browser, email: string, baseURL?: string): Promise<{ context: BrowserContext; page: Page }> {
  const url = baseURL || 'http://127.0.0.1:8012';
  const context = await browser.newContext({ baseURL: url, ignoreHTTPSErrors: true });
  const page = await context.newPage();
  await loginViaUi(page, email, manifest.password);
  return { context, page };
}

interface F8Fixtures {
  recruiterId: number;
  growthPlanId: number;
  enterprisePlanId: number;
  freePlanId: number;
  trialEmail: string;
  trialUid: number;
  refundEmail: string;
  refundUid: number;
  expiredEmail: string;
  expiredUid: number;
  teammateEmail: string;
  teammateUid: number;
  repurchaseEmail: string;
  repurchaseUid: number;
  freeCouponCode: string;
  stripeSecret: string;
}

let fx: F8Fixtures;

function setupF8Fixtures(): F8Fixtures {
  const raw = runTestingPhp(`
    require 'app/Config/database.php';
    require 'app/Config/constants.php';
    $pdo = getDB();
    $passHash = password_hash(${JSON.stringify(manifest.password)}, PASSWORD_BCRYPT);

    // Deterministic cleanup of prior F8 fixtures
    $pdo->exec("DELETE FROM coupons WHERE code IN ('F8FREE100', 'F8REUSE20')");
    $pdo->exec("DELETE FROM payments WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f8_%@example.test')");
    $pdo->exec("DELETE FROM user_subscriptions WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f8_%@example.test')");
    $pdo->exec("DELETE FROM company_team_members WHERE email LIKE 'f8_%@example.test'");
    $pdo->exec("DELETE FROM recruiter_profiles WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f8_%@example.test')");
    $pdo->exec("DELETE FROM companies WHERE slug LIKE 'f8-comp-%'");
    $pdo->exec("DELETE FROM users WHERE email LIKE 'f8_%@example.test'");

    $recId = (int)${manifest.users.recruiter_approved};
    $compAId = (int)${manifest.companies.approved};
    $growthId = (int)${manifest.plans['growth-hiring']};
    $entId = (int)${manifest.plans['enterprise-scale']};
    $freeId = (int)${manifest.plans['free-starter']};

    // Reset approved recruiter subscription & payments cleanly
    $pdo->prepare("UPDATE user_subscriptions SET plan_id = ?, status = 'active', is_trial = 0, auto_renew = 1, refund_requested = 0, refund_status = 'none', jobs_posted = 2, resumes_viewed = 0, job_post_limit = 25, resume_view_limit = 250, starts_at = DATE_SUB(NOW(), INTERVAL 1 DAY), ends_at = DATE_ADD(NOW(), INTERVAL 29 DAY) WHERE user_id = ? AND status = 'active'")
        ->execute([$growthId, $recId]);

    // Helper creating isolated F8 recruiter + company
    $makeRec = static function(PDO $pdo, string $email, string $name, string $slugSuffix) use ($passHash): array {
        $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified, created_at, updated_at) VALUES (?, ?, ?, 'recruiter', 'active', 1, NOW(), NOW())")
            ->execute([$name, $email, $passHash]);
        $uid = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO companies (name, slug, description, is_verified, company_document_status, created_at, updated_at) VALUES (?, ?, 'F8 QA Company', 1, 'approved', NOW(), NOW())")
            ->execute([$name . ' Co', 'f8-comp-' . $slugSuffix]);
        $cid = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO recruiter_profiles (user_id, company_id, account_type, owner_document_status, created_at, updated_at) VALUES (?, ?, 'company', 'approved', NOW(), NOW())")
            ->execute([$uid, $cid]);
        return [$uid, $cid];
    };

    [$trialUid]      = $makeRec($pdo, 'f8_trial@example.test', 'F8 Trial Recruiter', 'trial');
    [$refundUid]     = $makeRec($pdo, 'f8_refund@example.test', 'F8 Refund Recruiter', 'refund');
    [$expiredUid]    = $makeRec($pdo, 'f8_expired@example.test', 'F8 Expired Recruiter', 'expired');
    [$repurchaseUid] = $makeRec($pdo, 'f8_repurchase@example.test', 'F8 Repurchase Recruiter', 'repurch');

    // Non-billing teammate inside Company A (role = 'interviewer' -> no manage_billing permission)
    $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified, created_at, updated_at) VALUES ('F8 Non-Billing Teammate', 'f8_teammate@example.test', ?, 'recruiter', 'active', 1, NOW(), NOW())")
        ->execute([$passHash]);
    $teammateUid = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO recruiter_profiles (user_id, company_id, account_type, owner_document_status, created_at, updated_at) VALUES (?, ?, 'company', 'approved', NOW(), NOW())")
        ->execute([$teammateUid, $compAId]);
    $pdo->prepare("INSERT INTO company_team_members (company_id, user_id, invited_by, email, full_name, team_role, status, invited_at, accepted_at) VALUES (?, ?, ?, 'f8_teammate@example.test', 'F8 Non-Billing Teammate', 'interviewer', 'active', NOW(), NOW())")
        ->execute([$compAId, $teammateUid, $recId]);

    // Seed eligible paid subscription + payment for f8_refund (age 2 days, 1 job, 1 resume, auto_renew=1)
    $pdo->prepare("INSERT INTO payments (user_id, entity_type, entity_id, amount, currency, payment_method, gateway, transaction_id, invoice_number, status, created_at) VALUES (?, 'subscription', ?, 1999.00, 'INR', 'Razorpay Gateway', 'razorpay', 'pay_f8_refund_001', 'INV-F8-REFUND-001', 'paid', DATE_SUB(NOW(), INTERVAL 2 DAY))")
        ->execute([$refundUid, $growthId]);
    $refundPayId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO user_subscriptions (user_id, plan_id, starts_at, ends_at, status, jobs_posted, resumes_viewed, payment_id, is_trial, auto_renew, plan_name, plan_price, job_post_limit, resume_view_limit) VALUES (?, ?, DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_ADD(NOW(), INTERVAL 28 DAY), 'active', 1, 1, ?, 0, 1, 'Growth Hiring', 1999.00, 25, 250)")
        ->execute([$refundUid, $growthId, $refundPayId]);
    $refundSubId = (int)$pdo->lastInsertId();
    $pdo->prepare("UPDATE payments SET subscription_id = ? WHERE id = ?")->execute([$refundSubId, $refundPayId]);

    // Seed expired subscription + failed auto-renew payment for f8_expired
    $pdo->prepare("INSERT INTO user_subscriptions (user_id, plan_id, starts_at, ends_at, status, jobs_posted, resumes_viewed, is_trial, auto_renew, plan_name, plan_price, job_post_limit, resume_view_limit) VALUES (?, ?, DATE_SUB(NOW(), INTERVAL 35 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY), 'expired', 5, 10, 0, 1, 'Growth Hiring', 1999.00, 25, 250)")
        ->execute([$expiredUid, $growthId]);
    $expSubId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO payments (user_id, subscription_id, entity_type, entity_id, amount, currency, payment_method, gateway, transaction_id, invoice_number, status, created_at) VALUES (?, ?, 'subscription', ?, 1999.00, 'INR', 'Stripe Card', 'stripe', 'pi_f8_failed_001', 'INV-F8-FAIL-001', 'failed', DATE_SUB(NOW(), INTERVAL 2 DAY))")
        ->execute([$expiredUid, $expSubId, $growthId]);

    // Seed active paid subscription (10 remaining days, used quota 4 jobs / 12 resumes) for f8_repurchase (Rule #5)
    $pdo->prepare("INSERT INTO user_subscriptions (user_id, plan_id, starts_at, ends_at, status, jobs_posted, resumes_viewed, is_trial, auto_renew, plan_name, plan_price, job_post_limit, resume_view_limit) VALUES (?, ?, DATE_SUB(NOW(), INTERVAL 20 DAY), DATE_ADD(NOW(), INTERVAL 10 DAY), 'active', 4, 12, 0, 1, 'Growth Hiring', 1999.00, 25, 250)")
        ->execute([$repurchaseUid, $growthId]);

    // Seed 100% coupon F8FREE100 (1 use per user)
    $pdo->prepare("INSERT INTO coupons (code, discount_percent, starts_at, max_uses, max_uses_per_user, used_count, expires_at, is_active) VALUES ('F8FREE100', 100.00, DATE_SUB(NOW(), INTERVAL 1 DAY), 20, 1, 0, DATE_ADD(NOW(), INTERVAL 10 DAY), 1)")
        ->execute();

    // Ensure stripe_webhook_secret exists in site_settings or testing env so signed webhook E2E works deterministically
    $whSecret = 'whsec_f8_test_secret_1234567890';
    $pdo->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES ('stripe_webhook_secret', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")
        ->execute([$whSecret]);
    if (file_exists('app/Core/Cache.php')) {
        require_once 'app/Core/Cache.php';
        Cache::flush();
    }

    echo json_encode([
        'recruiterId'      => $recId,
        'growthPlanId'     => $growthId,
        'enterprisePlanId' => $entId,
        'freePlanId'       => $freeId,
        'trialEmail'       => 'f8_trial@example.test',
        'trialUid'         => $trialUid,
        'refundEmail'      => 'f8_refund@example.test',
        'refundUid'        => $refundUid,
        'expiredEmail'     => 'f8_expired@example.test',
        'expiredUid'       => $expiredUid,
        'teammateEmail'    => 'f8_teammate@example.test',
        'teammateUid'      => $teammateUid,
        'repurchaseEmail'  => 'f8_repurchase@example.test',
        'repurchaseUid'    => $repurchaseUid,
        'freeCouponCode'   => 'F8FREE100',
        'stripeSecret'     => $whSecret,
    ]);
  `);
  return JSON.parse(raw) as F8Fixtures;
}

function cleanupF8Fixtures(): void {
  runTestingPhp(`
    require 'app/Config/database.php';
    $pdo = getDB();
    $recId = (int)${manifest.users.recruiter_approved};
    $growthId = (int)${manifest.plans['growth-hiring']};
    $pdo->exec("DELETE FROM coupons WHERE code IN ('F8FREE100', 'F8REUSE20')");
    $pdo->exec("DELETE FROM payments WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f8_%@example.test')");
    $pdo->exec("DELETE FROM user_subscriptions WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f8_%@example.test')");
    $pdo->exec("DELETE FROM company_team_members WHERE email LIKE 'f8_%@example.test'");
    $pdo->exec("DELETE FROM recruiter_profiles WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f8_%@example.test')");
    $pdo->exec("DELETE FROM companies WHERE slug LIKE 'f8-comp-%'");
    $pdo->exec("DELETE FROM users WHERE email LIKE 'f8_%@example.test'");
    $pdo->prepare("DELETE FROM payments WHERE transaction_id LIKE 'evt_f8_%' OR transaction_id LIKE 'pi_f8_%'")->execute();
    $pdo->prepare("DELETE FROM user_subscriptions WHERE user_id = ? AND plan_id != ?")->execute([$recId, $growthId]);
    $pdo->prepare("UPDATE user_subscriptions SET plan_id = ?, status = 'active', is_trial = 0, auto_renew = 1, refund_requested = 0, refund_status = 'none', jobs_posted = 2, resumes_viewed = 0, job_post_limit = 25, resume_view_limit = 250, starts_at = DATE_SUB(NOW(), INTERVAL 1 DAY), ends_at = DATE_ADD(NOW(), INTERVAL 29 DAY) WHERE user_id = ?")->execute([$growthId, $recId]);
  `);
}

async function measureLayout(page: Page) {
  return await page.evaluate(() => ({
    scrollWidth: Math.round(document.documentElement.scrollWidth),
    clientWidth: Math.round(document.documentElement.clientWidth),
  }));
}

test.describe('Flow F08 — Recruiter Plans, Checkout, Coupons & Billing', () => {
  test.beforeAll(() => {
    ensureDir(SHOTS_DIR);
    fx = setupF8Fixtures();
  });

  test.afterAll(() => {
    cleanupF8Fixtures();
  });

  test('1. Plans Tier Copy, 1-Trial-Per-User (Rule #4), Checkout Modal UX & Auto-Renew', async ({ browser, baseURL }) => {
    // Part A: Fresh unsubscribed recruiter f8_trial
    const { context: tCtx, page: tPage } = await openF8User(browser, fx.trialEmail, baseURL);
    const mon = attachRuntimeMonitors(tPage);

    try {
      await tPage.goto('/recruiter/plans', { waitUntil: 'domcontentloaded' });
      const plansText = await tPage.locator('#dashboard-tab-content').innerText();
      // Copy parity: Free Starter tier (NOT "default Free Trial" before claiming a trial!)
      expect(plansText).toContain('Free Starter tier');
      expect(plansText).not.toContain('default Free Trial');

      // BUG-F08-01: #checkoutModal must have role="dialog", aria-modal="true", close via X and Escape
      const coModal = tPage.locator('#checkoutModal');
      const buyBtn = tPage.locator(`[data-csp-click="openCheckoutModal"][data-csp-arg0="${fx.growthPlanId}"]`).first();
      await assertModalCloseUX(tPage, buyBtn, coModal, coModal.locator('[aria-label="Close"]').first());
      await expect(coModal).toHaveAttribute('role', 'dialog');
      await expect(coModal).toHaveAttribute('aria-modal', 'true');

      // Claim 14-day Free Trial via UI form + #nexhireConfirmModal
      const trialBtn = tPage.locator(`form[action$="/recruiter/plans/trial"]:has(input[name="plan_id"][value="${fx.growthPlanId}"]) button[type="submit"]`);
      await expect(trialBtn).toBeVisible();
      await trialBtn.click();
      await expect(tPage.locator('#nexhireConfirmSubmitBtn')).toBeVisible({ timeout: 5000 });
      await tPage.locator('#nexhireConfirmSubmitBtn').click();
      await expect(tPage.locator('body')).toContainText(/Free Trial .* active/i, { timeout: 10000 });

      // Rule #4: 2nd trial button disappears & direct POST /recruiter/plans/trial rejected!
      await expect(tPage.locator('form[action$="/recruiter/plans/trial"] button[type="submit"]')).toHaveCount(0);
      const csrf = await getCsrfToken(tPage);
      const repeatTrialRes = await tPage.request.post('/recruiter/plans/trial', {
        form: { plan_id: String(fx.enterprisePlanId), _csrf_token: csrf },
        maxRedirects: 0,
      });
      expect(repeatTrialRes.status()).toBe(302);
      const trialCount = Number(runTestingPhp(`require 'app/Config/database.php'; echo (int)getDB()->query("SELECT COUNT(*) FROM user_subscriptions WHERE user_id = ${fx.trialUid} AND is_trial = 1")->fetchColumn();`));
      expect(trialCount).toBe(1);

      // Verify trial row has Rule #3 snapshot columns populated!
      const snapName = runTestingPhp(`require 'app/Config/database.php'; echo (string)getDB()->query("SELECT plan_name FROM user_subscriptions WHERE user_id = ${fx.trialUid} AND is_trial = 1 LIMIT 1")->fetchColumn();`);
      expect(snapName).toBe('Growth Hiring');

      expect(mon.consoleErrors, `Console errors: ${mon.consoleErrors.join('; ')}`).toEqual([]);
      expect(mon.pageErrors, `Page errors: ${mon.pageErrors.join('; ')}`).toEqual([]);
      expect(mon.serverErrors, `5xx errors: ${mon.serverErrors.join('; ')}`).toEqual([]);
    } finally {
      await tCtx.close();
    }

    // Part B: Approved paid recruiter cannot claim Free Trial; Auto-renew toggle works cleanly
    const { context: rCtx, page: rPage } = await openF8User(browser, manifest.emails.recruiter_approved, baseURL);
    try {
      await rPage.goto('/recruiter/plans', { waitUntil: 'domcontentloaded' });
      const csrf = await getCsrfToken(rPage);

      // Toggle auto-renew OFF then ON
      const arBtn = rPage.locator('form[action$="/recruiter/plans/toggle-autorenew"] button[type="submit"]');
      await expect(arBtn).toContainText('Auto-Renew: Enabled');
      await arBtn.click();
      await expect(rPage.locator('form[action$="/recruiter/plans/toggle-autorenew"] button[type="submit"]')).toContainText('Auto-Renew: Disabled', { timeout: 10000 });
      await rPage.locator('form[action$="/recruiter/plans/toggle-autorenew"] button[type="submit"]').click();
      await expect(rPage.locator('form[action$="/recruiter/plans/toggle-autorenew"] button[type="submit"]')).toContainText('Auto-Renew: Enabled', { timeout: 10000 });

      // Paid active recruiter blocked from claiming trial
      await rPage.request.post('/recruiter/plans/trial', {
        form: { plan_id: String(fx.growthPlanId), _csrf_token: csrf },
        maxRedirects: 0,
      });
      const recTrials = Number(runTestingPhp(`require 'app/Config/database.php'; echo (int)getDB()->query("SELECT COUNT(*) FROM user_subscriptions WHERE user_id = ${fx.recruiterId} AND is_trial = 1")->fetchColumn();`));
      expect(recTrials).toBe(0);
    } finally {
      await rCtx.close();
    }
  });

  test('2. Coupons (Rule #6), Tax/Rounding (Rule #7), Repurchase Carry-Over (Rule #5) & Checkout/Webhook', async ({ browser, baseURL }) => {
    const { context, page } = await openF8User(browser, fx.repurchaseEmail, baseURL);
    const mon = attachRuntimeMonitors(page);

    try {
      await page.goto('/recruiter/plans', { waitUntil: 'domcontentloaded' });

      // Open Checkout Modal for Enterprise Scale (7999)
      await page.locator(`[data-csp-click="openCheckoutModal"][data-csp-arg0="${fx.enterprisePlanId}"]`).first().click();
      const coModal = page.locator('#checkoutModal');
      await expect(coModal).toBeVisible();

      // Invalid coupon fails closed with status error (expected HTTP 400 console noise cleared afterwards)
      await page.locator('#checkout-coupon-input').fill('INVALID999');
      await page.locator('[data-csp-click="applyCoupon"]').click();
      await expect(page.locator('#checkout-coupon-status')).toContainText(/Invalid|inactive/i, { timeout: 5000 });
      mon.consoleErrors.length = 0;

      // Valid coupon F1TEST20 (20% off 1999 on Growth Hiring -> 399.80 discount, 1599.20 total)
      await page.keyboard.press('Escape');
      await page.locator(`[data-csp-click="openCheckoutModal"][data-csp-arg0="${fx.growthPlanId}"]`).first().click();
      await expect(coModal).toBeVisible();
      await page.locator('#checkout-coupon-input').fill('f1test20');
      const couponRespPromise = page.waitForResponse((r) => r.url().includes('/api/v1/coupons/validate'));
      await page.locator('[data-csp-click="applyCoupon"]').click();
      const couponResp = await couponRespPromise;
      expect(couponResp.status()).toBe(200);
      const cJson = await couponResp.json();
      expect(cJson.discount_amount).toBe(399.8);
      expect(cJson.final_amount).toBe(1599.2);
      await expect(page.locator('#checkout-discount-row')).toBeVisible();
      await expect(page.locator('#checkout-total-price')).toContainText('1,599');

      // Mandatory repurchase confirmation checkbox (Rule #5)
      await expect(page.locator('#confirm-repurchase-checkbox')).toBeVisible();
      await page.locator('#confirm-repurchase-checkbox').check();
      await coModal.locator('button[type="submit"]').click();
      await page.waitForURL((u) => u.pathname.endsWith('/recruiter/checkout'), { timeout: 10000 });
      await expect(page.locator('body')).toContainText('Active Plan Extension Notice');
      await expect(page.locator('body')).toContainText(/carry forward/i);

      // Cancel Checkout returns cleanly to /recruiter/plans
      await page.locator('form[action$="/recruiter/checkout/cancel"] button[type="submit"]').click();
      await expect(page.locator('#nexhireConfirmSubmitBtn')).toBeVisible({ timeout: 5000 });
      await page.locator('#nexhireConfirmSubmitBtn').click();
      await page.waitForURL((u) => u.pathname.endsWith('/recruiter/plans'), { timeout: 10000 });

      // Rule #5 + #6: Apply 100% coupon F8FREE100 -> activates ₹0 subscription directly, carries ~10 days, resets quota used=0
      const csrf = await getCsrfToken(page);
      await page.request.post('/recruiter/plans/subscribe', {
        form: {
          plan_id: String(fx.enterprisePlanId),
          coupon_code: fx.freeCouponCode,
          require_active_confirm: '1',
          confirm_repurchase: '1',
          _csrf_token: csrf,
        },
        maxRedirects: 0,
      });

      const subAfterRaw = runTestingPhp(`
        require 'app/Config/database.php';
        $pdo = getDB();
        $row = $pdo->query("SELECT plan_name, jobs_posted, resumes_viewed, TIMESTAMPDIFF(DAY, NOW(), ends_at) as rem_days FROM user_subscriptions WHERE user_id = ${fx.repurchaseUid} AND status = 'active' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $usedCnt = (int)$pdo->query("SELECT used_count FROM coupons WHERE code = 'F8FREE100'")->fetchColumn();
        echo json_encode(['sub' => $row, 'coupon_used' => $usedCnt]);
      `);
      const subAfter = JSON.parse(subAfterRaw);
      expect(subAfter.sub.plan_name).toBe('Enterprise Scale');
      expect(Number(subAfter.sub.jobs_posted)).toBe(0);
      expect(Number(subAfter.sub.resumes_viewed)).toBe(0);
      expect(Number(subAfter.sub.rem_days)).toBeGreaterThanOrEqual(98);
      expect(subAfter.coupon_used).toBe(1);

      // Re-using same single-use-per-user coupon F8FREE100 blocked!
      const reuseVal = await page.request.post('/api/v1/coupons/validate', {
        form: { code: fx.freeCouponCode, plan_id: String(fx.enterprisePlanId), _csrf_token: csrf },
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
      });
      expect(reuseVal.status()).toBe(400);

      // Signed Stripe Webhook E2E: tampered signature -> 401; tampered amount -> 400; valid -> 200 idempotent
      const whEventId = 'evt_f8_' + Date.now();
      const badAmtEventId = 'evt_f8_badamt_' + Date.now();
      const whTxnId = 'pi_f8_' + Date.now();
      const badAmtTxnId = 'pi_f8_badamt_' + Date.now();
      const payload = JSON.stringify({
        id: whEventId,
        type: 'payment_intent.succeeded',
        data: {
          object: {
            id: whTxnId,
            amount_received: 199900,
            currency: 'inr',
            metadata: {
              user_id: fx.repurchaseUid,
              plan_id: fx.growthPlanId,
              type: 'subscription',
            },
          },
        },
      });
      const badAmtPayload = JSON.stringify({
        id: badAmtEventId,
        type: 'payment_intent.succeeded',
        data: {
          object: {
            id: badAmtTxnId,
            amount_received: 100,
            currency: 'inr',
            metadata: {
              user_id: fx.repurchaseUid,
              plan_id: fx.growthPlanId,
              type: 'subscription',
            },
          },
        },
      });
      const ts = Math.floor(Date.now() / 1000);
      const sig = crypto.createHmac('sha256', fx.stripeSecret).update(`${ts}.${payload}`).digest('hex');
      const badAmtSig = crypto.createHmac('sha256', fx.stripeSecret).update(`${ts}.${badAmtPayload}`).digest('hex');

      const badSigRes = await page.request.post('/webhook/stripe', {
        data: payload,
        headers: { 'Content-Type': 'application/json', 'Stripe-Signature': `t=${ts},v1=deadbeef0000` },
      });
      expect(badSigRes.status()).toBe(401);

      const badAmtRes = await page.request.post('/webhook/stripe', {
        data: badAmtPayload,
        headers: { 'Content-Type': 'application/json', 'Stripe-Signature': `t=${ts},v1=${badAmtSig}` },
      });
      expect(badAmtRes.status()).toBe(400);

      const goodWhRes = await page.request.post('/webhook/stripe', {
        data: payload,
        headers: { 'Content-Type': 'application/json', 'Stripe-Signature': `t=${ts},v1=${sig}` },
      });
      expect(goodWhRes.status()).toBe(200);
      const goodWhJson = await goodWhRes.json();
      expect(goodWhJson.status).toBe('paid');

      const dupWhRes = await page.request.post('/webhook/stripe', {
        data: payload,
        headers: { 'Content-Type': 'application/json', 'Stripe-Signature': `t=${ts},v1=${sig}` },
      });
      expect(dupWhRes.status()).toBe(200);
      const dupWhJson = await dupWhRes.json();
      expect(dupWhJson.status).toBe('already_processed');

      expect(mon.consoleErrors, `Console errors: ${mon.consoleErrors.join('; ')}`).toEqual([]);
      expect(mon.pageErrors, `Page errors: ${mon.pageErrors.join('; ')}`).toEqual([]);
      expect(mon.serverErrors, `5xx errors: ${mon.serverErrors.join('; ')}`).toEqual([]);
    } finally {
      await context.close();
    }
  });

  test('3. Refund Request Eligibility (Rule #8), Expired/Failed Visibility (Rule #9) & Invoice Modal', async ({ browser, baseURL }) => {
    // Part A: f8_refund requests refund on eligible paid plan -> cancelModal UX + billing refund notice
    const { context: refCtx, page: refPage } = await openF8User(browser, fx.refundEmail, baseURL);
    try {
      await refPage.goto('/recruiter/plans', { waitUntil: 'domcontentloaded' });
      const cancelModal = refPage.locator('#cancelModal');
      const cancelTrig = refPage.locator('[data-csp-click="openCancelModal"]');
      await assertModalCloseUX(refPage, cancelTrig, cancelModal, cancelModal.locator('[aria-label="Close"]').first());
      await expect(cancelModal).toHaveAttribute('role', 'dialog');
      await expect(cancelModal).toHaveAttribute('aria-modal', 'true');

      // Open cancelModal & choose "Immediate Cancel & Refund Request"
      await cancelTrig.click();
      await expect(refPage.locator('#refund_options_block')).toBeVisible();
      const reasonWrap = refPage.locator('#cancel_reason').locator('..').locator('.custom-dropdown-wrap');
      if ((await reasonWrap.count()) > 0) {
        await reasonWrap.locator('.custom-dropdown-btn').click();
        await reasonWrap.locator('.custom-dropdown-item[data-value="Accidental purchase"]').click();
      } else {
        await refPage.locator('#cancel_reason').selectOption('Accidental purchase');
      }
      await refPage.locator('input[name="request_refund"][value="1"]').check();
      await cancelModal.locator('button[type="submit"]').click();
      await expect(refPage.locator('body')).toContainText(/refund request has been logged/i, { timeout: 10000 });

      const refState = runTestingPhp(`require 'app/Config/database.php'; echo json_encode(getDB()->query("SELECT status, auto_renew, refund_requested, refund_status FROM user_subscriptions WHERE user_id = ${fx.refundUid} LIMIT 1")->fetch(PDO::FETCH_ASSOC));`);
      const parsedRef = JSON.parse(refState);
      expect(parsedRef.status).toBe('cancelled');
      expect(Number(parsedRef.refund_requested)).toBe(1);
      expect(parsedRef.refund_status).toBe('requested');

      // BUG-F08-03: /recruiter/billing must show Free Tier (NOT "Status: Active") AND surface refund request banner
      await refPage.goto('/recruiter/billing', { waitUntil: 'domcontentloaded' });
      const billTxt = await refPage.locator('#dashboard-tab-content').innerText();
      expect(billTxt).not.toContain('Status: Active');
      expect(billTxt).toMatch(/Refund Request|Requested/i);
    } finally {
      await refCtx.close();
    }

    // Part B: f8_expired sees expired fallback + failed renewal payment notice cleanly
    const { context: expCtx, page: expPage } = await openF8User(browser, fx.expiredEmail, baseURL);
    try {
      await expPage.goto('/recruiter/billing', { waitUntil: 'domcontentloaded' });
      const expTxt = await expPage.locator('#dashboard-tab-content').innerText();
      expect(expTxt).not.toContain('Status: Active');
      expect(expTxt).toMatch(/failed/i);
    } finally {
      await expCtx.close();
    }

    // Part C: approved recruiter opens Invoice modal on /recruiter/billing
    const { context: appCtx, page: appPage } = await openF8User(browser, manifest.emails.recruiter_approved, baseURL);
    try {
      await appPage.goto('/recruiter/billing', { waitUntil: 'domcontentloaded' });
      const invBtn = appPage.locator('[data-csp-click="openInvoiceModal"]').first();
      const invModal = appPage.locator('#invoiceModal');
      await assertModalCloseUX(appPage, invBtn, invModal, invModal.locator('[aria-label="Close invoice dialog"]'));
    } finally {
      await appCtx.close();
    }
  });

  test('4. Cross-Role RBAC, Team manage_billing Permission Guard (BUG-F08-04) & CSRF 419', async ({ browser, baseURL }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';
    // Anonymous redirects
    const anonCtx = await createRoleContext(browser, 'anonymous', resolvedBase);
    const anonPage = await anonCtx.newPage();
    try {
      for (const r of ['/recruiter/plans', '/recruiter/billing', '/recruiter/checkout']) {
        const res = await anonPage.request.get(r, { maxRedirects: 0 });
        expect(res.status(), `Anonymous ${r}`).toBe(302);
        expect(res.headers()['location'] || '').toContain('/login');
      }
    } finally {
      await anonCtx.close();
    }

    // Job Seeker blocked (403)
    const sCtx = await createRoleContext(browser, 'jobseeker', resolvedBase);
    const sPage = await sCtx.newPage();
    try {
      for (const r of ['/recruiter/plans', '/recruiter/billing', '/recruiter/checkout']) {
        const res = await sPage.request.get(r, { maxRedirects: 0 });
        expect(res.status(), `Seeker blocked at ${r}`).toBe(403);
      }
    } finally {
      await sCtx.close();
    }

    // BUG-F08-04: Non-billing teammate ('interviewer') denied across ALL billing/plans/checkout routes!
    const { context: tmCtx, page: tmPage } = await openF8User(browser, fx.teammateEmail, baseURL);
    try {
      await tmPage.goto('/recruiter/dashboard', { waitUntil: 'domcontentloaded' });
      const csrfTm = await getCsrfToken(tmPage);

      for (const route of ['/recruiter/billing', '/recruiter/plans', '/recruiter/checkout']) {
        const r = await tmPage.request.get(route, { maxRedirects: 0 });
        expect(r.status(), `Non-billing teammate must be blocked from ${route}`).toBe(302);
        expect(r.headers()['location'] || '').toContain('/recruiter/dashboard');
      }

      const tmSub = await tmPage.request.post('/recruiter/plans/subscribe', {
        form: { plan_id: String(fx.growthPlanId), _csrf_token: csrfTm },
        maxRedirects: 0,
      });
      expect(tmSub.status()).toBe(302);
      expect(tmSub.headers()['location'] || '').toContain('/recruiter/dashboard');

      const tmCoupon = await tmPage.request.post('/api/v1/coupons/validate', {
        form: { code: 'F1TEST20', plan_id: String(fx.growthPlanId), _csrf_token: csrfTm },
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfTm },
      });
      expect(tmCoupon.status()).toBe(403);

      // Invalid CSRF -> 419
      const badCsrf = await tmPage.request.post('/recruiter/plans/toggle-autorenew', {
        form: { _csrf_token: 'invalid-csrf-token' },
      });
      expect(badCsrf.status()).toBe(419);
    } finally {
      await tmCtx.close();
    }
  });

  test('5. Multi-Viewport Responsive (360..1920px), Axe AA, Touch >=44px, Dup-IDs & Keyboard Tab', async ({ browser, baseURL }) => {
    const { context, page } = await openF8User(browser, fx.trialEmail, baseURL);
    const mon = attachRuntimeMonitors(page);
    const failures: string[] = [];

    try {
      // Prepare active checkout session for 02-checkout screenshots by submitting a priced plan subscribe request
      await page.goto('/recruiter/plans', { waitUntil: 'domcontentloaded' });
      const csrf = await getCsrfToken(page);
      await page.request.post('/recruiter/plans/subscribe', {
        form: { plan_id: String(fx.growthPlanId), _csrf_token: csrf },
        maxRedirects: 0,
      });

      const screens = [
        { slug: '01-plans', url: '/recruiter/plans' },
        { slug: '02-checkout', url: '/recruiter/checkout' },
        { slug: '03-billing', url: '/recruiter/billing' },
      ];

      for (const vp of VIEWPORTS) {
        await page.setViewportSize({ width: vp, height: vp >= 1024 ? 900 : 844 });

        for (const scr of screens) {
          await page.goto(scr.url, { waitUntil: 'domcontentloaded' });
          await page.waitForTimeout(300);

          await page.screenshot({
            path: path.join(SHOTS_DIR, `${scr.slug}-${vp}.png`),
            fullPage: false,
          });

          const m = await measureLayout(page);
          if (m.scrollWidth > m.clientWidth + 2) {
            failures.push(`Horizontal overflow on ${scr.url} at ${vp}px: ${m.scrollWidth} > ${m.clientWidth}`);
          }

          try {
            await assertNoDuplicateHtmlIds(page, `${scr.slug}@${vp}px`);
          } catch (e: unknown) {
            failures.push(e instanceof Error ? e.message : String(e));
          }

          if (vp === 1366) {
            try {
              await assertAxeClean(page, `${scr.slug}@1366px`);
            } catch (e: unknown) {
              failures.push(e instanceof Error ? e.message : String(e));
            }
            try {
              await assertKeyboardFocusWorks(page, `${scr.slug}@1366px`, 4);
            } catch (e: unknown) {
              failures.push(e instanceof Error ? e.message : String(e));
            }
          }

          if (vp <= 390) {
            try {
              await assertTouchTargetsAtMobile(page, `${scr.slug}@${vp}px`);
            } catch (e: unknown) {
              failures.push(e instanceof Error ? e.message : String(e));
            }
            if (scr.slug === '01-plans') {
              try {
                await page.locator(`[data-csp-click="openCheckoutModal"][data-csp-arg0="${fx.growthPlanId}"]`).first().click();
                const coClose = await page.locator('#checkoutModal [aria-label="Close"]').first().boundingBox();
                if (!coClose || coClose.width < 42 || coClose.height < 42) {
                  failures.push(`#checkoutModal close button ${JSON.stringify(coClose)} < 44px at ${vp}px`);
                }
                await page.locator('#checkoutModal [aria-label="Close"]').first().click();
              } catch (e: unknown) {
                failures.push(`Checkout modal touch check failed at ${vp}px: ${e instanceof Error ? e.message : String(e)}`);
              }
            }
          }
        }
      }

      expect(failures, `Completeness failures:\n${failures.join('\n')}`).toEqual([]);
      expect(mon.consoleErrors, `Console errors: ${mon.consoleErrors.join('; ')}`).toEqual([]);
      expect(mon.pageErrors, `Page errors: ${mon.pageErrors.join('; ')}`).toEqual([]);
      expect(mon.serverErrors, `5xx errors: ${mon.serverErrors.join('; ')}`).toEqual([]);
    } finally {
      await context.close();
    }
  });
});
