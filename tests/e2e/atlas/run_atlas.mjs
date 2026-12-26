import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';

const rootDir = path.resolve(path.dirname(new URL(import.meta.url).pathname.replace(/^\/([A-Za-z]:)/, '$1')), '../../..');

function run(cmd, args, extraEnv = {}) {
  console.log(`\n>>> ${cmd} ${args.join(' ')}`);
  execFileSync(cmd, args, {
    cwd: rootDir,
    stdio: 'inherit',
    env: { ...process.env, ...extraEnv },
    shell: process.platform === 'win32',
  });
}

run('php', ['tests/e2e/export_routes.php']);
run('php', ['tests/e2e/atlas/export_atlas_metadata.php']);
run('php', ['bin/seed_test_data.php', '--manifest=test-results/seed-manifest.json'], { APP_ENV: 'testing' });
fs.rmSync(path.join(rootDir, 'test-results', '.auth'), { recursive: true, force: true });
run('npx', ['playwright', 'test', '--config=tests/e2e/playwright.config.ts'], { PW_SUITE: 'atlas', APP_ENV: 'testing' });
run('node', ['tests/e2e/atlas/atlas-analyzer.mjs']);
run('php', ['bin/seed_test_data.php', '--manifest=test-results/seed-manifest.json'], { APP_ENV: 'testing' });
