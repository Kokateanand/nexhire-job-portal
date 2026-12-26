import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { Browser, BrowserContext } from '@playwright/test';
import { ensureResultsDir, loadSeedManifest, RESULTS_DIR } from './report';

export type TestRole =
  | 'anonymous'
  | 'jobseeker'
  | 'recruiter_approved'
  | 'recruiter_pending'
  | 'admin';

export const ALL_ROLES: TestRole[] = [
  'anonymous',
  'jobseeker',
  'recruiter_approved',
  'recruiter_pending',
  'admin',
];

function decodeBase32(secret: string): Buffer {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  const cleaned = secret.toUpperCase().replace(/[^A-Z2-7]/g, '');
  let bits = '';
  for (const ch of cleaned) {
    const idx = alphabet.indexOf(ch);
    if (idx >= 0) {
      bits += idx.toString(2).padStart(5, '0');
    }
  }
  const bytes: number[] = [];
  for (let i = 0; i + 8 <= bits.length; i += 8) {
    bytes.push(parseInt(bits.slice(i, i + 8), 2));
  }
  return Buffer.from(bytes);
}

export function generateTotp(secret: string, timeStepSeconds = 30, offsetSlices = 0): string {
  const counter = Math.floor(Date.now() / 1000 / timeStepSeconds) + offsetSlices;
  const buf = Buffer.alloc(8);
  buf.writeUInt32BE(Math.floor(counter / 0x100000000), 0);
  buf.writeUInt32BE(counter >>> 0, 4);
  const key = decodeBase32(secret);
  const hmac = crypto.createHmac('sha1', key).update(buf).digest();
  const offset = hmac[hmac.length - 1] & 0x0f;
  const code =
    ((hmac[offset] & 0x7f) << 24) |
    ((hmac[offset + 1] & 0xff) << 16) |
    ((hmac[offset + 2] & 0xff) << 8) |
    (hmac[offset + 3] & 0xff);
  return String(code % 1_000_000).padStart(6, '0');
}

function getHttpCredentials(): { username: string; password: string } | undefined {
  if (process.env.STAGING_BASIC_USER && process.env.STAGING_BASIC_PASS) {
    return {
      username: process.env.STAGING_BASIC_USER,
      password: process.env.STAGING_BASIC_PASS,
    };
  }
  return undefined;
}

export function authStatePath(role: TestRole): string {
  ensureResultsDir('.auth');
  return path.join(RESULTS_DIR, '.auth', `${role}.json`);
}

function expectedDashboardCheck(role: TestRole): string {
  if (role === 'admin') return '/admin/dashboard';
  if (role === 'recruiter_approved' || role === 'recruiter_pending') return '/recruiter/dashboard';
  if (role === 'jobseeker') return '/seeker/dashboard';
  return '/';
}

export async function loginAndSaveState(
  browser: Browser,
  role: TestRole,
  baseURL: string,
  forceRefresh = false
): Promise<string | undefined> {
  if (role === 'anonymous') {
    return undefined;
  }

  const stateFile = authStatePath(role);
  const httpCredentials = getHttpCredentials();

  if (!forceRefresh && fs.existsSync(stateFile)) {
    const checkCtx = await browser.newContext({
      baseURL,
      httpCredentials,
      ignoreHTTPSErrors: true,
      storageState: stateFile,
    });
    try {
      const checkPath = expectedDashboardCheck(role);
      const res = await checkCtx.request.get(checkPath, { maxRedirects: 0 });
      if (res.status() === 200) {
        await checkCtx.storageState({ path: stateFile });
        return stateFile;
      }
    } catch {
      // Fall through and re-authenticate
    } finally {
      await checkCtx.close();
    }
  }

  const manifest = loadSeedManifest();
  const password: string = manifest.password || 'TestPass#2026!';
  const emails = manifest.emails || {};
  const emailMap: Record<Exclude<TestRole, 'anonymous'>, string> = {
    admin: emails.admin || 'f1_admin@example.test',
    recruiter_approved: emails.recruiter_approved || 'f1_recruiter_approved@example.test',
    recruiter_pending: emails.recruiter_pending || 'f1_recruiter_pending@example.test',
    jobseeker: emails.seeker || 'f1_seeker@example.test',
  };

  const context = await browser.newContext({
    baseURL,
    httpCredentials,
    ignoreHTTPSErrors: true,
  });
  const page = await context.newPage();

  try {
    const loginPath = role === 'admin' ? '/admin-login' : '/login';
    await page.goto(loginPath, { waitUntil: 'domcontentloaded' });
    // CaptchaService::checkBotTraps enforces minimum 2s form fill duration
    await page.waitForTimeout(2300);

    const captchaBox = page.locator('#captcha-checkbox');
    if ((await captchaBox.count()) > 0 && (await captchaBox.first().isVisible())) {
      await captchaBox.first().click();
      await page.waitForTimeout(300);
    }

    await page.locator('input[name="identifier"]').fill(emailMap[role]);
    await page.locator('input[name="password"]').fill(password);
    await Promise.all([
      page.waitForLoadState('networkidle').catch(() => {}),
      page.locator('button[type="submit"]').click(),
    ]);

    if (role === 'admin' && page.url().includes('/login/2fa')) {
      const secret: string = manifest.admin_totp || 'JBSWY3DPEHPK3PXP';
      const code = generateTotp(secret);
      await page.locator('input[name="totp_code"]').fill(code);
      await Promise.all([
        page.waitForLoadState('networkidle').catch(() => {}),
        page.locator('button[type="submit"]').click(),
      ]);
    }

    const verifyUrl = expectedDashboardCheck(role);
    const verifyRes = await context.request.get(verifyUrl, { maxRedirects: 0 });
    if (verifyRes.status() !== 200) {
      throw new Error(`Authentication check failed for role '${role}' at ${verifyUrl}: HTTP ${verifyRes.status()} (current URL: ${page.url()})`);
    }

    await context.storageState({ path: stateFile });
    return stateFile;
  } finally {
    await context.close();
  }
}

export async function createRoleContext(
  browser: Browser,
  role: TestRole,
  baseURL: string,
  extraOptions: Parameters<Browser['newContext']>[0] = {}
): Promise<BrowserContext> {
  const statePath = await loginAndSaveState(browser, role, baseURL);
  return browser.newContext({
    baseURL,
    httpCredentials: getHttpCredentials(),
    ignoreHTTPSErrors: true,
    ...(statePath ? { storageState: statePath } : {}),
    ...extraOptions,
  });
}
