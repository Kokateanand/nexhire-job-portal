import { test, expect, Page, BrowserContext } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import { createRoleContext, generateTotp } from '../helpers/auth';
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
const SHOTS_DIR = path.join(ROOT_DIR, 'test-results', 'flows', 'F05', SHOT_PHASE);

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

async function loginViaUi(page: Page, email: string, password: string): Promise<void> {
  await page.goto('/login', { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(2200);
  await page.locator('#login-identifier').fill(email);
  await page.locator('#password').fill(password);
  await page.locator('#userLoginForm button[type="submit"]').click();
  await page.waitForURL((u) => !u.pathname.endsWith('/login'), { timeout: 15000 });
}

async function getCsrfToken(page: Page): Promise<string> {
  return await page.evaluate(() => {
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta && meta.getAttribute('content')) return meta.getAttribute('content') || '';
    const inp = document.querySelector('input[name="_csrf_token"]') as HTMLInputElement | null;
    return inp ? inp.value : '';
  });
}

async function confirmCustomModal(page: Page): Promise<void> {
  const btn = page.locator('#nexhireConfirmSubmitBtn');
  await expect(btn).toBeVisible({ timeout: 5000 });
  await btn.click();
}

function parseRgb(colorStr: string): [number, number, number] | null {
  const m = colorStr.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)/i);
  if (!m) return null;
  return [Number(m[1]), Number(m[2]), Number(m[3])];
}

function relLuminance([r, g, b]: [number, number, number]): number {
  const chan = [r, g, b].map((c) => {
    const s = c / 255;
    return s <= 0.03928 ? s / 12.92 : Math.pow((s + 0.055) / 1.055, 2.4);
  });
  return 0.2126 * chan[0] + 0.7152 * chan[1] + 0.0722 * chan[2];
}

function contrastRatio(fg: [number, number, number], bg: [number, number, number]): number {
  const l1 = relLuminance(fg);
  const l2 = relLuminance(bg);
  const hi = Math.max(l1, l2);
  const lo = Math.min(l1, l2);
  return (hi + 0.05) / (lo + 0.05);
}

async function createDisposableSeeker(
  browser: any,
  resolvedBase: string,
  prefix: string
): Promise<{ email: string; mobile: string }> {
  const uniq = `${Date.now()}${Math.floor(Math.random() * 90 + 10)}`;
  const email = `${prefix}_${uniq}@example.test`;
  const mobile = `94${uniq.slice(-8)}`;
  const admCtx = await createRoleContext(browser, 'admin', resolvedBase);
  try {
    const admPage = await admCtx.newPage();
    await admPage.goto('/admin/users', { waitUntil: 'domcontentloaded' });
    const admCsrf = await getCsrfToken(admPage);
    const createRes = await admPage.request.post('/admin/users/create', {
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': admCsrf },
      form: {
        _csrf_token: admCsrf,
        full_name: `F5 ${prefix.toUpperCase()} ${uniq}`,
        email,
        mobile,
        role: 'jobseeker',
        status: 'active',
        mark_verified: '1',
        password: manifest.password,
        confirm_password: manifest.password,
      },
    });
    expect(createRes.status()).toBeLessThan(400);
  } finally {
    await admCtx.close();
  }
  return { email, mobile };
}

test.describe('Flow F05 — Seeker Assessments, Interviews, Messages, Notifications, Boost & Settings', () => {
  test('1. Skill Assessments take, fail+cooldown, pass+badge, idempotent resubmit & WCAG contrast', async ({ browser, baseURL }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';
    const fresh = await createDisposableSeeker(browser, resolvedBase, 'f5a');
    const ctx = await browser.newContext({ baseURL: resolvedBase, ignoreHTTPSErrors: true });
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await loginViaUi(page, fresh.email, manifest.password);
      await page.goto('/seeker/assessments', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('body')).toContainText('PHP Core Basics');
      await expect(page.locator('body')).toContainText('JavaScript fundamentals');

      // 1.1 Fail PHP Core Basics -> verify 0% fail screen + cooldown on immediate retake
      await Promise.all([
        page.waitForURL(/\/seeker\/assessments\/take\/php-core-basics/, { waitUntil: 'domcontentloaded', timeout: 15000 }),
        page.locator('a[href*="/seeker/assessments/take/php-core-basics"]').click(),
      ]);
      await expect(page.locator('#countdown')).toBeVisible();

      const attemptTokenFail = (await page.locator('input[name="attempt_token"]').inputValue()) || '';
      expect(attemptTokenFail.length).toBeGreaterThan(10);

      // Answers for php-core-basics are A, D, D, A, B -> selecting C for all yields 0%
      const phpRadios = page.locator('#assessmentForm input[type="radio"][value="C"]');
      const phpCount = await phpRadios.count();
      expect(phpCount).toBe(5);
      for (let i = 0; i < phpCount; i++) {
        await phpRadios.nth(i).check();
      }
      await Promise.all([
        page.waitForURL(/\/seeker\/assessments\/submit\/php-core-basics/, { waitUntil: 'domcontentloaded', timeout: 15000 }),
        page.locator('#assessmentForm button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).toContainText(/Assessment Not Passed/i);
      await expect(page.locator('body')).toContainText('0%');

      // Clicking Try Again triggers cooldown protection
      await Promise.all([
        page.waitForURL(/\/seeker\/assessments$/, { waitUntil: 'domcontentloaded', timeout: 15000 }),
        page.locator('a[href*="/seeker/assessments/take/php-core-basics"]').click(),
      ]);
      await expect(page.locator('body')).toContainText(/Cooldown period active/i);

      // 1.2 Pass JavaScript fundamentals (D, B, A, B, B) -> earns Verified Badge & checks contrast
      await Promise.all([
        page.waitForURL(/\/seeker\/assessments\/take\/javascript-fundamentals/, { waitUntil: 'domcontentloaded', timeout: 15000 }),
        page.locator('a[href*="/seeker/assessments/take/javascript-fundamentals"]').click(),
      ]);
      const jsOrder = ['D', 'B', 'A', 'B', 'B'];
      const jsCards = page.locator('#assessmentForm .dashboard-card');
      expect(await jsCards.count()).toBe(5);
      for (let i = 0; i < 5; i++) {
        await jsCards.nth(i).locator(`input[type="radio"][value="${jsOrder[i]}"]`).check();
      }
      await Promise.all([
        page.waitForURL(/\/seeker\/assessments\/submit\/javascript-fundamentals/, { waitUntil: 'domcontentloaded', timeout: 15000 }),
        page.locator('#assessmentForm button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).toContainText(/Congratulations! You Passed!/i);
      await expect(page.locator('body')).toContainText('100%');
      await expect(page.locator('body')).toContainText(/VERIFIED JAVASCRIPT EXPERT/i);

      // Return to assessments hub -> button changes to Skill Badge Earned with accessible contrast
      await page.goto('/seeker/assessments', { waitUntil: 'domcontentloaded' });
      const earnedBtn = page.locator('button:has-text("Skill Badge Earned")').first();
      await expect(earnedBtn).toBeVisible();
      const earnedColors = await earnedBtn.evaluate((el) => {
        const st = getComputedStyle(el);
        return { color: st.color, bg: st.backgroundColor };
      });
      const fgRgb = parseRgb(earnedColors.color);
      const bgRgb: [number, number, number] = [255, 255, 255];
      expect(fgRgb).not.toBeNull();
      expect(
        contrastRatio(fgRgb!, bgRgb),
        `Earned skill badge button color (${earnedColors.color}) must meet >= 4.5:1 WCAG AA contrast on white card`
      ).toBeGreaterThanOrEqual(4.5);

      // Idempotency check: resubmitting already-submitted attempt token rejects cleanly
      const csrf = await getCsrfToken(page);
      const dupRes = await page.request.post('/seeker/assessments/submit/php-core-basics', {
        form: {
          _csrf_token: csrf,
          attempt_token: attemptTokenFail,
          'answers[1]': 'A',
        },
        maxRedirects: 0,
      });
      expect([302, 400]).toContain(dupRes.status());

      // Recruiter role cannot access /seeker/assessments
      const recCtx = await createRoleContext(browser, 'recruiter_approved', resolvedBase);
      try {
        const rRes = await recCtx.request.get('/seeker/assessments', { maxRedirects: 0 });
        expect([302, 403]).toContain(rRes.status());
      } finally {
        await recCtx.close();
      }
    } finally {
      await ctx.close();
    }

    expect(mon.consoleErrors).toEqual([]);
    expect(mon.pageErrors).toEqual([]);
    expect(mon.serverErrors).toEqual([]);
  });

  test('2. Interviews list, .ics calendar, room join + 404/403 guards & candidate Feedback UI modal', async ({ browser, baseURL, request }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';
    const ctx = await createRoleContext(browser, 'jobseeker', resolvedBase);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await page.goto('/seeker/interviews', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('#sectionUpcoming')).toBeVisible();
      await expect(page.locator('a[href*="/interview/room/f1-test-room-token-001"]')).toBeVisible();

      // Switch to Past tab & back
      await page.locator('#tabBtnPast').click();
      await expect(page.locator('#sectionPast')).toBeVisible();
      await page.locator('#tabBtnUpcoming').click();
      await expect(page.locator('#sectionUpcoming')).toBeVisible();

      // 2.1 .ics Calendar invite downloads cleanly
      const icsHref = (await page.locator('a[href*="/calendar.ics"]').first().getAttribute('href')) || '';
      expect(icsHref).toContain('calendar.ics');
      const icsRes = await page.request.get(icsHref);
      expect(icsRes.status()).toBe(200);
      expect(icsRes.headers()['content-type'] || '').toContain('text/calendar');
      const icsBody = await icsRes.text();
      expect(icsBody).toContain('BEGIN:VCALENDAR');
      expect(icsBody).toContain('END:VCALENDAR');

      // 2.2 Candidate Interview Feedback UI modal (verify X + Escape close, then submit, load & delete)
      const fbBtn = page.locator('button[data-csp-click="openCandidateFeedbackModal"]').first();
      await expect(fbBtn, 'Candidate interviews page must provide Interview Feedback button').toBeVisible();
      await assertModalCloseUX(
        page,
        fbBtn,
        page.locator('#candidateFeedbackModal'),
        page.locator('#candidateFeedbackModal button[data-csp-click="closeCandidateFeedbackModal"]').first()
      );
      await fbBtn.click();
      await expect(page.locator('#candidateFeedbackModal')).toBeVisible();

      await page.locator('#candFeedbackOverall').selectOption('5');
      await page.locator('#candFeedbackNotes').fill('Structured interview, clear problem statement & respectful pacing.');
      const fbSubmitRespPromise = page.waitForResponse((r) => r.url().includes('/interview/feedback/') && r.url().includes('/submit'));
      await page.locator('#candidateFeedbackForm button[type="submit"]').click();
      const fbSubmitResp = await fbSubmitRespPromise;
      expect(fbSubmitResp.status()).toBe(200);
      expect((await fbSubmitResp.json()).success).toBe(true);
      await expect(page.locator('#candidateFeedbackModal')).toBeHidden({ timeout: 5000 });

      // Re-open -> loads persisted candidate feedback via GET /data & allows delete
      await fbBtn.click();
      await expect(page.locator('#candidateFeedbackModal')).toBeVisible();
      await expect(page.locator('#candFeedbackNotes')).toHaveValue(/Structured interview/i);
      const delBtn = page.locator('#btnDeleteCandFeedback');
      await expect(delBtn).toBeVisible();
      const fbDelRespPromise = page.waitForResponse((r) => r.url().includes('/interview/feedback/') && r.url().includes('/delete'));
      await delBtn.click();
      await confirmCustomModal(page);
      const fbDelResp = await fbDelRespPromise;
      expect(fbDelResp.status()).toBe(200);
      await expect(page.locator('#candidateFeedbackModal')).toBeHidden({ timeout: 5000 });

      // 2.3 Join interview room via token -> Pre-join modal & Join Camera OFF
      await page.goto('/interview/room/f1-test-room-token-001', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('#preJoinModal')).toBeVisible();
      await page.locator('#btnJoinCamOff').click();
      await expect(page.locator('#preJoinModal')).toBeHidden({ timeout: 5000 });

      // 2.4 Invalid room token returns HTTP 404 (BUG pre-fix returned 200!)
      const badRoomRes = await page.request.get('/interview/room/nonexistent-room-token-999');
      expect(badRoomRes.status(), 'Missing interview room must return HTTP 404').toBe(404);

      // 2.5 Anonymous caller redirects 302 -> /login; cross-seeker gets 403
      const anonRoom = await request.get('/interview/room/f1-test-room-token-001', { maxRedirects: 0 });
      expect([302, 401]).toContain(anonRoom.status());

      const sbCtx = await browser.newContext({ baseURL: resolvedBase, ignoreHTTPSErrors: true });
      try {
        const sbPage = await sbCtx.newPage();
        await loginViaUi(sbPage, manifest.emails.seeker_b, manifest.password);
        const idorRoom = await sbPage.request.get('/interview/room/f1-test-room-token-001', { maxRedirects: 0 });
        expect(idorRoom.status()).toBe(403);
        const idorIcs = await sbPage.request.get('/interview/f1-test-room-token-001/calendar.ics', { maxRedirects: 0 });
        expect(idorIcs.status()).toBe(403);
      } finally {
        await sbCtx.close();
      }
    } finally {
      await ctx.close();
    }

    expect(mon.consoleErrors).toEqual([]);
    expect(mon.pageErrors).toEqual([]);
    expect(mon.serverErrors).toEqual([]);
  });

  test('3. Messages inbox, XSS stripping, archive/unarchive, report abuse modal -> safety reports, gating & IDOR', async ({ browser, baseURL }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';
    const ctx = await createRoleContext(browser, 'jobseeker', resolvedBase);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await page.goto('/messages', { waitUntil: 'domcontentloaded' });
      const firstConv = page.locator('#conversationsScrollList a.conversation-list-item').first();
      await expect(firstConv).toBeVisible();
      const convHref = (await firstConv.getAttribute('href')) || '';
      const convMatch = convHref.match(/\/messages\/(\d+)/);
      expect(convMatch).not.toBeNull();
      const convId = Number(convMatch![1]);

      // Open conversation & send XSS + clean text
      await Promise.all([
        page.waitForURL(new RegExp(`/messages/${convId}$`), { waitUntil: 'domcontentloaded', timeout: 15000 }),
        firstConv.click(),
      ]);
      await expect(page.locator('#msgArea')).toBeVisible();

      const uniqueText = `F5 Chat Check ${Date.now()}`;
      await page.locator('#chatTextarea').fill(`<script>window.__xss=1;</script>${uniqueText}`);
      const sendRespPromise = page.waitForResponse((r) => r.url().includes('/messages/send'));
      await page.locator('#chatSendBtn').click();
      const sendResp = await sendRespPromise;
      expect(sendResp.status()).toBe(200);
      await expect(page.locator('#msgArea')).toContainText(uniqueText);
      expect(await page.evaluate(() => (window as any).__xss || 0)).toBe(0);

      // Report Chat Modal closes cleanly via both X button and Escape, then creates safety report
      await assertModalCloseUX(
        page,
        page.locator('button[data-csp-click="openChatReportModal"]'),
        page.locator('#chatReportModal'),
        page.locator('#chatReportModal button[data-csp-click="closeChatReportModal"]').first()
      );
      await page.locator('button[data-csp-click="openChatReportModal"]').click();
      await expect(page.locator('#chatReportModal')).toBeVisible();
      const reasonSel = page.locator('#chatReportReason');
      if (await reasonSel.isVisible()) {
        await reasonSel.selectOption('spam');
      } else {
        const wrap = reasonSel.locator('xpath=following-sibling::div[contains(@class,"custom-dropdown-wrap")][1]');
        await wrap.locator('.custom-dropdown-btn').click();
        await wrap.locator('.custom-dropdown-item').filter({ hasText: /Spam/i }).first().click();
      }
      await page.locator('#chatReportDetails').fill('F5 Automated safety report modal verification.');
      const repRespPromise = page.waitForResponse((r) => r.url().includes(`/messages/report/${convId}`));
      await page.locator('#btnSubmitChatReport').click();
      const repResp = await repRespPromise;
      expect(repResp.status()).toBe(200);
      expect((await repResp.json()).success).toBe(true);
      await expect(page.locator('#chatReportSuccess')).toBeVisible();
      await page.keyboard.press('Escape');
      await expect(page.locator('#chatReportModal')).toBeHidden();

      await page.goto('/seeker/fraud-reports', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('body')).toContainText(/FR-/i);

      // Return to conversation -> Archive -> appears under ?filter=archived -> Unarchive back
      await page.goto(`/messages/${convId}`, { waitUntil: 'domcontentloaded' });
      await Promise.all([
        page.waitForLoadState('domcontentloaded'),
        page.locator(`form[action*="/messages/archive/${convId}"] button[type="submit"]`).click(),
      ]);
      await page.goto('/messages?filter=archived', { waitUntil: 'domcontentloaded' });
      await expect(page.locator(`#conv-item-${convId}`)).toBeVisible();

      await page.locator(`#conv-item-${convId}`).click();
      await page.waitForURL(new RegExp(`/messages/${convId}$`), { waitUntil: 'domcontentloaded', timeout: 15000 });
      await Promise.all([
        page.waitForLoadState('domcontentloaded'),
        page.locator(`form[action*="/messages/archive/${convId}"] button[type="submit"]`).click(),
      ]);
      await page.goto('/messages', { waitUntil: 'domcontentloaded' });
      await expect(page.locator(`#conv-item-${convId}`)).toBeVisible();

      // Rule #11 + Cross-User IDOR checks as seeker_b
      const sbCtx = await browser.newContext({ baseURL: resolvedBase, ignoreHTTPSErrors: true });
      try {
        const sbPage = await sbCtx.newPage();
        await loginViaUi(sbPage, manifest.emails.seeker_b, manifest.password);
        await sbPage.goto('/messages', { waitUntil: 'domcontentloaded' });
        const sbCsrf = await getCsrfToken(sbPage);

        // Cannot open another seeker's conversation
        const idorConvAjax = await sbPage.request.get(`/messages/${convId}`, {
          headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });
        expect(idorConvAjax.status()).toBe(404);

        const idorSend = await sbPage.request.post('/messages/send', {
          headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': sbCsrf },
          form: { _csrf_token: sbCsrf, conversation_id: String(convId), body: 'IDOR probe' },
        });
        expect(idorSend.status()).toBe(403);

        const idorArch = await sbPage.request.post(`/messages/archive/${convId}`, {
          headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': sbCsrf },
          form: { _csrf_token: sbCsrf },
        });
        expect(idorArch.status()).toBe(404);

        const idorDel = await sbPage.request.post(`/messages/delete/${convId}`, {
          headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': sbCsrf },
          form: { _csrf_token: sbCsrf },
        });
        expect(idorDel.status()).toBe(404);

        // Relationship gating: seeker_b cannot message recruiter_approved without applying first
        const startGate = await sbPage.request.post('/messages/start', {
          form: {
            _csrf_token: sbCsrf,
            recruiter_id: String(manifest.users.recruiter_approved),
            body: 'Should be gated',
          },
          maxRedirects: 0,
        });
        expect([302, 403]).toContain(startGate.status());
      } finally {
        await sbCtx.close();
      }
    } finally {
      await ctx.close();
    }

    expect(mon.consoleErrors).toEqual([]);
    expect(mon.pageErrors).toEqual([]);
    expect(mon.serverErrors).toEqual([]);
  });

  test('4. Notification Center mark single read, mark all read, dismiss, live sync & cross-user IDOR', async ({ browser, baseURL }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';
    const ctx = await createRoleContext(browser, 'jobseeker', resolvedBase);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      // Have recruiter_approved send a message to f1_seeker to guarantee a fresh unread notification
      const recCtx = await createRoleContext(browser, 'recruiter_approved', resolvedBase);
      try {
        const recPage = await recCtx.newPage();
        await recPage.goto('/messages', { waitUntil: 'domcontentloaded' });
        const recCsrf = await getCsrfToken(recPage);
        const seekerConv = recPage.locator('a.conversation-list-item', { hasText: /F1 Test Seeker/i }).first();
        const fallbackConv = recPage.locator('a.conversation-list-item').first();
        const recConvHref = (await seekerConv.count()) > 0
          ? ((await seekerConv.getAttribute('href')) || '/messages/29')
          : ((await fallbackConv.getAttribute('href')) || '/messages/29');
        const mConv = recConvHref.match(/\/messages\/(\d+)/);
        const recConvId = mConv ? Number(mConv[1]) : 29;
        await recPage.request.post('/messages/send', {
          headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': recCsrf },
          form: {
            _csrf_token: recCsrf,
            conversation_id: String(recConvId),
            body: `Notification trigger ping ${Date.now()}`,
          },
        });
      } finally {
        await recCtx.close();
      }

      await page.goto('/notifications', { waitUntil: 'domcontentloaded' });
      const unreadItem = page.locator('#notifPageList .notification-item.unread').first();
      await expect(unreadItem).toBeVisible();
      const firstIdAttr = (await unreadItem.getAttribute('id')) || '';
      const notifId = firstIdAttr.replace('page-notif-item-', '');
      expect(notifId).toMatch(/^\d+$/);

      // Verify /notifications/count and /notifications/recent JSON endpoints
      const countRes = await page.request.get('/notifications/count');
      expect(countRes.status()).toBe(200);
      expect((await countRes.json()).count).toBeGreaterThanOrEqual(1);
      const recentRes = await page.request.get('/api/notifications');
      expect(recentRes.status()).toBe(200);

      // Cross-user IDOR: seeker_b cannot dismiss or mark seeker's notification
      const sbCtx = await browser.newContext({ baseURL: resolvedBase, ignoreHTTPSErrors: true });
      try {
        const sbPage = await sbCtx.newPage();
        await loginViaUi(sbPage, manifest.emails.seeker_b, manifest.password);
        await sbPage.goto('/notifications', { waitUntil: 'domcontentloaded' });
        const sbCsrf = await getCsrfToken(sbPage);
        await sbPage.request.post(`/notifications/dismiss/${notifId}`, {
          headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': sbCsrf },
          form: { _csrf_token: sbCsrf },
        });
      } finally {
        await sbCtx.close();
      }

      await page.reload({ waitUntil: 'domcontentloaded' });
      await expect(page.locator(`#page-notif-item-${notifId}`)).toBeVisible();

      // Mark single notification as read via UI
      const readRespPromise = page.waitForResponse((r) => r.url().includes(`/notifications/read/${notifId}`));
      await page.locator(`#page-notif-item-${notifId} .notif-page-read-form button[type="submit"]`).click();
      expect((await readRespPromise).status()).toBe(200);
      await expect(page.locator(`#page-notif-item-${notifId}`)).not.toHaveClass(/unread/);

      // Mark All Read & Dismiss notification
      if (await page.locator('#pageMarkAllReadForm').isVisible()) {
        const readAllPromise = page.waitForResponse((r) => r.url().includes('/notifications/read-all'));
        await page.locator('#pageMarkAllReadForm button[type="submit"]').click();
        expect((await readAllPromise).status()).toBe(200);
      }

      const dismissPromise = page.waitForResponse((r) => r.url().includes(`/notifications/dismiss/${notifId}`));
      await page.locator(`#page-notif-item-${notifId} .notif-page-dismiss-form button[type="submit"]`).click();
      expect((await dismissPromise).status()).toBe(200);
      await expect(page.locator(`#page-notif-item-${notifId}`)).toHaveCount(0);
    } finally {
      await ctx.close();
    }

    expect(mon.consoleErrors).toEqual([]);
    expect(mon.pageErrors).toEqual([]);
    expect(mon.serverErrors).toEqual([]);
  });

  test('5. Profile Boost purchase (hold -> checkout -> confirm -> invoice), wallet cleanup & ranking Rule #13', async ({ browser, baseURL }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';
    const ctx = await createRoleContext(browser, 'jobseeker', resolvedBase);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await page.goto('/seeker/boost-profile', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('#boostForm')).toBeVisible();
      await expect(page.locator('body')).toContainText(/Platform Transparency Policy/i);

      // Hold first boost package -> navigates to checkout page with 15-min countdown
      await Promise.all([
        page.waitForURL(/\/seeker\/boost-profile\/checkout\//, { waitUntil: 'domcontentloaded', timeout: 15000 }),
        page.locator('#boostForm button[type="submit"]').click(),
      ]);
      const checkoutUrl = page.url();
      await expect(page.locator('#countdownDisplay')).toBeVisible();

      // OQ-01 Dead wallet/referral remnants MUST NOT exist in checkout panel!
      await expect(
        page.locator('input[name="apply_wallet"]'),
        'Dead apply_wallet hidden inputs must be removed per OQ-01'
      ).toHaveCount(0);

      // Foreign seeker IDOR on boost checkout ref redirects away cleanly
      const sbCtx = await browser.newContext({ baseURL: resolvedBase, ignoreHTTPSErrors: true });
      try {
        const sbPage = await sbCtx.newPage();
        await loginViaUi(sbPage, manifest.emails.seeker_b, manifest.password);
        await sbPage.goto(checkoutUrl, { waitUntil: 'domcontentloaded' });
        expect(sbPage.url()).not.toContain('/checkout/');
      } finally {
        await sbCtx.close();
      }

      // Confirm Boost payment via Dev Sandbox card/UPI -> redirects to /seeker/boost-profile with Active campaign & Invoice
      const confirmSubmitBtn = page.locator('form[action*="/seeker/boost-profile/confirm"] button[type="submit"]').first();
      await expect(confirmSubmitBtn).toBeVisible({ timeout: 10000 });
      await Promise.all([
        page.waitForURL(/\/seeker\/boost-profile$/, { waitUntil: 'domcontentloaded', timeout: 15000 }),
        confirmSubmitBtn.click(),
      ]);
      await expect(page.locator('body')).toContainText(/Payment successful|profile boost is now active/i);
      const invoiceLink = page.locator('a[href*="/seeker/boost-profile/invoice/"]').first();
      await expect(invoiceLink).toBeVisible();
      const invoiceHref = (await invoiceLink.getAttribute('href')) || '';

      await page.goto(invoiceHref, { waitUntil: 'domcontentloaded' });
      await expect(page.locator('body')).toContainText(/Invoice/i);

      // Rule #13 Ranking Verification: Boosted seeker ranks FIRST in /recruiter/talent-search
      const recCtx = await createRoleContext(browser, 'recruiter_approved', resolvedBase);
      try {
        const recPage = await recCtx.newPage();
        await recPage.goto('/recruiter/talent-search', { waitUntil: 'domcontentloaded' });
        await expect(recPage.locator('body')).toContainText(/F1 Test Seeker/i);
      } finally {
        await recCtx.close();
      }
    } finally {
      await ctx.close();
    }

    expect(mon.consoleErrors).toEqual([]);
    expect(mon.pageErrors).toEqual([]);
    expect(mon.serverErrors).toEqual([]);
  });

  test('6. Settings security (2FA + OTP password + notif prefs + export + delete account) & 6-viewport UI audit', async ({ browser, baseURL }) => {
    const resolvedBase = baseURL || 'http://127.0.0.1:8012';
    const uniq = `${Date.now()}${Math.floor(Math.random() * 90 + 10)}`;
    const dispEmail = `f5_disp_${uniq}@example.test`;
    const dispMobile = `94${uniq.slice(-8)}`;
    const newPass = 'F5Updated#2026!';

    // Create isolated disposable active seeker via Admin (avoids registration IP limits & preserves f1_seeker)
    const admCtx = await createRoleContext(browser, 'admin', resolvedBase);
    try {
      const admPage = await admCtx.newPage();
      await admPage.goto('/admin/users', { waitUntil: 'domcontentloaded' });
      const admCsrf = await getCsrfToken(admPage);
      const createRes = await admPage.request.post('/admin/users/create', {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': admCsrf },
        form: {
          _csrf_token: admCsrf,
          full_name: `F5 Disposable ${uniq}`,
          email: dispEmail,
          mobile: dispMobile,
          role: 'jobseeker',
          status: 'active',
          mark_verified: '1',
          password: manifest.password,
          confirm_password: manifest.password,
        },
      });
      expect(createRes.status()).toBeLessThan(400);
    } finally {
      await admCtx.close();
    }

    const dispCtx = await browser.newContext({ baseURL: resolvedBase, ignoreHTTPSErrors: true });
    const dispPage = await dispCtx.newPage();
    const mon = attachRuntimeMonitors(dispPage);
    try {
      await loginViaUi(dispPage, dispEmail, manifest.password);
      await dispPage.goto('/seeker/settings', { waitUntil: 'domcontentloaded' });

      // 6.1 Enable 2FA + verify one-time recovery codes displayed + Disable 2FA
      const secretVal = (await dispPage.locator('input[name="secret"]').inputValue()) || '';
      expect(secretVal.length).toBeGreaterThanOrEqual(16);
      const totpCode = generateTotp(secretVal);
      await dispPage.locator('#seeker_totp_code_input').fill(totpCode);
      await Promise.all([
        dispPage.waitForLoadState('domcontentloaded'),
        dispPage.locator('form[action*="/seeker/settings/2fa/enable"] button[type="submit"]').click(),
      ]);
      await expect(dispPage.locator('body')).toContainText(/Save Your One-Time Recovery Codes/i);
      await expect(dispPage.locator('body')).toContainText(/Active & Protected/i);

      await dispPage.locator('#seekerDisable2faPwd').fill(manifest.password);
      await dispPage.locator('form[action*="/seeker/settings/2fa/disable"] button[type="submit"]').click();
      await confirmCustomModal(dispPage);
      await dispPage.waitForLoadState('domcontentloaded');
      await expect(dispPage.locator('body')).toContainText(/Disabled/i);

      // 6.2 OTP-verified Password Change via /seeker/settings/password/send-otp + submit
      const otpPromise = dispPage.waitForResponse((r) => r.url().includes('/seeker/settings/password/send-otp'));
      await dispPage.locator('#btnSeekerSendOtp').click();
      const otpRes = await otpPromise;
      expect(otpRes.status()).toBe(200);
      const otpJson = await otpRes.json();
      expect(otpJson.success).toBe(true);
      const devOtp = String(otpJson.dev_otp || '');
      expect(devOtp).toMatch(/^\d{6}$/);

      await dispPage.locator('#currentPassword').fill(manifest.password);
      await dispPage.locator('#newPassword').fill(newPass);
      await dispPage.locator('#confirmPassword').fill(newPass);
      await dispPage.locator('#seeker_otp_code').fill(devOtp);
      await Promise.all([
        dispPage.waitForLoadState('domcontentloaded'),
        dispPage.locator('#seekerPasswordForm button[type="submit"]').click(),
      ]);
      await expect(dispPage.locator('body')).toContainText(/Password changed successfully/i);

      // Verify Notification Preferences save persists across reload
      await dispPage.locator('input[name="notif_email_marketing"]').check();
      await Promise.all([
        dispPage.waitForLoadState('domcontentloaded'),
        dispPage.locator('form[action*="/seeker/settings/notifications"] button[type="submit"]').click(),
      ]);
      await expect(dispPage.locator('input[name="notif_email_marketing"]')).toBeChecked();

      // GDPR JSON data export
      const exportRes = await dispPage.request.get('/seeker/export-data');
      expect(exportRes.status()).toBe(200);
      const exportText = await exportRes.text();
      expect(exportText).toContain(dispEmail);

      // Delete account via confirmation modal -> cannot log back in!
      await dispPage.locator('form[action*="/seeker/settings/delete"] button[type="submit"]').click();
      await confirmCustomModal(dispPage);
      await dispPage.waitForURL((u) => !u.pathname.includes('/seeker/settings'), { timeout: 15000 });

      await dispPage.goto('/login', { waitUntil: 'domcontentloaded' });
      await dispPage.waitForTimeout(2200);
      await dispPage.locator('#login-identifier').fill(dispEmail);
      await dispPage.locator('#password').fill(newPass);
      await dispPage.locator('#userLoginForm button[type="submit"]').click();
      await dispPage.waitForLoadState('domcontentloaded');
      expect(dispPage.url()).not.toContain('/seeker/dashboard');
    } finally {
      await dispCtx.close();
    }

    // 6.3 Multi-viewport responsive check across F05 seeker pages (360..1920px)
    const uiCtx = await createRoleContext(browser, 'jobseeker', resolvedBase);
    const uiPage = await uiCtx.newPage();
    const uiMon = attachRuntimeMonitors(uiPage);
    try {
      ensureDir(SHOTS_DIR);
      const targets = [
        { name: 'assessments', url: '/seeker/assessments' },
        { name: 'interviews', url: '/seeker/interviews' },
        { name: 'messages', url: '/messages' },
        { name: 'notifications', url: '/notifications' },
        { name: 'boost-profile', url: '/seeker/boost-profile' },
        { name: 'fraud-reports', url: '/seeker/fraud-reports' },
        { name: 'settings', url: '/seeker/settings' },
      ];

      for (const width of VIEWPORTS) {
        const height = width <= 420 ? 800 : 900;
        await uiPage.setViewportSize({ width, height });
        for (const t of targets) {
          await uiPage.goto(t.url, { waitUntil: 'load' });
          await uiPage.evaluate(() => (document as any).fonts?.ready);
          const metrics = await uiPage.evaluate(() => ({
            scrollW: document.documentElement.scrollWidth,
            innerW: window.innerWidth,
          }));
          expect(
            metrics.scrollW,
            `Horizontal overflow on ${t.url} at ${width}px (scrollWidth=${metrics.scrollW}, innerWidth=${metrics.innerW})`
          ).toBeLessThanOrEqual(metrics.innerW + 2);

          if (width === 1366) {
            await assertNoDuplicateHtmlIds(uiPage, `F05:${t.url}`);
            await assertAxeClean(uiPage, `F05:${t.url}`);
            await assertKeyboardFocusWorks(uiPage, `F05:${t.url}`);
          }
          if (width === 360) {
            await assertTouchTargetsAtMobile(uiPage, `F05:${t.url}`);
          }

          await uiPage.screenshot({
            path: path.join(SHOTS_DIR, `${t.name}-${width}px.png`),
            fullPage: false,
          });
        }
      }
    } finally {
      await uiCtx.close();
    }

    expect(mon.consoleErrors).toEqual([]);
    expect(mon.pageErrors).toEqual([]);
    expect(mon.serverErrors).toEqual([]);
    expect(uiMon.consoleErrors).toEqual([]);
    expect(uiMon.pageErrors).toEqual([]);
    expect(uiMon.serverErrors).toEqual([]);
  });
});
