import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const rootDir = path.resolve(__dirname, '../..');
const resultsDir = path.join(rootDir, 'test-results');
fs.mkdirSync(resultsDir, { recursive: true });

function runStep(cmd, args, label) {
  console.log(`\n=== ${label} ===`);
  const res = spawnSync(cmd, args, {
    cwd: rootDir,
    stdio: 'inherit',
    shell: process.platform === 'win32',
    env: { ...process.env, APP_ENV: process.env.APP_ENV || 'testing', NEXHIRE_TEST_MODE: '1' },
  });
  return res.status ?? 1;
}

const statuses = {};
statuses.export_routes = runStep('php', ['tests/e2e/export_routes.php'], '1. Export Route Inventory');
if (!process.env.BASE_URL) {
  statuses.seed_test_data = runStep(
    'php',
    ['bin/seed_test_data.php', '--manifest=test-results/seed-manifest.json'],
    '2. Seed Isolated Test Fixtures'
  );
}
statuses.playwright = runStep(
  'npx',
  ['playwright', 'test', '--config=tests/e2e/playwright.config.ts'],
  '3. Run Playwright Kit (crawl, authz, flows, responsive, a11y, seo, perf)'
);

const isLocal = !process.env.BASE_URL || new URL(process.env.BASE_URL).hostname === '127.0.0.1' || new URL(process.env.BASE_URL).hostname === 'localhost';
if (isLocal && process.env.SKIP_LOAD !== '1') {
  statuses.load = runStep('node', ['tests/e2e/run-load.mjs'], '4. Run Local Load Benchmark');
}

statuses.coverage = runStep('node', ['tests/e2e/coverage-report.mjs'], '5. Generate Coverage & HTML Summary');

fs.writeFileSync(
  path.join(resultsDir, 'run-all-status.json'),
  JSON.stringify({ generated_at: new Date().toISOString(), statuses }, null, 2) + '\n',
  'utf8'
);

const anyFail = Object.values(statuses).some((code) => code !== 0);
process.exit(anyFail ? 1 : 0);
