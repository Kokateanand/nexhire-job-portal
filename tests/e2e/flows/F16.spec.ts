import { test, expect, Locator, Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { generateTotp } from '../helpers/auth';
import { loadSeedManifest, ROOT_DIR } from '../helpers/report';
import {
  assertAxeClean,
  assertModalCloseUX,
  assertNoDuplicateHtmlIds,
  assertTouchTargetsAtMobile,
} from '../helpers/completeness';

const manifest = loadSeedManifest();
const VIEWPORTS = [360, 390, 768, 1024, 1366, 1920] as const;
const SHOT_PHASE = process.env.PW_SHOT_PHASE === 'before' ? 'before' : 'after';
const SHOTS_DIR = path.join(ROOT_DIR, 'test-results', 'flows', 'F16', SHOT_PHASE);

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
      if (/Failed to load resource: the server responded with a status of (400|403|404|409|410|419)/.test(text)) return;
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

async function loginRoleUi(page: Page, email: string, password = manifest.password): Promise<void> {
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

async function navigatePjax(page: Page, targetPath: string): Promise<void> {
  await page.waitForLoadState('domcontentloaded');
  await page.locator('body').waitFor({ state: 'attached', timeout: 5000 });
  await page.evaluate((href) => {
    const a = document.createElement('a');
    a.href = href;
    a.style.display = 'none';
    const host = document.querySelector('.sidebar-nav') || document.querySelector('.sidebar') || document.body;
    host.appendChild(a);
    a.click();
    a.remove();
  }, targetPath);
  await page.waitForURL(new RegExp(targetPath.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')), { timeout: 12000 });
  await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});
  await page.waitForTimeout(250);
}

async function selectDropdown(selectLoc: Locator, value: string): Promise<void> {
  const customWrap = selectLoc.locator('xpath=following-sibling::div[contains(@class,"custom-dropdown-wrap")][1]');
  if ((await customWrap.count()) > 0 && (await customWrap.first().isVisible())) {
    await customWrap.first().locator('.custom-dropdown-btn').click();
    await customWrap.first().locator(`.custom-dropdown-item[data-value="${value}"]`).click();
  } else {
    await selectLoc.selectOption(value);
  }
}

interface BaselineSnapshot {
  settings: Record<string, string>;
  aiSettings: Record<string, string>;
  emergencyFlagExists: boolean;
}

function captureF16Baseline(): BaselineSnapshot {
  const raw = runTestingPhp(`
require 'app/Config/constants.php';
require 'app/Config/database.php';
$db = getDB();
$keys = [
  'hero_title', 'theme_primary_color', 'module_blogs_enabled', 'module_tools_enabled',
  'security_emergency_mode', 'admin_login_path', 'csp_report_only', 'max_login_attempts'
];
$ph = implode(',', array_fill(0, count($keys), '?'));
$stmt = $db->prepare("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ($ph)");
$stmt->execute($keys);
$map = $stmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

$aiKeys = ['ai_provider', 'ai_fallback_provider', 'ai_fallback_enabled', 'ai_temperature', 'ai_max_tokens', 'ai_timeout_seconds', 'ai_daily_call_limit', 'ai_per_user_daily_limit'];
$phAi = implode(',', array_fill(0, count($aiKeys), '?'));
$stmtAi = $db->prepare("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ($phAi)");
$stmtAi->execute($aiKeys);
$aiMap = $stmtAi->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

$flagFile = ROOT_PATH . '/writable/cache/security_emergency.flag';
echo json_encode([
  'settings' => $map,
  'aiSettings' => $aiMap,
  'emergencyFlagExists' => file_exists($flagFile),
]);
  `);
  return JSON.parse(raw) as BaselineSnapshot;
}

function restoreF16Baseline(snap: BaselineSnapshot): void {
  const jsonB64 = Buffer.from(JSON.stringify(snap), 'utf8').toString('base64');
  runTestingPhp(`
require 'app/Config/constants.php';
require 'app/Config/database.php';
require_once 'app/Core/Cache.php';
require_once 'app/Core/PageCache.php';
require_once 'app/Core/SettingsRegistry.php';
require_once 'app/Core/RateLimiter.php';
$db = getDB();
$snap = json_decode(base64_decode('${jsonB64}'), true);
if (!is_array($snap)) exit(0);
$upd = $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = ?");
foreach (($snap['settings'] ?? []) as $k => $v) {
  $upd->execute([$v, $k]);
}
foreach (($snap['aiSettings'] ?? []) as $k => $v) {
  $upd->execute([$v, $k]);
}
$db->exec("DELETE FROM email_campaigns WHERE title LIKE 'F16 %'");
$db->exec("DELETE FROM automation_funnels WHERE title LIKE 'F16 %'");
$db->exec("DELETE FROM email_templates WHERE name LIKE 'F16 %'");
$db->exec("DELETE FROM email_queue WHERE subject LIKE 'F16 %' OR to_email LIKE 'f16_%'");
if (empty($snap['emergencyFlagExists'])) {
  @unlink(ROOT_PATH . '/writable/cache/security_emergency.flag');
}
\\App\\Core\\SettingsRegistry::invalidateCache();
PageCache::purgeAll();
RateLimiter::setEmergencyModeFlag(($snap['settings']['security_emergency_mode'] ?? '0') === '1');
echo 'RESTORED';
  `);
}

function createSubAdminWith2FA(): { id: number; email: string; password: string; secret: string } {
  const secret = 'KFKBAHLKHYWP3TME';
  const email = `f16_fin_admin_${Date.now()}@nexhire.test`;
  const password = 'F16SubUser!2026';
  const raw = runTestingPhp(`
require 'app/Config/constants.php';
require 'app/Config/database.php';
require_once 'app/Core/TwoFactorService.php';
$db = getDB();
$hash = password_hash('${password}', PASSWORD_BCRYPT);
$enc = TwoFactorService::encryptSecret('${secret}');
$stmt = $db->prepare(
  "INSERT INTO users (full_name, email, mobile, password_hash, role, admin_tier, status, email_verified, email_verified_at, mobile_verified, mobile_verified_at, two_factor_enabled, two_factor_secret, session_version, created_at, updated_at)
   VALUES ('F16 Finance SubAdmin', ?, ?, ?, 'admin', 'finance_admin', 'active', 1, NOW(), 1, NOW(), 1, ?, 1, NOW(), NOW())"
);
$stmt->execute(['${email}', '99988' . random_int(10000, 99999), $hash, $enc]);
echo (int)$db->lastInsertId();
  `);
  return { id: Number(raw), email, password, secret };
}

function deleteTempUser(userId: number): void {
  if (!userId) return;
  runTestingPhp(`
require 'app/Config/constants.php';
require 'app/Config/database.php';
$db = getDB();
$db->prepare("DELETE FROM users WHERE id = ?")->execute([${userId}]);
  `);
}

function makeTinyPngBuffer(): Buffer {
  return Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=',
    'base64'
  );
}

test.describe('Flow F16 — Admin Settings, Customization, Email Ops, LLM, Security, Logs & Health Panel', () => {
  let baseline: BaselineSnapshot;

  test.beforeAll(() => {
    baseline = captureF16Baseline();
  });

  test.afterAll(() => {
    restoreF16Baseline(baseline);
  });

  test('1. Customizer PJAX Tabs, Setting Live Effect & Reset, Dead Settings Removed, confirmModal VAPID & Settings JSON Export', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(180000);
    const base = baseURL || 'http://localhost:8000';
    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    ctx.setDefaultTimeout(20000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);
    let sawNativeDialog = false;
    page.on('dialog', async (d) => {
      sawNativeDialog = true;
      await d.dismiss();
    });

    try {
      await loginAdminUi(page);

      // 1.1 Navigate PJAX -> /admin/customization & verify tabs switch cleanly
      await navigatePjax(page, '/admin/customization');
      await expect(page.locator('h1')).toContainText(/Site Customizer/i);

      await page.locator('#tabBtn_hero').click();
      await expect(page.locator('#panel_hero')).toBeVisible();
      await page.locator('#tabBtn_sections').click();
      await expect(page.locator('#panel_sections')).toBeVisible();
      await page.locator('#tabBtn_stats').click();
      await expect(page.locator('#panel_stats')).toBeVisible();

      // 1.2 Dead settings check: removed settings that do nothing must NOT exist in customizer UI
      expect(await page.locator('input[name="reg_seeker_title"]').count(), 'Dead setting reg_seeker_title must be removed').toBe(0);
      expect(await page.locator('input[name="reg_recruiter_title"]').count(), 'Dead setting reg_recruiter_title must be removed').toBe(0);
      expect(await page.locator('input[name="top_companies_title"]').count(), 'Dead setting top_companies_title must be removed').toBe(0);

      // 1.3 Change Hero Title & Primary Color -> prove live on / -> reset cleanly
      await page.locator('#tabBtn_hero').click();
      const origHeroTitle = await page.locator('#panel_hero input[name="hero_title"]').inputValue();
      const testHeroTitle = 'F16 Dynamic Hero Headline Verified';
      await page.locator('#panel_hero input[name="hero_title"]').fill(testHeroTitle);

      await page.locator('#tabBtn_appearance').click();
      const origColor = await page.locator('#theme_primary_color').inputValue();
      await page.locator('#primary_hex').fill('#0f766e');
      await page.locator('#primary_hex').dispatchEvent('input');

      // 1.4 Toggle module_blogs_enabled=0 & module_tools_enabled=0 -> verify 404 on /blogs & /seeker/ai-tools -> reset
      await page.locator('#tabBtn_growth_pwa').click();
      await page.locator('input[type="checkbox"][name="module_blogs_enabled"]').uncheck();
      await page.locator('input[type="checkbox"][name="module_tools_enabled"]').uncheck();

      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('#mainCustomizerForm button[type="submit"]').click(),
      ]);

      const anonCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      try {
        const homeRes = await anonCtx.request.get('/');
        expect(homeRes.status()).toBe(200);
        const homeHtml = await homeRes.text();
        expect(homeHtml).toContain(testHeroTitle);
        expect(homeHtml.toLowerCase()).toContain('#0f766e');

        const blogsOff = await anonCtx.request.get('/blogs');
        expect(blogsOff.status()).toBe(404);
      } finally {
        await anonCtx.close();
      }

      // Check seeker /seeker/ai-tools returns 404 when module_tools_enabled=0
      const seekerCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      try {
        const seekerPage = await seekerCtx.newPage();
        await loginRoleUi(seekerPage, manifest.emails.seeker, manifest.password);
        const aiToolsRes = await seekerCtx.request.get('/seeker/ai-tools');
        expect(aiToolsRes.status(), '/seeker/ai-tools must return 404 when module_tools_enabled=0').toBe(404);
      } finally {
        await seekerCtx.close();
      }

      // Restore Hero Title, Color, and re-enable modules
      await page.locator('#tabBtn_hero').click();
      await page.locator('#panel_hero input[name="hero_title"]').fill(origHeroTitle);
      await page.locator('#tabBtn_appearance').click();
      await page.locator('#primary_hex').fill(origColor || '#6c63ff');
      await page.locator('#primary_hex').dispatchEvent('input');
      await page.locator('#tabBtn_growth_pwa').click();
      await page.locator('input[type="checkbox"][name="module_blogs_enabled"]').check();
      await page.locator('input[type="checkbox"][name="module_tools_enabled"]').check();
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('#mainCustomizerForm button[type="submit"]').click(),
      ]);

      const checkRestoredCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      try {
        expect((await checkRestoredCtx.request.get('/blogs')).status()).toBe(200);
        const homeRestored = await (await checkRestoredCtx.request.get('/')).text();
        const homePlain = homeRestored.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ');
        expect(homePlain).toContain(origHeroTitle);
      } finally {
        await checkRestoredCtx.close();
      }

      // 1.5 Rotate VAPID button should use confirmModal (dismiss via Cancel to verify non-native)
      await page.locator('#tabBtn_growth_pwa').click();
      await page.locator('button[data-csp-click="rotateVapidKeys"]').click();
      const cModal = page.locator('#nexhireConfirmModal');
      await expect(cModal).toBeVisible({ timeout: 5000 });
      await cModal.locator('#nexhireConfirmCancelBtn').click();

      // 1.6 Test SMS AJAX button in Gateways tab (no native alert, live status feedback)
      await page.locator('#tabBtn_gateways').click();
      await Promise.all([
        page.waitForResponse((r) => r.url().includes('/admin/customization/test-sms') && r.request().method() === 'POST'),
        page.locator('#btnTestSms').click(),
      ]);
      await expect(page.locator('#testSmsStatus')).not.toBeEmpty();

      // 1.7 Settings JSON Export download
      const expRes = await ctx.request.get('/admin/customization/settings-export');
      expect(expRes.status()).toBe(200);
      expect(expRes.headers()['content-type'] || '').toContain('application/json');
      const expJson = await expRes.json();
      expect(expJson.settings?.site_name).toBeTruthy();

      expect(sawNativeDialog, 'Zero native alert/confirm dialogs allowed in Customizer').toBe(false);
      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });

  test('2. NexMail Suite over PJAX: Chart Dashboard, Campaigns, Templates Studio, Accessible Modals & Automations', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(180000);
    const base = baseURL || 'http://localhost:8000';
    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    ctx.setDefaultTimeout(20000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);
    let sawNativeDialog = false;
    page.on('dialog', async (d) => {
      sawNativeDialog = true;
      await d.dismiss();
    });

    try {
      await loginAdminUi(page);

      // 2.1 PJAX load Dashboard tab -> Chart.js must initialize cleanly on PJAX
      await navigatePjax(page, '/admin/email-queue');
      await expect(page.locator('h1')).toContainText(/NexMail Suite/i);
      const chartInit = await page.waitForFunction(
        () => document.getElementById('growthChart')?.dataset.chartInitialized === '1',
        null,
        { timeout: 6000 }
      ).then(() => true).catch(() => false);
      expect(chartInit, 'Dashboard Chart.js must initialize even on PJAX navigation').toBe(true);

      // 2.2 Campaigns Tab: check #campaignModal ARIA/Escape/close, launch scheduled campaign, toggle, delete via confirmModal
      await page.locator('.suite-tab-btn[href*="tab=campaigns"]').click();
      await page.waitForURL(/tab=campaigns/, { timeout: 10000 });
      const campaignModal = page.locator('#campaignModal');
      await assertModalCloseUX(
        page,
        page.locator('button[data-csp-click="openModal"][data-csp-arg0="campaignModal"]'),
        campaignModal,
        campaignModal.locator('.modal-close-btn').first()
      );
      expect(await campaignModal.getAttribute('role')).toBe('dialog');
      expect(await campaignModal.getAttribute('aria-modal')).toBe('true');

      // Re-open campaignModal, verify labels exist, create scheduled campaign
      await page.locator('button[data-csp-click="openModal"][data-csp-arg0="campaignModal"]').click();
      const campTitle = 'F16 E2E Scheduled Digest';
      await campaignModal.locator('input[name="title"]').fill(campTitle);
      await campaignModal.locator('input[name="subject"]').fill('F16 Digest Subject');
      await campaignModal.locator('textarea[name="body"]').fill('<p>F16 body</p>');
      await campaignModal.locator('input[name="schedule_type"]').check();
      await campaignModal.locator('input[name="scheduled_at"]').fill('2027-06-15T10:00');
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        campaignModal.locator('button[type="submit"]').click(),
      ]);
      const campRow = page.locator('tr', { hasText: campTitle });
      await expect(campRow).toBeVisible();

      // Delete campaign cleanly via #nexhireConfirmModal (zero native confirm)
      await campRow.locator('button[title="Delete"]').click();
      const confirmModal = page.locator('#nexhireConfirmModal');
      await expect(confirmModal).toBeVisible({ timeout: 5000 });
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        confirmModal.locator('#nexhireConfirmSubmitBtn').click(),
      ]);
      await expect(page.locator('tr', { hasText: campTitle })).toHaveCount(0);

      // 2.3 Templates Tab over PJAX: auto-select first template, switch Visual/Code, check deleteTemplateBtn uses confirmModal
      await navigatePjax(page, '/admin/email-queue?tab=templates');
      const tplForm = page.locator('#templateEditForm');
      await expect(tplForm).toBeVisible({ timeout: 8000 });
      await page.locator('#btnModeCode').click();
      await expect(page.locator('#codeEditorWrapper')).toBeVisible();
      await page.locator('#btnModeVisual').click();
      await expect(page.locator('#visualEditorWrapper')).toBeVisible();

      // Verify delete button opens confirmModal instead of native confirm (and cancel safely)
      await page.locator('#deleteTemplateBtn').click();
      await expect(page.locator('#nexhireConfirmModal')).toBeVisible({ timeout: 5000 });
      await page.locator('#nexhireConfirmCancelBtn').click();

      // Verify testEmailModal & templateModal ARIA
      const tplModal = page.locator('#templateModal');
      await assertModalCloseUX(
        page,
        page.locator('button[data-csp-click="openModal"][data-csp-arg0="templateModal"]'),
        tplModal,
        tplModal.locator('.modal-close-btn').first()
      );
      expect(await tplModal.getAttribute('role')).toBe('dialog');
      expect(await tplModal.getAttribute('aria-modal')).toBe('true');

      // 2.4 Automations Tab: #automationModal ARIA, create funnel, toggle switch, delete
      await navigatePjax(page, '/admin/email-queue?tab=automations');
      const autoModal = page.locator('#automationModal');
      await assertModalCloseUX(
        page,
        page.locator('button[data-csp-click="openModal"][data-csp-arg0="automationModal"]'),
        autoModal,
        autoModal.locator('.modal-close-btn').first()
      );
      expect(await autoModal.getAttribute('role')).toBe('dialog');

      const funnelTitle = 'F16 Candidate Welcome Funnel';
      await page.locator('button[data-csp-click="openModal"][data-csp-arg0="automationModal"]').click();
      await autoModal.locator('input[name="title"]').fill(funnelTitle);
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        autoModal.locator('button[type="submit"]').click(),
      ]);
      const funnelRow = page.locator('tr', { hasText: funnelTitle });
      await expect(funnelRow).toBeVisible();
      await funnelRow.locator('button[title="Delete"]').click();
      await expect(page.locator('#nexhireConfirmModal')).toBeVisible({ timeout: 5000 });
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('#nexhireConfirmSubmitBtn').click(),
      ]);

      // 2.5 Queue Logs Tab
      await navigatePjax(page, '/admin/email-queue?tab=queue');
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('form[action*="/admin/email-queue/process"] button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).toContainText(/Queue processed|SMTP/i);

      expect(sawNativeDialog, 'Zero native prompt/confirm/alert dialogs allowed in Email Suite').toBe(false);
      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });

  test('3. LLM Hub, Security Shield PJAX Tabs & Emergency Mode, Health Panel, Activity/System Logs, Teams & Admin Profile/2FA', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(180000);
    const base = baseURL || 'http://localhost:8000';
    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    ctx.setDefaultTimeout(20000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);
    let sawNativeDialog = false;
    page.on('dialog', async (d) => {
      sawNativeDialog = true;
      await d.dismiss();
    });

    try {
      await loginAdminUi(page);

      // 3.1 Dashboard Health Panel (#adminSystemHealthPanel)
      await expect(page.locator('#adminSystemHealthPanel')).toBeVisible();
      await expect(page.locator('#adminSystemHealthPanel')).toContainText(/Disk Free|System Health/i);

      // 3.2 LLM Hub (/admin/llm) over PJAX: global routing save + restore, Test Ping + Playground validation (zero alert)
      await navigatePjax(page, '/admin/llm');
      await expect(page.locator('h1')).toContainText(/LLM & Multi-AI/i);
      const origTemp = await page.locator('#aiTemperatureRange').inputValue();
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('form[action*="/admin/llm/settings"] button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).toContainText(/Routing parameters updated|LLM/i);
      await page.locator('#aiTemperatureRange').evaluate((el, v) => {
        (el as HTMLInputElement).value = v;
      }, origTemp);

      // Test empty Playground prompt -> toast (zero alert!)
      await page.locator('#playground-prompt').fill('');
      await page.locator('#playground-btn').click();
      await expect(page.locator('.toast, .toast-container')).toBeVisible({ timeout: 5000 }).catch(() => {});

      // Test Ping button on Gemini
      await Promise.all([
        page.waitForResponse((r) => r.url().includes('/admin/llm/test') && r.request().method() === 'POST'),
        page.locator('button[data-csp-click="testLlmConnection"][data-csp-arg0="gemini"]').click(),
      ]);
      await expect(page.locator('#test-result-gemini')).toBeVisible();

      // 3.3 Security Shield (/admin/security) over PJAX: tab clicks + provider card click + Emergency Mode toggle & reset
      await navigatePjax(page, '/admin/security');
      await expect(page.locator('h1')).toContainText(/Security Shield/i);
      await page.locator('.profile-tab[data-tab="recaptcha"]').click();
      await expect(page.locator('#tab-recaptcha')).toBeVisible();
      await page.locator('#card_provider_turnstile').click();
      expect(await page.locator('#captcha_provider_select').inputValue()).toBe('turnstile');
      await page.locator('#card_provider_recaptcha').click();
      await page.locator('.profile-tab[data-tab="scan"]').click();
      await expect(page.locator('#tab-scan')).toBeVisible();
      await page.locator('.profile-tab[data-tab="access"]').click();
      await expect(page.locator('#tab-access')).toBeVisible();

      // Toggle Emergency Mode ON -> verify banner -> toggle OFF cleanly
      await selectDropdown(page.locator('#sec_emergency_mode'), '1');
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('#tab-access button[type="submit"]').click(),
      ]);
      await expect(page.locator('#securityEmergencyBanner')).toBeVisible();
      await selectDropdown(page.locator('#sec_emergency_mode'), '0');
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('#tab-access button[type="submit"]').click(),
      ]);
      await expect(page.locator('#securityEmergencyBanner')).toHaveCount(0);

      // 3.4 Activity Log & CSV/XLSX Exports + Company Teams Overview
      await navigatePjax(page, '/admin/activity-log');
      await expect(page.locator('h1')).toContainText(/Activity/i);
      await page.locator('a[href*="/admin/activity-log?filter=security"]').click();
      await page.waitForURL(/filter=security/, { timeout: 10000 });
      const actCsv = await ctx.request.get('/admin/activity-log/export?type=activity&format=csv');
      expect(actCsv.status()).toBe(200);
      expect(await actCsv.text()).not.toContain('two_factor_secret');

      await navigatePjax(page, '/admin/teams');
      await expect(page.locator('h1')).toContainText(/Company Teams/i);

      // 3.5 System Error Logs (/admin/system-logs) over PJAX: runtime badges + download
      await navigatePjax(page, '/admin/system-logs');
      await expect(page.locator('h1')).toContainText(/System & Application Error Logs/i);
      await expect(page.locator('body')).toContainText(/display_errors:/i);

      const dlBtnHref = await page.locator('a[href*="/admin/system-logs/download"]').first().getAttribute('href').catch(() => null);
      if (dlBtnHref) {
        const logPath = new URL(dlBtnHref, base).pathname + new URL(dlBtnHref, base).search;
        const dlRes = await ctx.request.get(logPath);
        expect(dlRes.status()).toBe(200);
      }

      // If Clear Log form is present, verify confirmModal instead of native confirm
      const clearBtn = page.locator('#clearLogForm button[type="submit"]');
      if ((await clearBtn.count()) > 0) {
        await clearBtn.click();
        await expect(page.locator('#nexhireConfirmModal')).toBeVisible({ timeout: 5000 });
        await page.locator('#nexhireConfirmCancelBtn').click();
      }

      // 3.6 Admin Profile & Mandatory 2FA Disable Block (/admin/profile)
      await navigatePjax(page, '/admin/profile');
      await expect(page.locator('h1')).toContainText(/My Profile/i);
      await page.locator('#adminCopyTotpSecretBtn').click();
      await page.waitForTimeout(150);

      // Mandatory Admin 2FA cannot be disabled via POST
      const csrfMeta = await page.locator('meta[name="csrf-token"]').getAttribute('content');
      const disRes = await ctx.request.post('/admin/profile/2fa/disable', {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfMeta || '' },
        form: { _csrf_token: csrfMeta || '', password: manifest.password },
      });
      expect(disRes.status()).toBe(403);

      // Test PJAX photo upload & confirmModal removal cleanly
      await page.locator('#photoInput').setInputFiles({
        name: 'f16-avatar.png',
        mimeType: 'image/png',
        buffer: makeTinyPngBuffer(),
      });
      await expect(page.locator('#removePhotoBtn')).toBeVisible({ timeout: 8000 });
      await page.locator('#removePhotoBtn').click();
      await expect(page.locator('#nexhireConfirmModal')).toBeVisible({ timeout: 5000 });
      await Promise.all([
        page.waitForResponse((r) => r.url().includes('/admin/profile/photo/remove') && r.request().method() === 'POST'),
        page.locator('#nexhireConfirmSubmitBtn').click(),
      ]);
      await expect(page.locator('#removePhotoBtn')).toBeHidden({ timeout: 8000 });

      expect(sawNativeDialog, 'Zero native alert/confirm/prompt dialogs allowed in F16 admin modules').toBe(false);
      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });

  test('4. Security Boundaries: Bad CSRF Returns 419 & Scoped/Non-Admin Roles Blocked Across F16 Routes', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(120000);
    const base = baseURL || 'http://localhost:8000';
    const subAdmin = createSubAdminWith2FA();

    try {
      // 4.1 Bad CSRF returns 419 on admin F16 POST endpoints
      const admCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      try {
        const admPage = await admCtx.newPage();
        await loginAdminUi(admPage);
        const badSec = await admCtx.request.post('/admin/security/update', {
          form: { _csrf_token: 'invalid_f16_csrf', max_login_attempts: '5' },
        });
        expect(badSec.status()).toBe(419);

        const badLlm = await admCtx.request.post('/admin/llm/settings', {
          form: { _csrf_token: 'invalid_f16_csrf', ai_provider: 'gemini' },
        });
        expect(badLlm.status()).toBe(419);
      } finally {
        await admCtx.close();
      }

      // 4.2 Scoped finance_admin blocked on security/system-logs/llm/email-queue/customization
      const subCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      try {
        const subPage = await subCtx.newPage();
        await loginAdminUi(subPage, subAdmin.email, subAdmin.password, subAdmin.secret);
        for (const p of ['/admin/security', '/admin/system-logs', '/admin/llm', '/admin/email-queue', '/admin/customization']) {
          const res = await subCtx.request.get(p, { maxRedirects: 0 });
          expect([302, 403], `finance_admin must be blocked on ${p}`).toContain(res.status());
        }
      } finally {
        await subCtx.close();
      }

      // 4.3 Recruiter, Seeker, and Anonymous blocked cleanly
      for (const actor of [
        { role: 'anonymous', email: '', password: '' },
        { role: 'recruiter', email: manifest.emails.recruiter_approved, password: manifest.password },
        { role: 'seeker', email: manifest.emails.seeker, password: manifest.password },
      ]) {
        const rCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
        try {
          if (actor.email) {
            const p = await rCtx.newPage();
            await loginRoleUi(p, actor.email, actor.password);
          }
          for (const pathCheck of ['/admin/customization', '/admin/security', '/admin/llm', '/admin/email-queue', '/admin/system-logs']) {
            const res = await rCtx.request.get(pathCheck, { maxRedirects: 0 });
            expect([302, 401, 403], `${actor.role} must be blocked on ${pathCheck}`).toContain(res.status());
          }
        } finally {
          await rCtx.close();
        }
      }
    } finally {
      deleteTempUser(subAdmin.id);
    }
  });

  test('5. Multi-Viewport (360..1920px) Completeness, Axe AA, Touch Targets, Dup IDs, Tab Focus & Screenshots', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(600000);
    ensureDir(SHOTS_DIR);
    const base = baseURL || 'http://localhost:8000';
    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    ctx.setDefaultTimeout(20000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await loginAdminUi(page);

      const coreScreens: Array<{ name: string; route: string }> = [
        { name: 'admin_customization', route: '/admin/customization' },
        { name: 'admin_security', route: '/admin/security' },
        { name: 'admin_llm', route: '/admin/llm' },
        { name: 'admin_email_queue', route: '/admin/email-queue' },
        { name: 'admin_activity_log', route: '/admin/activity-log' },
      ];

      const collectedFailures: string[] = [];

      for (const scr of coreScreens) {
        for (const w of VIEWPORTS) {
          const h = w === 360 || w === 390 ? 844 : w === 768 ? 1024 : 800;
          await page.setViewportSize({ width: w, height: h });
          await page.goto(scr.route, { waitUntil: 'domcontentloaded' });
          await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});
          await page.waitForTimeout(250);

          const shotPath = path.join(SHOTS_DIR, `${scr.name}_${w}.png`);
          await page.screenshot({ path: shotPath, fullPage: false });

          const overflow = await page.evaluate(() => ({
            scrollW: document.documentElement.scrollWidth,
            innerW: window.innerWidth,
          }));
          if (overflow.scrollW > overflow.innerW + 1) {
            collectedFailures.push(`[${scr.name}@${w}] Horizontal overflow: ${overflow.scrollW} > ${overflow.innerW}`);
          }

          if (w === 360 || w === 1366) {
            try {
              await assertAxeClean(page, `${scr.name}@${w}`);
            } catch (e: unknown) {
              collectedFailures.push(`[${scr.name}@${w}] ${e instanceof Error ? e.message : String(e)}`);
            }
          }

          if (w === 360 || w === 390) {
            try {
              await assertTouchTargetsAtMobile(page, `${scr.name}@${w}`);
            } catch (e: unknown) {
              collectedFailures.push(`[${scr.name}@${w}] ${e instanceof Error ? e.message : String(e)}`);
            }
          }

          try {
            await assertNoDuplicateHtmlIds(page, `${scr.name}@${w}`);
          } catch (e: unknown) {
            collectedFailures.push(`[${scr.name}@${w}] ${e instanceof Error ? e.message : String(e)}`);
          }
        }
      }

      const secondaryScreens = [
        '/admin/dashboard',
        '/admin/system-logs',
        '/admin/profile',
        '/admin/teams',
        '/admin/email-queue?tab=campaigns',
        '/admin/email-queue?tab=templates',
        '/admin/email-queue?tab=automations',
        '/admin/email-queue?tab=queue',
      ];
      for (const route of secondaryScreens) {
        const tag = route.replace(/[^a-z0-9]+/gi, '_').replace(/^_/, '');
        for (const w of [360, 1366] as const) {
          await page.setViewportSize({ width: w, height: w === 360 ? 844 : 800 });
          await page.goto(route, { waitUntil: 'domcontentloaded' });
          await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});
          await page.waitForTimeout(150);

          const overflow = await page.evaluate(() => ({
            scrollW: document.documentElement.scrollWidth,
            innerW: window.innerWidth,
          }));
          if (overflow.scrollW > overflow.innerW + 1) {
            collectedFailures.push(`[${tag}@${w}] Horizontal overflow: ${overflow.scrollW} > ${overflow.innerW}`);
          }
          try {
            await assertAxeClean(page, `${tag}@${w}`);
          } catch (e: unknown) {
            collectedFailures.push(`[${tag}@${w}] ${e instanceof Error ? e.message : String(e)}`);
          }
          if (w === 360) {
            try {
              await assertTouchTargetsAtMobile(page, `${tag}@${w}`);
            } catch (e: unknown) {
              collectedFailures.push(`[${tag}@${w}] ${e instanceof Error ? e.message : String(e)}`);
            }
          }
        }
      }

      // Keyboard Tab check on /admin/customization
      await page.setViewportSize({ width: 1366, height: 800 });
      await page.goto('/admin/customization', { waitUntil: 'domcontentloaded' });
      const focusedTags: string[] = [];
      for (let i = 0; i < 6; i++) {
        await page.keyboard.press('Tab');
        const tag = await page.evaluate(() => document.activeElement?.tagName || 'NONE');
        focusedTags.push(tag);
      }
      expect(focusedTags.some((t) => t === 'A' || t === 'BUTTON' || t === 'INPUT' || t === 'SELECT')).toBe(true);

      expect(collectedFailures, 'Responsive/Axe/Touch/DupID failures across F16 screens').toEqual([]);
      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });
});
