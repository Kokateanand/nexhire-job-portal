import { test } from '@playwright/test';

const routes = [
  { path: '/', name: 'home' },
  { path: '/about', name: 'about' },
  { path: '/contact', name: 'contact' },
  { path: '/tools', name: 'tools' }
];

const viewports = [
  { name: 'mobile', width: 375, height: 667 },
  { name: 'tablet', width: 768, height: 1024 },
  { name: 'desktop', width: 1440, height: 900 }
];

for (const route of routes) {
  for (const vp of viewports) {
    test(`Capture screenshot of "${route.path}" on ${vp.name} viewport`, async ({ page }) => {
      await page.setViewportSize({ width: vp.width, height: vp.height });
      await page.goto(route.path);
      await page.waitForTimeout(500); // Allow lazy-loaded assets to load
      
      const screenshotPath = `test-results/screenshots/${route.name}__${vp.name}.png`;
      await page.screenshot({ path: screenshotPath, fullPage: true });
    });
  }
}
