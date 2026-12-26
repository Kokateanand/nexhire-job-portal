import { defineConfig, devices } from '@playwright/test';
import path from 'node:path';

const rootDir = path.resolve(__dirname, '../..');
const resultsDir = path.join(rootDir, 'test-results');
const baseURL = process.env.BASE_URL || 'http://127.0.0.1:8012';
const useExternalServer = Boolean(process.env.BASE_URL);

const httpCredentials =
  process.env.STAGING_BASIC_USER && process.env.STAGING_BASIC_PASS
    ? {
        username: process.env.STAGING_BASIC_USER,
        password: process.env.STAGING_BASIC_PASS,
      }
    : undefined;

export default defineConfig({
  testDir: __dirname,
  testMatch:
    process.env.PW_SUITE === 'atlas'
      ? /atlas\/.*\.spec\.ts/
      : process.env.PW_SUITE === 'flow'
        ? /flows\/F\d+.*\.spec\.ts/
        : process.env.PW_SUITE === 'f2'
          ? /f2-.*\.spec\.ts/
          : process.env.PW_SUITE === 'f3'
            ? /f3-.*\.spec\.ts/
            : /(crawl|authz|flows|responsive|a11y|seo|perf)\.spec\.ts/,
  fullyParallel: false,
  workers: 1,
  forbidOnly: Boolean(process.env.CI),
  retries: 0,
  timeout: 180_000,
  expect: {
    timeout: 15_000,
  },
  outputDir: path.join(resultsDir, 'artifacts'),
  reporter: [
    ['list'],
    ['html', { outputFolder: path.join(resultsDir, 'html'), open: 'never' }],
    ['json', { outputFile: path.join(resultsDir, 'playwright-results.json') }],
  ],
  use: {
    baseURL,
    httpCredentials,
    ignoreHTTPSErrors: true,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    video: 'off',
    actionTimeout: 15_000,
    navigationTimeout: 30_000,
  },
  projects: [
    {
      name: 'chromium',
      use: {
        ...devices['Desktop Chrome'],
        channel: 'chrome',
      },
    },
  ],
  ...(useExternalServer
    ? {}
    : {
        webServer: {
          command: 'node tests/e2e/server-boot.mjs',
          cwd: rootDir,
          url: `${baseURL}/api/v1/ping`,
          reuseExistingServer: false,
          timeout: 30_000,
          stdout: 'ignore',
          stderr: 'pipe',
        },
      }),
});
