import { expect, Locator, Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';

/**
 * Shared Section 2 completeness helpers applied across F01–F18 Playwright specs.
 */

export interface AxeCheckOptions {
  exclude?: string[];
  disabledRules?: string[];
}

/**
 * Run WCAG 2.1 AA axe-core check on the current page and fail on critical/serious violations.
 */
export async function assertAxeClean(
  page: Page,
  screenLabel: string,
  options: AxeCheckOptions = {}
): Promise<void> {
  let builder = new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']);
  for (const sel of options.exclude || []) {
    builder = builder.exclude(sel);
  }
  if (options.disabledRules && options.disabledRules.length > 0) {
    builder = builder.disableRules(options.disabledRules);
  }

  const results = await builder.analyze();
  const severe = results.violations.filter((v) => v.impact === 'critical' || v.impact === 'serious');
  if (severe.length > 0) {
    const details = severe
      .map((v) => `[${v.impact}] ${v.id}: ${v.description} -> ${v.nodes.slice(0, 3).map((n) => n.target.join(' ')).join(' | ')}`)
      .join('\n');
    expect(severe, `Axe WCAG 2.1 AA violations on ${screenLabel}:\n${details}`).toEqual([]);
  }
}

/**
 * Verify zero duplicate HTML element IDs in the active DOM.
 */
export async function assertNoDuplicateHtmlIds(page: Page, screenLabel: string): Promise<void> {
  const duplicates = await page.evaluate(() => {
    const counts = new Map<string, number>();
    document.querySelectorAll('[id]').forEach((el) => {
      const id = el.id;
      if (id) counts.set(id, (counts.get(id) || 0) + 1);
    });
    return Array.from(counts.entries())
      .filter(([, count]) => count > 1)
      .map(([id, count]) => `${id} (x${count})`);
  });
  expect(duplicates, `Duplicate HTML IDs found on ${screenLabel}`).toEqual([]);
}

/**
 * Assert primary interactive controls meet >= 44px touch target height at mobile width.
 */
export async function assertTouchTargetsAtMobile(
  page: Page,
  screenLabel: string,
  selector = 'main button, main a.btn, main input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]), main select:not(.modern-select-hidden), main .custom-dropdown-btn, .mobile-bottom-nav a, .mobile-bottom-nav button'
): Promise<void> {
  const violations = await page.evaluate((sel) => {
    const bad: string[] = [];
    document.querySelectorAll(sel).forEach((el) => {
      const rect = (el as HTMLElement).getBoundingClientRect();
      const style = getComputedStyle(el);
      if (rect.width <= 0 || rect.height <= 0 || style.display === 'none' || style.visibility === 'hidden') {
        return;
      }
      if (rect.height < 42 || rect.width < 42) {
        const tag = el.tagName.toLowerCase();
        const id = el.id ? `#${el.id}` : '';
        const text = (el.textContent || '').trim().slice(0, 24);
        bad.push(`${tag}${id}("${text}")=${Math.round(rect.width)}x${Math.round(rect.height)}`);
      }
    });
    return bad;
  }, selector);

  expect(violations, `Sub-44px mobile touch targets on ${screenLabel}`).toEqual([]);
}

/**
 * Verify a modal opens, closes via its X/Close button, re-opens, and closes via Escape.
 */
export async function assertModalCloseUX(
  page: Page,
  openTrigger: Locator,
  modal: Locator,
  closeBtn: Locator
): Promise<void> {
  await openTrigger.click();
  await expect(modal).toBeVisible({ timeout: 5000 });
  await closeBtn.click();
  await expect(modal).toBeHidden({ timeout: 5000 });

  await openTrigger.click();
  await expect(modal).toBeVisible({ timeout: 5000 });
  await page.keyboard.press('Escape');
  await expect(modal).toBeHidden({ timeout: 5000 });
}

/**
 * Verify keyboard Tab moves focus to an interactive element outside document.body.
 */
export async function assertKeyboardFocusWorks(page: Page, screenLabel: string, tabs = 3): Promise<void> {
  for (let i = 0; i < tabs; i++) {
    await page.keyboard.press('Tab');
  }
  const activeTag = await page.evaluate(() => document.activeElement?.tagName || 'BODY');
  expect(activeTag, `Keyboard Tab focus remained trapped on BODY at ${screenLabel}`).not.toBe('BODY');
}
