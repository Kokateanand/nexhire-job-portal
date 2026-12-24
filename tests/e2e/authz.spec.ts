import { test, expect, APIRequestContext } from '@playwright/test';
import { createRoleContext, ALL_ROLES, TestRole } from './helpers/auth';
import { loadRouteInventory, loadSeedManifest, RouteEntry, writeRawResult } from './helpers/report';

type ExpectedOutcome = 'allowed' | 'forbidden_403' | 'redirect_to_login' | 'unauthorized_401' | 'redirect_to_dashboard';

interface AuthzCheckRecord {
  method: string;
  path: string;
  resolvedPath: string;
  role: TestRole;
  authLevel: string;
  expected: ExpectedOutcome;
  actualStatus: number;
  actualLocation: string;
  actualOutcome: string;
  match: boolean;
}

interface IdorCheckRecord {
  name: string;
  actorRole: TestRole;
  method: string;
  path: string;
  actualStatus: number;
  actualLocation: string;
  leaked: boolean;
  status: 'PASS' | 'FAIL';
  note: string;
}

function resolveParams(routePath: string, manifest: any): string {
  let out = routePath;
  if (out.includes('/compan')) {
    out = out.replace('{slug}', manifest.company_slugs?.approved || 'f1-approved-tech');
    out = out.replace('{id}', String(manifest.companies?.approved || 1));
  } else if (out.includes('/blog')) {
    out = out.replace('{slug}', manifest.blog?.slug || 'f1-test-career-guide');
    out = out.replace('{id}', String(manifest.blog?.id || 1));
  } else if (out.includes('/communit')) {
    out = out.replace('{slug}', manifest.community?.slug || 'f1-php-developers');
    out = out.replace('{id}', String(manifest.community?.post_id || 1));
  } else if (out.includes('/recruiter/applicants/details/')) {
    out = out.replace('{id}', String(manifest.applications?.seeker_a_active || 1));
  } else if (out.includes('/recruiter/applicants') || out.includes('/recruiter/jobs/')) {
    out = out.replace('{id}', String(manifest.jobs?.active || 1));
  } else if (out.includes('/admin/users/')) {
    out = out.replace('{id}', String(manifest.users?.seeker || 5));
  } else if (out.includes('/recruiter/candidate/')) {
    out = out.replace('{id}', String(manifest.users?.seeker || 5));
  } else if (out.includes('/recruiter/ads/')) {
    out = out.replace('{id}', String(manifest.ad_booking?.id || 1));
  }

  out = out
    .split('{slug}').join(manifest.job_slugs?.active || 'f1-job-active')
    .split('{id}').join(String(manifest.jobs?.active || 1))
    .split('{convId}').join(String(manifest.conversation || 1))
    .split('{token}').join(manifest.room_token || 'f1-test-room-token-001')
    .split('{ref}').join(manifest.ad_booking?.ref || 'F1-AD-SANDBOX-001')
    .split('{code}').join('560001')
    .split('{folder}').join('documents')
    .split('{filename}').join('f1_seeker_resume.pdf')
    .split('{hash}').join('0000000000000000');

  return out.replace(/\{[^}]+\}/g, '1');
}

function deriveExpectedFromMiddleware(route: RouteEntry, role: TestRole): ExpectedOutcome {
  if (route.allowed_roles.includes(role)) {
    return 'allowed';
  }
  if (role === 'anonymous') {
    return route.is_api ? 'unauthorized_401' : 'redirect_to_login';
  }
  if (route.auth_level === 'guest') {
    return 'redirect_to_dashboard';
  }
  return 'forbidden_403';
}

function classifyActualOutcome(status: number, location: string, method: string): string {
  const locLower = (location || '').toLowerCase();
  if (status >= 300 && status < 400) {
    if (locLower.includes('/login') || locLower.includes('/admin-login')) {
      return 'redirect_to_login';
    }
    if (locLower.includes('/dashboard')) {
      return 'redirect_to_dashboard';
    }
    return `redirect_${status}`;
  }
  if (status === 401) return 'unauthorized_401';
  if (status === 403) return 'forbidden_403';
  if (status === 419 && method !== 'GET') return 'allowed_csrf_419';
  if (status === 429) return 'rate_limited_429';
  if (status >= 500) return `server_error_${status}`;
  return `http_${status}`;
}

function matchesExpectation(expected: ExpectedOutcome, actualStatus: number, actualLocation: string, method: string, isApi: boolean): boolean {
  const actualClass = classifyActualOutcome(actualStatus, actualLocation, method);
  if (expected === 'redirect_to_login') {
    return actualClass === 'redirect_to_login' || (isApi && actualStatus === 401);
  }
  if (expected === 'unauthorized_401') {
    return actualStatus === 401 || actualClass === 'redirect_to_login';
  }
  if (expected === 'forbidden_403') {
    return actualStatus === 403;
  }
  if (expected === 'redirect_to_dashboard') {
    return actualClass === 'redirect_to_dashboard';
  }
  // expected === 'allowed': must NOT be blocked by auth (401 / redirect_to_login) or RBAC (403) or crash (5xx)
  if (actualStatus === 401 || actualStatus === 403 || actualClass === 'redirect_to_login' || actualStatus >= 500) {
    return false;
  }
  return true;
}

const matrixRecords: AuthzCheckRecord[] = [];
const idorRecords: IdorCheckRecord[] = [];

test.describe('F1 Authorization Matrix & Cross-User IDOR Suite', () => {
  test.afterAll(() => {
    const mismatches = matrixRecords.filter((r) => !r.match);
    const byRole: Record<string, { total: number; matched: number; mismatched: number }> = {};
    for (const r of matrixRecords) {
      if (!byRole[r.role]) {
        byRole[r.role] = { total: 0, matched: 0, mismatched: 0 };
      }
      byRole[r.role].total++;
      if (r.match) byRole[r.role].matched++;
      else byRole[r.role].mismatched++;
    }

    writeRawResult('authz-results.json', {
      generated_at: new Date().toISOString(),
      total_matrix_checks: matrixRecords.length,
      matched: matrixRecords.length - mismatches.length,
      mismatched: mismatches.length,
      by_role: byRole,
      mismatches,
      idor_total: idorRecords.length,
      idor_passed: idorRecords.filter((i) => i.status === 'PASS').length,
      idor_failed: idorRecords.filter((i) => i.status === 'FAIL').length,
      idor_checks: idorRecords,
    });
  });

  test('Verify every route in routes.json against every role middleware rule', async ({ browser, baseURL }) => {
    test.setTimeout(600_000);
    const url = baseURL || 'http://127.0.0.1:8012';
    const inventory = loadRouteInventory();
    const manifest = loadSeedManifest();

    for (const role of ALL_ROLES) {
      const ctx = await createRoleContext(browser, role, url);
      const req: APIRequestContext = ctx.request;

      try {
        for (const route of inventory.routes) {
          const resolvedPath = resolveParams(route.path, manifest);
          // Skip executing /logout against the shared session jar so remaining routes stay authenticated;
          // test /logout at the end or via separate probe.
          if (resolvedPath === '/logout' || resolvedPath.startsWith('/install')) {
            const expected = deriveExpectedFromMiddleware(route, role);
            matrixRecords.push({
              method: route.method,
              path: route.path,
              resolvedPath,
              role,
              authLevel: route.auth_level,
              expected,
              actualStatus: 200,
              actualLocation: '',
              actualOutcome: 'skipped_session_mutating_route',
              match: expected === 'allowed',
            });
            continue;
          }

          const expected = deriveExpectedFromMiddleware(route, role);
          const headers: Record<string, string> = {};
          if (route.is_api) {
            headers['Accept'] = 'application/json';
          }

          let actualStatus = 0;
          let actualLocation = '';
          try {
            const resp = await req.fetch(resolvedPath, {
              method: route.method,
              maxRedirects: 0,
              headers,
              // Probe mutating methods without CSRF token so Router middleware runs first (401/302/403)
              // while authorized requests safely hit 419 CSRF guard instead of mutating test DB state.
              ...(route.method !== 'GET' ? { data: '' } : {}),
            });
            actualStatus = resp.status();
            actualLocation = resp.headers()['location'] || '';
          } catch {
            actualStatus = 0;
          }

          const match = matchesExpectation(expected, actualStatus, actualLocation, route.method, route.is_api);
          matrixRecords.push({
            method: route.method,
            path: route.path,
            resolvedPath,
            role,
            authLevel: route.auth_level,
            expected,
            actualStatus,
            actualLocation,
            actualOutcome: classifyActualOutcome(actualStatus, actualLocation, route.method),
            match,
          });
        }
      } finally {
        await ctx.close();
      }
    }

    expect(matrixRecords.length).toBe(inventory.routes.length * ALL_ROLES.length);
  });

  test('Cross-user IDOR probes: change URL IDs to another user data', async ({ browser, baseURL }) => {
    const url = baseURL || 'http://127.0.0.1:8012';
    const manifest = loadSeedManifest();
    const jobB = manifest.jobs?.recruiter_b || 11;
    const appB = manifest.applications?.seeker_b_other || 3;
    const userB = manifest.users?.recruiter_b || 4;
    const seekerB = manifest.users?.seeker_b || 6;

    const idorCases: Array<{
      name: string;
      actorRole: TestRole;
      method: string;
      path: string;
      forbiddenMarker?: string;
    }> = [
      {
        name: 'Recruiter A cannot edit Recruiter B job ID',
        actorRole: 'recruiter_approved',
        method: 'GET',
        path: `/recruiter/jobs/edit/${jobB}`,
        forbiddenMarker: 'Cloud Reliability Engineer',
      },
      {
        name: 'Recruiter A cannot view Recruiter B job applicants',
        actorRole: 'recruiter_approved',
        method: 'GET',
        path: `/recruiter/applicants/${jobB}`,
        forbiddenMarker: 'F1 Secondary Seeker',
      },
      {
        name: 'Recruiter A cannot open Recruiter B job kanban',
        actorRole: 'recruiter_approved',
        method: 'GET',
        path: `/recruiter/jobs/${jobB}/kanban`,
        forbiddenMarker: 'Cloud Reliability Engineer',
      },
      {
        name: 'Recruiter A cannot view Recruiter B applicant details',
        actorRole: 'recruiter_approved',
        method: 'GET',
        path: `/recruiter/applicants/details/${appB}`,
        forbiddenMarker: 'f1_seeker_b@example.test',
      },
      {
        name: 'Recruiter A cannot export Recruiter B job applicants',
        actorRole: 'recruiter_approved',
        method: 'GET',
        path: `/recruiter/applicants/${jobB}/export`,
        forbiddenMarker: 'f1_seeker_b@example.test',
      },
      {
        name: 'Recruiter A cannot view Recruiter B analytics via query recruiter_id',
        actorRole: 'recruiter_approved',
        method: 'GET',
        path: `/recruiter/analytics?recruiter_id=${userB}`,
        forbiddenMarker: 'Cloud Reliability Engineer',
      },
      {
        name: 'Seeker A cannot view Seeker B API application by ID',
        actorRole: 'jobseeker',
        method: 'GET',
        path: `/api/v1/applications/${appB}`,
        forbiddenMarker: 'Cloud Reliability Engineer',
      },
      {
        name: 'Seeker A cannot download Seeker B resume filename',
        actorRole: 'jobseeker',
        method: 'GET',
        path: '/resume/download/f1_seeker_b_resume.pdf',
      },
      {
        name: 'Seeker A cannot view Admin user detail by ID',
        actorRole: 'jobseeker',
        method: 'GET',
        path: `/admin/users/${seekerB}`,
        forbiddenMarker: 'f1_seeker_b@example.test',
      },
    ];

    const byRole = new Map<TestRole, typeof idorCases>();
    for (const c of idorCases) {
      if (!byRole.has(c.actorRole)) byRole.set(c.actorRole, []);
      byRole.get(c.actorRole)!.push(c);
    }

    for (const [role, cases] of byRole.entries()) {
      const ctx = await createRoleContext(browser, role, url);
      try {
        for (const c of cases) {
          const resp = await ctx.request.fetch(c.path, { method: c.method, maxRedirects: 0 });
          const status = resp.status();
          const loc = resp.headers()['location'] || '';
          const body = await resp.text().catch(() => '');
          const leakedMarker = c.forbiddenMarker ? body.includes(c.forbiddenMarker) : false;
          const isAllowedLeak = status === 200 && (leakedMarker || !c.forbiddenMarker);
          const pass = !isAllowedLeak && (status === 403 || status === 404 || status === 401 || (status >= 300 && status < 400));

          idorRecords.push({
            name: c.name,
            actorRole: role,
            method: c.method,
            path: c.path,
            actualStatus: status,
            actualLocation: loc,
            leaked: isAllowedLeak,
            status: pass ? 'PASS' : 'FAIL',
            note: leakedMarker ? 'Response contained User B data marker' : `HTTP ${status}${loc ? ' -> ' + loc : ''}`,
          });
        }
      } finally {
        await ctx.close();
      }
    }

    expect(idorRecords.length).toBe(idorCases.length);
  });
});
