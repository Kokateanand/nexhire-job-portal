import { test, expect, Page, Browser, BrowserContext } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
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
const SHOTS_DIR = path.join(ROOT_DIR, 'test-results', 'flows', 'F09', SHOT_PHASE);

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

async function openF9User(browser: Browser, email: string, baseURL?: string): Promise<{ context: BrowserContext; page: Page }> {
  const url = baseURL || 'http://127.0.0.1:8012';
  const context = await browser.newContext({ baseURL: url, ignoreHTTPSErrors: true });
  const page = await context.newPage();
  await loginViaUi(page, email, manifest.password);
  return { context, page };
}

interface F9Fixtures {
  advUid: number;
  advEmail: string;
  advCompId: number;
  advJobId: number;
  pendingUid: number;
  pendingEmail: string;
  teammateUid: number;
  teammateEmail: string;
  placementId: number;
  pkgId: number;
  pkgPrice: number;
  pkgDays: number;
  activeBookingId: number;
  activeBookingRef: string;
  rejectedBookingId: number;
  rejectedBookingRef: string;
  expiredBookingId: number;
  expiredBookingRef: string;
  holdBookingId: number;
  holdBookingRef: string;
}

let fx: F9Fixtures;

function setupF9Fixtures(): F9Fixtures {
  const raw = runTestingPhp(`
    require 'app/Config/database.php';
    require 'app/Config/constants.php';
    require 'app/Core/helpers.php';
    require 'app/Services/AdMarketplaceService.php';
    require 'app/Services/PaymentService.php';
    $pdo = getDB();
    $passHash = password_hash(${JSON.stringify(manifest.password)}, PASSWORD_BCRYPT);

    // Deterministic cleanup of prior F9 fixtures
    $pdo->exec("DELETE FROM ad_analytics_daily WHERE booking_id IN (SELECT id FROM ad_bookings WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f9_%@example.test'))");
    $pdo->exec("DELETE FROM ad_status_history WHERE booking_id IN (SELECT id FROM ad_bookings WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f9_%@example.test'))");
    $pdo->exec("DELETE FROM ad_bookings WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f9_%@example.test')");
    $pdo->exec("DELETE FROM payments WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f9_%@example.test')");
    $pdo->exec("DELETE FROM jobs WHERE title LIKE 'F9 %'");
    $pdo->exec("DELETE FROM company_team_members WHERE email LIKE 'f9_%@example.test'");
    $pdo->exec("DELETE FROM user_subscriptions WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f9_%@example.test')");
    $pdo->exec("DELETE FROM recruiter_profiles WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f9_%@example.test')");
    $pdo->exec("DELETE FROM companies WHERE slug LIKE 'f9-comp-%'");
    $pdo->exec("DELETE FROM users WHERE email LIKE 'f9_%@example.test'");

    $adminId = (int)${manifest.users.admin};
    $compAId = (int)${manifest.companies.approved};
    $recAId  = (int)${manifest.users.recruiter_approved};
    $catId   = (int)$pdo->query("SELECT id FROM job_categories LIMIT 1")->fetchColumn();
    $growthId = (int)${manifest.plans['growth-hiring']};

    // Ensure self-service ads & auto-approval enabled in testing site_settings
    $pdo->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES ('advertising_enabled', '1') ON DUPLICATE KEY UPDATE setting_value = '1'")->execute();
    $pdo->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES ('ad_auto_approval_enabled', '1') ON DUPLICATE KEY UPDATE setting_value = '1'")->execute();
    $pdo->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES ('tax_percentage', '18.00') ON DUPLICATE KEY UPDATE setting_value = '18.00'")->execute();
    if (file_exists('app/Core/Cache.php')) {
        require_once 'app/Core/Cache.php';
        Cache::flush();
    }

    // 1. Approved verified recruiter f9_adv with active subscription & active job
    $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified, created_at, updated_at) VALUES ('F9 Verified Advertiser', 'f9_adv@example.test', ?, 'recruiter', 'active', 1, NOW(), NOW())")
        ->execute([$passHash]);
    $advUid = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO companies (name, slug, description, is_verified, company_document_status, is_active, created_at, updated_at) VALUES ('F9 Verified Media Co', 'f9-comp-adv', 'F9 QA Verified Employer', 1, 'approved', 1, NOW(), NOW())")
        ->execute();
    $advCompId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO recruiter_profiles (user_id, company_id, account_type, owner_document_status, created_at, updated_at) VALUES (?, ?, 'company', 'approved', NOW(), NOW())")
        ->execute([$advUid, $advCompId]);
    $pdo->prepare("INSERT INTO user_subscriptions (user_id, plan_id, starts_at, ends_at, status, is_trial, auto_renew, plan_name, plan_price, job_post_limit, resume_view_limit) VALUES (?, ?, DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_ADD(NOW(), INTERVAL 29 DAY), 'active', 0, 1, 'Growth Hiring', 1999.00, 25, 250)")
        ->execute([$advUid, $growthId]);
    $pdo->prepare("INSERT INTO jobs (recruiter_id, company_id, category_id, title, slug, description, job_type, work_type, location_text, salary_min, salary_max, status, deadline, created_at, updated_at) VALUES (?, ?, ?, 'F9 Promotable Principal Engineer', ?, 'F9 QA promotable active role with complete requirements.', 'full_time', 'remote', 'Bengaluru', 1500000, 2500000, 'active', DATE_ADD(CURDATE(), INTERVAL 45 DAY), NOW(), NOW())")
        ->execute([$advUid, $advCompId, $catId, 'f9-promotable-principal-' . time()]);
    $advJobId = (int)$pdo->lastInsertId();

    $pdo->prepare("INSERT INTO jobs (recruiter_id, company_id, category_id, title, slug, description, job_type, work_type, location_text, salary_min, salary_max, status, deadline, created_at, updated_at) VALUES (?, ?, ?, 'F9 Secondary Staff Architect', ?, 'F9 QA secondary job for rejection & hold scenarios.', 'full_time', 'remote', 'Mumbai', 1800000, 2800000, 'active', DATE_ADD(CURDATE(), INTERVAL 45 DAY), NOW(), NOW())")
        ->execute([$advUid, $advCompId, $catId, 'f9-secondary-staff-' . time()]);
    $job2Id = (int)$pdo->lastInsertId();

    // 2. Unverified KYC recruiter f9_pending (blocked from /recruiter/ads/promote)
    $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified, created_at, updated_at) VALUES ('F9 Unverified Recruiter', 'f9_pending@example.test', ?, 'recruiter', 'active', 1, NOW(), NOW())")
        ->execute([$passHash]);
    $pendingUid = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO companies (name, slug, description, is_verified, company_document_status, is_active, created_at, updated_at) VALUES ('F9 Pending Co', 'f9-comp-pend', 'Pending KYC', 0, 'not_submitted', 1, NOW(), NOW())")
        ->execute();
    $pendCompId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO recruiter_profiles (user_id, company_id, account_type, owner_document_status, created_at, updated_at) VALUES (?, ?, 'company', 'not_submitted', NOW(), NOW())")
        ->execute([$pendingUid, $pendCompId]);

    // 3. Company A interviewer teammate f9_teammate (no manage_ads permission)
    $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified, created_at, updated_at) VALUES ('F9 Non-Ads Interviewer', 'f9_teammate@example.test', ?, 'recruiter', 'active', 1, NOW(), NOW())")
        ->execute([$passHash]);
    $teammateUid = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO recruiter_profiles (user_id, company_id, account_type, owner_document_status, created_at, updated_at) VALUES (?, ?, 'company', 'approved', NOW(), NOW())")
        ->execute([$teammateUid, $compAId]);
    $pdo->prepare("INSERT INTO company_team_members (company_id, user_id, invited_by, email, full_name, team_role, status, invited_at, accepted_at) VALUES (?, ?, ?, 'f9_teammate@example.test', 'F9 Non-Ads Interviewer', 'interviewer', 'active', NOW(), NOW())")
        ->execute([$compAId, $teammateUid, $recAId]);

    // Pick sidebar_banner placement (max_concurrent=6) & 3-Day Quick Boost package (id=1, price=499)
    $placement = $pdo->query("SELECT id FROM ad_placements WHERE slug = 'sidebar_banner' AND is_active = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $placementId = (int)$placement['id'];
    $pkg = $pdo->query("SELECT id, price, duration_days FROM ad_packages WHERE is_active = 1 ORDER BY duration_days ASC, price ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $pkgId = (int)$pkg['id'];
    $pkgPrice = (float)$pkg['price'];
    $pkgDays = (int)$pkg['duration_days'];

    // Ensure target dates 20+ days ahead are empty for clean slot tests
    $baseFuture = date('Y-m-d', strtotime('+10 days'));
    $holdFuture = date('Y-m-d', strtotime('+20 days'));
    $expFuture  = date('Y-m-d', strtotime('+25 days'));
    $rejFuture  = date('Y-m-d', strtotime('+30 days'));

    // Seed active booking (for analytics, pause/resume, extend/preview modals & CSV)
    $actRes = AdMarketplaceService::createSoftHold($advUid, $placementId, 'job', $advJobId, $pkgId, date('Y-m-d'), [
        'campaign_name' => 'F9 Active Spotlight Campaign',
        'ad_type'       => 'sponsored_job',
    ]);
    if (empty($actRes['success'])) throw new RuntimeException('act hold: ' . ($actRes['error'] ?? 'unknown'));
    $actB = $actRes['booking'];
    $actConf = AdMarketplaceService::confirmBookingPayment((int)$actB['id'], $advUid, [
        'transaction_id' => 'TXN_F9_ACT_' . time(),
        'payment_method' => 'stripe',
    ]);
    if (empty($actConf['success'])) throw new RuntimeException('act confirm: ' . ($actConf['error'] ?? 'unknown'));
    $pdo->prepare("INSERT INTO ad_analytics_daily (booking_id, date, impressions, clicks) VALUES (?, CURDATE(), 120, 12) ON DUPLICATE KEY UPDATE impressions = 120, clicks = 12")->execute([(int)$actB['id']]);
    $pdo->prepare("UPDATE ad_bookings SET impressions_count = 120, unique_impressions_count = 95, clicks_count = 12, unique_clicks_count = 10 WHERE id = ?")->execute([(int)$actB['id']]);

    // Seed rejected_refunded booking via admin rejection (Rule #14)
    $rejRes = AdMarketplaceService::createSoftHold($advUid, $placementId, 'job', $job2Id, $pkgId, $rejFuture, [
        'campaign_name' => 'F9 Rejected Refund Campaign',
        'ad_type'       => 'sponsored_job',
    ]);
    if (empty($rejRes['success'])) throw new RuntimeException('rej hold: ' . ($rejRes['error'] ?? 'unknown'));
    $rejB = $rejRes['booking'];
    AdMarketplaceService::confirmBookingPayment((int)$rejB['id'], $advUid, [
        'transaction_id' => 'TXN_F9_REJ_' . time(),
        'payment_method' => 'razorpay',
    ]);
    // Put into paid_pending_review then reject via service to guarantee exact payment/job refund cascade
    $pdo->prepare("UPDATE ad_bookings SET status = 'paid_pending_review' WHERE id = ?")->execute([(int)$rejB['id']]);
    $rejAdm = AdMarketplaceService::rejectBooking((int)$rejB['id'], $adminId, 'Prohibited misleading landing page', 'Refunded in full by moderation.');
    if (empty($rejAdm['success'])) throw new RuntimeException('rej adm: ' . ($rejAdm['error'] ?? 'unknown'));

    // Seed expired soft-hold booking (cart with hold_expires_at in past)
    $expRes = AdMarketplaceService::createSoftHold($advUid, $placementId, 'job', $job2Id, $pkgId, $expFuture, [
        'campaign_name' => 'F9 Expired Hold Campaign',
        'ad_type'       => 'sponsored_job',
    ]);
    if (empty($expRes['success'])) throw new RuntimeException('exp hold: ' . ($expRes['error'] ?? 'unknown'));
    $expB = $expRes['booking'];
    $pdo->prepare("UPDATE ad_bookings SET hold_expires_at = DATE_SUB(NOW(), INTERVAL 20 MINUTE) WHERE id = ?")->execute([(int)$expB['id']]);

    // Seed active cart hold for checkout viewport screenshots & RBAC test
    $holdRes = AdMarketplaceService::createSoftHold($advUid, $placementId, 'job', $job2Id, $pkgId, $holdFuture, [
        'campaign_name' => 'F9 Checkout Hold Campaign',
        'ad_type'       => 'sponsored_job',
    ]);
    if (empty($holdRes['success'])) throw new RuntimeException('cart hold: ' . ($holdRes['error'] ?? 'unknown'));
    $holdB = $holdRes['booking'];

    echo json_encode([
        'advUid'             => $advUid,
        'advEmail'           => 'f9_adv@example.test',
        'advCompId'          => $advCompId,
        'advJobId'           => $advJobId,
        'pendingUid'         => $pendingUid,
        'pendingEmail'       => 'f9_pending@example.test',
        'teammateUid'        => $teammateUid,
        'teammateEmail'      => 'f9_teammate@example.test',
        'placementId'        => $placementId,
        'pkgId'              => $pkgId,
        'pkgPrice'           => $pkgPrice,
        'pkgDays'            => $pkgDays,
        'activeBookingId'    => (int)$actB['id'],
        'activeBookingRef'   => (string)$actB['booking_reference'],
        'rejectedBookingId'  => (int)$rejB['id'],
        'rejectedBookingRef' => (string)$rejB['booking_reference'],
        'expiredBookingId'   => (int)$expB['id'],
        'expiredBookingRef'  => (string)$expB['booking_reference'],
        'holdBookingId'      => (int)$holdB['id'],
        'holdBookingRef'     => (string)$holdB['booking_reference'],
    ]);
  `);
  return JSON.parse(raw) as F9Fixtures;
}

function cleanupF9Fixtures(): void {
  runTestingPhp(`
    require 'app/Config/database.php';
    $pdo = getDB();
    $pdo->exec("DELETE FROM ad_analytics_daily WHERE booking_id IN (SELECT id FROM ad_bookings WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f9_%@example.test'))");
    $pdo->exec("DELETE FROM ad_status_history WHERE booking_id IN (SELECT id FROM ad_bookings WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f9_%@example.test'))");
    $pdo->exec("DELETE FROM ad_bookings WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f9_%@example.test')");
    $pdo->exec("DELETE FROM payments WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f9_%@example.test')");
    $pdo->exec("DELETE FROM jobs WHERE title LIKE 'F9 %'");
    $pdo->exec("DELETE FROM company_team_members WHERE email LIKE 'f9_%@example.test'");
    $pdo->exec("DELETE FROM user_subscriptions WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f9_%@example.test')");
    $pdo->exec("DELETE FROM recruiter_profiles WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f9_%@example.test')");
    $pdo->exec("DELETE FROM companies WHERE slug LIKE 'f9-comp-%'");
    $pdo->exec("DELETE FROM users WHERE email LIKE 'f9_%@example.test'");
  `);
}

async function measureLayout(page: Page) {
  return await page.evaluate(() => ({
    scrollWidth: Math.round(document.documentElement.scrollWidth),
    clientWidth: Math.round(document.documentElement.clientWidth),
  }));
}

test.describe('Flow F09 — Recruiter Ads & Featured Placements', () => {
  test.beforeAll(() => {
    ensureDir(SHOTS_DIR);
    fx = setupF9Fixtures();
  });

  test.afterAll(() => {
    cleanupF9Fixtures();
  });

  test('1. Ads Dashboard, Promote Wizard, 18% GST Availability, Soft Hold & Sandbox Checkout (Rule #14)', async ({ browser, baseURL }) => {
    const { context, page } = await openF9User(browser, fx.advEmail, baseURL);
    const mon = attachRuntimeMonitors(page);

    try {
      await page.goto('/recruiter/ads', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('#dashboard-tab-content')).toContainText('Promote & Ads Marketplace');
      await expect(page.locator('#dashboard-tab-content')).toContainText(fx.activeBookingRef);

      // Navigate to Promote Wizard & verify live 18% GST availability breakdown
      await page.goto('/recruiter/ads/promote', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('#availabilityNotice')).toContainText(/Slots available/i, { timeout: 10000 });

      const expectedGst = Math.round(fx.pkgPrice * 0.18 * 100) / 100;
      const expectedTotal = Math.round((fx.pkgPrice + expectedGst) * 100) / 100;
      await expect(page.locator('#summaryTotal')).toContainText(String(Math.floor(expectedTotal)));

      // Pick start_date 40 days out on sidebar_banner + submit hold
      const d = new Date(Date.now() + 40 * 86400000);
      const startDateStr = d.toISOString().slice(0, 10);
      await page.locator(`input[name="placement_id"][value="${fx.placementId}"]`).check();
      const pkgWrap = page.locator('#package_id_custom_wrap');
      if ((await pkgWrap.count()) > 0) {
        await pkgWrap.locator('.custom-dropdown-btn').click();
        await pkgWrap.locator(`.custom-dropdown-item[data-value="${fx.pkgId}"]`).click();
      } else {
        await page.locator('#package_id').selectOption(String(fx.pkgId));
      }
      await page.locator('#start_date').fill(startDateStr);
      await expect(page.locator('#availabilityNotice')).toContainText(/Slots available/i, { timeout: 10000 });

      await Promise.all([
        page.waitForURL(/\/recruiter\/ads\/checkout\//, { timeout: 15000 }),
        page.locator('#submitBtn').click(),
      ]);

      const checkoutUrl = page.url();
      const createdRef = checkoutUrl.split('/recruiter/ads/checkout/')[1].split(/[?#]/)[0];
      expect(createdRef).toMatch(/^AD-/i);
      await expect(page.locator('#countdownDisplay')).toBeVisible();

      // DB Rule #14 verification: 15-min hold + 18% GST
      const holdRow = JSON.parse(runTestingPhp(`
        require 'app/Config/constants.php';
        require 'app/Config/database.php';
        echo json_encode(getDB()->query("SELECT id, status, price_paid, gst_amount, total_amount, TIMESTAMPDIFF(MINUTE, NOW(), hold_expires_at) AS rem_min FROM ad_bookings WHERE booking_reference = " . getDB()->quote(${JSON.stringify(createdRef)}) . " LIMIT 1")->fetch(PDO::FETCH_ASSOC));
      `));
      expect(holdRow.status).toBe('cart');
      expect(Number(holdRow.rem_min)).toBeGreaterThanOrEqual(13);
      expect(Number(holdRow.rem_min)).toBeLessThanOrEqual(15);
      expect(Number(holdRow.price_paid)).toBeCloseTo(fx.pkgPrice, 2);
      expect(Number(holdRow.gst_amount)).toBeCloseTo(expectedGst, 2);
      expect(Number(holdRow.total_amount)).toBeCloseTo(expectedTotal, 2);

      // Complete sandbox checkout -> fast-track auto-approval on verified company
      const payBtn = page.locator('#payButton-default');
      await expect(payBtn).toBeVisible();
      await Promise.all([
        page.waitForURL((u) => u.pathname.endsWith('/recruiter/ads'), { timeout: 15000 }),
        payBtn.click(),
      ]);
      await expect(page.locator('#dashboard-tab-content')).toContainText(createdRef);

      const postPayRow = JSON.parse(runTestingPhp(`
        require 'app/Config/database.php';
        echo json_encode(getDB()->query("SELECT status, payment_id FROM ad_bookings WHERE id = " . ${(holdRow as any).id} . " LIMIT 1")->fetch(PDO::FETCH_ASSOC));
      `));
      expect(['active', 'scheduled']).toContain(postPayRow.status);
      expect(Number(postPayRow.payment_id)).toBeGreaterThan(0);

      // Tax Invoice renders SAC 998365 & GST breakdown
      await page.goto(`/recruiter/ads/invoice/${holdRow.id}`, { waitUntil: 'domcontentloaded' });
      const invText = await page.locator('#dashboard-tab-content').innerText();
      expect(invText).toContain('998365');
      expect(invText).toContain(createdRef);
      expect(invText).toContain(expectedTotal.toFixed(2));

      expect(mon.consoleErrors, `Console errors: ${mon.consoleErrors.join('; ')}`).toEqual([]);
      expect(mon.pageErrors, `Page errors: ${mon.pageErrors.join('; ')}`).toEqual([]);
      expect(mon.serverErrors, `5xx errors: ${mon.serverErrors.join('; ')}`).toEqual([]);
    } finally {
      await context.close();
    }
  });

  test('2. Analytics Modals (X & Esc, BUG-F09-03), Pause/Resume, Duplicate/Cancel, Hold Expiry & KYC Gate', async ({ browser, baseURL }) => {
    const { context, page } = await openF9User(browser, fx.advEmail, baseURL);
    try {
      await page.goto(`/recruiter/ads/analytics/${fx.activeBookingId}`, { waitUntil: 'domcontentloaded' });
      await expect(page.locator('#dashboard-tab-content')).toContainText('120');

      // BUG-F09-03: Preview Modal & Extend Modal role/aria-modal/Escape/44px close & label
      const previewModal = page.locator('#previewModal');
      const previewBtn = page.locator('[data-csp-click="openPreviewModal"]');
      await assertModalCloseUX(page, previewBtn, previewModal, previewModal.locator('[data-csp-click="closePreviewModal"]'));
      await expect(previewModal).toHaveAttribute('role', 'dialog');
      await expect(previewModal).toHaveAttribute('aria-modal', 'true');

      const extendModal = page.locator('#extendModal');
      const extendBtn = page.locator('[data-csp-click="openExtendModal"]');
      await assertModalCloseUX(page, extendBtn, extendModal, extendModal.locator('[data-csp-click="closeExtendModal"]').first());
      await expect(extendModal).toHaveAttribute('role', 'dialog');
      await expect(extendModal).toHaveAttribute('aria-modal', 'true');
      await expect(extendModal.locator('label[for="extend_package_id"]')).toHaveAttribute('for', 'extend_package_id');

      // Pause & Resume active campaign
      await Promise.all([
        page.waitForURL((u) => u.pathname.endsWith('/recruiter/ads'), { timeout: 10000 }),
        page.locator(`form[action$="/recruiter/ads/pause/${fx.activeBookingId}"] button[type="submit"]`).click(),
      ]);
      const pausedFlag = runTestingPhp(`require 'app/Config/database.php'; echo (int)getDB()->query("SELECT is_paused FROM ad_bookings WHERE id = ${fx.activeBookingId}")->fetchColumn();`);
      expect(Number(pausedFlag)).toBe(1);

      await Promise.all([
        page.waitForURL((u) => u.pathname.endsWith('/recruiter/ads'), { timeout: 10000 }),
        page.locator(`form[action$="/recruiter/ads/resume/${fx.activeBookingId}"] button[type="submit"]`).click(),
      ]);
      const resumedFlag = runTestingPhp(`require 'app/Config/database.php'; echo (int)getDB()->query("SELECT is_paused FROM ad_bookings WHERE id = ${fx.activeBookingId}")->fetchColumn();`);
      expect(Number(resumedFlag)).toBe(0);

      // Duplicate -> creates cart hold checkout, then Cancel Booking releases slot cleanly
      await Promise.all([
        page.waitForURL(/\/recruiter\/ads\/checkout\//, { timeout: 10000 }),
        page.locator(`form[action$="/recruiter/ads/duplicate/${fx.activeBookingId}"] button[type="submit"]`).click(),
      ]);
      const dupUrl = page.url();
      const dupRef = dupUrl.split('/recruiter/ads/checkout/')[1].split(/[?#]/)[0];
      expect(dupRef).not.toBe(fx.activeBookingRef);

      await page.locator('form[action*="/recruiter/ads/cancel/"] button[type="submit"]').click();
      await expect(page.locator('#nexhireConfirmSubmitBtn')).toBeVisible({ timeout: 5000 });
      await Promise.all([
        page.waitForURL((u) => u.pathname.endsWith('/recruiter/ads'), { timeout: 10000 }),
        page.locator('#nexhireConfirmSubmitBtn').click(),
      ]);

      // Expired 15-min soft hold redirects cleanly without allowing checkout
      await page.goto(`/recruiter/ads/checkout/${fx.expiredBookingRef}`, { waitUntil: 'domcontentloaded' });
      expect(page.url()).not.toContain(`/recruiter/ads/checkout/${fx.expiredBookingRef}`);
    } finally {
      await context.close();
    }

    // Unverified KYC recruiter blocked from creating ad campaigns
    const { context: pCtx, page: pPage } = await openF9User(browser, fx.pendingEmail, baseURL);
    try {
      await pPage.goto('/recruiter/ads/promote', { waitUntil: 'domcontentloaded' });
      expect(pPage.url()).toContain('/recruiter/company');
    } finally {
      await pCtx.close();
    }
  });

  test('3. Rejection Reason & Refund Visibility (Rule #14, BUG-F09-03), Export CSV & Safe Preview API', async ({ browser, baseURL }) => {
    const { context, page } = await openF9User(browser, fx.advEmail, baseURL);
    try {
      await page.goto('/recruiter/ads', { waitUntil: 'domcontentloaded' });
      const idxText = await page.locator('#dashboard-tab-content').innerText();
      expect(idxText).toContain('Rejected & Refunded');
      expect(idxText).toContain('Prohibited misleading landing page');

      await page.goto(`/recruiter/ads/analytics/${fx.rejectedBookingId}`, { waitUntil: 'domcontentloaded' });
      const anaText = await page.locator('#dashboard-tab-content').innerText();
      expect(anaText).toContain('Rejected (Refunded)');
      expect(anaText).toContain('Prohibited misleading landing page');

      // Refund DB integrity check
      const refundCheck = JSON.parse(runTestingPhp(`
        require 'app/Config/database.php';
        $pdo = getDB();
        $b = $pdo->query("SELECT b.status, p.status AS pay_status, p.refunded_amount, b.total_amount FROM ad_bookings b JOIN payments p ON p.id = b.payment_id WHERE b.id = ${fx.rejectedBookingId}")->fetch(PDO::FETCH_ASSOC);
        echo json_encode($b);
      `));
      expect(refundCheck.status).toBe('rejected_refunded');
      expect(refundCheck.pay_status).toBe('refunded');
      expect(Number(refundCheck.refunded_amount)).toBeCloseTo(Number(refundCheck.total_amount), 2);

      // Export CSV
      const csvRes = await page.request.get('/recruiter/ads/export');
      expect(csvRes.status()).toBe(200);
      expect(csvRes.headers()['content-type'] || '').toContain('text/csv');
      const csvBody = await csvRes.text();
      expect(csvBody).toContain('Campaign Reference');
      expect(csvBody).toContain(fx.activeBookingRef);

      // Sandboxed preview API excludes impression inflation
      const impBefore = Number(runTestingPhp(`require 'app/Config/database.php'; echo (int)getDB()->query("SELECT impressions_count FROM ad_bookings WHERE id = ${fx.activeBookingId}")->fetchColumn();`));
      const prevRes = await page.request.get(`/api/recruiter/ads/preview/${fx.activeBookingId}`);
      expect(prevRes.status()).toBe(200);
      const prevJson = await prevRes.json();
      expect(prevJson.success).toBe(true);
      const impAfter = Number(runTestingPhp(`require 'app/Config/database.php'; echo (int)getDB()->query("SELECT impressions_count FROM ad_bookings WHERE id = ${fx.activeBookingId}")->fetchColumn();`));
      expect(impAfter).toBe(impBefore);
    } finally {
      await context.close();
    }
  });

  test('4. Cross-Role RBAC, Team manage_ads Guard (BUG-F09-01), Foreign IDOR & CSRF 419', async ({ browser, baseURL }) => {
    const url = baseURL || 'http://127.0.0.1:8012';

    // 4a. Anonymous -> redirected to /login
    const anonCtx = await browser.newContext({ baseURL: url, ignoreHTTPSErrors: true });
    try {
      for (const pathUrl of ['/recruiter/ads', '/recruiter/ads/promote', `/recruiter/ads/analytics/${fx.activeBookingId}`]) {
        const res = await anonCtx.request.get(pathUrl, { maxRedirects: 0 });
        expect([302, 401, 403], `Anonymous ${pathUrl}`).toContain(res.status());
      }
    } finally {
      await anonCtx.close();
    }

    // 4b. Jobseeker -> 403 across ads pages & check-availability API
    const { context: skCtx, page: skPage } = await openF9User(browser, manifest.emails.seeker, baseURL);
    try {
      const skCsrf = await getCsrfToken(skPage);
      const adsRes = await skPage.request.get('/recruiter/ads', { maxRedirects: 0 });
      expect(adsRes.status()).toBe(403);
      const availRes = await skPage.request.post('/api/recruiter/ads/check-availability', {
        form: { placement_id: String(fx.placementId), package_id: String(fx.pkgId), start_date: '2027-01-10', _csrf_token: skCsrf },
        maxRedirects: 0,
      });
      expect(availRes.status()).toBe(403);
    } finally {
      await skCtx.close();
    }

    // 4c. Non-manage_ads teammate (interviewer) blocked across ALL ads routes (BUG-F09-01)
    const { context: tmCtx, page: tmPage } = await openF9User(browser, fx.teammateEmail, baseURL);
    try {
      const tmCsrf = await getCsrfToken(tmPage);
      for (const getPath of [
        '/recruiter/ads',
        '/recruiter/ads/promote',
        `/recruiter/ads/checkout/${fx.holdBookingRef}`,
        `/recruiter/ads/analytics/${fx.activeBookingId}`,
        `/recruiter/ads/invoice/${fx.activeBookingId}`,
        '/recruiter/ads/export',
      ]) {
        const res = await tmPage.request.get(getPath, { maxRedirects: 0 });
        expect([302, 403], `Teammate GET ${getPath} must be blocked`).toContain(res.status());
        if (res.status() === 302) {
          expect(res.headers()['location'] || '').toContain('/recruiter/dashboard');
        }
      }

      const tmAvail = await tmPage.request.post('/api/recruiter/ads/check-availability', {
        form: { placement_id: String(fx.placementId), package_id: String(fx.pkgId), start_date: '2027-01-10', _csrf_token: tmCsrf },
        maxRedirects: 0,
      });
      expect(tmAvail.status()).toBe(403);
    } finally {
      await tmCtx.close();
    }

    // 4d. Foreign recruiter IDOR & CSRF 419
    const { context: bCtx, page: bPage } = await openF9User(browser, manifest.emails.recruiter_b, baseURL);
    try {
      const bCsrf = await getCsrfToken(bPage);
      const prevRes = await bPage.request.get(`/api/recruiter/ads/preview/${fx.activeBookingId}`);
      expect(prevRes.status()).toBe(404);
      const cancelRes = await bPage.request.post(`/recruiter/ads/cancel/${fx.activeBookingId}`, {
        form: { _csrf_token: bCsrf },
        maxRedirects: 0,
      });
      expect([302, 403, 404]).toContain(cancelRes.status());
      const stAfter = runTestingPhp(`require 'app/Config/database.php'; echo getDB()->query("SELECT status FROM ad_bookings WHERE id = ${fx.activeBookingId}")->fetchColumn();`);
      expect(stAfter).toBe('active');
    } finally {
      await bCtx.close();
    }

    const { context: aCtx, page: aPage } = await openF9User(browser, fx.advEmail, baseURL);
    try {
      const badCsrfHold = await aPage.request.post('/recruiter/ads/hold', {
        form: { placement_id: String(fx.placementId), package_id: String(fx.pkgId), _csrf_token: 'invalid_token' },
      });
      expect(badCsrfHold.status()).toBe(419);
    } finally {
      await aCtx.close();
    }
  });

  test('5. Multi-Viewport Responsive (360..1920px), Axe AA, Touch >=44px, Dup-IDs & Keyboard Tab', async ({ browser, baseURL }) => {
    test.setTimeout(300000);
    const { context, page } = await openF9User(browser, fx.advEmail, baseURL);
    const mon = attachRuntimeMonitors(page);

    try {
      const screens = [
        { name: '01-ads-index', path: '/recruiter/ads' },
        { name: '02-ads-promote', path: '/recruiter/ads/promote' },
        { name: '03-ads-analytics', path: `/recruiter/ads/analytics/${fx.activeBookingId}` },
        { name: '04-ads-checkout', path: `/recruiter/ads/checkout/${fx.holdBookingRef}` },
        { name: '05-ads-invoice', path: `/recruiter/ads/invoice/${fx.activeBookingId}` },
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
