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
const SHOTS_DIR = path.join(ROOT_DIR, 'test-results', 'flows', 'F17', SHOT_PHASE);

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
  const nativeDialogs: string[] = [];

  page.on('console', (msg) => {
    if (msg.type() === 'error') {
      const text = msg.text();
      if (/Failed to load resource: the server responded with a status of (400|403|404|409|410|419|422|503)/.test(text)) {
        return;
      }
      consoleErrors.push(text);
    }
  });
  page.on('pageerror', (err) => pageErrors.push(String(err)));
  page.on('response', (res) => {
    const status = res.status();
    if (status >= 500 && status !== 503) {
      serverErrors.push(`${status} ${res.url()}`);
    }
  });
  page.on('dialog', async (dlg) => {
    nativeDialogs.push(`${dlg.type()}: ${dlg.message()}`);
    await dlg.dismiss().catch(() => {});
  });

  return { consoleErrors, pageErrors, serverErrors, nativeDialogs };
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

function getFreshAdminTotp(secret = manifest.admin_totp): string {
  runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();
$db->prepare("UPDATE users SET last_2fa_slice = NULL WHERE email = ?")->execute([${JSON.stringify(manifest.emails.admin)}]);
`);
  return generateTotp(secret);
}

function cleanupF17Artifacts(): void {
  runTestingPhp(`
require 'app/Config/constants.php';
require 'app/Config/database.php';
$db = getDB();
$db->exec("DELETE FROM job_categories WHERE slug LIKE 'f17-e2e-%' OR name LIKE 'F17 %'");
$db->exec("DELETE FROM data_import_schedules WHERE name LIKE 'F17 %'");
$db->exec("DELETE FROM data_import_batches WHERE file_name LIKE 'f17_%' OR batch_code LIKE 'F17%'");
@unlink(ROOT_PATH . '/writable/maintenance.flag');
@unlink(ROOT_PATH . '/writable/maintenance_message.json');
foreach (glob(ROOT_PATH . '/writable/backups/*f17_e2e*') ?: [] as $bf) {
  @unlink($bf);
}
foreach (glob(ROOT_PATH . '/writable/backups/chunk_jobs/*.json') ?: [] as $cf) {
  $raw = @file_get_contents($cf);
  if ($raw && str_contains($raw, 'f17_e2e')) {
    @unlink($cf);
  }
}
echo 'CLEANED';
`);
}

function createSubAdminWith2FA(): { id: number; email: string; password: string; secret: string } {
  const secret = 'KFKBAHLKHYWP3TME';
  const email = `f17_fin_admin_${Date.now()}@nexhire.test`;
  const password = 'F17SubUser!2026';
  const raw = runTestingPhp(`
require 'app/Config/constants.php';
require 'app/Config/database.php';
require_once 'app/Core/TwoFactorService.php';
$db = getDB();
$hash = password_hash('${password}', PASSWORD_BCRYPT);
$enc = TwoFactorService::encryptSecret('${secret}');
$stmt = $db->prepare(
  "INSERT INTO users (full_name, email, mobile, password_hash, role, admin_tier, status, email_verified, email_verified_at, mobile_verified, mobile_verified_at, two_factor_enabled, two_factor_secret, session_version, created_at, updated_at)
   VALUES ('F17 Finance SubAdmin', ?, ?, ?, 'admin', 'finance_admin', 'active', 1, NOW(), 1, NOW(), 1, ?, 1, NOW(), NOW())"
);
$stmt->execute(['${email}', '99977' . random_int(10000, 99999), $hash, $enc]);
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

test.describe('Flow F17 — Admin Data Exchange, Backups, Migrations, Maintenance & Signed Updates', () => {
  test.beforeAll(() => {
    cleanupF17Artifacts();
  });

  test.afterAll(() => {
    cleanupF17Artifacts();
  });

  test('1. Data Exchange Hub: 20 Entities, Sample Export, Inspect->Map->Validate->Chunk Import, Error CSV, History Undo Modal & SSRF Schedule', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(180000);
    const base = baseURL || 'http://127.0.0.1:8012';
    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true, acceptDownloads: true });
    ctx.setDefaultTimeout(20000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await loginAdminUi(page);
      await navigatePjax(page, '/admin/data-exchange');
      await expect(page.locator('h1')).toContainText(/Data Import & Export Hub|Data Exchange/i);

      // 1.1 Verify all 20 entity pills render cleanly and switching entity updates samples & labels
      const pillCount = await page.locator('.de-entity-pill').count();
      expect(pillCount).toBe(20);

      await page.locator('#entityPill_categories').click();
      await expect(page.locator('#deEntityTitle')).toContainText(/Categories/i);

      // Download sample JSON and verify HTTP 200 JSON response
      const sampleHref = await page.locator('#deSampleJsonLink').getAttribute('href');
      expect(sampleHref).toContain('/admin/data-exchange/sample/categories');
      const sampleRes = await ctx.request.get(sampleHref!);
      expect(sampleRes.status()).toBe(200);
      const sampleJson = await sampleRes.json();
      expect(sampleJson.entity).toBe('categories');
      expect(Array.isArray(sampleJson.data)).toBe(true);

      // Verify negative UX uses inline notification / non-blocking UI (never native alert) when clicking Inspect with no file
      await page.locator('#deBtnInspect').click();
      await page.waitForTimeout(200);

      // 1.2 Upload mixed valid + invalid CSV -> Inspect -> Dry-Run Validate -> Download Invalid Rows CSV -> Chunked Execute
      const slug = `f17-e2e-cat-${Date.now()}`;
      const csvContent =
        `name,slug,icon,sort_order,is_active\n` +
        `F17 E2E Temp Category,${slug},fas fa-tag,999,1\n` +
        `,f17-e2e-missing-name,fas fa-bug,998,1\n`;

      await page.locator('#deFileInput').setInputFiles({
        name: 'f17_categories_import.csv',
        mimeType: 'text/csv',
        buffer: Buffer.from(csvContent, 'utf8'),
      });
      await expect(page.locator('#deSelectedFileBadge')).toBeVisible();

      await page.locator('#deBtnInspect').click();
      await expect(page.locator('#deMappingCard')).toBeVisible({ timeout: 10000 });
      await expect(page.locator('#deInspectSampleWrap')).toBeVisible();
      // Semantic table header scope verification
      await expect(page.locator('#deInspectSampleHead th[scope="col"]').first()).toBeVisible();

      await page.locator('#deBtnValidate').click();
      await expect(page.locator('#dePreviewCard')).toBeVisible({ timeout: 10000 });
      await expect(page.locator('#dePrevTotal')).toHaveText('2');
      await expect(page.locator('#dePrevValid')).toHaveText('1');
      await expect(page.locator('#dePrevInvalid')).toHaveText('1');
      await expect(page.locator('#deBtnDownloadPreviewErrors')).toBeVisible();

      await page.locator('#deBtnProceedImport').click();
      await expect(page.locator('#deProgressCard')).toBeVisible({ timeout: 10000 });
      await expect(page.locator('#deProgressActions')).toBeVisible({ timeout: 15000 });
      await expect(page.locator('#deProgImp')).toHaveText('1');
      const progHeading = (await page.locator('#deProgressTitle').textContent()) || '';
      const batchCodeMatch = progHeading.match(/IMP-[A-Z0-9-]+/);
      expect(batchCodeMatch).toBeTruthy();
      const createdBatchCode = batchCodeMatch![0];

      const insertedCount = Number(
        runTestingPhp(`
require 'app/Config/constants.php';
require 'app/Config/database.php';
echo (int)getDB()->query("SELECT COUNT(*) FROM job_categories WHERE slug = " . getDB()->quote('${slug}'))->fetchColumn();
      `)
      );
      expect(insertedCount).toBe(1);

      // 1.3 Schedules Workspace: aria-selected state, SSRF rejection (http://127.0.0.1/...), valid save + confirmModal delete
      await page.locator('#wsTab_schedules').click();
      await expect(page.locator('#workspace_schedules')).toBeVisible();
      expect(await page.locator('#wsTab_schedules').getAttribute('aria-selected')).toBe('true');
      expect(await page.locator('#wsTab_transfer').getAttribute('aria-selected')).toBe('false');

      await page.locator('#schedName').fill('F17 SSRF Probe Feed');
      await page.locator('#schedUrl').fill('http://127.0.0.1:8080/internal-secrets.csv');
      await page.locator('#deBtnCreateSchedule').click();
      await expect(page.locator('#deSchedCreateStatus')).toContainText(/loopback|private|blocked|SSRF|invalid|URL/i, {
        timeout: 8000,
      });

      // Create valid remote schedule placeholder, wait for reload, then delete cleanly via confirmModal
      await page.locator('#schedName').fill('F17 E2E Remote Partner Feed');
      await page.locator('#schedUrl').fill('https://example.com/f17-jobs-feed.csv');
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('#deBtnCreateSchedule').click(),
      ]);
      await page.locator('#wsTab_schedules').click();
      const schedRow = page.locator('#deScheduleTableBody tr', { hasText: 'F17 E2E Remote Partner Feed' });
      await expect(schedRow).toBeVisible();
      await schedRow.locator('button[data-csp-click="deleteScheduledFeed"]').click();
      const confirmModal = page.locator('#nexhireConfirmModal');
      await expect(confirmModal).toBeVisible({ timeout: 5000 });
      await confirmModal.locator('#nexhireConfirmSubmitBtn').click();
      await expect(page.locator('#deScheduleTableBody tr', { hasText: 'F17 E2E Remote Partner Feed' })).toHaveCount(0, {
        timeout: 8000,
      });

      // 1.4 History Workspace: inspect Undo Modal ARIA & close UX for our batchCode, then confirm undo rollback
      await page.locator('#wsTab_history').click();
      await expect(page.locator('#workspace_history table thead th[scope="col"]').first()).toBeVisible();
      const batchRow = page.locator('#workspace_history tbody tr', { hasText: createdBatchCode }).first();
      await expect(batchRow).toBeVisible();

      const undoBtn = batchRow.locator('button[data-csp-click="openUndoModal"]');
      const undoModal = page.locator('#undoModal');
      await assertModalCloseUX(page, undoBtn, undoModal, undoModal.locator('.modal-close-btn').first());
      expect(await undoModal.getAttribute('role')).toBe('dialog');
      expect(await undoModal.getAttribute('aria-modal')).toBe('true');
      const undoLabelledBy = await undoModal.getAttribute('aria-labelledby');
      expect(undoLabelledBy).toBeTruthy();
      await expect(page.locator(`#${undoLabelledBy}`)).toBeAttached();

      // Re-open Undo Modal and actually execute Undo
      await undoBtn.click();
      await expect(undoModal).toBeVisible();
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        undoModal.locator('button[type="submit"]').click(),
      ]);

      const postUndoCount = Number(
        runTestingPhp(`
require 'app/Config/constants.php';
require 'app/Config/database.php';
echo (int)getDB()->query("SELECT COUNT(*) FROM job_categories WHERE slug = " . getDB()->quote('${slug}'))->fetchColumn();
      `)
      );
      expect(postUndoCount).toBe(0);

      // 1.5 Settings Sync workspace + JSON Export check
      await page.locator('#wsTab_settings').click();
      await expect(page.locator('#workspace_settings')).toBeVisible();
      const settingsExportRes = await ctx.request.get('/admin/data-exchange/settings/export');
      expect(settingsExportRes.status()).toBe(200);
      const settingsPayload = await settingsExportRes.json();
      expect(settingsPayload).toHaveProperty('settings');

      expect(mon.nativeDialogs, 'Zero native alert/confirm/prompt dialogs allowed').toEqual([]);
      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });

  test('2. Maintenance Center: Health Panels, Live HTTP 503 Visitor Gate vs Admin Bypass, DB Export, Confirmation Gates & Single Migration Modal', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(150000);
    const base = baseURL || 'http://127.0.0.1:8012';
    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true, acceptDownloads: true });
    ctx.setDefaultTimeout(20000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await loginAdminUi(page);
      await navigatePjax(page, '/admin/maintenance');
      await expect(page.locator('#maintSystemHealthCard')).toBeVisible();
      await expect(page.locator('#maintSystemHealthCard th[scope="col"]').first()).toBeVisible();

      // 2.1 Toggle Maintenance Mode ON -> Anonymous visitor receives HTTP 503 with Retry-After + <main>
      const maintMsg = 'F17 Scheduled Infrastructure Upgrade Check';
      await page.locator('#maintenanceMessageInput').fill(maintMsg);
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('#toggleMaintenanceBtn').click(),
      ]);
      await expect(page.locator('#toggleMaintenanceBtn')).toContainText(/Disable Maintenance Mode|Turn OFF/i);

      const anonCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      try {
        const anonRes = await anonCtx.request.get('/', { maxRedirects: 0 });
        expect(anonRes.status()).toBe(503);
        expect(anonRes.headers()['retry-after']).toBeTruthy();

        const anonPage = await anonCtx.newPage();
        await anonPage.goto('/', { waitUntil: 'domcontentloaded' });
        await expect(anonPage.locator('main')).toContainText(maintMsg);
        await assertAxeClean(anonPage, 'maintenance_503@1366');
      } finally {
        await anonCtx.close();
      }

      // Admin stays able to browse admin maintenance & updates while Maintenance Mode is ON
      await navigatePjax(page, '/admin/updates');
      await expect(page.locator('h1')).toContainText(/System Updates & Backups/i);
      await navigatePjax(page, '/admin/maintenance');

      // Toggle Maintenance Mode back OFF and prove anonymous / is 200 again
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('#toggleMaintenanceBtn').click(),
      ]);
      const anonAfterRes = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      try {
        const homeRes = await anonAfterRes.request.get('/', { maxRedirects: 0 });
        expect(homeRes.status()).toBe(200);
      } finally {
        await anonAfterRes.close();
      }

      // 2.2 Verify DB Import & Run All Migrations confirmation gates remain locked unless exact keyword typed
      await expect(page.locator('#dbImportSubmitBtn')).toBeDisabled();
      await page.locator('#dbImportConfirmText').fill('import');
      await expect(page.locator('#dbImportSubmitBtn')).toBeDisabled();
      await page.locator('#dbImportConfirmText').fill('IMPORT');
      await expect(page.locator('#dbImportSubmitBtn')).toBeEnabled();
      await page.locator('#dbImportConfirmText').fill('');

      const runAllBtn = page.locator('#runAllMigrationsSubmitBtn');
      await expect(runAllBtn).toBeDisabled();

      // 2.3 Single Migration Modal UX (aria-labelledby, Escape, close button, MIGRATE typed gate)
      const migTrigger = page.locator('button[data-csp-click="openSingleMigrationModal"]').first();
      const migModal = page.locator('#singleMigrationModal');
      if ((await migTrigger.count()) > 0) {
        await assertModalCloseUX(
          page,
          migTrigger,
          migModal,
          migModal.locator('button[data-csp-click="closeSingleMigrationModal"]').first()
        );
        expect(await migModal.getAttribute('role')).toBe('dialog');
        expect(await migModal.getAttribute('aria-modal')).toBe('true');

        await migTrigger.click();
        await expect(migModal).toBeVisible();
        await expect(page.locator('#singleMigrationSubmitBtn')).toBeDisabled();
        await page.locator('#singleMigrationConfirmText').fill('MIGRATE');
        await expect(page.locator('#singleMigrationSubmitBtn')).toBeEnabled();
        await page.keyboard.press('Escape');
        await expect(migModal).toBeHidden();
      }

      // 2.4 Guide/Changelog tabs, Feature search & Workflow tabs over PJAX
      await page.locator('button[data-csp-arg0="guide-tab"]').click();
      await expect(page.locator('#guide-tab')).toBeVisible();
      await page.locator('#maintFeatureSearchInput').fill('Ed25519');
      await page.locator('button[data-csp-arg0="update-flow"]').click();
      await expect(page.locator('#update-flow')).toBeVisible();
      await page.locator('button[data-csp-arg0="updates-tab"]').click();
      await expect(page.locator('#updates-tab')).toBeVisible();

      expect(mon.nativeDialogs).toEqual([]);
      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
      cleanupF17Artifacts();
    }
  });

  test('3. System Updates & Backups: Chunked DB Backup, Inspect Modal, Signed Download (Password+2FA), Restore Preview Modal & URL Dry-Run', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(180000);
    const base = baseURL || 'http://127.0.0.1:8012';
    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true, acceptDownloads: true });
    ctx.setDefaultTimeout(25000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await loginAdminUi(page);
      await navigatePjax(page, '/admin/updates');
      await expect(page.locator('h1')).toContainText(/System Updates & Backups/i);

      // Verify Ed25519 Signed Updater card is ready and Public Key Active
      await expect(page.locator('#signedUpdateApplyForm')).toBeVisible();
      await expect(page.locator('.maint-badge-status--ok')).toContainText(/Public Key Active/i);

      // Copy Cron Command without native alert() or prompt()
      await page.locator('.maint-btn-copy-cron').click();
      await page.waitForTimeout(200);
      expect(mon.nativeDialogs, 'Copy Cron must not use prompt() or alert()').toEqual([]);

      // URL Migration Dry-Run Preview
      await page.locator('#urlSourceInput').fill('http://old-f17-domain.test');
      await page.locator('#urlTargetInput').fill(base);
      await page.locator('#urlDryRunBtn').click();
      await expect(page.locator('#urlMigratePreviewBox')).toBeVisible({ timeout: 12000 });
      await expect(page.locator('#urlMigrateSubmitBtn')).toBeDisabled();

      // Create quick database chunked backup labeled f17_e2e
      const typeSelect = page.locator('#backupTypeSelect');
      if (await typeSelect.isVisible()) {
        await typeSelect.selectOption('database');
      }
      await page.locator('#backupLabelInput').fill('f17_e2e');
      await page.locator('#createBackupSubmitBtn').click();
      await expect(page.locator('#chunkedBackupProgressBox')).toBeVisible({ timeout: 10000 });
      await page.waitForFunction(
        () => window.location.href.includes('/admin/updates') && document.body.innerText.includes('f17_e2e'),
        null,
        { timeout: 45000 }
      );
      await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});

      const backupItem = page.locator('.maint-card', { hasText: /Available Backups/i }).locator('div', {
        hasText: 'f17_e2e',
      }).filter({ has: page.locator('button[data-csp-click="openInspectModal"]') }).last();
      await expect(backupItem).toBeVisible();

      // Inspect Modal: ARIA + SHA-256 verification + Escape/Close
      const inspectBtn = backupItem.locator('button[data-csp-click="openInspectModal"]');
      const inspectModal = page.locator('#inspectBackupModal');
      await assertModalCloseUX(
        page,
        inspectBtn,
        inspectModal,
        inspectModal.locator('.modal-close-btn').first()
      );
      expect(await inspectModal.getAttribute('role')).toBe('dialog');
      expect(await inspectModal.getAttribute('aria-modal')).toBe('true');
      const inspectLabel = await inspectModal.getAttribute('aria-labelledby');
      expect(inspectLabel).toBeTruthy();

      await inspectBtn.click();
      await expect(page.locator('#inspectContent')).toBeVisible({ timeout: 12000 });
      await expect(page.locator('#inspectContent')).toContainText(/SHA-256|Verified|Manifest/i);
      await page.keyboard.press('Escape');
      await expect(inspectModal).toBeHidden();

      // Signed Download Modal: invalid password rejection -> valid Password + TOTP triggers download
      const downloadBtn = backupItem.locator('button[data-csp-click="openDownloadAuthModal"]');
      const dlModal = page.locator('#downloadAuthModal');
      await assertModalCloseUX(
        page,
        downloadBtn,
        dlModal,
        dlModal.locator('.modal-close-btn').first()
      );
      expect(await dlModal.getAttribute('aria-labelledby')).toBeTruthy();

      await downloadBtn.click();
      await expect(dlModal).toBeVisible();
      await page.locator('#downloadAuthPassword').fill('WrongPassword!99');
      await page.locator('#downloadAuthTwoFactor').fill('000000');
      await page.locator('#downloadAuthSubmitBtn').click();
      await expect(page.locator('#downloadAuthErrorBox')).toBeVisible({ timeout: 8000 });

      const freshCode = getFreshAdminTotp();
      await page.locator('#downloadAuthPassword').fill(manifest.password);
      await page.locator('#downloadAuthTwoFactor').fill(freshCode);
      const downloadPromise = page.waitForEvent('download', { timeout: 15000 });
      await page.locator('#downloadAuthSubmitBtn').click();
      const dl = await downloadPromise;
      expect(dl.suggestedFilename()).toContain('f17_e2e');
      await expect(dlModal).toBeHidden({ timeout: 5000 });

      // Restore Backup Modal: dry-run preview loads, RESTORE typed gate enforced, closes safely
      const restoreBtn = backupItem.locator('button[data-csp-click="openRestoreModal"]');
      const restoreModal = page.locator('#restoreBackupModal');
      await assertModalCloseUX(
        page,
        restoreBtn,
        restoreModal,
        restoreModal.locator('.modal-close-btn').first()
      );
      expect(await restoreModal.getAttribute('aria-labelledby')).toBeTruthy();

      await restoreBtn.click();
      await expect(page.locator('#restoreComparisonContent')).toContainText(/Table|Compatibility|Checksums|Verified/i, {
        timeout: 12000,
      });
      await expect(page.locator('#modalRestoreSubmitBtn')).toBeDisabled();
      await page.locator('#modalRestoreConfirmText').fill('RESTORE');
      await expect(page.locator('#modalRestoreSubmitBtn')).toBeEnabled();
      await page.keyboard.press('Escape');
      await expect(restoreModal).toBeHidden();

      // Delete temporary F17 backup via confirmModal
      await backupItem.locator('button.maint-backup-action--delete').click();
      const confirmModal = page.locator('#nexhireConfirmModal');
      await expect(confirmModal).toBeVisible({ timeout: 5000 });
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        confirmModal.locator('#nexhireConfirmSubmitBtn').click(),
      ]);

      expect(mon.nativeDialogs).toEqual([]);
      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
      cleanupF17Artifacts();
    }
  });

  test('4. CSRF 419, RBAC (finance_admin / Recruiter / Seeker / Anonymous) & Private Key Exclusion Check', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(120000);
    const base = baseURL || 'http://127.0.0.1:8012';
    const subAdmin = createSubAdminWith2FA();

    try {
      // 4.1 Verify local Ed25519 private key exists locally & is NEVER packaged in hostinger_live/
      const localKeyPath = path.join(ROOT_DIR, '.keys', 'update_private.key');
      const liveKeyDir = path.join(ROOT_DIR, 'hostinger_live', '.keys');
      expect(fs.existsSync(localKeyPath), '.keys/update_private.key must exist locally').toBe(true);
      expect(fs.existsSync(liveKeyDir), 'hostinger_live/.keys MUST NOT exist').toBe(false);

      // 4.2 Bad CSRF returns HTTP 419 on F17 endpoints
      const admCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      try {
        const admPage = await admCtx.newPage();
        await loginAdminUi(admPage);
        for (const ep of [
          '/admin/data-exchange/inspect',
          '/admin/maintenance/toggle-mode',
          '/admin/maintenance/security-fix',
          '/admin/maintenance/backups/restore',
          '/admin/updates/apply',
        ]) {
          const res = await admCtx.request.post(ep, {
            form: { _csrf_token: 'invalid_f17_csrf' },
          });
          expect(res.status(), `Bad CSRF must return 419 on ${ep}`).toBe(419);
        }

        // Valid CSRF but finance_admin MUST be blocked on /admin/maintenance/security-fix (Super-Admin only)
        const subCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
        try {
          const subPage = await subCtx.newPage();
          await loginAdminUi(subPage, subAdmin.email, subAdmin.password, subAdmin.secret);
          await subPage.goto('/admin/data-exchange', { waitUntil: 'domcontentloaded' });
          const subEntityCount = await subPage.locator('.de-entity-pill').count();
          expect(subEntityCount, 'finance_admin must only see scoped financial entity, not all 20').toBeLessThan(5);
          for (const p of [
            '/admin/maintenance',
            '/admin/updates',
            '/admin/data-exchange/export?entity_type=users',
            '/admin/data-exchange/settings/export',
          ]) {
            const res = await subCtx.request.get(p, { maxRedirects: 0 });
            expect([302, 403], `finance_admin must be blocked on ${p}`).toContain(res.status());
          }
          // Grab finance_admin's valid session CSRF token from /admin/dashboard and attempt security-fix
          await subPage.goto('/admin/dashboard', { waitUntil: 'domcontentloaded' });
          const subCsrf = await subPage.locator('meta[name="csrf-token"]').getAttribute('content');
          const secFixRes = await subCtx.request.post('/admin/maintenance/security-fix', {
            form: { _csrf_token: subCsrf || '' },
            maxRedirects: 0,
          });
          expect([302, 403], 'finance_admin must be blocked on /admin/maintenance/security-fix').toContain(secFixRes.status());
        } finally {
          await subCtx.close();
        }
      } finally {
        await admCtx.close();
      }

      // 4.3 Recruiter, Seeker & Anonymous blocked across all F17 GET/POST routes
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
          for (const pathCheck of ['/admin/data-exchange', '/admin/maintenance', '/admin/updates']) {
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
    test.setTimeout(360000);
    ensureDir(SHOTS_DIR);
    const base = baseURL || 'http://127.0.0.1:8012';
    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    ctx.setDefaultTimeout(20000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);
    const collectedFailures: string[] = [];

    try {
      await loginAdminUi(page);

      const coreScreens: Array<{ name: string; route: string }> = [
        { name: 'admin_data_exchange', route: '/admin/data-exchange' },
        { name: 'admin_maintenance', route: '/admin/maintenance' },
        { name: 'admin_updates', route: '/admin/updates' },
      ];

      for (const scr of coreScreens) {
        for (const w of VIEWPORTS) {
          const h = w === 360 || w === 390 ? 844 : w === 768 ? 1024 : 800;
          await page.setViewportSize({ width: w, height: h });
          await page.goto(scr.route, { waitUntil: 'domcontentloaded' });
          await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});
          await page.waitForTimeout(250);

          await page.screenshot({ path: path.join(SHOTS_DIR, `${scr.name}_${w}.png`), fullPage: false });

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

      // Sweep secondary tabs on /admin/data-exchange at 360px and 1366px
      for (const tabId of ['#wsTab_schedules', '#wsTab_history', '#wsTab_settings']) {
        for (const w of [360, 1366] as const) {
          await page.setViewportSize({ width: w, height: w === 360 ? 844 : 800 });
          await page.goto('/admin/data-exchange', { waitUntil: 'domcontentloaded' });
          await page.locator(tabId).click();
          await page.waitForTimeout(200);
          try {
            await assertAxeClean(page, `de_${tabId}@${w}`);
          } catch (e: unknown) {
            collectedFailures.push(`[de_${tabId}@${w}] ${e instanceof Error ? e.message : String(e)}`);
          }
          if (w === 360) {
            try {
              await assertTouchTargetsAtMobile(page, `de_${tabId}@${w}`);
            } catch (e: unknown) {
              collectedFailures.push(`[de_${tabId}@${w}] ${e instanceof Error ? e.message : String(e)}`);
            }
          }
        }
      }

      // Visitor 503 Maintenance Page across all 6 viewports (toggle maintenance.flag briefly, then immediately clean)
      runTestingPhp(`
require 'app/Config/constants.php';
file_put_contents(ROOT_PATH . '/writable/maintenance.flag', '1');
file_put_contents(ROOT_PATH . '/writable/maintenance_message.json', json_encode(['message' => 'F17 Responsive Maintenance Check']));
      `);
      const vCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      try {
        const vPage = await vCtx.newPage();
        for (const w of VIEWPORTS) {
          const h = w === 360 || w === 390 ? 844 : w === 768 ? 1024 : 800;
          await vPage.setViewportSize({ width: w, height: h });
          await vPage.goto('/', { waitUntil: 'domcontentloaded' });
          await vPage.waitForTimeout(150);
          await vPage.screenshot({ path: path.join(SHOTS_DIR, `maintenance_503_${w}.png`), fullPage: false });

          const overflow = await vPage.evaluate(() => ({
            scrollW: document.documentElement.scrollWidth,
            innerW: window.innerWidth,
          }));
          if (overflow.scrollW > overflow.innerW + 1) {
            collectedFailures.push(`[maintenance_503@${w}] Horizontal overflow: ${overflow.scrollW} > ${overflow.innerW}`);
          }
          if (w === 360 || w === 1366) {
            try {
              await assertAxeClean(vPage, `maintenance_503@${w}`);
            } catch (e: unknown) {
              collectedFailures.push(`[maintenance_503@${w}] ${e instanceof Error ? e.message : String(e)}`);
            }
          }
          if (w === 360 || w === 390) {
            try {
              await assertTouchTargetsAtMobile(vPage, `maintenance_503@${w}`);
            } catch (e: unknown) {
              collectedFailures.push(`[maintenance_503@${w}] ${e instanceof Error ? e.message : String(e)}`);
            }
          }
        }
      } finally {
        await vCtx.close();
        cleanupF17Artifacts();
      }

      // Keyboard Tab navigation check on /admin/data-exchange
      await page.setViewportSize({ width: 1366, height: 800 });
      await page.goto('/admin/data-exchange', { waitUntil: 'domcontentloaded' });
      const focusedTags: string[] = [];
      for (let i = 0; i < 6; i++) {
        await page.keyboard.press('Tab');
        focusedTags.push(await page.evaluate(() => document.activeElement?.tagName || 'NONE'));
      }
      expect(focusedTags.some((t) => t === 'A' || t === 'BUTTON' || t === 'INPUT' || t === 'SELECT')).toBe(true);

      expect(collectedFailures, 'Responsive/Axe/Touch/DupID failures across F17 screens').toEqual([]);
      expect(mon.nativeDialogs).toEqual([]);
      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
      cleanupF17Artifacts();
    }
  });
});
