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
const SHOTS_DIR = path.join(ROOT_DIR, 'test-results', 'flows', 'F15', SHOT_PHASE);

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
  if ((await customWrap.count()) > 0 && (await customWrap.isVisible())) {
    await customWrap.locator('.custom-dropdown-btn').click();
    await customWrap.locator(`.custom-dropdown-item[data-value="${value}"]`).click();
  } else {
    await selectLoc.selectOption(value);
  }
}

interface BaselineSnapshot {
  publicTxtFiles: string[];
  indexNowKey: string;
  sitemapMode: string;
  robotsContent: string;
  orgSchemaEnabled: number;
  aboutPageMeta: {
    id?: number;
    seo_title?: string;
    meta_description?: string;
    meta_robots?: string;
    focus_keyword?: string;
  } | null;
}

let baselineSnap: BaselineSnapshot = {
  publicTxtFiles: [],
  indexNowKey: '',
  sitemapMode: 'master',
  robotsContent: '',
  orgSchemaEnabled: 1,
  aboutPageMeta: null,
};

function snapshotAndCleanBaseline(): void {
  const publicTxtFiles = fs.readdirSync(path.join(ROOT_DIR, 'public')).filter((f) => /^[a-f0-9]{32}\.txt$/i.test(f));
  const data = JSON.parse(
    runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();

foreach ([
    "DELETE FROM redirects WHERE source_url LIKE '/f15-%'",
    "DELETE FROM seo_404_logs WHERE url LIKE '/f15-%'",
    "DELETE FROM seo_keywords WHERE keyword LIKE 'f15 %' OR keyword LIKE 'F15 %'",
    "DELETE FROM seo_competitors WHERE domain_name LIKE 'f15-%'",
    "DELETE FROM seo_indexing_queue WHERE url LIKE '%f15-%'",
] as $sql) {
    try { $db->exec($sql); } catch (\\Throwable $e) {}
}

$get = static function(string $k, string $def = '') use ($db): string {
    $st = $db->prepare("SELECT setting_value FROM site_settings WHERE setting_key = ? LIMIT 1");
    $st->execute([$k]);
    $v = $st->fetchColumn();
    return $v === false ? $def : (string)$v;
};
$orgEnabled = (int)($db->query("SELECT is_enabled FROM seo_schema_settings WHERE schema_type = 'organization' LIMIT 1")->fetchColumn() ?: 1);
$aboutRow = $db->query("SELECT id, seo_title, meta_description, meta_robots, focus_keyword FROM seo_page_metadata WHERE page_url = '/about' LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: null;

echo json_encode([
    'indexNowKey' => $get('seo_indexnow_key', ''),
    'sitemapMode' => $get('sitemap_mode', 'master'),
    'robotsContent' => $get('robots_txt_content', ''),
    'orgSchemaEnabled' => $orgEnabled,
    'aboutPageMeta' => $aboutRow,
]);
`)
  );
  baselineSnap = {
    publicTxtFiles,
    ...data,
  };
}

function restoreF15Baseline(): void {
  // Remove any F15-created IndexNow verification files or stray static SEO outputs in public/
  const publicDir = path.join(ROOT_DIR, 'public');
  for (const f of fs.readdirSync(publicDir)) {
    if (/^[a-f0-9]{32}\.txt$/i.test(f) && !baselineSnap.publicTxtFiles.includes(f)) {
      fs.rmSync(path.join(publicDir, f), { force: true });
    }
  }
  for (const staticSeo of ['llms.txt', 'robots.txt', 'sitemap.xml']) {
    const p = path.join(publicDir, staticSeo);
    if (fs.existsSync(p)) fs.rmSync(p, { force: true });
  }
  const wkLlms = path.join(publicDir, '.well-known', 'llms.txt');
  if (fs.existsSync(wkLlms)) fs.rmSync(wkLlms, { force: true });

  runTestingPhp(`
require_once 'app/Config/constants.php';
require_once 'app/Config/database.php';
$db = getDB();

foreach ([
    "DELETE FROM redirects WHERE source_url LIKE '/f15-%'",
    "DELETE FROM seo_404_logs WHERE url LIKE '/f15-%'",
    "DELETE FROM seo_keywords WHERE keyword LIKE 'f15 %' OR keyword LIKE 'F15 %'",
    "DELETE FROM seo_competitors WHERE domain_name LIKE 'f15-%'",
    "DELETE FROM seo_indexing_queue WHERE url LIKE '%f15-%'",
    "DELETE FROM seo_page_metadata WHERE page_url = '/f15-temp-meta'",
] as $sql) {
    try { $db->exec($sql); } catch (\\Throwable $e) {}
}

$up = $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES (?, ?, 'seo', 'text') ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
$up->execute(['sitemap_mode', ${JSON.stringify(baselineSnap.sitemapMode)}]);
$up->execute(['robots_txt_content', ${JSON.stringify(baselineSnap.robotsContent)}]);
$up->execute(['seo_indexnow_key', ${JSON.stringify(baselineSnap.indexNowKey)}]);
$up->execute(['robots_allow_gptbot', '1']);
foreach (['pages', 'tools', 'jobs', 'companies', 'categories', 'blogs', 'communities', 'interviews'] as $mod) {
    $up->execute(['sitemap_include_' . $mod, '1']);
}
$db->prepare("UPDATE seo_schema_settings SET is_enabled = ? WHERE schema_type = 'organization'")->execute([${baselineSnap.orgSchemaEnabled}]);

$about = json_decode(${JSON.stringify(JSON.stringify(baselineSnap.aboutPageMeta))}, true);
if ($about && isset($about['id'])) {
    $db->prepare("UPDATE seo_page_metadata SET seo_title = ?, meta_description = ?, meta_robots = ?, focus_keyword = ? WHERE id = ?")
       ->execute([$about['seo_title'] ?? null, $about['meta_description'] ?? null, $about['meta_robots'] ?? 'index, follow', $about['focus_keyword'] ?? null, (int)$about['id']]);
}

if (file_exists('app/Core/Cache.php')) {
    require_once 'app/Core/Cache.php';
    Cache::flush();
}
if (file_exists('app/Core/PageCache.php')) {
    require_once 'app/Core/PageCache.php';
    PageCache::purgeAll();
}
echo 'restored';
`);
}

test.describe('Flow F15 — Admin SEO Suite (/admin/seo/*, /admin/seo, /admin/seo/report)', () => {
  test.beforeAll(() => {
    snapshotAndCleanBaseline();
  });

  test.afterAll(() => {
    restoreF15Baseline();
  });

  test('1. SEO Dashboard, Legacy Report repeat-PJAX, Page SEO Editor & Schema live public effect (BUG-F15-01/02/03)', async ({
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

      // 1.1 Dashboard .grid-7 alignment check
      await navigatePjax(page, '/admin/seo/dashboard');
      await expect(page.locator('h1')).toContainText(/SEO & Indexing Management/i);
      const grid7ColCount = await page.evaluate(() => {
        const el = document.querySelector('.grid.grid-7');
        if (!el) return 0;
        const tpl = getComputedStyle(el).gridTemplateColumns || '';
        return tpl.trim().split(/\s+/).filter(Boolean).length;
      });
      expect(grid7ColCount, '.grid-7 must render multi-column layout on desktop 1280px').toBeGreaterThanOrEqual(4);

      // 1.2 Repeat-PJAX load on /admin/seo/report must throw ZERO SyntaxError
      await navigatePjax(page, '/admin/seo/report');
      await expect(page.locator('h1')).toContainText(/SEO|Search Engine|Indexing/i);
      await navigatePjax(page, '/admin/seo/dashboard');
      await navigatePjax(page, '/admin/seo/report');
      expect(mon.pageErrors).toEqual([]);

      // 1.3 Legacy /admin/seo alias must route cleanly to SEO Dashboard over PJAX
      await navigatePjax(page, '/admin/seo');
      await expect(page.locator('h1')).toContainText(/SEO & Indexing Management/i);

      // 1.4 Page SEO Manager -> auto-scan -> edit /about -> SERP counter on PJAX -> live public verification + noindex sitemap exclusion
      await navigatePjax(page, '/admin/seo/pages');
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('form[action*="/admin/seo/pages/scan"] button[type="submit"]').click(),
      ]);

      const aboutEditHref = await page
        .locator('tr', { hasText: '/about' })
        .locator('a[href*="/admin/seo/pages/edit"]')
        .first()
        .getAttribute('href');
      expect(aboutEditHref).toBeTruthy();

      // Load /admin/seo/pages/edit via PJAX to verify SERP counter initializes immediately
      const aboutPath = new URL(aboutEditHref!, base).pathname + new URL(aboutEditHref!, base).search;
      await navigatePjax(page, aboutPath);
      const titleLenText = (await page.locator('#titleLen').innerText()).trim();
      expect(Number(titleLenText)).toBeGreaterThan(0);

      const newTitle = 'F15 Custom About Title Verified';
      const newDesc = 'F15 verified custom meta description for live about page verification across NexHire.';
      await page.locator('#inputSeoTitle').fill(newTitle);
      await page.locator('#inputMetaDesc').fill(newDesc);
      await selectDropdown(page.locator('#inputMetaRobots'), 'noindex, nofollow');
      await Promise.all([
        page.waitForURL(/\/admin\/seo\/pages/, { timeout: 12000 }),
        page.locator('#seoEditForm button[type="submit"]').click(),
      ]);

      // Verify anonymous public /about reflects edited title/description/robots AND /sitemap.xml omits /about
      const anonCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      try {
        const pubRes = await anonCtx.request.get('/about');
        expect(pubRes.status()).toBe(200);
        const pubHtml = await pubRes.text();
        expect(pubHtml).toContain(newTitle);
        expect(pubHtml).toContain(newDesc);
        expect(pubHtml).toMatch(/<meta[^>]+name="robots"[^>]+content="noindex, nofollow"/i);

        const smRes = await anonCtx.request.get('/sitemap.xml');
        expect(smRes.status()).toBe(200);
        const smXml = await smRes.text();
        expect(smXml).not.toContain('>/about</loc>');
      } finally {
        await anonCtx.close();
      }

      // Restore /about to index, follow so sitemap restores cleanly
      await page.goto(aboutPath, { waitUntil: 'domcontentloaded' });
      await selectDropdown(page.locator('#inputMetaRobots'), 'index, follow');
      if (baselineSnap.aboutPageMeta?.seo_title) {
        await page.locator('#inputSeoTitle').fill(baselineSnap.aboutPageMeta.seo_title);
      }
      if (baselineSnap.aboutPageMeta?.meta_description) {
        await page.locator('#inputMetaDesc').fill(baselineSnap.aboutPageMeta.meta_description);
      }
      await Promise.all([
        page.waitForURL(/\/admin\/seo\/pages/, { timeout: 12000, waitUntil: 'domcontentloaded' }),
        page.locator('#seoEditForm button[type="submit"]').click(),
      ]);

      // 1.5 Schema toggle: disable Organization -> verify omitted on public / -> re-enable -> verify present
      await navigatePjax(page, '/admin/seo/schema');
      const orgDisableForm = page.locator('form[action*="/admin/seo/schema/save"]').filter({
        has: page.locator('input[name="schema_type"][value="organization"]'),
      });
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        orgDisableForm.locator('button[type="submit"]').click(),
      ]);

      const anonSchemaCtx1 = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      try {
        const homeHtml1 = await (await anonSchemaCtx1.request.get('/')).text();
        expect(homeHtml1).not.toContain('"@type": "Organization"');
      } finally {
        await anonSchemaCtx1.close();
      }

      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page
          .locator('form[action*="/admin/seo/schema/save"]')
          .filter({ has: page.locator('input[name="schema_type"][value="organization"]') })
          .locator('button[type="submit"]')
          .click(),
      ]);

      const anonSchemaCtx2 = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      try {
        const homeHtml2 = await (await anonSchemaCtx2.request.get('/')).text();
        expect(homeHtml2).toContain('"@type": "Organization"');
      } finally {
        await anonSchemaCtx2.close();
      }

      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });

  test('2. Sitemap Modes (Master vs Individual), Robots AI Bot Toggles + confirmModal Reset & Search Engines /llms.txt', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(150000);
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

      // 2.1 Sitemap Manager: switch individual -> verify <sitemapindex>, then restore master -> <urlset>
      await navigatePjax(page, '/admin/seo/sitemap');
      await page.locator('input[name="sitemap_mode"][value="individual"]').check();
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('form[action*="/admin/seo/sitemap/regenerate"] button[type="submit"]').click(),
      ]);
      const smIdxRes = await ctx.request.get('/sitemap.xml');
      expect(smIdxRes.status()).toBe(200);
      const smIdxXml = await smIdxRes.text();
      expect(smIdxXml).toContain('<sitemapindex');
      expect(smIdxXml).toContain('sitemap-jobs.xml');

      await page.locator('input[name="sitemap_mode"][value="master"]').check();
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('form[action*="/admin/seo/sitemap/regenerate"] button[type="submit"]').click(),
      ]);
      const smMasterRes = await ctx.request.get('/sitemap.xml');
      expect(smMasterRes.status()).toBe(200);
      expect(await smMasterRes.text()).toContain('<urlset');

      // 2.2 Robots.txt AI Bot Toggle + Live /robots.txt + window.confirmModal on Reset
      await navigatePjax(page, '/admin/seo/robots');
      const gptCb = page.locator('input.crawler-checkbox[data-bot="GPTBot"]');
      await gptCb.evaluate((el) => {
        const input = el as HTMLInputElement;
        if (input.checked) input.click();
      });
      await page.locator('button[data-csp-click="generateFromToggles"]').click();
      await expect(page.locator('#robotsContent')).toHaveValue(/User-agent:\s*GPTBot[\s\S]*Disallow:\s*\//);
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('#robotsForm button[type="submit"]').click(),
      ]);

      const robotsTxtRes = await ctx.request.get('/robots.txt');
      expect(robotsTxtRes.status()).toBe(200);
      const robotsBody = await robotsTxtRes.text();
      expect(robotsBody).toMatch(/User-agent:\s*GPTBot[\r\n]+Disallow:\s*\//i);

      // Reset via accessible confirmModal (no native confirm!)
      await page.locator('button[data-csp-click="loadRecommendedRules"]').click();
      const confirmModal = page.locator('#nexhireConfirmModal');
      await expect(confirmModal).toBeVisible({ timeout: 5000 });
      await confirmModal.locator('#nexhireConfirmSubmitBtn').click();
      await expect(gptCb).toBeChecked();
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('#robotsForm button[type="submit"]').click(),
      ]);

      // 2.3 Search Engines & AI Discovery Hub + /llms.txt
      await navigatePjax(page, '/admin/seo/search-engines');
      await expect(page.locator('h1')).toContainText(/Multi-Search-Engine/i);
      const llmsRes = await ctx.request.get('/llms.txt');
      expect(llmsRes.status()).toBe(200);
      expect(await llmsRes.text()).toContain('# ');

      // Sub-tab switch & sync llms.txt route
      await page.locator('a[href*="/admin/seo/search-engines?tab=ai"]').click();
      await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});
      await expect(page.locator('body')).toContainText('Perplexity');

      expect(sawNativeDialog, 'Zero native confirm/alert dialogs allowed on Robots/SEO').toBe(false);
      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });

  test('3. 404 Detection, Redirects #redirectModal ARIA/301/302 Live Execution, Indexing Inspect & Audit/Perf', async ({
    browser,
    baseURL,
  }) => {
    test.setTimeout(150000);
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
      // 3.1 Generate genuine 404 + noindex on anonymous visitor
      const anonCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
      try {
        const missRes = await anonCtx.request.get('/f15-broken-missing-test');
        expect(missRes.status()).toBe(404);
        const missHtml = await missRes.text();
        expect(missHtml).toMatch(/noindex/i);
      } finally {
        await anonCtx.close();
      }

      await loginAdminUi(page);

      // 3.2 Verify 404 appears & configure 301 via #redirectModal (ARIA/Escape checked)
      await navigatePjax(page, '/admin/seo/redirects?tab=404s');
      const brokenRow = page.locator('tr', { hasText: '/f15-broken-missing-test' });
      await expect(brokenRow).toBeVisible();

      const redirectModal = page.locator('#redirectModal');
      await assertModalCloseUX(
        page,
        brokenRow.locator('button[data-csp-click="oneClickRedirect"]'),
        redirectModal,
        redirectModal.locator('button[data-csp-click="closeRedirectModal"]').first()
      );
      expect(await redirectModal.getAttribute('role')).toBe('dialog');
      expect(await redirectModal.getAttribute('aria-modal')).toBe('true');

      // Re-open, set 301 -> /jobs and submit
      await brokenRow.locator('button[data-csp-click="oneClickRedirect"]').click();
      await expect(page.locator('#modalSourceUrl')).toHaveValue('/f15-broken-missing-test');
      await page.locator('#modalTargetUrl').fill('/jobs');
      await selectDropdown(page.locator('#modalStatusCode'), '301');
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        redirectModal.locator('button[type="submit"]').click(),
      ]);

      // Add a 302 redirect too
      await page.locator('button[data-csp-click="openAddRedirectModal"]').click();
      await page.locator('#modalSourceUrl').fill('/f15-temp-302');
      await page.locator('#modalTargetUrl').fill('/companies');
      await selectDropdown(page.locator('#modalStatusCode'), '302');
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        redirectModal.locator('button[type="submit"]').click(),
      ]);

      // Live HTTP 301 & 302 checks without following
      const liveRedir301 = await ctx.request.get('/f15-broken-missing-test', { maxRedirects: 0 });
      expect(liveRedir301.status()).toBe(301);
      expect(liveRedir301.headers()['location']).toContain('/jobs');

      const liveRedir302 = await ctx.request.get('/f15-temp-302', { maxRedirects: 0 });
      expect(liveRedir302.status()).toBe(302);
      expect(liveRedir302.headers()['location']).toContain('/companies');

      // Verify 404 is marked Resolved (filterable via Resolved tab even with >50 historical rows)
      await navigatePjax(page, '/admin/seo/redirects?tab=404s&status=resolved');
      await expect(page.locator('tr', { hasText: '/f15-broken-missing-test' })).toContainText('Resolved');

      // 3.3 Indexing Queue & Live URL Inspection (toast, zero alert)
      await navigatePjax(page, '/admin/seo/indexing');
      await page.locator('#inspectUrlInput').fill('/jobs');
      await Promise.all([
        page.waitForResponse((r) => r.url().includes('/admin/seo/indexing/inspect') && r.request().method() === 'POST'),
        page.locator('#btnInspect').click(),
      ]);
      await expect(page.locator('#inspectionResultBox')).toBeVisible();
      await expect(page.locator('#inspectVerdictBadge')).toContainText(/Indexable|Warnings/i);

      await page.locator('#idxSingleUrl').fill('/f15-queue-check');
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('form[action*="/admin/seo/indexing/submit"] button[type="submit"]').click(),
      ]);
      await expect(page.locator('table.data-table')).toContainText('/f15-queue-check');

      // 3.4 Audit & Performance & CSV export
      await navigatePjax(page, '/admin/seo/audit');
      const csvAudit = await ctx.request.get('/admin/seo/audit/export-csv');
      expect(csvAudit.status()).toBe(200);
      expect(csvAudit.headers()['content-type'] || '').toMatch(/text\/csv/i);

      await navigatePjax(page, '/admin/seo/performance');
      await expect(page.locator('form[action*="/admin/seo/performance/run"]')).toBeVisible();

      expect(sawNativeDialog, 'Zero native dialogs allowed in Redirects/Indexing').toBe(false);
      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });

  test('4. Integrations, Analytics, Keywords, Competitors, Local, Alerts, Reports Print/CSV, CSRF 419 & RBAC', async ({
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

      // 4.1 Integrations AJAX test & Analytics tag check
      await navigatePjax(page, '/admin/seo/integrations');
      await Promise.all([
        page.waitForResponse((r) => r.url().includes('/admin/seo/integrations/test') && r.request().method() === 'POST'),
        page.locator('button[data-csp-click="testConnectionAjax"][data-csp-arg0="google_pagespeed"]').click(),
      ]);

      await navigatePjax(page, '/admin/seo/analytics');
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('form[action*="/admin/seo/analytics/verify-tag"] button[type="submit"]').click(),
      ]);

      // 4.2 Keywords: verify zero <script> inside table rows + Add + Filter + Delete
      await navigatePjax(page, '/admin/seo/keywords');
      const tableScripts = await page.locator('table.data-table script').count();
      expect(tableScripts, '<script> tags must never be duplicated inside table rows').toBe(0);

      await page.locator('#kwInputKeyword').fill('f15 laravel jobs');
      await selectDropdown(page.locator('#kwInputIntent'), 'Transactional');
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('form[action*="/admin/seo/keywords/add"] button[type="submit"]').click(),
      ]);
      const kwRow = page.locator('tr', { hasText: 'f15 laravel jobs' });
      await expect(kwRow).toBeVisible();
      await kwRow.locator('button[title="Delete Keyword"]').click();
      await expect(page.locator('#nexhireConfirmModal')).toBeVisible();
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('#nexhireConfirmModal #nexhireConfirmSubmitBtn').click(),
      ]);
      await expect(page.locator('tr', { hasText: 'f15 laravel jobs' })).toHaveCount(0);

      // 4.3 Competitors & Local Business
      await navigatePjax(page, '/admin/seo/competitors');
      await page.locator('#compDomainName').fill('f15-rival.example');
      await page.locator('#compBrandName').fill('F15 Rival');
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('form[action*="/admin/seo/competitors/add"] button[type="submit"]').click(),
      ]);
      const compRow = page.locator('tr', { hasText: 'f15-rival.example' });
      await expect(compRow).toBeVisible();
      await compRow.locator('button[aria-label="Delete competitor"]').click();
      await expect(page.locator('#nexhireConfirmModal')).toBeVisible();
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('#nexhireConfirmModal #nexhireConfirmSubmitBtn').click(),
      ]);

      await navigatePjax(page, '/admin/seo/local');
      await expect(page.locator('pre')).toContainText('EmploymentAgency');

      // 4.4 Alerts + Executive Reports CSV & Print
      await navigatePjax(page, '/admin/seo/alerts');
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('form[action*="/admin/seo/automation/run"] button[type="submit"]').click(),
      ]);

      await navigatePjax(page, '/admin/seo/reports?period=30days');
      const rptCsv = await ctx.request.get('/admin/seo/reports/export-csv?period=30days');
      expect(rptCsv.status()).toBe(200);
      expect(rptCsv.headers()['content-type'] || '').toMatch(/text\/csv/i);

      await page.goto('/admin/seo/reports/print?period=30days', { waitUntil: 'domcontentloaded' });
      await expect(page.locator('button[data-print="1"]')).toBeVisible();

      // 4.5 CSRF 419 guard
      const badCsrf = await ctx.request.post('/admin/seo/keywords/add', {
        form: { _csrf_token: 'invalid-csrf-f15', keyword: 'should fail' },
      });
      expect(badCsrf.status()).toBe(419);

      // 4.6 RBAC: Seeker & Recruiter blocked from SEO routes
      for (const creds of [
        { email: manifest.emails.seeker },
        { email: manifest.emails.recruiter_approved },
      ]) {
        const uCtx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
        const uPage = await uCtx.newPage();
        try {
          await loginStandardUserUi(uPage, creds.email);
          for (const p of [
            '/admin/seo/dashboard',
            '/admin/seo/pages',
            '/admin/seo/robots',
            '/admin/seo/redirects',
            '/admin/seo/integrations',
          ]) {
            const r = await uCtx.request.get(p, { maxRedirects: 0 });
            expect([302, 403]).toContain(r.status());
          }
        } finally {
          await uCtx.close();
        }
      }

      expect(sawNativeDialog, 'Zero native dialogs allowed across F15 screens').toBe(false);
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
    test.setTimeout(360000);
    ensureDir(SHOTS_DIR);
    const base = baseURL || 'http://localhost:8000';
    const ctx = await browser.newContext({ baseURL: base, ignoreHTTPSErrors: true });
    ctx.setDefaultTimeout(20000);
    const page = await ctx.newPage();
    const mon = attachRuntimeMonitors(page);

    try {
      await loginAdminUi(page);

      const coreScreens: Array<{ name: string; route: string }> = [
        { name: 'admin_seo_dashboard', route: '/admin/seo/dashboard' },
        { name: 'admin_seo_pages', route: '/admin/seo/pages' },
        { name: 'admin_seo_robots', route: '/admin/seo/robots' },
        { name: 'admin_seo_redirects', route: '/admin/seo/redirects' },
        { name: 'admin_seo_search_engines', route: '/admin/seo/search-engines' },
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

      // Sweep remaining SEO screens on 360px mobile & 1366px desktop
      const secondaryScreens = [
        '/admin/seo/sitemap',
        '/admin/seo/schema',
        '/admin/seo/indexing',
        '/admin/seo/audit',
        '/admin/seo/performance',
        '/admin/seo/analytics',
        '/admin/seo/integrations',
        '/admin/seo/keywords',
        '/admin/seo/competitors',
        '/admin/seo/local',
        '/admin/seo/alerts',
        '/admin/seo/reports',
        '/admin/seo/report',
        '/admin/seo',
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

      // Keyboard Tab check on /admin/seo/robots
      await page.setViewportSize({ width: 1366, height: 800 });
      await page.goto('/admin/seo/robots', { waitUntil: 'domcontentloaded' });
      const focusedTags: string[] = [];
      for (let i = 0; i < 6; i++) {
        await page.keyboard.press('Tab');
        const tag = await page.evaluate(() => document.activeElement?.tagName || 'NONE');
        focusedTags.push(tag);
      }
      expect(focusedTags.some((t) => t === 'A' || t === 'BUTTON' || t === 'INPUT' || t === 'TEXTAREA')).toBe(true);

      expect(collectedFailures, 'Responsive/Axe/Touch/DupID failures across F15 screens').toEqual([]);
      expect(mon.consoleErrors).toEqual([]);
      expect(mon.pageErrors).toEqual([]);
      expect(mon.serverErrors).toEqual([]);
    } finally {
      await ctx.close();
    }
  });
});
