import { spawn } from 'node:child_process';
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

function runStreamingPhp(args) {
  return new Promise((resolve) => {
    const child = spawn('php', args, { cwd: rootDir, env, stdio: ['ignore', 'pipe', 'pipe'] });
    let combined = '';
    child.stdout.on('data', (chunk) => {
      const txt = chunk.toString();
      combined += txt;
      process.stdout.write(txt);
    });
    child.stderr.on('data', (chunk) => {
      const txt = chunk.toString();
      combined += txt;
      process.stderr.write(txt);
    });
    child.on('close', (code) => {
      resolve({ code: code ?? 1, output: combined.trim() });
    });
  });
}

try {
  await ensureLocalServer();

  const concurrency = isLocal ? (process.env.LOAD_CONCURRENCY || '16') : '20';
  const nHeavy = isLocal ? (process.env.LOAD_HEAVY_N || '100') : '100';
  const nMed = isLocal ? (process.env.LOAD_MED_N || '40') : '40';
  const nUpload = isLocal ? (process.env.LOAD_UPLOAD_N || '20') : '20';
  const only = process.env.LOAD_ONLY || 'all';

  const { code, output } = await runStreamingPhp([
    path.join(rootDir, 'tests', 'load', 'load_benchmark.php'),
    '--mode=after',
    `--url=${targetUrl}`,
    `--concurrency=${concurrency}`,
    `--n_heavy=${nHeavy}`,
    `--n_med=${nMed}`,
    `--n_upload=${nUpload}`,
    `--only=${only}`,
  ]);

  fs.writeFileSync(path.join(resultsDir, 'load-raw.txt'), output + '\n', 'utf8');

  const scenarios = [];
  const lineRe = /^\[([^\]]+)\]\s+N=\s*(\d+)\s+\|\s+([\d.]+)s\s+\(\s*([\d.]+)\s+req\/s\)\s+\|\s+p50=\s*([\d.]+)ms\s+p95=\s*([\d.]+)ms\s+\|\s+SQL=\s*(\d+)\s+\|\s+Sess\+(\d+)\s+RLimit\+(\d+)\s+\|\s+HTTP=(.+)$/;
  for (const line of output.split(/\r?\n/)) {
    const m = line.match(lineRe);
    if (m) {
      let statuses = {};
      try { statuses = JSON.parse(m[10]); } catch {}
      scenarios.push({
        scenario: m[1].trim(),
        requests: Number(m[2]),
        elapsed_sec: Number(m[3]),
        rps: Number(m[4]),
        p50_ms: Number(m[5]),
        p95_ms: Number(m[6]),
        sql_queries: Number(m[7]),
        session_files_delta: Number(m[8]),
        rate_files_delta: Number(m[9]),
        statuses,
      });
    }
  }

  fs.writeFileSync(
    path.join(resultsDir, 'load-results.json'),
    JSON.stringify(
      {
        generated_at: new Date().toISOString(),
        target_url: targetUrl,
        is_local: isLocal,
        concurrency: Number(concurrency),
        n_heavy: Number(nHeavy),
        n_med: Number(nMed),
        n_upload: Number(nUpload),
        exit_code: code,
        scenarios,
        raw_log: 'test-results/load-raw.txt',
      },
      null,
      2
    ) + '\n',
    'utf8'
  );

  process.exit(code);
} finally {
  if (serverProc && !serverProc.killed) {
    serverProc.kill('SIGTERM');
  }
}
