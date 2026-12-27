import { test, expect, Page } from '@playwright/test';
import { execFileSync, spawn, ChildProcess } from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs';
import http from 'node:http';
import os from 'node:os';
import path from 'node:path';
import { createRoleContext } from '../helpers/auth';
import { loadSeedManifest, ROOT_DIR } from '../helpers/report';
import {
  assertAxeClean,
  assertNoDuplicateHtmlIds,
  assertTouchTargetsAtMobile,
} from '../helpers/completeness';

const manifest = loadSeedManifest();
const VIEWPORTS = [360, 390, 768, 1024, 1366, 1920] as const;
const SHOT_PHASE = process.env.PW_SHOT_PHASE === 'before' ? 'before' : 'after';
const SHOTS_DIR = path.join(ROOT_DIR, 'test-results', 'flows', 'F18', SHOT_PHASE);

function ensureDir(dirPath: string): void {
  fs.mkdirSync(dirPath, { recursive: true });
}

function runTestingPhp(scriptBody: string, extraEnv: Record<string, string> = {}): string {
  const cleanEnv: Record<string, string> = { ...(process.env as Record<string, string>) };
  delete cleanEnv.NEXHIRE_THROWAWAY_DB;
  return execFileSync('php', [], {
    cwd: ROOT_PATH_STR(),
    input: `<?php\n${scriptBody}`,
    env: {
      ...cleanEnv,
      APP_ENV: 'testing',
      DB_NAME: 'nexhire_testing',
      ...extraEnv,
    },
    encoding: 'utf8',
    timeout: 60000,
  }).trim();
}

function ROOT_PATH_STR(): string {
  return ROOT_DIR;
}

function attachRuntimeMonitors(page: Page) {
  const consoleErrors: string[] = [];
  const pageErrors: string[] = [];
  const serverErrors: string[] = [];
  const nativeDialogs: string[] = [];

  page.on('console', (msg) => {
    if (msg.type() === 'error') {
      const text = msg.text();
      if (/Failed to load resource: the server responded with a status of (400|401|403|404|409|410|419|422|503)/.test(text)) {
        return;
      }
      consoleErrors.push(text);
    }
  });
  page.on('pageerror', (err) => pageErrors.push(String(err)));
  page.on('response', (res) => {
    const status = res.status();
    if (status >= 500) {
      serverErrors.push(`${status} ${res.url()}`);
    }
  });
  page.on('dialog', async (dlg) => {
    nativeDialogs.push(`${dlg.type()}: ${dlg.message()}`);
    await dlg.dismiss().catch(() => {});
  });

  return { consoleErrors, pageErrors, serverErrors, nativeDialogs };
}

function httpProbe(url: string, timeoutMs = 3000): Promise<{ status: number; location: string }> {
  return new Promise((resolve, reject) => {
    let settled = false;
    const req = http.get(url, { agent: false, timeout: timeoutMs }, (res) => {
      const status = res.statusCode ?? 0;
      const locHeader = res.headers.location;
      const location = Array.isArray(locHeader) ? (locHeader[0] || '') : (locHeader || '');
      const done = () => {
        if (settled) return;
        settled = true;
        resolve({ status, location });
      };
      // Drain the response completely to avoid Node 24 undici paused-parser socket close crashes.
      res.resume();
      res.once('end', done);
      res.once('close', done);
      res.once('error', () => done());
    });
    req.on('error', (err) => {
      if (settled) return;
      settled = true;
      reject(err);
    });
    req.on('timeout', () => {
      if (settled) return;
      settled = true;
      req.destroy(new Error(`HTTP probe timeout after ${timeoutMs}ms for ${url}`));
      reject(new Error(`HTTP probe timeout after ${timeoutMs}ms for ${url}`));
    });
  });
}

async function waitForServerReady(url: string, timeoutMs = 15000): Promise<void> {
  const deadline = Date.now() + timeoutMs;
  while (Date.now() < deadline) {
    try {
      const res = await httpProbe(url, 2000);
      if (res.status > 0) return;
    } catch {
      // Wait for php -S socket bind
    }
    await new Promise((r) => setTimeout(r, 150));
  }
  throw new Error(`Timed out waiting for isolated server at ${url}`);
}

async function stopProc(proc: ChildProcess | null): Promise<void> {
  if (!proc || proc.killed) return;
  try {
    if (process.platform === 'win32' && proc.pid) {
      execFileSync('taskkill', ['/F', '/T', '/PID', String(proc.pid)], { stdio: 'ignore' });
    } else {
      proc.kill('SIGTERM');
    }
  } catch {
    // Best-effort cleanup
  }
}

test.describe('Flow F18 — Web Installer, Crons, Webhooks, REST API v1 & Rules #2/#9/#18', () => {
  test.beforeAll(() => {
    ensureDir(SHOTS_DIR);
  });

  test('1. Installed app locks /install* (404); isolated /install wizard completes setup, restores dynamic admin_login_path & passes 6-viewport checks', async ({ browser, request }) => {
    test.setTimeout(180000);

    // A. Live installed portal on 8012 must lock every /install* path to 404
    for (const p of ['/install', '/install/setup', '/install/test-db', '/install/test-email']) {
      const res = await request.get(p, { maxRedirects: 0 });
      expect(res.status(), `Live ${p} must return 404 when installed`).toBe(404);
    }

    const uid = crypto.randomBytes(3).toString('hex');
    const site1Root = path.join(os.tmpdir(), `nh_f18_site1_${uid}`);
    const site2Root = path.join(os.tmpdir(), `nh_f18_site2_${uid}`);
    const db1 = `nexhire_f18_inst1_${uid}`;
    const db2 = `nexhire_f18_inst2_${uid}`;
    const port1 = 8094;
    const port2 = 8095;
    let proc1: ChildProcess | null = null;
    let proc2: ChildProcess | null = null;

    // Stage two isolated uninstalled trees + empty MySQL DBs
    runTestingPhp(`
function f18CopyTree(string $src, string $dst): void {
    if (!is_dir($dst)) mkdir($dst, 0777, true);
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($it as $item) {
        $rel = ltrim(substr(str_replace('\\\\', '/', $item->getPathname()), strlen(rtrim(str_replace('\\\\', '/', $src), '/'))), '/');
        $tgt = $dst . '/' . $rel;
        if ($item->isDir()) {
            if (!is_dir($tgt)) mkdir($tgt, 0777, true);
        } else {
            if (!is_dir(dirname($tgt))) mkdir(dirname($tgt), 0777, true);
            copy($item->getPathname(), $tgt);
        }
    }
}
function f18Stage(string $srcRoot, string $dst): void {
    if (!is_dir($dst)) mkdir($dst, 0777, true);
    f18CopyTree($srcRoot . '/app', $dst . '/app');
    if (is_dir($srcRoot . '/hostinger_live/vendor')) {
        f18CopyTree($srcRoot . '/hostinger_live/vendor', $dst . '/vendor');
    } elseif (is_dir($srcRoot . '/vendor')) {
        f18CopyTree($srcRoot . '/vendor', $dst . '/vendor');
    }
    f18CopyTree($srcRoot . '/database/migrations', $dst . '/database/migrations');
    f18CopyTree($srcRoot . '/public', $dst . '/public');
    foreach (glob($dst . '/public/uploads/*') ?: [] as $f) {
        if (is_file($f) && basename($f) !== '.htaccess') @unlink($f);
    }
    foreach (['cache', 'logs', 'rate_limits', 'session', 'uploads', 'backups'] as $sub) {
        if (!is_dir($dst . '/writable/' . $sub)) mkdir($dst . '/writable/' . $sub, 0777, true);
    }
    foreach (['.htaccess', '.user.ini', '.env.example', 'writable/.htaccess'] as $rel) {
        if (is_file($srcRoot . '/' . $rel)) {
            copy($srcRoot . '/' . $rel, $dst . '/' . $rel);
        }
    }
}
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("DROP DATABASE IF EXISTS \`${db1}\`");
$pdo->exec("DROP DATABASE IF EXISTS \`${db2}\`");
$pdo->exec("CREATE DATABASE \`${db1}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("CREATE DATABASE \`${db2}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
f18Stage(${JSON.stringify(ROOT_DIR)}, ${JSON.stringify(site1Root)});
f18Stage(${JSON.stringify(ROOT_DIR)}, ${JSON.stringify(site2Root)});
echo "STAGED_OK";
`);

    const instEnv: Record<string, string> = { ...(process.env as Record<string, string>) };
    delete instEnv.APP_ENV;
    delete instEnv.DB_NAME;
    delete instEnv.DB_TEST_NAME;
    delete instEnv.NEXHIRE_TEST_MODE;
    delete instEnv.TESTING;
    instEnv.NEXHIRE_SKIP_AUTO_SCHEMA = '1';

    try {
      proc1 = spawn('php', ['-S', `127.0.0.1:${port1}`, '-t', path.join(site1Root, 'public'), path.join(site1Root, 'public', 'index.php')], {
        cwd: site1Root,
        env: instEnv,
        stdio: 'ignore',
      });
      await waitForServerReady(`http://127.0.0.1:${port1}/install`);

      const base1 = `http://127.0.0.1:${port1}`;
      // Root redirects 302 -> /install
      const bootRes = await httpProbe(`${base1}/`, 5000);
      expect(bootRes.status).toBe(302);
      expect(bootRes.location).toContain('/install');

      const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
      const page = await ctx.newPage();
      const mon = attachRuntimeMonitors(page);

      try {
        await page.goto(`${base1}/install`, { waitUntil: 'domcontentloaded' });
        await expect(page.locator('main.inst-wrap')).toBeVisible();
        await expect(page.locator('h1')).toContainText('Web Installer');

        // 6-viewport responsive, Axe, touch targets, dup IDs & Tab navigation
        for (const vp of VIEWPORTS) {
          await page.setViewportSize({ width: vp, height: 900 });
          await page.waitForTimeout(150);
          await page.screenshot({ path: path.join(SHOTS_DIR, `install_wizard_${vp}.png`), fullPage: true });

          const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
          expect(overflow, `Installer overflow at ${vp}px`).toBeLessThanOrEqual(2);
          await assertNoDuplicateHtmlIds(page, `installer-${vp}`);
          await assertAxeClean(page, `installer-${vp}`);
          await assertTouchTargetsAtMobile(page, vp, `installer-${vp}`);
        }

        // Keyboard Tab focus check
        await page.locator('#instSiteName').focus();
        await page.keyboard.press('Tab');
        const activeId = await page.evaluate(() => document.activeElement?.id || '');
        expect(activeId).toBe('instAppUrl');

        // Wrong DB test renders inline notice without native alerts
        await page.locator('#instAppEnv').selectOption('local');
        await page.locator('#instAppUrl').fill(base1);
        await page.locator('#instDbHost').fill('127.0.0.1');
        await page.locator('#instDbPort').fill('3306');
        await page.locator('#instDbName').fill(db1);
        await page.locator('#instDbUser').fill('root');
        await page.locator('#instDbPass').fill('definitely_wrong_pw_f18');
        await page.locator('#testDbBtn').click();
        await expect(page.locator('#dbTestMsg')).toBeVisible({ timeout: 10000 });
        await expect(page.locator('#dbTestMsg')).toHaveClass(/err/);

        // Correct empty DB check
        await page.locator('#instDbPass').fill('');
        await page.locator('#testDbBtn').click();
        await expect(page.locator('#dbTestMsg')).toHaveClass(/ok/, { timeout: 10000 });
        await expect(page.locator('#dbTestMsg')).toContainText('Connected to MySQL');

        // Password mismatch validation feedback via UI submit (inline error, zero alert)
        await page.locator('#instAdminName').fill('F18 Setup Owner');
        await page.locator('#instAdminEmail').fill(`f18_owner_${uid}@example.test`);
        await page.locator('#instAdminPass').fill('StrongInstPass#2026!');
        await page.locator('#instAdminPassConfirm').fill('MismatchPass#2026!');
        await page.locator('#runInstallBtn').click();
        await expect(page.locator('#installResultMsg')).toHaveClass(/err/, { timeout: 10000 });
        await expect(page.locator('#installResultMsg')).toContainText('match');

        // Complete installation in browser (writable .env redirects directly to /admin-login)
        await page.locator('#instAdminPassConfirm').fill('StrongInstPass#2026!');
        await page.locator('#runInstallBtn').click();
        await expect(page.locator('#installResultMsg')).toHaveClass(/ok/, { timeout: 30000 });
        await expect(page.locator('#installResultMsg')).toContainText('Installation complete');
        await page.waitForURL(/\/admin-login$/, { timeout: 10000 });

        // Reloading /install must now be permanently locked (404)
        const lockedRes = await page.goto(`${base1}/install`, { waitUntil: 'domcontentloaded' });
        expect(lockedRes?.status()).toBe(404);

        expect(mon.consoleErrors, 'Installer console errors').toEqual([]);
        expect(mon.pageErrors, 'Installer page errors').toEqual([]);
        expect(mon.serverErrors, 'Installer 5xx responses').toEqual([]);
        expect(mon.nativeDialogs, 'Installer native alerts/confirms').toEqual([]);
      } finally {
        await ctx.close();
      }

      // Create an encrypted site backup from site1 after setting custom admin_login_path = 'secret-portal-f18'
      const bkPass = 'F18SecretPass#2026';
      const bkPathJson = execFileSync('php', [], {
        cwd: site1Root,
        input: `<?php
define('ROOT_PATH', str_replace('\\\\', '/', ${JSON.stringify(site1Root)}));
define('APP_PATH', ROOT_PATH . '/app');
define('VIEWS_PATH', APP_PATH . '/Views');
define('PUBLIC_PATH', ROOT_PATH . '/public');
define('UPLOAD_PATH', PUBLIC_PATH . '/uploads');
require_once ROOT_PATH . '/app/Core/Env.php';
\\App\\Core\\Env::load(ROOT_PATH, true);
require_once ROOT_PATH . '/app/Config/constants.php';
require_once ROOT_PATH . '/app/Config/database.php';
require_once ROOT_PATH . '/app/Core/helpers.php';
require_once ROOT_PATH . '/app/Core/Cache.php';
require_once ROOT_PATH . '/app/Core/BackupManager.php';
$pdo = getDB();
$pdo->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES ('admin_login_path', 'secret-portal-f18') ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")->execute();
$res = BackupManager::createBackup('f18_dyn_slug_${uid}', 'db', false, ['encrypt' => true, 'passphrase' => ${JSON.stringify(bkPass)}, 'upload_remote' => false]);
if (empty($res['success'])) {
    fwrite(STDERR, json_encode($res));
    exit(1);
}
echo json_encode(['file' => $res['path'] ?? (ROOT_PATH . '/writable/backups/' . ($res['file'] ?? '')), 'app_key' => env('APP_KEY', '')]);
`,
        env: instEnv,
        encoding: 'utf8',
      }).trim();
      const bkInfo = JSON.parse(bkPathJson) as { file: string; app_key: string };
      expect(fs.existsSync(bkInfo.file)).toBe(true);

      // Start empty Site 2 HTTP server & verify /install/setup restores custom admin_login_path into login_url
      proc2 = spawn('php', ['-S', `127.0.0.1:${port2}`, '-t', path.join(site2Root, 'public'), path.join(site2Root, 'public', 'index.php')], {
        cwd: site2Root,
        env: instEnv,
        stdio: 'ignore',
      });
      await waitForServerReady(`http://127.0.0.1:${port2}/install`);

      const base2 = `http://127.0.0.1:${port2}`;
      const rCtx = await browser.newContext({ baseURL: base2 });
      try {
        const wRes = await rCtx.request.get('/install');
        expect(wRes.status()).toBe(200);
        const wHtml = await wRes.text();
        const csrfMatch = wHtml.match(/name="_installer_csrf"\s+value="([a-f0-9]+)"/);
        const csrfToken = csrfMatch?.[1] || '';
        expect(csrfToken).not.toBe('');

        const setupRes = await rCtx.request.post('/install/setup', {
          timeout: 60000,
          headers: { 'X-Requested-With': 'XMLHttpRequest' },
          multipart: {
            _installer_csrf: csrfToken,
            site_name: 'F18 Restored Portal',
            app_url: base2,
            app_env: 'local',
            site_timezone: 'Asia/Kolkata',
            db_host: '127.0.0.1',
            db_port: '3306',
            db_name: db2,
            db_user: 'root',
            db_pass: '',
            source_url: base1,
            backup_passphrase: bkPass,
            existing_app_key: bkInfo.app_key,
            admin_name: 'F18 Fallback Owner',
            admin_email: `f18_owner_${uid}@example.test`,
            admin_password: 'StrongInstPass#2026!',
            admin_password_confirm: 'StrongInstPass#2026!',
            backup_archive: {
              name: path.basename(bkInfo.file),
              mimeType: 'application/octet-stream',
              buffer: fs.readFileSync(bkInfo.file),
            },
          },
        });
        expect(setupRes.status()).toBe(200);
        const setupJson = await setupRes.json();
        expect(setupJson.success).toBe(true);
        expect(setupJson.admin_login_path).toBe('secret-portal-f18');
        expect(setupJson.login_url).toBe(`${base2}/secret-portal-f18`);

        const lockAfterRestore = await rCtx.request.get('/install');
        expect(lockAfterRestore.status()).toBe(404);
      } finally {
        await rCtx.close();
      }
    } finally {
      await stopProc(proc1);
      await stopProc(proc2);
      runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4', DB_USER, DB_PASS);
$pdo->exec("DROP DATABASE IF EXISTS \`${db1}\`");
$pdo->exec("DROP DATABASE IF EXISTS \`${db2}\`");
`);
      fs.rmSync(site1Root, { recursive: true, force: true });
      fs.rmSync(site2Root, { recursive: true, force: true });
    }
  });

  test('2. Unified cron token security, Heartbeat scheduled_backup parity, and Rule #2 CLI deadline expiration cascade', async ({ request }) => {
    test.setTimeout(120000);

    // Clear stale cron throttle/schedule files before testing
    const cronTokenInfo = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$tok = (defined('SCRAPER_CRON_TOKEN') && !empty(SCRAPER_CRON_TOKEN))
    ? SCRAPER_CRON_TOKEN
    : (defined('APP_KEY') ? substr(hash('sha256', APP_KEY), 0, 32) : '');
$schedFile = ROOT_PATH . '/writable/cache/cron_schedule.json';
if (is_file($schedFile)) @unlink($schedFile);
foreach (glob(ROOT_PATH . '/writable/cache/rate_limits/*') ?: [] as $rf) @unlink($rf);
foreach (glob(ROOT_PATH . '/writable/rate_limits/*') ?: [] as $rf) @unlink($rf);
echo json_encode(['token' => $tok]);
`)) as { token: string };

    // A. Cron HTTP endpoint hardening
    for (const badPath of ['/cron/run', '/cron/run?token=nexhire_cron_token', '/cron/run?token=wrong', '/api/cron/run?token=invalid']) {
      const r = await request.get(badPath, { maxRedirects: 0 });
      expect(r.status(), `${badPath} must reject invalid/default token with 403`).toBe(403);
    }

    const okCron = await request.get(`/cron/run?token=${encodeURIComponent(cronTokenInfo.token)}`);
    expect(okCron.status()).toBe(200);
    const cronJson = await okCron.json();
    expect(cronJson.status).toBe('success');
    expect(cronJson.results?.tasks).toBeTruthy();

    // B. Rule #2 + Rule #18: CLI cron_expire_jobs.php transitions past-deadline job, cascades featured ad, preserves open shortlisted application, notifies once
    const uid = crypto.randomBytes(3).toString('hex');
    const recEmail = manifest.emails.recruiter_approved || 'f1_recruiter_approved@example.test';
    const seekEmail = manifest.emails.seeker || 'f1_seeker@example.test';

    const seedRes = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();
$recId = (int)$db->query("SELECT id FROM users WHERE email = " . $db->quote(${JSON.stringify(recEmail)}) . " LIMIT 1")->fetchColumn();
$seekId = (int)$db->query("SELECT id FROM users WHERE email = " . $db->quote(${JSON.stringify(seekEmail)}) . " LIMIT 1")->fetchColumn();
$compId = (int)$db->query("SELECT company_id FROM recruiter_profiles WHERE user_id = {$recId} LIMIT 1")->fetchColumn();
$catId = (int)$db->query("SELECT id FROM job_categories LIMIT 1")->fetchColumn();

$db->prepare("INSERT INTO jobs (recruiter_id, company_id, category_id, title, slug, description, job_type, work_type, vacancies, deadline, status, is_featured) VALUES (?, ?, ?, ?, ?, 'Past deadline F18 job', 'full_time', 'remote', 1, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'active', 1)")
   ->execute([$recId, $compId, $catId, "F18 Expiry Job ${uid}", "f18-expiry-job-${uid}"]);
$jobId = (int)$db->lastInsertId();

// Active placement + featured ad tied to job
$plId = (int)$db->query("SELECT id FROM ad_placements WHERE is_active = 1 LIMIT 1")->fetchColumn();
if ($plId <= 0) {
    $db->exec("INSERT INTO ad_placements (slug, name, page_module, position, max_concurrent, allowed_ad_types, is_active) VALUES ('f18-slot-${uid}', 'F18 Slot', 'jobs', 'sidebar', 5, 'sponsored_job', 1)");
    $plId = (int)$db->lastInsertId();
}
$pkgId = (int)$db->query("SELECT id FROM ad_packages WHERE placement_id = {$plId} AND is_active = 1 LIMIT 1")->fetchColumn();
if ($pkgId <= 0) {
    $db->prepare("INSERT INTO ad_packages (placement_id, ad_type, name, duration_days, price, is_active) VALUES (?, 'sponsored_job', 'F18 Pkg', 7, 499.00, 1)")->execute([$plId]);
    $pkgId = (int)$db->lastInsertId();
}
$adRef = "F18-AD-${uid}";
$db->prepare("INSERT INTO ad_bookings (booking_reference, placement_id, user_id, campaign_name, ad_type, promoted_type, promoted_id, package_id, start_date, end_date, status, price_paid, gst_amount, total_amount) VALUES (?, ?, ?, 'F18 Featured Ad', 'sponsored_job', 'job', ?, ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 5 DAY), 'active', 422.88, 76.12, 499.00)")
   ->execute([$adRef, $plId, $recId, $jobId, $pkgId]);
$adId = (int)$db->lastInsertId();

$db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, status, cover_letter, applied_at) VALUES (?, ?, 'shortlisted', 'F18 open application', NOW())")
   ->execute([$jobId, $seekId]);
$appId = (int)$db->lastInsertId();

echo json_encode(['rec_id' => $recId, 'job_id' => $jobId, 'ad_id' => $adId, 'app_id' => $appId]);
`)) as { rec_id: number; job_id: number; ad_id: number; app_id: number };

    try {
      const cronEnv = { ...(process.env as Record<string, string>), APP_ENV: 'testing', DB_NAME: 'nexhire_testing' };
      const out1 = execFileSync('php', ['cron_expire_jobs.php'], { cwd: ROOT_DIR, env: cronEnv, encoding: 'utf8' });
      const out2 = execFileSync('php', ['cron_expire_jobs.php'], { cwd: ROOT_DIR, env: cronEnv, encoding: 'utf8' });
      expect(out1).toContain('Expired');
      expect(out2).toContain('Expired');

      // Check Rule #2 & Rule #18 DB state (job expired, is_featured=0, ad paused, shortlisted application untouched, 1 notification only)
      const checkState = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
require_once 'app/Core/CronHeartbeat.php';
$db = getDB();
$job = $db->query("SELECT status, is_featured FROM jobs WHERE id = ${seedRes.job_id}")->fetch(PDO::FETCH_ASSOC);
$ad = $db->query("SELECT status FROM ad_bookings WHERE id = ${seedRes.ad_id}")->fetch(PDO::FETCH_ASSOC);
$app = $db->query("SELECT status FROM job_applications WHERE id = ${seedRes.app_id}")->fetch(PDO::FETCH_ASSOC);
$notifCnt = (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = ${seedRes.rec_id} AND type = 'job_expired' AND link = '/recruiter/jobs/edit/${seedRes.job_id}'")->fetchColumn();
$hb = CronHeartbeat::getAllStatuses();
echo json_encode(['job' => $job, 'ad' => $ad, 'app' => $app, 'notif_cnt' => $notifCnt, 'has_hb' => isset($hb['hostinger_master'])]);
`)) as { job: { status: string; is_featured: number }; ad: { status: string }; app: { status: string }; notif_cnt: number; has_hb: boolean };

      expect(checkState.job.status).toBe('expired');
      expect(Number(checkState.job.is_featured)).toBe(0);
      expect(checkState.ad.status).not.toBe('active');
      expect(checkState.app.status).toBe('shortlisted');
      expect(checkState.notif_cnt).toBe(1);
      expect(checkState.has_hb).toBe(true);

      // C. bin/cron_backup.php runs cleanly under CRON_RUNNING (no TESTING=true constant leakage)
      const bkRun = execFileSync('php', ['bin/cron_backup.php', '--dry-run'], { cwd: ROOT_DIR, env: cronEnv, encoding: 'utf8' });
      expect(bkRun).toContain('Scheduled Backup Runner');
    } finally {
      runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();
$db->prepare("DELETE FROM notifications WHERE user_id = ? AND type = 'job_expired' AND link = ?")
   ->execute([${seedRes.rec_id}, '/recruiter/jobs/edit/${seedRes.job_id}']);
$db->prepare("DELETE FROM job_applications WHERE id = ?")->execute([${seedRes.app_id}]);
$db->prepare("DELETE FROM ad_bookings WHERE id = ?")->execute([${seedRes.ad_id}]);
$db->prepare("DELETE FROM jobs WHERE id = ?")->execute([${seedRes.job_id}]);
`);
    }
  });

  test('3. Webhooks reject forged signatures; Stripe payment_failed notifies once & surfaces on /recruiter/billing + /notifications across 6 viewports', async ({ browser, request }) => {
    test.setTimeout(150000);
    const uid = crypto.randomBytes(3).toString('hex');
    const stripeSecret = `whsec_f18_test_secret_${uid}_99887766`;
    const recEmail = `f18_wh_rec_${uid}@example.test`;
    const txId = `pi_f18_fail_${uid}`;
    const evtId = `evt_f18_fail_${uid}`;

    const prep = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
require_once 'app/Core/Cache.php';
$db = getDB();

$prev = [];
$stmt = $db->prepare("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ('stripe_webhook_secret', 'razorpay_webhook_secret')");
$stmt->execute();
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) $prev[$r['setting_key']] = $r['setting_value'];

$db->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES ('stripe_webhook_secret', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")
   ->execute([${JSON.stringify(stripeSecret)}]);

$planId = (int)$db->query("SELECT id FROM subscription_plans WHERE price > 0 LIMIT 1")->fetchColumn();
$pw = password_hash('TestPass#2026!', PASSWORD_BCRYPT);
$mob = '9188' . random_int(100000, 999999);
$db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, mobile_verified) VALUES ('F18 Webhook Recruiter', ?, ?, ?, 'recruiter', 'active', 1, 1)")
   ->execute([${JSON.stringify(recEmail)}, $mob, $pw]);
$recId = (int)$db->lastInsertId();

$db->prepare("INSERT INTO companies (name, slug, status, is_active, is_verified, company_document_status) VALUES (?, ?, 'active', 1, 1, 'approved')")
   ->execute(["F18 Co ${uid}", "f18-co-${uid}"]);
$compId = (int)$db->lastInsertId();
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, designation, account_type, hiring_for, owner_document_status, created_at, updated_at) VALUES (?, ?, 'Hiring Manager', 'company', 'own_company', 'approved', NOW(), NOW())")
   ->execute([$recId, $compId]);

// Expired subscription with auto_renew=1 for Rule #9 UI state
$db->prepare("INSERT INTO user_subscriptions (user_id, plan_id, plan_name, plan_price, starts_at, ends_at, status, auto_renew, is_trial) VALUES (?, ?, 'Growth Hiring', 1999.00, DATE_SUB(NOW(), INTERVAL 32 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY), 'expired', 1, 0)")
   ->execute([$recId, $planId]);

if (class_exists('Cache')) Cache::flush();
echo json_encode(['rec_id' => $recId, 'comp_id' => $compId, 'prev' => $prev]);
`)) as { rec_id: number; comp_id: number; prev: Record<string, string> };

    try {
      // A. Reject unsigned/forged webhook signatures across all webhook endpoints before mutating anything
      const forgedRoutes = [
        '/webhook/stripe',
        '/api/v1/webhook/stripe',
        '/webhook/razorpay',
        '/api/v1/webhook/razorpay',
        '/webhook/phonepe',
        '/webhook/ats',
        '/webhook/github',
        '/webhook/email',
      ];
      for (const route of forgedRoutes) {
        const res = await request.post(route, {
          headers: {
            'Content-Type': 'application/json',
            'Stripe-Signature': 't=1700000000,v1=deadbeef',
            'X-Razorpay-Signature': 'deadbeef',
            'X-VERIFY': 'deadbeef###1',
            'X-ATS-Signature': 't=1700000000,v1=deadbeef',
            'X-Hub-Signature-256': 'sha256=deadbeef',
          },
          data: JSON.stringify({ event: 'test.invalid' }),
        });
        expect([400, 401, 403, 500], `Forged webhook ${route} must reject`).toContain(res.status());
      }

      // B. Valid Stripe payment_intent.payment_failed webhook + idempotent replay (evt_id)
      const payloadObj = {
        id: evtId,
        type: 'payment_intent.payment_failed',
        data: {
          object: {
            id: txId,
            last_payment_error: { message: 'Insufficient funds on auto-renewal card' },
            metadata: { user_id: String(prep.rec_id) },
          },
        },
      };
      const payloadStr = JSON.stringify(payloadObj);
      const ts = Math.floor(Date.now() / 1000);
      const sig = crypto.createHmac('sha256', stripeSecret).update(`${ts}.${payloadStr}`).digest('hex');
      const stripeSigHeader = `t=${ts},v1=${sig}`;

      const wh1 = await request.post('/webhook/stripe', {
        headers: { 'Content-Type': 'application/json', 'Stripe-Signature': stripeSigHeader },
        data: payloadStr,
      });
      expect(wh1.status()).toBe(200);
      const j1 = await wh1.json();
      expect(j1.status).toBe('recorded_failure');

      const wh2 = await request.post('/api/v1/webhook/stripe', {
        headers: { 'Content-Type': 'application/json', 'Stripe-Signature': stripeSigHeader },
        data: payloadStr,
      });
      expect(wh2.status()).toBe(200);
      const j2 = await wh2.json();
      expect(j2.status).toBe('already_processed');

      // Strictly 1 failed payment and strictly 1 payment_failed notification
      const counts = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();
$payCnt = (int)$db->query("SELECT COUNT(*) FROM payments WHERE transaction_id = " . $db->quote(${JSON.stringify(txId)}) . " AND status = 'failed'")->fetchColumn();
$notCnt = (int)$db->query("SELECT COUNT(*) FROM notifications WHERE user_id = ${prep.rec_id} AND type = 'payment_failed'")->fetchColumn();
echo json_encode(['pay_cnt' => $payCnt, 'not_cnt' => $notCnt]);
`)) as { pay_cnt: number; not_cnt: number };
      expect(counts.pay_cnt).toBe(1);
      expect(counts.not_cnt).toBe(1);

      // C. Log in as affected recruiter and inspect /notifications & /recruiter/billing across all 6 viewports
      const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
      const page = await ctx.newPage();
      const mon = attachRuntimeMonitors(page);
      try {
        await page.goto('/login', { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(2300);
        const cap = page.locator('#captcha-checkbox');
        if ((await cap.count()) > 0 && (await cap.first().isVisible())) {
          await cap.first().click();
        }
        await page.locator('input[name="identifier"]').fill(recEmail);
        await page.locator('input[name="password"]').fill('TestPass#2026!');
        await Promise.all([
          page.waitForURL(/\/recruiter\//, { timeout: 12000 }).catch(() => {}),
          page.locator('button[type="submit"]').click(),
        ]);
        await page.waitForLoadState('networkidle', { timeout: 3000 }).catch(() => {});

        await page.goto('/notifications', { waitUntil: 'domcontentloaded' });
        await expect(page.locator('main')).toContainText('Payment Failed - Action Required');

        await page.goto('/recruiter/billing', { waitUntil: 'domcontentloaded' });
        await expect(page.locator('main')).toContainText('Expired (Free Tier)');
        await expect(page.locator('main')).toContainText('Subscription Expired / Renewal Attention Required');
        await expect(page.locator('main')).toContainText(/failed/i);

        for (const vp of VIEWPORTS) {
          await page.setViewportSize({ width: vp, height: 900 });
          await page.waitForTimeout(150);
          await page.screenshot({ path: path.join(SHOTS_DIR, `recruiter_billing_failed_${vp}.png`), fullPage: true });
          const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
          expect(overflow, `/recruiter/billing overflow at ${vp}px`).toBeLessThanOrEqual(2);
          await assertNoDuplicateHtmlIds(page, `billing-failed-${vp}`);
          await assertAxeClean(page, `billing-failed-${vp}`);
          await assertTouchTargetsAtMobile(page, vp, `billing-failed-${vp}`);
        }

        expect(mon.consoleErrors, 'Billing UI console errors').toEqual([]);
        expect(mon.pageErrors, 'Billing UI page errors').toEqual([]);
        expect(mon.serverErrors, 'Billing UI 5xx').toEqual([]);
        expect(mon.nativeDialogs, 'Billing UI native dialogs').toEqual([]);
      } finally {
        await ctx.close();
      }
    } finally {
      runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
require_once 'app/Core/Cache.php';
$db = getDB();
$prevArr = json_decode(${JSON.stringify(JSON.stringify(prep.prev))}, true) ?: [];
if (array_key_exists('stripe_webhook_secret', $prevArr)) {
    $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'stripe_webhook_secret'")->execute([(string)$prevArr['stripe_webhook_secret']]);
} else {
    $db->exec("DELETE FROM site_settings WHERE setting_key = 'stripe_webhook_secret'");
}
$db->prepare("DELETE FROM webhook_events WHERE event_id = ?")->execute([${JSON.stringify(evtId)}]);
$db->prepare("DELETE FROM notifications WHERE user_id = ?")->execute([${prep.rec_id}]);
$db->prepare("DELETE FROM payments WHERE user_id = ?")->execute([${prep.rec_id}]);
$db->prepare("DELETE FROM user_subscriptions WHERE user_id = ?")->execute([${prep.rec_id}]);
$db->prepare("DELETE FROM recruiter_profiles WHERE user_id = ?")->execute([${prep.rec_id}]);
$db->prepare("DELETE FROM companies WHERE id = ?")->execute([${prep.comp_id}]);
$db->prepare("DELETE FROM users WHERE id = ?")->execute([${prep.rec_id}]);
if (class_exists('Cache')) Cache::flush();
`);
    }
  });

  test('4. REST API v1 (/api/v1/*) & /api/* enforce JWT refresh rotation, quota, draft/company/blocked visibility, ApplicationService parity & note stripping', async ({ browser, request }) => {
    test.setTimeout(150000);

    const uid = crypto.randomBytes(3).toString('hex');
    const password = 'TestPass#2026!';
    const seekerEmail = `f18_api_seek_${uid}@example.test`;
    const rec1Email = `f18_api_rec1_${uid}@example.test`;
    const rec2Email = `f18_api_rec2_${uid}@example.test`;

    // Seed isolated resume PDF + recruiter 1 (3 active jobs on Free Starter), recruiter 2, active/draft/expired jobs + seeker blocking rec2 company
    const fixtures = JSON.parse(runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
require_once 'app/Core/Cache.php';
$db = getDB();
$pw = password_hash(${JSON.stringify(password)}, PASSWORD_BCRYPT);
$catId = (int)$db->query("SELECT id FROM job_categories LIMIT 1")->fetchColumn();

$insU = $db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, mobile_verified) VALUES (?, ?, ?, ?, ?, 'active', 1, 1)");
$insU->execute(['F18 Seeker', ${JSON.stringify(seekerEmail)}, '9191' . random_int(100000, 999999), $pw, 'jobseeker']);
$seekId = (int)$db->lastInsertId();

$resumeRel = 'f18_resume_' . ${JSON.stringify(uid)} . '.pdf';
$resumeDir = ROOT_PATH . '/writable/uploads/resumes';
if (!is_dir($resumeDir)) mkdir($resumeDir, 0755, true);
file_put_contents($resumeDir . '/' . $resumeRel, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< >>\n%%EOF\n");
$db->prepare("INSERT INTO jobseeker_profiles (user_id, profile_headline, resume_path) VALUES (?, 'F18 Test Engineer', ?)")
   ->execute([$seekId, $resumeRel]);

$insU->execute(['F18 Recruiter 1', ${JSON.stringify(rec1Email)}, '9192' . random_int(100000, 999999), $pw, 'recruiter']);
$rec1Id = (int)$db->lastInsertId();
$db->prepare("INSERT INTO companies (name, slug, status, is_active, is_verified, company_document_status) VALUES (?, ?, 'active', 1, 1, 'approved')")
   ->execute(["F18 Comp1 ${uid}", "f18-comp1-${uid}"]);
$comp1Id = (int)$db->lastInsertId();
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, designation, account_type, hiring_for, owner_document_status, created_at, updated_at) VALUES (?, ?, 'Hiring Manager', 'company', 'own_company', 'approved', NOW(), NOW())")
   ->execute([$rec1Id, $comp1Id]);

$insU->execute(['F18 Recruiter 2', ${JSON.stringify(rec2Email)}, '9193' . random_int(100000, 999999), $pw, 'recruiter']);
$rec2Id = (int)$db->lastInsertId();
$db->prepare("INSERT INTO companies (name, slug, status, is_active, is_verified, company_document_status) VALUES (?, ?, 'active', 1, 1, 'approved')")
   ->execute(["F18 BlockedCo ${uid}", "f18-comp2-${uid}"]);
$comp2Id = (int)$db->lastInsertId();
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, designation, account_type, hiring_for, owner_document_status, created_at, updated_at) VALUES (?, ?, 'Hiring Manager', 'company', 'own_company', 'approved', NOW(), NOW())")
   ->execute([$rec2Id, $comp2Id]);

$insJ = $db->prepare("INSERT INTO jobs (recruiter_id, company_id, category_id, title, slug, description, job_type, work_type, vacancies, deadline, status) VALUES (?, ?, ?, ?, ?, 'Valid API F18 job description text', 'full_time', 'remote', 1, ?, ?)");
// 3 active jobs under rec1 (reaches Free Starter limit = 3) + 1 expired + 1 draft
$insJ->execute([$rec1Id, $comp1Id, $catId, "F18 Open Job A ${uid}", "f18-open-a-${uid}", date('Y-m-d', strtotime('+10 days')), 'active']);
$openJobId = (int)$db->lastInsertId();
$insJ->execute([$rec1Id, $comp1Id, $catId, "F18 Open Job B ${uid}", "f18-open-b-${uid}", date('Y-m-d', strtotime('+10 days')), 'active']);
$openJob2Id = (int)$db->lastInsertId();
$insJ->execute([$rec1Id, $comp1Id, $catId, "F18 Open Job C ${uid}", "f18-open-c-${uid}", date('Y-m-d', strtotime('+10 days')), 'active']);
$openJob3Id = (int)$db->lastInsertId();
$insJ->execute([$rec1Id, $comp1Id, $catId, "F18 Expired Deadline ${uid}", "f18-past-${uid}", date('Y-m-d', strtotime('-2 days')), 'active']);
$pastDeadlineId = (int)$db->lastInsertId();
$insJ->execute([$rec1Id, $comp1Id, $catId, "F18 Draft Job ${uid}", "f18-draft-${uid}", date('Y-m-d', strtotime('+10 days')), 'draft']);
$draftJobId = (int)$db->lastInsertId();

// Rec2 active job (seeker blocks comp2)
$insJ->execute([$rec2Id, $comp2Id, $catId, "F18 Comp2 BlockedJob ${uid}", "f18-blocked-${uid}", date('Y-m-d', strtotime('+10 days')), 'active']);
$blockedJobId = (int)$db->lastInsertId();

$db->prepare("INSERT INTO blocked_companies (user_id, company_id) VALUES (?, ?)")->execute([$seekId, $comp2Id]);

if (class_exists('Cache')) Cache::flush();
echo json_encode([
    'cat_id' => $catId,
    'seek_id' => $seekId,
    'rec1_id' => $rec1Id,
    'rec2_id' => $rec2Id,
    'comp1_id' => $comp1Id,
    'comp2_id' => $comp2Id,
    'open_job_id' => $openJobId,
    'past_deadline_id' => $pastDeadlineId,
    'draft_job_id' => $draftJobId,
    'blocked_job_id' => $blockedJobId,
    'resume_rel' => $resumeRel,
    'job_ids' => [$openJobId, $openJob2Id, $openJob3Id, $pastDeadlineId, $draftJobId, $blockedJobId],
]);
`)) as {
      cat_id: number; seek_id: number; rec1_id: number; rec2_id: number; comp1_id: number; comp2_id: number;
      open_job_id: number; past_deadline_id: number; draft_job_id: number; blocked_job_id: number;
      resume_rel: string; job_ids: number[];
    };

    try {
      // A. Public /api/* sanitized endpoints
      for (const pubApi of ['/api/states', '/api/categories', `/api/jobs/search?q=F18+${uid}`]) {
        const res = await request.get(pubApi);
        expect(res.status(), pubApi).toBe(200);
        const txt = await res.text();
        expect(txt).not.toContain('password_hash');
        expect(txt).not.toContain('recruiter_notes');
      }

      // B. Token issuance, short lifetime, refresh rotation + replay rejection, revocation
      const badLogin = await request.post('/api/v1/auth/token', {
        data: { email: seekerEmail, password: 'WrongPassword!' },
      });
      expect(badLogin.status()).toBe(401);

      const tokRes = await request.post('/api/v1/auth/token', {
        data: { email: seekerEmail, password, expires_in: 2592000 },
      });
      expect([200, 201]).toContain(tokRes.status());
      const tokJson = await tokRes.json();
      const accessToken = tokJson.data?.token as string;
      const refreshToken = tokJson.data?.refresh_token as string;
      expect(Number(tokJson.data?.expires_in)).toBeLessThanOrEqual(3600);
      expect(accessToken).toBeTruthy();
      expect(refreshToken).toBeTruthy();

      const meOk = await request.get('/api/v1/auth/me', {
        headers: { Authorization: `Bearer ${accessToken}` },
      });
      expect(meOk.status()).toBe(200);
      const meJson = await meOk.json();
      expect(Number(meJson.data?.id)).toBe(fixtures.seek_id);

      const refEmptyCookie = await request.post('/api/v1/auth/refresh', {
        data: {},
      });
      expect(refEmptyCookie.status()).toBe(419);

      const ref1 = await request.post('/api/v1/auth/refresh', {
        data: { refresh_token: refreshToken },
      });
      expect(ref1.status()).toBe(200);
      const ref1Json = await ref1.json();
      const seekJwt = ref1Json.data?.token as string;
      expect(seekJwt).toBeTruthy();

      // Replaying consumed refresh_token fails with 401
      const refReplay = await request.post('/api/v1/auth/refresh', {
        data: { refresh_token: refreshToken },
      });
      expect(refReplay.status()).toBe(401);

      // C. Recruiter tokens & Job v1 API Rules #1/#2/#3
      const rec1TokRes = await request.post('/api/v1/auth/token', { data: { email: rec1Email, password } });
      const rec1Jwt = (await rec1TokRes.json()).data?.token as string;
      const rec2TokRes = await request.post('/api/v1/auth/token', { data: { email: rec2Email, password } });
      const rec2Jwt = (await rec2TokRes.json()).data?.token as string;

      // Draft visible ONLY to owner/admin (anonymous -> 404, rec1 -> 200)
      const anonHeaders = { Cookie: '' };
      const draftAnon = await request.get(`/api/v1/jobs/${fixtures.draft_job_id}`, { headers: anonHeaders });
      expect(draftAnon.status()).toBe(404);
      const draftOwner = await request.get(`/api/v1/jobs/${fixtures.draft_job_id}`, {
        headers: { Authorization: `Bearer ${rec1Jwt}` },
      });
      expect(draftOwner.status()).toBe(200);

      // Expired deadline job cannot be viewed as active publicly (404)
      const expiredShow = await request.get(`/api/v1/jobs/${fixtures.past_deadline_id}`, { headers: anonHeaders });
      expect(expiredShow.status()).toBe(404);

      // Blocked company: visible anonymously (200), hidden for blocking seeker in both /jobs & /jobs/{id} (404)
      const blkAnon = await request.get(`/api/v1/jobs/${fixtures.blocked_job_id}`, { headers: anonHeaders });
      expect(blkAnon.status()).toBe(200);
      const blkSeeker = await request.get(`/api/v1/jobs/${fixtures.blocked_job_id}`, {
        headers: { Authorization: `Bearer ${seekJwt}` },
      });
      expect(blkSeeker.status()).toBe(404);
      const idxSeeker = await request.get(`/api/v1/jobs?q=F18+${uid}`, {
        headers: { Authorization: `Bearer ${seekJwt}` },
      });
      const idxRows = (await idxSeeker.json()).data as Array<{ id: number }>;
      expect(idxRows.some((j) => Number(j.id) === fixtures.blocked_job_id)).toBe(false);

      // Quota enforcement on POST /api/v1/jobs (rec1 already has 3 active on Free Starter)
      const postOverQuota = await request.post('/api/v1/jobs', {
        headers: { Authorization: `Bearer ${rec1Jwt}`, 'Content-Type': 'application/json' },
        data: {
          title: `F18 Quota Exceeded ${uid}`,
          description: 'Detailed job description long enough for validation.',
          category_id: fixtures.cat_id,
        },
      });
      expect(postOverQuota.status()).toBe(403);

      // Recruiter cannot self-activate draft OR mutate another recruiter's job (IDOR 403)
      const putSelfActivate = await request.put(`/api/v1/jobs/${fixtures.draft_job_id}`, {
        headers: { Authorization: `Bearer ${rec1Jwt}`, 'Content-Type': 'application/json' },
        data: { status: 'active' },
      });
      expect(putSelfActivate.status()).toBe(403);

      const putIdor = await request.put(`/api/v1/jobs/${fixtures.open_job_id}`, {
        headers: { Authorization: `Bearer ${rec2Jwt}`, 'Content-Type': 'application/json' },
        data: { title: 'IDOR Hijack Attempt' },
      });
      expect(putIdor.status()).toBe(403);

      // D. Application API v1 delegating to ApplicationService
      const applyExpired = await request.post(`/api/v1/jobs/${fixtures.past_deadline_id}/apply`, {
        headers: { Authorization: `Bearer ${seekJwt}`, 'Content-Type': 'application/json' },
        data: { resume_path: fixtures.resume_rel, cover_letter: 'Expired job test' },
      });
      expect(applyExpired.status()).toBe(422);

      const applyBlocked = await request.post(`/api/v1/jobs/${fixtures.blocked_job_id}/apply`, {
        headers: { Authorization: `Bearer ${seekJwt}`, 'Content-Type': 'application/json' },
        data: { resume_path: fixtures.resume_rel, cover_letter: 'Blocked company test' },
      });
      expect(applyBlocked.status()).toBe(403);

      const applyValid = await request.post(`/api/v1/jobs/${fixtures.open_job_id}/apply`, {
        headers: { Authorization: `Bearer ${seekJwt}`, 'Content-Type': 'application/json' },
        data: { resume_path: fixtures.resume_rel, cover_letter: 'Strong match via v1 API!' },
      });
      expect(applyValid.status()).toBe(201);
      const createdAppId = Number((await applyValid.json()).data?.id);
      expect(createdAppId).toBeGreaterThan(0);

      // Duplicate application rejected with 409
      const applyDup = await request.post(`/api/v1/jobs/${fixtures.open_job_id}/apply`, {
        headers: { Authorization: `Bearer ${seekJwt}`, 'Content-Type': 'application/json' },
        data: { resume_path: fixtures.resume_rel },
      });
      expect(applyDup.status()).toBe(409);

      // Application show strips recruiter_notes for candidate and blocks unrelated recruiter (IDOR 403)
      runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
getDB()->prepare("UPDATE job_applications SET recruiter_notes = 'CONFIDENTIAL_SECRET_NOTE' WHERE id = ?")->execute([${createdAppId}]);
`);
      const appSeekerView = await request.get(`/api/v1/applications/${createdAppId}`, {
        headers: { Authorization: `Bearer ${seekJwt}` },
      });
      expect(appSeekerView.status()).toBe(200);
      expect(await appSeekerView.text()).not.toContain('CONFIDENTIAL_SECRET_NOTE');

      const appIdor = await request.get(`/api/v1/applications/${createdAppId}`, {
        headers: { Authorization: `Bearer ${rec2Jwt}` },
      });
      expect(appIdor.status()).toBe(403);

      // Revoking token immediately blocks further Bearer requests
      const delTok = await request.delete('/api/v1/auth/token', {
        headers: { Authorization: `Bearer ${seekJwt}` },
      });
      expect(delTok.status()).toBe(200);
      const meAfterRevoke = await request.get('/api/v1/auth/me', {
        headers: { Authorization: `Bearer ${seekJwt}` },
      });
      expect(meAfterRevoke.status()).toBe(401);

      // E. Session fallback in BaseApiController rejects suspended users on /api/v1/auth/me
      const sCtx = await browser.newContext();
      const sPage = await sCtx.newPage();
      try {
        await sPage.goto('/login', { waitUntil: 'domcontentloaded' });
        await sPage.waitForTimeout(2300);
        const cap = sPage.locator('#captcha-checkbox');
        if ((await cap.count()) > 0 && (await cap.first().isVisible())) {
          await cap.first().click();
        }
        await sPage.locator('input[name="identifier"]').fill(seekerEmail);
        await sPage.locator('input[name="password"]').fill(password);
        await Promise.all([
          sPage.waitForURL(/\/seeker\//, { timeout: 12000 }).catch(() => {}),
          sPage.locator('button[type="submit"]').click(),
        ]);

        const sessBefore = await sCtx.request.get('/api/v1/auth/me');
        expect(sessBefore.status()).toBe(200);

        runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
getDB()->prepare("UPDATE users SET status = 'suspended' WHERE id = ?")->execute([${fixtures.seek_id}]);
`);
        const sessSuspended = await sCtx.request.get('/api/v1/auth/me');
        expect(sessSuspended.status()).toBe(401);
      } finally {
        await sCtx.close();
      }
    } finally {
      runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
require_once 'app/Core/Cache.php';
$db = getDB();
$resumeFile = ROOT_PATH . '/writable/uploads/resumes/' . ${JSON.stringify(fixtures.resume_rel)};
if (is_file($resumeFile)) @unlink($resumeFile);
$uids = [${fixtures.seek_id}, ${fixtures.rec1_id}, ${fixtures.rec2_id}];
$inU = implode(',', $uids);
$jids = implode(',', ${JSON.stringify(fixtures.job_ids)});
$db->exec("DELETE FROM job_applications WHERE job_id IN ({$jids}) OR jobseeker_id = ${fixtures.seek_id}");
$db->exec("DELETE FROM blocked_companies WHERE user_id = ${fixtures.seek_id}");
$db->exec("DELETE FROM jobseeker_profiles WHERE user_id = ${fixtures.seek_id}");
$db->exec("DELETE FROM jobs WHERE id IN ({$jids})");
$db->exec("DELETE FROM recruiter_profiles WHERE user_id IN ({$inU})");
$db->exec("DELETE FROM companies WHERE id IN (${fixtures.comp1_id}, ${fixtures.comp2_id})");
$db->exec("DELETE FROM notifications WHERE user_id IN ({$inU})");
$db->exec("DELETE FROM personal_access_tokens WHERE tokenable_id IN ({$inU})");
$db->prepare("DELETE FROM email_queue WHERE to_email IN (?, ?, ?)")->execute([
    ${JSON.stringify(seekerEmail)},
    ${JSON.stringify(rec1Email)},
    ${JSON.stringify(rec2Email)},
]);
$db->exec("DELETE FROM users WHERE id IN ({$inU})");
if (class_exists('Cache')) Cache::flush();
`);
    }
  });
});
