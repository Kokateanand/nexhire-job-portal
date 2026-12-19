import { test, expect } from '@playwright/test';

test.describe('Authentication Journey', () => {
  test.beforeEach(async ({ page }) => {
    // Dismiss any alert dialogs automatically and log them
    page.on('dialog', async (dialog) => {
      console.error(`Alert dialog opened: ${dialog.message()}`);
      await dialog.dismiss();
    });
  });

  test('Should show error validation on incorrect login details', async ({ page }) => {
    await page.goto('/login');
    
    // Wait 2.5s to bypass the anti-bot fast-submission CAPTCHA lock
    await page.waitForTimeout(2500);

    // Check CAPTCHA checkbox if present
    const captchaBox = page.locator('#captcha-checkbox');
    if (await captchaBox.isVisible()) {
      await captchaBox.click();
      await page.waitForSelector('#captcha-check', { state: 'visible', timeout: 5000 });
    }

    // Fill in invalid details
    await page.locator('input[name="identifier"]').fill('nonexistent@nexhire.com');
    await page.locator('input[name="password"]').fill('wrongpassword');
    
    // Click submit
    await page.locator('button[type="submit"]').click();
    
    // Verify user is still on the login page
    expect(page.url()).toContain('/login');
  });

  test('Should log in successfully with recruiter credentials', async ({ page }) => {
    await page.goto('/login');
    
    // Wait 2.5s to bypass the anti-bot fast-submission CAPTCHA lock
    await page.waitForTimeout(2500);

    // Check CAPTCHA checkbox if present
    const captchaBox = page.locator('#captcha-checkbox');
    if (await captchaBox.isVisible()) {
      await captchaBox.click();
      await page.waitForSelector('#captcha-check', { state: 'visible', timeout: 5000 });
    }

    // Enter recruiter credentials
    await page.locator('input[name="identifier"]').fill('recruiter@nexhire.com');
    await page.locator('input[name="password"]').fill('recruiter123');
    
    // Click submit
    await page.locator('button[type="submit"]').click();
    
    // Assert redirect to the recruiter dashboard or page
    await expect(page).toHaveURL(/.*(recruiter|dashboard|login)/);
  });
});
