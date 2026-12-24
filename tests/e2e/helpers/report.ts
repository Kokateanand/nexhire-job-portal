import fs from 'node:fs';
import path from 'node:path';

export const ROOT_DIR = path.resolve(__dirname, '../../..');
export const RESULTS_DIR = path.join(ROOT_DIR, 'test-results');
export const E2E_DIR = path.resolve(__dirname, '..');

export function ensureResultsDir(subDir = ''): string {
  const dir = subDir ? path.join(RESULTS_DIR, subDir) : RESULTS_DIR;
  fs.mkdirSync(dir, { recursive: true });
  return dir;
}

export function writeRawResult(filename: string, payload: unknown): string {
  ensureResultsDir();
  const fullPath = path.join(RESULTS_DIR, filename);
  fs.mkdirSync(path.dirname(fullPath), { recursive: true });
  fs.writeFileSync(fullPath, JSON.stringify(payload, null, 2) + '\n', 'utf8');
  return fullPath;
}

export function readRawResult<T = any>(filename: string): T | null {
  const fullPath = path.join(RESULTS_DIR, filename);
  if (!fs.existsSync(fullPath)) {
    return null;
  }
  try {
    return JSON.parse(fs.readFileSync(fullPath, 'utf8')) as T;
  } catch {
    return null;
  }
}

export interface RouteEntry {
  method: string;
  path: string;
  name: string;
  controller: string;
  action: string;
  middleware: string[];
  allowed_roles: string[];
  auth_level: string;
  is_api: boolean;
  params: string[];
}

export interface RouteInventory {
  generated_at: string;
  source: string;
  total: number;
  by_method: Record<string, number>;
  by_auth_level: Record<string, number>;
  roles: string[];
  routes: RouteEntry[];
}

export function loadRouteInventory(): RouteInventory {
  const routesPath = path.join(E2E_DIR, 'routes.json');
  if (!fs.existsSync(routesPath)) {
    throw new Error(`Missing routes inventory at ${routesPath}. Run: php tests/e2e/export_routes.php`);
  }
  return JSON.parse(fs.readFileSync(routesPath, 'utf8')) as RouteInventory;
}

export function loadSeedManifest(): any {
  const manifestPath = path.join(RESULTS_DIR, 'seed-manifest.json');
  if (fs.existsSync(manifestPath)) {
    try {
      return JSON.parse(fs.readFileSync(manifestPath, 'utf8'));
    } catch {
      // fall through
    }
  }
  return {
    password: process.env.TEST_USER_PASSWORD || 'TestPass#2026!',
    admin_totp: process.env.TEST_ADMIN_TOTP || 'JBSWY3DPEHPK3PXP',
    emails: {
      admin: process.env.TEST_ADMIN_EMAIL || 'f1_admin@example.test',
      recruiter_approved: process.env.TEST_REC_APPROVED_EMAIL || 'f1_recruiter_approved@example.test',
      recruiter_pending: process.env.TEST_REC_PENDING_EMAIL || 'f1_recruiter_pending@example.test',
      recruiter_b: process.env.TEST_REC_B_EMAIL || 'f1_recruiter_b@example.test',
      seeker: process.env.TEST_SEEKER_EMAIL || 'f1_seeker@example.test',
      seeker_b: process.env.TEST_SEEKER_B_EMAIL || 'f1_seeker_b@example.test',
    },
    users: { admin: 1, recruiter_approved: 2, recruiter_pending: 3, recruiter_b: 4, seeker: 5, seeker_b: 6 },
    companies: { approved: 1, pending: 2, beta: 3 },
    company_slugs: { approved: 'f1-approved-tech', pending: 'f1-pending-ventures', beta: 'f1-beta-corp' },
    jobs: { active: 1, recruiter_b: 11 },
    job_slugs: { active: 'f1-job-active', recruiter_b: 'f1-job-recruiter-b' },
    applications: { seeker_a_active: 1, seeker_b_other: 3 },
    blog: { id: 1, slug: 'f1-test-career-guide' },
    community: { id: 1, slug: 'f1-php-developers', post_id: 1 },
    ad_booking: { id: 1, ref: 'F1-AD-SANDBOX-001' },
    conversation: 1,
    room_token: 'f1-test-room-token-001',
  };
}
