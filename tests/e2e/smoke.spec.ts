import { test, expect } from '@playwright/test';

const publicRoutes = [
  '/',
  '/about',
  '/contact',
  '/companies',
  '/salary-insights',
  '/govt-jobs',
  '/internships',
  '/tools',
  '/interview-questions',
  '/communities'
];

for (const route of publicRoutes) {
  test(`Route "${route}" should load successfully without console or network errors`, async ({ page }) => {
    const consoleErrors: string[] = [];
    const failedRequests: string[] = [];

    // Capture console errors
    page.on('console', (msg) => {
      if (msg.type() === 'error') {
        consoleErrors.push(msg.text());
      }
    });

    // Capture network errors (4xx/5xx responses)
    page.on('response', (response) => {
      const status = response.status();
      if (status >= 400 && status < 600) {
        failedRequests.push(`${response.url()} (Status: ${status})`);
      }
    });

    // Navigate to route
    const response = await page.goto(route);
    
    // Assert 200 OK
    expect(response).not.toBeNull();
    expect(response!.status()).toBe(200);

    // Let page load dynamic resources
    await page.waitForTimeout(500);

    // Assert zero console errors
    expect(consoleErrors).toEqual([]);

    // Assert zero failed network requests
    expect(failedRequests).toEqual([]);
  });
}
