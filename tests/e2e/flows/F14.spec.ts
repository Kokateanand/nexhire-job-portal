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
const SHOTS_DIR = path.join(ROOT_DIR, 'test-results', 'flows', 'F14', SHOT_PHASE);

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

async function navigatePjax(page: Page, targetPath: string): Promise<void> {
  const link = page.locator(`.sidebar a[href*="${targetPath}"], #dashboard-tab-content a[href*="${targetPath}"]`).first();
  if ((await link.count()) > 0) {
    await link.evaluate((el) => {
      (el as HTMLAnchorElement).click();
    });
  } else {
    await page.evaluate((href) => {
      const a = document.createElement('a');
      a.href = href;
      a.style.display = 'none';
      const sidebar = document.querySelector('.sidebar-nav') || document.body;
      sidebar.appendChild(a);
      a.click();
      a.remove();
    }, targetPath);
  }
  await page.waitForURL(new RegExp(targetPath.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')), { timeout: 12000 });
  await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});
  await page.waitForTimeout(250);
}

function cleanupF14EntitiesPhp(): void {
  runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();

foreach ([
    "DELETE FROM pages WHERE slug LIKE 'f14-%'",
    "DELETE FROM menus WHERE label LIKE 'F14 %' OR link_path LIKE '/f14-%'",
    "DELETE FROM blogs WHERE slug LIKE 'f14-%' OR title LIKE 'F14 %'",
    "DELETE FROM blog_categories WHERE slug LIKE 'f14-%' OR name LIKE 'F14 %'",
    "DELETE FROM faqs WHERE question LIKE 'F14 %'",
    "DELETE FROM faq_categories WHERE slug LIKE 'f14-%' OR name LIKE 'F14 %'",
    "DELETE FROM communities WHERE slug LIKE 'f14-%' OR name LIKE 'F14 %'",
    "DELETE FROM company_reviews WHERE title LIKE 'F14 %'",
    "DELETE FROM contact_messages WHERE subject LIKE 'F14 %' OR email LIKE 'f14_%'",
    "DELETE FROM chatbot_feedback WHERE user_message LIKE 'F14 %'",
    "DELETE FROM email_queue WHERE subject LIKE '%F14%' OR body_html LIKE '%F14 support team resolved%' OR to_email LIKE 'f14_%'",
    "DELETE FROM moderation_logs WHERE reason LIKE '%F14%' OR file_name LIKE 'f14_%'",
    "DELETE FROM notifications WHERE message LIKE '%F14 support team resolved%' OR user_id IN (SELECT id FROM users WHERE email LIKE 'f14_%')",
    "DELETE FROM activity_log WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f14_%')",
    "DELETE FROM users WHERE email LIKE 'f14_%'",
] as $sql) {
    try { $db->exec($sql); } catch (\\Throwable $e) {}
}

foreach (glob('public/uploads/blogs/f14_*') ?: [] as $f) {
    @unlink($f);
}

if (file_exists('app/Core/Cache.php')) {
    require_once 'app/Core/Cache.php';
    Cache::flush();
}
if (file_exists('app/Core/PageCache.php')) {
    require_once 'app/Core/PageCache.php';
    PageCache::purgeAll();
}
echo 'cleaned';
`);
}

function createTinyPngBuffer(): Buffer {
  // 2x2 valid RGBA PNG
  return Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAYAAABytg0kAAAAEklEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
    'base64'
  );
}

test.describe('Flow F14 — Admin CMS, Menus, Media, Communities, Reviews, Contact & Chatbot', () => {
  test.beforeAll(() => {
    cleanupF14EntitiesPhp();
  });

  test.afterAll(() => {
    cleanupF14EntitiesPhp();
  });

  test('1. CMS Pages live publish/draft/delete & Dynamic Menus PJAX tabs, modals, XSS URL guard & confirmModal (BUG-F14-03)', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(180000);
    const base = baseURL || 'http://localhost:8000';
    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    ctx.setDefaultTimeout(20000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await loginAdminUi(page);

      // 1.1 Warm /page/f14-custom-page 404 before publish, then create CMS Page via Admin UI
      const preRes = await ctx.request.get('/page/f14-custom-page');
      expect(preRes.status()).toBe(404);

      await page.goto('/admin/cms/pages', { waitUntil: 'domcontentloaded' });
      await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});
      await page.locator('a[href*="/admin/cms/pages/create"]').first().click();
      await page.waitForURL(/\/admin\/cms\/pages\/create/, { timeout: 10000 });

      await page.locator('#cmsPageTitle').fill('F14 Custom Policy Page');
      await page.locator('#cmsPageSlug').fill('f14-custom-page');
      await page.locator('#cmsPageSubtitle').fill('F14 live dynamic CMS policy subtitle');
      await page.locator('#cmsPageContent').fill('<h2>F14 Custom Heading</h2><p>Published dynamically on {site_name}.</p>');
      await selectDropdown(page.locator('#cmsPageStatus'), 'published');

      await Promise.all([
        page.waitForURL(/\/admin\/cms\/pages$/, { timeout: 12000 }),
        page.locator('form[action*="/admin/cms/pages/"] button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).toContainText('F14 Custom Policy Page');

      // Verify live public URL renders the published content immediately
      const guestCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      const guestPage = await guestCtx.newPage();
      try {
        await guestPage.goto('/page/f14-custom-page', { waitUntil: 'domcontentloaded' });
        await expect(guestPage.locator('body')).toContainText('F14 Custom Heading');

        // Toggle page to Draft -> live route must return 404 (cache invalidated)
        const toggleForm = page.locator('tr:has-text("F14 Custom Policy Page") form[action*="/admin/cms/pages/toggle/"]');
        await Promise.all([
          page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
          toggleForm.locator('button[type="submit"]').click(),
        ]);
        const draftRes = await guestCtx.request.get('/page/f14-custom-page');
        expect(draftRes.status()).toBe(404);
      } finally {
        await guestCtx.close();
      }

      // Delete CMS page cleanly via #nexhireConfirmModal
      const delForm = page.locator('tr:has-text("F14 Custom Policy Page") form[action*="/admin/cms/pages/delete/"]');
      await delForm.locator('button[type="submit"]').click();
      const confirmBtn = page.locator('#nexhireConfirmSubmitBtn').first();
      await expect(confirmBtn).toBeVisible({ timeout: 5000 });
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        confirmBtn.click(),
      ]);
      await page.waitForTimeout(250);

      // 1.2 Dynamic Navigation Menus over PJAX (BUG-F14-03)
      await navigatePjax(page, '/admin/menus');
      await expect(page.locator('h1')).toContainText('Navigation Menus Management');

      // Clicking "Footer - Seekers" tab after PJAX navigation MUST activate its panel (broken if DOMContentLoaded-only!)
      const footerTab = page.locator('.profile-tab[data-tab="public_footer_seekers"]');
      await footerTab.click();
      await page.waitForTimeout(200);
      await expect(page.locator('#tab-public_footer_seekers')).toBeVisible();

      // Switch back to Public Header
      await page.locator('.profile-tab[data-tab="public_header"]').click();
      await page.waitForTimeout(200);
      await expect(page.locator('#tab-public_header')).toBeVisible();

      // Open Add Menu Modal & verify ARIA + Escape close (BUG-F14-03)
      await page.locator('button[data-csp-click="openAddModal"]').click();
      const addMenuModal = page.locator('#addMenuModal');
      await expect(addMenuModal).toBeVisible();
      expect(await addMenuModal.getAttribute('role')).toBe('dialog');
      expect(await addMenuModal.getAttribute('aria-modal')).toBe('true');

      // Close via Escape
      await page.keyboard.press('Escape');
      await page.waitForTimeout(350);
      await expect(addMenuModal).toBeHidden();

      // Re-open & attempt dangerous javascript: URL -> MUST reject cleanly
      await page.locator('button[data-csp-click="openAddModal"]').click();
      await selectDropdown(page.locator('#add_menu_group'), 'public_header');
      await page.locator('#addMenuModal input[name="label"]').fill('F14 XSS Menu');
      await page.locator('#addMenuModal input[name="link_path"]').fill('javascript:alert(1)');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#addMenuModal button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).not.toContainText('F14 XSS Menu');

      // Create valid menu link & verify live public header renders it
      await page.locator('button[data-csp-click="openAddModal"]').click();
      await selectDropdown(page.locator('#add_menu_group'), 'public_header');
      await page.locator('#addMenuModal input[name="label"]').fill('F14 Header Guide');
      await page.locator('#addMenuModal input[name="link_path"]').fill('/f14-guide-link');
      await page.locator('#addMenuModal input[name="sort_order"]').fill('95');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#addMenuModal button[type="submit"]').click(),
      ]);
      await expect(page.locator('#tab-public_header')).toContainText('F14 Header Guide');

      const pubMenuCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      try {
        const p = await pubMenuCtx.newPage();
        await p.goto('/about', { waitUntil: 'domcontentloaded' });
        await expect(p.locator('#navbar')).toContainText('F14 Header Guide');
      } finally {
        await pubMenuCtx.close();
      }

      // Edit Menu Modal ARIA & update
      const editMenuBtn = page.locator('#tab-public_header tr:has-text("F14 Header Guide") button[data-csp-click="openEditModal"]');
      await editMenuBtn.click();
      const editMenuModal = page.locator('#editMenuModal');
      await expect(editMenuModal).toBeVisible();
      expect(await editMenuModal.getAttribute('role')).toBe('dialog');
      await page.locator('#edit_label').fill('F14 Header Guide Updated');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#editForm button[type="submit"]').click(),
      ]);
      await expect(page.locator('#tab-public_header')).toContainText('F14 Header Guide Updated');

      // Delete Menu item: MUST use styled confirm modal instead of native window.confirm()!
      let nativeDialogSeen = false;
      const onDialog = async (d: any) => {
        nativeDialogSeen = true;
        await d.accept();
      };
      page.on('dialog', onDialog);
      const delMenuBtn = page.locator('#tab-public_header tr:has-text("F14 Header Guide Updated") button[data-csp-click="confirmDelete"]');
      await delMenuBtn.click();
      const modConfirm = page.locator('#nexhireConfirmSubmitBtn').first();
      await expect(modConfirm).toBeVisible({ timeout: 5000 });
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        modConfirm.click(),
      ]);
      page.off('dialog', onDialog);
      expect(nativeDialogSeen, 'menus.php must not use native browser confirm()').toBe(false);
      await expect(page.locator('#tab-public_header')).not.toContainText('F14 Header Guide Updated');

      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });

  test('2. Blogs & Categories CRUD, FAQs repeat-PJAX guard (BUG-F14-02), Quill PJAX load & live public visibility', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(180000);
    const base = baseURL || 'http://localhost:8000';
    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    ctx.setDefaultTimeout(20000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await loginAdminUi(page);

      // 2.1 Blog Category Create
      await page.goto('/admin/cms/blogs/categories', { waitUntil: 'domcontentloaded' });
      await page.locator('#blogCategoryName').fill('F14 Career Insights');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('form[action*="/admin/cms/blogs/categories/add"] button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).toContainText('F14 Career Insights');

      // 2.2 Navigate via PJAX to /admin/cms/blogs -> /admin/cms/blogs/create -> verify Quill initializes & publish blog
      await navigatePjax(page, '/admin/cms/blogs');
      await page.locator('a[href*="/admin/cms/blogs/create"]').first().click();
      await page.waitForURL(/\/admin\/cms\/blogs\/create/, { timeout: 12000 });
      await page.locator('#blogEditor .ql-editor').waitFor({ state: 'visible', timeout: 12000 });

      await page.locator('#titleInput').fill('F14 Automated CMS Blog Post');
      await page.locator('#blogEditor .ql-editor').fill('This detailed F14 career insight verifies Quill rich-text submission over PJAX.');
      await page.locator('#excerptInput').fill('F14 excerpt summary.');
      await selectDropdown(page.locator('#statusSelect'), 'published');
      const f14CatVal = await page.locator('#categorySelect option:has-text("F14 Career Insights")').getAttribute('value');
      if (f14CatVal) await selectDropdown(page.locator('#categorySelect'), f14CatVal);

      await Promise.all([
        page.waitForURL(/\/admin\/cms\/blogs$/, { timeout: 15000 }),
        page.locator('#blogEditorForm button[type="submit"]').first().click(),
      ]);
      await expect(page.locator('body')).toContainText('F14 Automated CMS Blog Post');

      // Verify live public /blogs & /blogs/{slug}
      const guestCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      try {
        const gp = await guestCtx.newPage();
        await gp.goto('/blogs', { waitUntil: 'domcontentloaded' });
        await expect(gp.locator('body')).toContainText('F14 Automated CMS Blog Post');
        await gp.goto('/blogs/f14-automated-cms-blog-post', { waitUntil: 'domcontentloaded' });
        await expect(gp.locator('body')).toContainText('Quill rich-text submission');
      } finally {
        await guestCtx.close();
      }

      // 2.3 FAQ Category & FAQ Create + Duplicate FAQ Guard + Repeat PJAX Load (const activeQuills SyntaxError!)
      await page.goto('/admin/cms/faqs/categories', { waitUntil: 'domcontentloaded' });
      await page.locator('#faqCategoryName').fill('F14 Help Topic');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('form[action*="/admin/cms/faqs/categories/add"] button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).toContainText('F14 Help Topic');

      await navigatePjax(page, '/admin/cms/faqs');
      await page.locator('a[href*="/admin/cms/faqs/create"]').first().click();
      await page.waitForURL(/\/admin\/cms\/faqs\/create/, { timeout: 12000 });
      await page.locator('#faqEditor .ql-editor').waitFor({ state: 'visible', timeout: 12000 });

      await page.locator('#faqQuestionInput').fill('F14 How does automated FAQ caching work?');
      await page.locator('#faqEditor .ql-editor').fill('FAQ edits flush homepage and public FAQ caches immediately.');
      const f14FaqCatVal = await page.locator('#faqCategorySelect option:has-text("F14 Help Topic")').getAttribute('value');
      if (f14FaqCatVal) await selectDropdown(page.locator('#faqCategorySelect'), f14FaqCatVal);

      await Promise.all([
        page.waitForURL(/\/admin\/cms\/faqs$/, { timeout: 12000 }),
        page.locator('#faqForm button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).toContainText('F14 How does automated FAQ caching work?');

      // Test Repeat PJAX Visit to /admin/cms/faqs (catches `const activeQuills` redeclaration SyntaxError!)
      await navigatePjax(page, '/admin/dashboard');
      await navigatePjax(page, '/admin/cms/faqs');
      expect(mon.pageErrors, 'Repeat PJAX navigation to /admin/cms/faqs must throw zero JS errors').toEqual([]);

      // Test inline Edit FAQ Quill initialization on /admin/cms/faqs
      const f14FaqRow = page.locator('.faq-row:has-text("F14 How does automated FAQ caching work?")');
      await f14FaqRow.locator('button[data-csp-click="toggleFaqEdit"]').first().click();
      const editForm = f14FaqRow.locator('form[action*="/admin/cms/faqs/update/"]');
      await expect(editForm).toBeVisible();
      await editForm.locator('.ql-editor').fill('Updated F14 FAQ answer verified.');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        editForm.locator('button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).toContainText('Updated F14 FAQ answer verified.');

      // Duplicate FAQ submission must reject gracefully (flash error, no 500)
      await page.goto('/admin/cms/faqs/create', { waitUntil: 'domcontentloaded' });
      await page.locator('#faqEditor .ql-editor').waitFor({ state: 'visible', timeout: 12000 });
      await page.locator('#faqQuestionInput').fill('F14 How does automated FAQ caching work?');
      await page.locator('#faqEditor .ql-editor').fill('Duplicate FAQ test.');
      if (f14FaqCatVal) await selectDropdown(page.locator('#faqCategorySelect'), f14FaqCatVal);
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('#faqForm button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).toContainText('already exists');

      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });

  test('3. Media upload/delete/repeat-PJAX (BUG-F14-05), Communities dup guard & modal (BUG-F14-01/04), Reviews approve & PageCache flush', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(180000);
    const base = baseURL || 'http://localhost:8000';

    // Seed an active company + pending review for Reviews Moderation & PageCache invalidation test
    const seedInfo = JSON.parse(
      runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();

$comp = $db->query("SELECT id, slug, name FROM companies WHERE status = 'active' AND is_active = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$seeker = $db->query("SELECT id FROM users WHERE email = " . $db->quote(${JSON.stringify(manifest.emails.seeker)}) . " LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$db->prepare("INSERT INTO company_reviews (company_id, user_id, overall_rating, culture_rating, salary_rating, wlb_rating, title, pros, cons, designation, employment_type, is_anonymous, status, created_at) VALUES (?, ?, 5, 5, 4, 5, 'F14 Verified Review Title', 'Great engineering culture for F14 check', 'None noted', 'QA Lead', 'full_time', 0, 'pending', NOW())")
   ->execute([(int)$comp['id'], (int)$seeker['id']]);
echo json_encode(['companyId' => (int)$comp['id'], 'companySlug' => $comp['slug'], 'companyName' => $comp['name'], 'reviewId' => (int)$db->lastInsertId()]);
`)
    );

    // 3.1 Warm /companies/{slug} PageCache BEFORE approving the review
    const warmCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    try {
      const wp = await warmCtx.newPage();
      await wp.goto(`/companies/${seedInfo.companySlug}`, { waitUntil: 'domcontentloaded' });
      await expect(wp.locator('body')).not.toContainText('F14 Verified Review Title');
    } finally {
      await warmCtx.close();
    }

    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    ctx.setDefaultTimeout(20000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await loginAdminUi(page);

      // 3.2 Media Library upload, details modal ARIA/Escape, moderate delete & Repeat PJAX check (BUG-F14-05)
      await navigatePjax(page, '/admin/media');
      await expect(page.locator('h1')).toContainText('Media Library');

      await selectDropdown(page.locator('select[name="upload_folder"]'), 'blogs');
      await page.locator('#mediaUploadFileInput').setInputFiles({
        name: 'f14_sample_banner.png',
        mimeType: 'image/png',
        buffer: createTinyPngBuffer(),
      });
      await Promise.all([
        page.waitForResponse((r) => r.url().includes('/admin/media/upload') && r.request().method() === 'POST'),
        page.locator('form[action*="/admin/media/upload"] button[type="submit"]').click(),
      ]);
      await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});
      await page.waitForTimeout(200);
      expect(await page.locator('tr.media-row').count()).toBeGreaterThan(0);

      // Open #mediaDetailsModal on uploaded file, check ARIA & Escape
      const detailBtn = page.locator('tr.media-row button[data-csp-click="openDetailsModal"]').first();
      await expect(detailBtn).toBeVisible();
      await detailBtn.click();
      const detailsModal = page.locator('#mediaDetailsModal');
      await expect(detailsModal).toBeVisible();
      expect(await detailsModal.getAttribute('role')).toBe('dialog');
      expect(await detailsModal.getAttribute('aria-modal')).toBe('true');
      await page.keyboard.press('Escape');
      await page.waitForTimeout(200);
      await expect(detailsModal).toBeHidden();

      // Re-open latest uploaded file & delete via moderation form (F14 Policy Check -> moderation_logs)
      await page.locator('tr.media-row button[data-csp-click="openDetailsModal"]').first().click();
      await expect(detailsModal).toBeVisible();
      await selectDropdown(page.locator('#deleteReasonSelect'), 'custom');
      await page.locator('#deleteReasonText').fill('F14 Automated Media Policy Delete');
      await detailsModal.locator('form[action*="/admin/media/delete"] button[type="submit"]').click();
      const confirmMediaBtn = page.locator('#nexhireConfirmSubmitBtn').first();
      await expect(confirmMediaBtn).toBeVisible({ timeout: 5000 });
      await Promise.all([
        page.waitForResponse((r) => r.url().includes('/admin/media/delete') && r.request().method() === 'POST'),
        confirmMediaBtn.click(),
      ]);
      await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});

      // Navigate away and back via PJAX -> catches top-level `let currentStudioRawFile` SyntaxError!
      await navigatePjax(page, '/admin/dashboard');
      await navigatePjax(page, '/admin/media');
      expect(mon.pageErrors, 'Repeat PJAX navigation to /admin/media must throw zero JS errors').toEqual([]);

      // 3.3 Communities Create + Duplicate Slug Guard (no 500!) + Edit Modal ARIA/Escape
      await navigatePjax(page, '/admin/communities');
      await page.locator('#addCommName').fill('F14 Engineering Guild');
      await page.locator('#addCommDesc').fill('F14 automated community description');
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        page.locator('form[action*="/admin/communities/add"] button[type="submit"]').click(),
      ]);
      await expect(page.locator('#communities-list-container')).toContainText('F14 Engineering Guild');

      // Submitting duplicate community name MUST fail gracefully (flash error, NEVER 500!)
      await page.locator('#addCommName').fill('F14 Engineering Guild');
      const [dupResp] = await Promise.all([
        page.waitForResponse((r) => r.url().includes('/admin/communities/add') && r.request().method() === 'POST'),
        page.locator('form[action*="/admin/communities/add"] button[type="submit"]').click(),
      ]);
      expect(dupResp.status(), 'Duplicate community add must not return HTTP 500').toBeLessThan(500);
      await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});
      await expect(page.locator('body')).toContainText(/already exists|duplicate/i);

      // Edit community modal ARIA/Escape
      const commCard = page.locator('.community-item-card:has-text("F14 Engineering Guild")');
      await commCard.locator('button[data-csp-click="openEditCommunityModal"]').click();
      const editCommModal = page.locator('#editCommunityModal');
      await expect(editCommModal).toBeVisible();
      expect(await editCommModal.getAttribute('role')).toBe('dialog');
      expect(await editCommModal.getAttribute('aria-modal')).toBe('true');
      await page.keyboard.press('Escape');
      await page.waitForTimeout(350);
      await expect(editCommModal).toBeHidden();

      // Verify live /communities shows F14 Engineering Guild
      const commGuest = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      try {
        const cp = await commGuest.newPage();
        await cp.goto('/communities', { waitUntil: 'domcontentloaded' });
        await expect(cp.locator('body')).toContainText('F14 Engineering Guild');
      } finally {
        await commGuest.close();
      }

      // 3.4 Approve Company Review -> live /companies/{slug} PageCache MUST be flushed immediately (BUG-F14-01)
      await page.goto('/admin/reviews?status=pending', { waitUntil: 'domcontentloaded' });
      const approveForm = page.locator(`form[action*="/admin/reviews/approve/${seedInfo.reviewId}"]`);
      await expect(approveForm).toBeVisible();
      await Promise.all([
        page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {}),
        approveForm.locator('button[type="submit"]').click(),
      ]);
      await expect(page.locator('body')).toContainText('approved');

      const postApproveCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      try {
        const cp = await postApproveCtx.newPage();
        await cp.goto(`/companies/${seedInfo.companySlug}`, { waitUntil: 'domcontentloaded' });
        await expect(cp.locator('body')).toContainText('F14 Verified Review Title');
      } finally {
        await postApproveCtx.close();
      }

      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });

  test('4. Contact Messages reply/notification (#messageModal), Chatbot Feedback (#transcriptModal), Messages Monitor, CSRF 419 & RBAC', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(180000);
    const base = baseURL || 'http://localhost:8000';

    // Seed an inquiry tied to seeker account + chatbot feedback entry + scoped admin roles
    const seeded = JSON.parse(
      runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();
$db->prepare("INSERT INTO contact_messages (name, email, subject, message, status, ticket_type, priority, ip_address, created_at) VALUES ('F14 Seeker Support', ?, 'F14 Support Subject', 'Please verify contact ticket reply delivery.', 'new', 'ticket', 'high', '127.0.0.1', NOW())")
   ->execute([${JSON.stringify(manifest.emails.seeker)}]);
$msgId = (int)$db->lastInsertId();

$db->prepare("INSERT INTO chatbot_feedback (user_id, role, user_message, bot_reply, rating, ip_address, created_at) VALUES (NULL, 'guest', 'F14 Chatbot question?', 'F14 Automated assistant reply text.', 'like', '127.0.0.1', NOW())")
   ->execute();
$fbId = (int)$db->lastInsertId();

require_once 'app/Core/Crypto.php';
require_once 'app/Core/TwoFactorService.php';
$encSecret = TwoFactorService::encryptSecret(${JSON.stringify(manifest.admin_totp)});
$pwHash = password_hash(${JSON.stringify(manifest.password)}, PASSWORD_DEFAULT);
foreach ([
    ['f14_sup_admin@test.local', 'support_admin', 'F14 Support SubAdmin'],
    ['f14_mod_admin@test.local', 'moderator', 'F14 Mod SubAdmin'],
    ['f14_fin_admin@test.local', 'finance_admin', 'F14 Fin SubAdmin'],
] as $row) {
    $db->prepare("DELETE FROM users WHERE email = ?")->execute([$row[0]]);
    $db->prepare("INSERT INTO users (email, password_hash, role, admin_tier, full_name, status, email_verified, two_factor_enabled, two_factor_secret, created_at) VALUES (?, ?, 'admin', ?, ?, 'active', 1, 1, ?, NOW())")
       ->execute([$row[0], $pwHash, $row[1], $row[2], $encSecret]);
}
echo json_encode(['msgId' => $msgId, 'fbId' => $fbId]);
`)
    );

    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    ctx.setDefaultTimeout(20000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await loginAdminUi(page);

      // 4.1 Contact Messages #messageModal ARIA/Escape & AJAX Reply
      await navigatePjax(page, '/admin/contact-messages');
      const row = page.locator(`#ticket-row-${seeded.msgId}`);
      await expect(row).toBeVisible();
      await row.locator('button[data-csp-click="showMessageFromBtn"]').click();
      const messageModal = page.locator('#messageModal');
      await expect(messageModal).toBeVisible();
      expect(await messageModal.getAttribute('role')).toBe('dialog');
      expect(await messageModal.getAttribute('aria-modal')).toBe('true');

      await selectDropdown(page.locator('#modalStatus'), 'resolved');
      await page.locator('#adminReply').fill('F14 support team resolved your inquiry.');
      await page.locator('#resolutionNotes').fill('F14 Verified end-to-end');
      await Promise.all([
        page.waitForResponse((r) => r.url().includes('/admin/contact-messages/reply') && r.request().method() === 'POST'),
        page.locator('#modalReplyForm button[type="submit"]').click(),
      ]);
      await page.waitForTimeout(300);
      await expect(row).toContainText('Resolved');

      // Verify queued email & in-app notification for registered seeker (single send)
      const notifyCounts = JSON.parse(
        runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();
$eq = (int)$db->query("SELECT COUNT(*) FROM email_queue WHERE to_email = " . $db->quote(${JSON.stringify(manifest.emails.seeker)}) . " AND body_html LIKE '%F14 support team resolved%'")->fetchColumn();
$nf = (int)$db->query("SELECT COUNT(*) FROM notifications WHERE type = 'support_reply' AND message LIKE '%F14 support team resolved%'")->fetchColumn();
echo json_encode(['eq' => $eq, 'nf' => $nf]);
`)
      );
      expect(notifyCounts.eq).toBe(1);
      expect(notifyCounts.nf).toBe(1);

      // 4.2 Chatbot Feedback #transcriptModal ARIA/Escape & Delete
      await navigatePjax(page, '/admin/chatbot-feedback');
      const fbRow = page.locator('tr:has-text("F14 Chatbot question?")');
      await expect(fbRow).toBeVisible();
      await fbRow.locator('.js-view-chat-btn').click();
      const transcriptModal = page.locator('#transcriptModal');
      await expect(transcriptModal).toBeVisible();
      expect(await transcriptModal.getAttribute('role')).toBe('dialog');
      expect(await transcriptModal.getAttribute('aria-modal')).toBe('true');
      await page.keyboard.press('Escape');
      await page.waitForTimeout(200);
      await expect(transcriptModal).toBeHidden();

      // 4.3 Messages Monitor loads cleanly
      await navigatePjax(page, '/admin/messages-monitor');
      await expect(page.locator('#messagesMonitorCard')).toBeVisible();

      // 4.4 CSRF 419 check on Admin CMS POST
      const badCsrfRes = await ctx.request.post('/admin/communities/add', {
        form: { _csrf_token: 'invalid-token', name: 'F14 Should Fail CSRF' },
      });
      expect(badCsrfRes.status()).toBe(419);

      // 4.5 Scoped Sub-Admin & Non-Admin RBAC Checks
      // finance_admin MUST be blocked from /admin/cms/blogs, /admin/menus, /admin/media, /admin/reviews, /admin/contact-messages
      const finCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      const finPage = await finCtx.newPage();
      try {
        await loginAdminUi(finPage, 'f14_fin_admin@test.local', manifest.password, manifest.admin_totp);
        for (const p of ['/admin/cms/blogs', '/admin/menus', '/admin/media', '/admin/reviews', '/admin/contact-messages']) {
          const r = await finCtx.request.get(p, { maxRedirects: 0 });
          expect([302, 403]).toContain(r.status());
        }
      } finally {
        await finCtx.close();
      }

      // support_admin CAN access /admin/contact-messages & /admin/chatbot-feedback, blocked from /admin/cms/blogs & /admin/media
      const supCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      const supPage = await supCtx.newPage();
      try {
        await loginAdminUi(supPage, 'f14_sup_admin@test.local', manifest.password, manifest.admin_totp);
        for (const p of ['/admin/contact-messages', '/admin/chatbot-feedback']) {
          const r = await supCtx.request.get(p, { maxRedirects: 0 });
          expect(r.status()).toBe(200);
        }
        for (const p of ['/admin/cms/blogs', '/admin/media']) {
          const r = await supCtx.request.get(p, { maxRedirects: 0 });
          expect([302, 403]).toContain(r.status());
        }
      } finally {
        await supCtx.close();
      }

      // moderator CAN access /admin/reviews, blocked from /admin/cms/blogs & /admin/media
      const modCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      const modPage = await modCtx.newPage();
      try {
        await loginAdminUi(modPage, 'f14_mod_admin@test.local', manifest.password, manifest.admin_totp);
        const revRes = await modCtx.request.get('/admin/reviews', { maxRedirects: 0 });
        expect(revRes.status()).toBe(200);
        for (const p of ['/admin/cms/blogs', '/admin/media']) {
          const r = await modCtx.request.get(p, { maxRedirects: 0 });
          expect([302, 403]).toContain(r.status());
        }
      } finally {
        await modCtx.close();
      }

      // Seeker blocked from all F14 admin routes
      const seekCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      const seekPage = await seekCtx.newPage();
      try {
        await loginStandardUserUi(seekPage, manifest.emails.seeker, manifest.password);
        for (const p of ['/admin/cms/pages', '/admin/menus', '/admin/media', '/admin/reviews', '/admin/contact-messages']) {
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
        { key: 'admin_menus', path: '/admin/menus' },
        { key: 'admin_media', path: '/admin/media' },
        { key: 'admin_communities', path: '/admin/communities' },
        { key: 'admin_cms_faqs', path: '/admin/cms/faqs' },
        { key: 'admin_contact_messages', path: '/admin/contact-messages' },
      ];

      const collectedFailures: string[] = [];

      for (const s of screens) {
        for (const w of VIEWPORTS) {
          const h = w <= 390 ? 844 : w === 768 ? 1024 : 900;
          await page.setViewportSize({ width: w, height: h });
          await page.goto(s.path, { waitUntil: 'domcontentloaded' });
          await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});
          await page.waitForTimeout(150);

          await page.screenshot({ path: path.join(SHOTS_DIR, `${s.key}_${w}.png`), fullPage: false });

          try {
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
          } catch (err: any) {
            collectedFailures.push(`[${s.key}@${w}] ${err?.message || String(err)}`);
          }
        }
      }

      // Also verify the other 5 F14 views load cleanly with zero console/page/5xx errors + zero dup IDs
      await page.setViewportSize({ width: 1366, height: 900 });
      for (const extraPath of ['/admin/cms/pages', '/admin/cms/blogs', '/admin/reviews', '/admin/chatbot-feedback', '/admin/messages-monitor']) {
        await page.goto(extraPath, { waitUntil: 'domcontentloaded' });
        await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});
        await assertNoDuplicateHtmlIds(page, extraPath);
      }

      expect(collectedFailures, 'Responsive/Axe/Touch/DupID failures across F14 screens').toEqual([]);
      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });
});
