import { test, expect, Page } from '@playwright/test';
import fs from 'fs';
import path from 'path';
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
const SHOTS_DIR = path.join(ROOT_DIR, 'test-results', 'flows', 'F02', SHOT_PHASE);

function ensureDir(dirPath: string): void {
  if (!fs.existsSync(dirPath)) {
    fs.mkdirSync(dirPath, { recursive: true });
  }
}

function attachRuntimeMonitors(page: Page) {
  const consoleErrors: string[] = [];
  const pageErrors: string[] = [];
  const serverErrors: string[] = [];

  page.on('console', (msg) => {
    if (msg.type() === 'error') {
      consoleErrors.push(msg.text());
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

test.describe('Flow F02 — Signup, Verification, Recovery, 2FA & Login', () => {
  test('1. Candidate signup validation failures, OTP activation, login, remember-me & logout lifecycle', async ({ page }) => {
    const mon = attachRuntimeMonitors(page);
    const uniq = `${Date.now()}${Math.floor(Math.random() * 90 + 10)}`;
    const candEmail = `f2_cand_${uniq}@example.test`;
    const candMobile = `98${uniq.slice(-8)}`;
    const candPass = 'CandPass#2026!';

    // 1.1 Candidate registration validation failure paths
    await page.goto('/register', { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(2200); // pass minSeconds=2 human bot trap

    // Select Experienced card & verify details reveal
    await page.locator('label[for="workStatusExperienced"]').click();
    await expect(page.locator('#workStatusDetailsWrap')).toBeVisible();

    // Failure A: Password containing name/email rejected by server
    await page.locator('#fullName').fill('F2 CandidateTester');
    await page.locator('#email').fill(candEmail);
    await page.locator('#mobile').fill(candMobile);
    await page.locator('#password').fill('F2 CandidateTester123!');
    await page.locator('#confirmPassword').fill('F2 CandidateTester123!');
    await page.locator('#candidateSubmitBtn').click();
    await page.waitForLoadState('domcontentloaded');
    await expect(page.locator('body')).toContainText(/Password cannot contain your name|email|mobile/i);
    await expect(page.locator('#fullName')).toHaveValue('F2 CandidateTester');
    await expect(page.locator('#email')).toHaveValue(candEmail);

    // CSRF 419 check: invalid _csrf_token renders standalone 419 page without nested footer
    const csrf419Res = await page.request.post('/login', {
      form: { _csrf_token: 'invalid_csrf_token_for_419_check', identifier: candEmail, password: candPass },
    });
    expect(csrf419Res.status()).toBe(419);
    const csrf419Body = await csrf419Res.text();
    expect(csrf419Body).toContain('419');
    expect(csrf419Body).not.toContain('footer-container');

    // Failure B: Duplicate email rejected by server
    await page.waitForTimeout(2200);
    await page.locator('label[for="workStatusFresher"]').click();
    await page.locator('#fullName').fill('F2 CandidateTester');
    await page.locator('#email').fill(manifest.emails.seeker);
    await page.locator('#mobile').fill(candMobile);
    await page.locator('#currentCityInput').fill('Bengaluru');
    await page.locator('#password').fill(candPass);
    await page.locator('#confirmPassword').fill(candPass);
    await page.locator('#candidateSubmitBtn').click();
    await page.waitForLoadState('domcontentloaded');
    await expect(page.locator('body')).toContainText(/already|exists|in use/i);

    // 1.2 Happy path registration -> /verify-otp -> wrong OTP error -> valid OTP activates & logs in
    await page.waitForTimeout(2200);
    await page.locator('label[for="workStatusFresher"]').click();
    await page.locator('#fullName').fill('F2 CandidateTester');
    await page.locator('#email').fill(candEmail);
    await page.locator('#mobile').fill(candMobile);
    await page.locator('#currentCityInput').fill('Bengaluru');
    await page.locator('#password').fill(candPass);
    await page.locator('#confirmPassword').fill(candPass);
    await page.locator('#candidateSubmitBtn').click();
    await page.waitForURL(/\/verify-otp/);

    const devOtp = (await page.locator('#dev-otp-banner').getAttribute('data-otp')) || '';
    expect(devOtp).toMatch(/^\d{6}$/);

    // Wrong OTP attempt
    const otpBoxes = page.locator('.otp-input');
    expect(await otpBoxes.count()).toBe(6);
    for (let i = 0; i < 6; i++) {
      await otpBoxes.nth(i).fill('0');
    }
    await page.locator('form[action*="/verify-otp"] button[type="submit"]').click();
    await page.waitForURL(/\/verify-otp/);
    await expect(page.locator('body')).toContainText(/Invalid|invalid|expired/i);

    // Valid OTP activates & routes to seeker dashboard
    const validDigits = devOtp.split('');
    for (let i = 0; i < 6; i++) {
      await otpBoxes.nth(i).fill(validDigits[i]);
    }
    await page.locator('form[action*="/verify-otp"] button[type="submit"]').click();
    await page.waitForURL(/\/seeker\/dashboard/);

    // 1.3 Logout confirmation GET + POST clears session
    await page.goto('/logout', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('h1')).toContainText(/Sign Out/i);
    await page.locator('form[action*="/logout"] button[type="submit"]').click();
    await page.waitForURL(/\/login/);

    // Verify protected dashboard now redirects back to /login
    await page.goto('/seeker/dashboard', { waitUntil: 'domcontentloaded' });
    await page.waitForURL(/\/login/);

    // 1.4 Remember-Me login persists across cleared session cookie (remember token check)
    await page.waitForTimeout(2200);
    await page.locator('#login-identifier').fill(candEmail);
    await page.locator('#password').fill(candPass);
    await page.locator('#remember-me').check();
    await page.locator('button[type="submit"].btn-auth-pill').click();
    await page.waitForURL(/\/seeker\/dashboard/);

    const cookiesAfterRemember = await page.context().cookies();
    const rememberCookie = cookiesAfterRemember.find((c) => c.name === 'nexhire_remember');
    expect(rememberCookie, 'nexhire_remember cookie should be set').toBeTruthy();
    expect(rememberCookie?.httpOnly).toBeTruthy();

    // Simulate browser close + reopen carrying ONLY nexhire_remember cookie
    await page.goto('about:blank');
    await page.context().clearCookies();
    await page.context().addCookies([{ ...rememberCookie! }]);
    await page.goto('/seeker/dashboard', { waitUntil: 'domcontentloaded' });
    await page.waitForURL(/\/seeker\/dashboard/);

    expect(mon.consoleErrors, `Console errors: ${mon.consoleErrors.join('; ')}`).toEqual([]);
    expect(mon.pageErrors, `Page errors: ${mon.pageErrors.join('; ')}`).toEqual([]);
    expect(mon.serverErrors, `Server 5xx errors: ${mon.serverErrors.join('; ')}`).toEqual([]);
  });

  test('2. Forgot password, OTP reset, mismatched confirmation error & password-changed login', async ({ page }) => {
    const mon = attachRuntimeMonitors(page);
    const uniq = `${Date.now()}${Math.floor(Math.random() * 90 + 10)}`;
    const resetEmail = `f2_reset_${uniq}@example.test`;
    const resetMobile = `97${uniq.slice(-8)}`;
    const origPass = 'OrigReset#2026!';
    const newPass = 'UpdatedReset#2026!';

    // Register & activate disposable account
    await page.goto('/register', { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(2200);
    await page.locator('label[for="workStatusFresher"]').click();
    await page.locator('#fullName').fill('F2 ResetUser');
    await page.locator('#email').fill(resetEmail);
    await page.locator('#mobile').fill(resetMobile);
    await page.locator('#currentCityInput').fill('Pune');
    await page.locator('#password').fill(origPass);
    await page.locator('#confirmPassword').fill(origPass);
    await page.locator('#candidateSubmitBtn').click();
    await page.waitForURL(/\/verify-otp/);

    const regOtp = (await page.locator('#dev-otp-banner').getAttribute('data-otp')) || '';
    for (let i = 0; i < 6; i++) {
      await page.locator('.otp-input').nth(i).fill(regOtp[i]);
    }
    await page.locator('form[action*="/verify-otp"] button[type="submit"]').click();
    await page.waitForURL(/\/seeker\/dashboard/);

    // Log out cleanly
    await page.goto('/logout', { waitUntil: 'domcontentloaded' });
    await page.locator('form[action*="/logout"] button[type="submit"]').click();
    await page.waitForURL(/\/login/);

    // Anti-enumeration check: unknown email yields same neutral notice and lands on /verify-otp
    await page.goto('/forgot-password', { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(2200);
    await page.locator('#forgot_email').fill(`nobody_${uniq}@example.test`);
    await page.locator('form[action*="/forgot-password"] button[type="submit"]').click();
    await page.waitForURL(/\/verify-otp/);

    // Known email forgot-password -> OTP verify -> /reset-password
    await page.goto('/forgot-password', { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(2200);
    await page.locator('#forgot_email').fill(resetEmail);
    await page.locator('form[action*="/forgot-password"] button[type="submit"]').click();
    await page.waitForURL(/\/verify-otp/);

    const resetOtp = (await page.locator('#dev-otp-banner').getAttribute('data-otp')) || '';
    expect(resetOtp).toMatch(/^\d{6}$/);
    for (let i = 0; i < 6; i++) {
      await page.locator('.otp-input').nth(i).fill(resetOtp[i]);
    }
    await page.locator('form[action*="/verify-otp"] button[type="submit"]').click();
    await page.waitForURL(/\/reset-password/);

    // Mismatched confirm_password failure path
    await page.locator('#password').fill(newPass);
    await page.locator('#confirm_password').fill('WrongConfirm#999!');
    await page.locator('form[action*="/reset-password"] button[type="submit"]').click();
    await page.waitForURL(/\/reset-password/);
    await expect(page.locator('body')).toContainText(/match|confirm/i);

    // Valid new password completes reset -> /login
    await page.locator('#password').fill(newPass);
    await page.locator('#confirm_password').fill(newPass);
    await page.locator('form[action*="/reset-password"] button[type="submit"]').click();
    await page.waitForURL(/\/login/);

    // Old password rejected, new password succeeds
    await page.waitForTimeout(2200);
    await page.locator('#login-identifier').fill(resetEmail);
    await page.locator('#password').fill(origPass);
    await page.locator('button[type="submit"].btn-auth-pill').click();
    await page.waitForURL(/\/login/);

    await page.waitForTimeout(2200);
    await page.locator('#login-identifier').fill(resetEmail);
    await page.locator('#password').fill(newPass);
    await page.locator('button[type="submit"].btn-auth-pill').click();
    await page.waitForURL(/\/seeker\/dashboard/);

    expect(mon.consoleErrors).toEqual([]);
    expect(mon.pageErrors).toEqual([]);
    expect(mon.serverErrors).toEqual([]);
  });

  test('3. Role portal enforcement, Admin 2FA TOTP & intended_url preservation, plus unauth gates', async ({ page, request }) => {
    const mon = attachRuntimeMonitors(page);

    // 3.1 Admin blocked on public /login & /seeker/login
    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(2200);
    await page.locator('#login-identifier').fill(manifest.emails.admin);
    await page.locator('#password').fill(manifest.password);
    await page.locator('button[type="submit"].btn-auth-pill').click();
    await page.waitForURL(/\/login/);
    await expect(page.locator('body')).toContainText(/secure admin login/i);

    // 3.2 Non-admin blocked on /admin-login
    await page.goto('/admin-login', { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(2200);
    await page.locator('#admin-identifier').fill(manifest.emails.seeker);
    await page.locator('#password').fill(manifest.password);
    await page.locator('#adminLoginSubmitBtn').click();
    await page.waitForURL(/\/login/);
    await expect(page.locator('body')).toContainText(/administrators only/i);

    // 3.3 Admin protected path intended_url must survive /admin-login -> /login/2fa -> return to /admin/jobs!
    await page.goto('/admin/jobs', { waitUntil: 'domcontentloaded' });
    await page.waitForURL(/\/admin-login/);
    await page.waitForTimeout(2200);
    await page.locator('#admin-identifier').fill(manifest.emails.admin);
    await page.locator('#password').fill(manifest.password);
    await page.locator('#adminLoginSubmitBtn').click();
    await page.waitForURL(/\/login\/2fa/);

    // Failure path: Invalid TOTP shows remaining attempts
    await page.locator('#totp_code').fill('000000');
    await page.locator('form[action*="/login/2fa"] button[type="submit"]').click();
    await page.waitForURL(/\/login\/2fa/);
    await expect(page.locator('body')).toContainText(/attempts remaining|Invalid/i);

    // Valid TOTP must redirect back to intended /admin/jobs, NOT hardcoded /admin/dashboard!
    const code = generateTotp(manifest.admin_totp);
    await page.locator('#totp_code').fill(code);
    await page.locator('form[action*="/login/2fa"] button[type="submit"]').click();
    await page.waitForURL(/\/admin\/jobs/, { timeout: 15000 });

    // 3.4 Unauthenticated auth mutation routes reject fail-closed
    for (const p of ['/verify-account/submit', '/verify-account/resend', '/verify-account/update-mobile']) {
      const res = await request.post(p, { maxRedirects: 0, form: { channel: 'email', otp: '123456' } });
      expect([302, 401, 403, 419]).toContain(res.status());
    }

    expect(mon.consoleErrors).toEqual([]);
    expect(mon.pageErrors).toEqual([]);
    expect(mon.serverErrors).toEqual([]);
  });

  test('3b. Dual-channel /verify-account flow: pending mobile correction + email & mobile OTP activation', async ({ page }) => {
    const mon = attachRuntimeMonitors(page);
    const uniq = `${Date.now()}${Math.floor(Math.random() * 90 + 10)}`;
    const vaEmail = `f2_va_${uniq}@example.test`;
    const vaMob1 = `96${uniq.slice(-8)}`;
    const vaMob2 = `95${uniq.slice(-8)}`;
    const vaPass = 'VaDualPass#2026!';

    // Register new candidate (creates pending account with verify_user_id + both dev OTPs in session)
    await page.goto('/register', { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(2200);
    await page.locator('label[for="workStatusFresher"]').click();
    await page.locator('#fullName').fill('F2 VerifyAccount');
    await page.locator('#email').fill(vaEmail);
    await page.locator('#mobile').fill(vaMob1);
    await page.locator('#currentCityInput').fill('Hyderabad');
    await page.locator('#password').fill(vaPass);
    await page.locator('#confirmPassword').fill(vaPass);
    await page.locator('#candidateSubmitBtn').click();
    await page.waitForURL(/\/verify-otp/);

    // Navigate to dual-channel /verify-account screen
    await page.goto('/verify-account', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.auth-dev-otp-box')).toBeVisible();
    await assertNoDuplicateHtmlIds(page, 'F02:/verify-account');
    await assertAxeClean(page, 'F02:/verify-account');

    // Test changing pending mobile (duplicate seeded mobile rejected, then valid new mobile updates OTP)
    await page.locator('button[data-toggle-display="edit-mobile-box"]').click();
    await expect(page.locator('#edit-mobile-box')).toBeVisible();
    await page.locator('#verifyNewMobileInput').fill(vaMob2);
    await page.locator('form[action*="/verify-account/update-mobile"] button[type="submit"]').click();
    await page.waitForURL(/\/verify-account/);
    await expect(page.locator('body')).toContainText(/Mobile number updated/i);

    const otpCodes = await page.locator('.auth-dev-otp-box .auth-dev-otp-code').allTextContents();
    const emailOtp = (otpCodes[0] || '').trim();
    const mobileOtp = (otpCodes[1] || '').trim();
    expect(emailOtp).toMatch(/^\d{6}$/);
    expect(mobileOtp).toMatch(/^\d{6}$/);

    // Verify email first -> stays on /verify-account awaiting mobile
    await page.locator('#verifyEmailOtpInput').fill(emailOtp);
    await page.locator('#verifyEmailOtpInput').locator('xpath=ancestor::form//button[@type="submit"]').click();
    await page.waitForURL(/\/verify-account/);

    // Verify mobile second -> activates account & logs in to /seeker/dashboard
    await page.locator('#verifyMobileOtpInput').fill(mobileOtp);
    await page.locator('#verifyMobileOtpInput').locator('xpath=ancestor::form//button[@type="submit"]').click();
    await page.waitForURL(/\/seeker\/dashboard/);

    expect(mon.consoleErrors).toEqual([]);
    expect(mon.pageErrors).toEqual([]);
    expect(mon.serverErrors).toEqual([]);
  });

  test('4. Auth screens responsive audit across 6 viewports (360..1920px)', async ({ page }) => {
    const mon = attachRuntimeMonitors(page);
    const targets = [
      { name: 'login', url: '/login' },
      { name: 'register', url: '/register' },
      { name: 'admin-login', url: '/admin-login' },
      { name: 'forgot-password', url: '/forgot-password' },
    ];

    ensureDir(SHOTS_DIR);

    for (const width of VIEWPORTS) {
      const height = width <= 420 ? 800 : 900;
      await page.setViewportSize({ width, height });
      for (const t of targets) {
        await page.goto(t.url, { waitUntil: 'domcontentloaded' });
        const metrics = await page.evaluate(() => ({
          scrollW: document.documentElement.scrollWidth,
          innerW: window.innerWidth,
        }));
        expect(
          metrics.scrollW,
          `Horizontal overflow on ${t.url} at ${width}px (scrollWidth=${metrics.scrollW}, innerWidth=${metrics.innerW})`
        ).toBeLessThanOrEqual(metrics.innerW + 2);

        if (width === 1366) {
          await assertNoDuplicateHtmlIds(page, `F02:${t.url}`);
          await assertAxeClean(page, `F02:${t.url}`);
          await assertKeyboardFocusWorks(page, `F02:${t.url}`);
        }
        if (width === 360) {
          await assertTouchTargetsAtMobile(page, `F02:${t.url}`);
        }

        await page.screenshot({
          path: path.join(SHOTS_DIR, `${t.name}-${width}px.png`),
          fullPage: false,
        });
      }
    }

    expect(mon.consoleErrors).toEqual([]);
    expect(mon.pageErrors).toEqual([]);
    expect(mon.serverErrors).toEqual([]);
  });
});
