import { spawn, spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const rootDir = path.resolve(__dirname, '../..');
const resultsDir = path.join(rootDir, 'test-results');
fs.mkdirSync(resultsDir, { recursive: true });

const targetUrl = process.env.BASE_URL || 'http://127.0.0.1:8012';
const parsed = new URL(targetUrl);
const isLocal = parsed.hostname === '127.0.0.1' || parsed.hostname === 'localhost';
const isStaging = process.env.STAGING_MODE === '1';

if (!isLocal && !isStaging) {
  console.error(`REFUSED: Refusing to run load tests against non-local URL '${targetUrl}' without STAGING_MODE=1.`);
  process.exit(1);
}

const dbName = process.env.DB_TEST_NAME || process.env.DB_NAME || 'nexhire_testing';
if (isLocal && (dbName.toLowerCase() === 'nexhire_db' || (!dbName.toLowerCase().includes('test') && !dbName.toLowerCase().includes('staging')))) {
  console.error(`REFUSED: Load test database must contain 'test' or 'staging' (got '${dbName}').`);
  process.exit(1);
}

const env = {
  ...process.env,
  APP_ENV: isLocal ? 'testing' : (process.env.APP_ENV || 'staging'),
  NEXHIRE_TEST_MODE: isLocal ? '1' : (process.env.NEXHIRE_TEST_MODE || '0'),
  DB_NAME: dbName,
  DB_TEST_NAME: dbName,
};

let serverProc = null;
async function ensureLocalServer() {
  if (!isLocal || process.env.BASE_URL) {
    return;
  }
  serverProc = spawn('node', [path.join(__dirname, 'server-boot.mjs')], {
    cwd: rootDir,
    env: { ...env, BASE_URL: targetUrl },
    stdio: 'ignore',
  });
  for (let i = 0; i < 40; i++) {
    try {
      const r = await fetch(`${targetUrl}/api/v1/ping`);
      if (r.ok) return;
    } catch {}
    await new Promise((r) => setTimeout(r, 250));
  }
  throw new Error(`Timed out waiting for local server at ${targetUrl}`);
}

try {
  await ensureLocalServer();

  const concurrency = isLocal ? (process.env.LOAD_CONCURRENCY || '20') : '20';
  const nHeavy = isLocal ? (process.env.LOAD_HEAVY_N || '1000') : '200';
  const nMed = isLocal ? (process.env.LOAD_MED_N || '200') : '60';
  const nUpload = isLocal ? (process.env.LOAD_UPLOAD_N || '100') : '20';

  const res = spawnSync(
    'php',
    [
      path.join(rootDir, 'tests', 'load', 'load_benchmark.php'),
      '--mode=after',
      `--url=${targetUrl}`,
      `--concurrency=${concurrency}`,
      `--n_heavy=${nHeavy}`,
      `--n_med=${nMed}`,
      `--n_upload=${nUpload}`,
    ],
    { cwd: rootDir, env, encoding: 'utf8', maxBuffer: 20 * 1024 * 1024 }
  );

  const rawOut = `${res.stdout || ''}\n${res.stderr || ''}`.trim();
  fs.writeFileSync(path.join(resultsDir, 'load-raw.txt'), rawOut + '\n', 'utf8');
  fs.writeFileSync(
    path.join(resultsDir, 'load-results.json'),
    JSON.stringify(
      {
        generated_at: new Date().toISOString(),
        target_url: targetUrl,
        is_local: isLocal,
        exit_code: res.status ?? 1,
        raw_log: 'test-results/load-raw.txt',
      },
      null,
      2
    ) + '\n',
    'utf8'
  );

  console.log(rawOut);
  process.exit(res.status ?? 1);
} finally {
  if (serverProc && !serverProc.killed) {
    serverProc.kill('SIGTERM');
  }
}
