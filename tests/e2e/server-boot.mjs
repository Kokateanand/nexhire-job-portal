import { spawn } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const rootDir = path.resolve(__dirname, '../..');

const baseUrl = process.env.BASE_URL || 'http://127.0.0.1:8012';
const parsed = new URL(baseUrl);
const host = parsed.hostname || '127.0.0.1';
const port = parsed.port || '8012';
const testDb = process.env.DB_TEST_NAME || process.env.DB_NAME || 'nexhire_testing';

if (testDb.toLowerCase() === 'nexhire_db' || (!testDb.toLowerCase().includes('test') && !testDb.toLowerCase().includes('staging'))) {
  console.error(`REFUSED: server-boot.mjs requires a test/staging DB (got '${testDb}').`);
  process.exit(1);
}

const env = {
  ...process.env,
  APP_ENV: 'testing',
  NEXHIRE_TEST_MODE: '1',
  APP_DEBUG: 'true',
  APP_URL: `${parsed.protocol}//${host}:${port}`,
  DB_HOST: process.env.DB_HOST || '127.0.0.1',
  DB_PORT: process.env.DB_PORT || '3306',
  DB_NAME: testDb,
  DB_TEST_NAME: testDb,
  DB_USER: process.env.DB_USER || 'root',
  DB_PASS: process.env.DB_PASS ?? '',
  MAIL_MAILER: 'array',
  MAIL_DRIVER: 'array',
  CAPTCHA_LOCALHOST_BYPASS: 'true',
};

const logDir = path.join(rootDir, 'test-results');
fs.mkdirSync(logDir, { recursive: true });
const outLog = fs.createWriteStream(path.join(logDir, 'server-boot.log'), { flags: 'a' });

const phpBin = process.env.PHP_BINARY || 'php';
const child = spawn(
  phpBin,
  ['-S', `${host}:${port}`, '-t', path.join(rootDir, 'public'), path.join(rootDir, 'public', 'index.php')],
  { cwd: rootDir, env, stdio: ['ignore', 'pipe', 'pipe'] }
);

child.stdout.pipe(outLog);
child.stderr.pipe(outLog);

const shutdown = () => {
  if (!child.killed) {
    child.kill('SIGTERM');
  }
  process.exit(0);
};

process.on('SIGINT', shutdown);
process.on('SIGTERM', shutdown);

child.on('exit', (code) => {
  process.exit(code ?? 0);
});
