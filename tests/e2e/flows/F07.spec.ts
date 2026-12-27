import { test, expect, Page, Browser, BrowserContext } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { createRoleContext } from '../helpers/auth';
import { loadSeedManifest, ROOT_DIR } from '../helpers/report';
import {
  assertAxeClean,
  assertKeyboardFocusWorks,
  assertModalCloseUX,
  assertNoDuplicateHtmlIds,
  assertTouchTargetsAtMobile,
} from '../helpers/completeness';

const manifest = loadSeedManifest();
const VIEWPORTS = [360, 390, 768, 1024, 1366, 1920] as const;
const SHOT_PHASE = process.env.PW_SHOT_PHASE === 'before' ? 'before' : 'after';
const SHOTS_DIR = path.join(ROOT_DIR, 'test-results', 'flows', 'F07', SHOT_PHASE);

function ensureDir(dirPath: string): void {
  fs.mkdirSync(dirPath, { recursive: true });
}

function attachRuntimeMonitors(page: Page) {
  const consoleErrors: string[] = [];
  const pageErrors: string[] = [];
  const serverErrors: string[] = [];

  page.on('console', (msg) => {
    if (msg.type() === 'error') {
      const text = msg.text();
      if (!/net::ERR_NETWORK_CHANGED|net::ERR_ABORTED/i.test(text)) {
        consoleErrors.push(text);
      }
    }
  });
  page.on('pageerror', (err) => {
    pageErrors.push(err.message);
  });
  page.on('response', (res) => {
    if (res.status() >= 500) {
      serverErrors.push(`${res.status()} ${res.url()}`);
    }
  });

  return { consoleErrors, pageErrors, serverErrors };
}

function runTestingPhp(scriptBody: string): string {
  const fullScript = `<?php\n${scriptBody}`;
  return execFileSync('php', [], {
    cwd: ROOT_DIR,
    input: fullScript,
    env: {
      ...process.env,
      APP_ENV: 'testing',
      DB_NAME: 'nexhire_testing',
    },
    encoding: 'utf8',
  }).trim();
}

function futureDate(daysAhead: number): string {
  const d = new Date(Date.now() + daysAhead * 86_400_000);
  return d.toISOString().slice(0, 10);
}

async function getCsrfToken(page: Page): Promise<string> {
  return await page.evaluate(() => {
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta && meta.getAttribute('content')) return meta.getAttribute('content') || '';
    const inp = document.querySelector('input[name="_csrf_token"]') as HTMLInputElement | null;
    return inp ? inp.value : '';
  });
}

async function loginViaUi(page: Page, email: string, password: string): Promise<void> {
  await page.goto('/login', { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(2300);
  const captchaBox = page.locator('#captcha-checkbox');
  if ((await captchaBox.count()) > 0 && (await captchaBox.first().isVisible())) {
    await captchaBox.first().click();
    await page.waitForTimeout(300);
  }
  await page.locator('input[name="identifier"]').fill(email);
  await page.locator('input[name="password"]').fill(password);
  await Promise.all([
    page.waitForLoadState('networkidle').catch(() => {}),
    page.locator('button[type="submit"]').click(),
  ]);
}

async function openRole(
  browser: Browser,
  role: 'recruiter_approved' | 'recruiter_pending' | 'jobseeker' | 'recruiter_b' | 'seeker_b' | 'anonymous',
  baseURL?: string
): Promise<{ context: BrowserContext; page: Page }> {
  const url = baseURL || 'http://127.0.0.1:8012';
  if (role === 'recruiter_b' || role === 'seeker_b') {
    const context = await browser.newContext({ baseURL: url, ignoreHTTPSErrors: true });
    const page = await context.newPage();
    await loginViaUi(page, manifest.emails[role], manifest.password);
    return { context, page };
  }
  const context = await createRoleContext(browser, role, url);
  const page = await context.newPage();
  return { context, page };
}

interface F7Fixtures {
  jobId: number;
  jobTitle: string;
  jobBId: number;
  recruiterId: number;
  companyId: number;
  companyBId: number;
  seekerId: number;
  seekerBId: number;
  appSeekerId: number;
  schedId: number;
  roomToken: string;
  formulaAppId: number;
  formulaUid: number;
  extraAppId: number;
  extraUid: number;
  coldUid: number;
  coldResume: string;
  boostedUid: number;
  boostedResume: string;
  hiddenUid: number;
  blockedUid: number;
  kanbanJobId: number;
  kanbanAppId: number;
  schedJobId: number;
  schedAppId: number;
  batchAppIds: number[];
}

let fx: F7Fixtures;

function setupF7Fixtures(): F7Fixtures {
  const raw = runTestingPhp(`
    require 'app/Config/database.php';
    require 'app/Config/constants.php';
    $pdo = getDB();
    $passHash = password_hash(${JSON.stringify(manifest.password)}, PASSWORD_BCRYPT);

    // Deterministic cleanup of prior F7 rows
    $pdo->exec("DELETE FROM ad_bookings WHERE booking_reference = 'F7-CAND-BOOST-001'");
    $pdo->exec("DELETE FROM jobs WHERE title LIKE 'F7 %'");
    $pdo->exec("DELETE FROM users WHERE email LIKE 'f7_%@example.test'");
    $pdo->exec("DELETE FROM screening_questions WHERE question_text LIKE 'F7 Screening%'");

    $recId = (int)${manifest.users.recruiter_approved};
    $compId = (int)${manifest.companies.approved};
    $compBId = (int)${manifest.companies.beta};
    $jobId = (int)${manifest.jobs.active};
    $jobBId = (int)${manifest.jobs.recruiter_b};
    $seekerId = (int)${manifest.users.seeker};
    $seekerBId = (int)${manifest.users.seeker_b};
    $appSeekerId = (int)${manifest.applications.seeker_a_active};
    $schedId = (int)${manifest.interview_sched};

    // Reset recruiter subscription cleanly
    $pdo->prepare("UPDATE user_subscriptions SET resumes_viewed = 0, resume_view_limit = 250 WHERE user_id = ? AND status = 'active'")->execute([$recId]);
    $pdo->prepare("DELETE FROM profile_views WHERE viewer_id = ?")->execute([$recId]);
    $pdo->prepare("DELETE FROM activity_log WHERE user_id = ? AND action = 'resume_unlocked'")->execute([$recId]);

    // Ensure seeded interview sched is in active 'scheduled' state
    $pdo->prepare("UPDATE interview_schedules SET status = 'scheduled', room_token = ?, feedback = NULL, interview_date = DATE_ADD(CURDATE(), INTERVAL 2 DAY), interview_time = '11:00:00' WHERE id = ?")
        ->execute([${JSON.stringify(manifest.room_token)}, $schedId]);
    $pdo->prepare("UPDATE job_applications SET status = 'shortlisted', deleted_at = NULL WHERE id = ?")->execute([$appSeekerId]);

    // Create sample resumes on disk for F7 test seekers
    $resumeDir = ROOT_PATH . '/writable/uploads/resumes';
    if (!is_dir($resumeDir)) mkdir($resumeDir, 0755, true);
    $pdf = "%PDF-1.4\\n1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\\n%%EOF\\n";
    file_put_contents($resumeDir . '/f7_cold_resume.pdf', $pdf);
    file_put_contents($resumeDir . '/f7_extra_resume.pdf', $pdf);
    file_put_contents($resumeDir . '/f7_boost_resume.pdf', $pdf);
    file_put_contents($resumeDir . '/f7_formula_resume.pdf', $pdf);

    $createSeeker = static function(PDO $pdo, string $email, string $name, string $headline, int $completion, int $visible, string $resumeFile, bool $verifiedSkill) use ($passHash): int {
        $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified, created_at, updated_at) VALUES (?, ?, ?, 'jobseeker', 'active', 1, NOW(), NOW())")
            ->execute([$name, $email, $passHash]);
        $uid = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO jobseeker_profiles (user_id, city, state, country, current_designation, expected_salary, total_experience_years, resume_path, resume_original_name, profile_headline, profile_summary, profile_completion, is_visible_to_recruiters, is_actively_looking, is_onboarded, created_at, updated_at) VALUES (?, 'Bengaluru', 'Karnataka', 'India', 'Software Engineer', 1200000, 4.0, ?, ?, ?, 'F7 QA Profile Summary', ?, ?, 1, 1, NOW(), NOW())")
            ->execute([$uid, 'resumes/' . $resumeFile, $resumeFile, $headline, $completion, $visible]);
        $pid = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO jobseeker_skills (profile_id, skill_name, proficiency_level, is_verified) VALUES (?, 'F7PHP', 'expert', ?)")
            ->execute([$pid, $verifiedSkill ? 1 : 0]);
        return $uid;
    };

    $formulaUid = $createSeeker($pdo, 'f7_formula@example.test', "=CMD|' /C calc'!A0", 'F7 Formula Injection Candidate', 70, 0, 'f7_formula_resume.pdf', false);
    $extraUid   = $createSeeker($pdo, 'f7_extra@example.test',   'F7 Extra Candidate',   'F7 Full Stack Engineer', 75, 0, 'f7_extra_resume.pdf', false);
    $batchUid   = $createSeeker($pdo, 'f7_batch@example.test',   'F7 Batch Candidate',   'F7 QA Batch Engineer', 65, 0, 'f7_extra_resume.pdf', false);
    $coldUid    = $createSeeker($pdo, 'f7_cold@example.test',    'F7 Cold Search Talent', 'F7PHP Verified Architect', 90, 1, 'f7_cold_resume.pdf', true);
    $boostedUid = $createSeeker($pdo, 'f7_boosted@example.test', 'F7 Boosted Talent',     'F7PHP Featured Engineer', 40, 1, 'f7_boost_resume.pdf', false);
    $hiddenUid  = $createSeeker($pdo, 'f7_hidden@example.test',  'F7 Hidden Candidate',   'F7PHP Stealth Engineer', 95, 0, 'f7_cold_resume.pdf', true);
    $blockedUid = $createSeeker($pdo, 'f7_blocked@example.test', 'F7 Blocked Candidate',  'F7PHP Private Engineer', 92, 1, 'f7_cold_resume.pdf', false);

    // Block Company A for blockedUid
    $pdo->prepare("INSERT INTO blocked_companies (user_id, company_id) VALUES (?, ?)")->execute([$blockedUid, $compId]);

    // Boost boostedUid in ad_bookings (candidate_profile)
    $placementId = (int)($pdo->query("SELECT id FROM ad_placements LIMIT 1")->fetchColumn() ?: 1);
    $pkgId = (int)($pdo->query("SELECT id FROM ad_packages LIMIT 1")->fetchColumn() ?: 1);
    $pdo->prepare("INSERT INTO ad_bookings (booking_reference, placement_id, user_id, campaign_name, ad_type, headline, destination_url, promoted_type, promoted_id, package_id, start_date, end_date, status, price_paid, gst_amount, total_amount) VALUES ('F7-CAND-BOOST-001', ?, ?, 'F7 Profile Boost', 'sponsored_job', 'F7 Boosted Talent', '/recruiter/candidate', 'candidate_profile', ?, ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 7 DAY), 'active', 299.00, 53.82, 352.82)")
        ->execute([$placementId, $boostedUid, $boostedUid, $pkgId]);

    // Screening question & answer on jobIds.active for formulaUid + extraUid
    $pdo->prepare("INSERT INTO screening_questions (job_id, question_text, question_type, is_required, sort_order) VALUES (?, 'F7 Screening: Years of production PHP?', 'text', 1, 1)")
        ->execute([$jobId]);
    $sqId = (int)$pdo->lastInsertId();

    $insApp = $pdo->prepare("INSERT INTO job_applications (job_id, jobseeker_id, resume_path, cover_letter, status, applied_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())");
    $insApp->execute([$jobId, $formulaUid, 'resumes/f7_formula_resume.pdf', 'Formula export safety check application.', 'applied']);
    $formulaAppId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO screening_answers (application_id, question_id, answer_text) VALUES (?, ?, '5 years production PHP & SQL')")
        ->execute([$formulaAppId, $sqId]);

    $insApp->execute([$jobId, $extraUid, 'resumes/f7_extra_resume.pdf', 'F7 batch and status review candidate.', 'applied']);
    $extraAppId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO screening_answers (application_id, question_id, answer_text) VALUES (?, ?, '4 years PHP backend')")
        ->execute([$extraAppId, $sqId]);

    // Dedicated F7 job for Kanban drag-drop & revert test so seeded jobs stay clean
    $catId = (int)($pdo->query("SELECT id FROM job_categories LIMIT 1")->fetchColumn() ?: 1);
    $pdo->prepare("INSERT INTO jobs (company_id, recruiter_id, title, slug, description, requirements, category_id, location_text, city, salary_min, salary_max, work_type, job_type, vacancies, status, deadline, approved_by, approved_at, created_at, updated_at) VALUES (?, ?, 'F7 Kanban Pipeline Role', 'f7-kanban-pipeline-role', 'Kanban verification role', 'PHP, SQL', ?, 'Bengaluru', 'Bengaluru', 900000, 1500000, 'remote', 'full_time', 2, 'active', DATE_ADD(CURDATE(), INTERVAL 20 DAY), 1, NOW(), NOW(), NOW())")
        ->execute([$compId, $recId, $catId]);
    $kanbanJobId = (int)$pdo->lastInsertId();

    $insApp->execute([$kanbanJobId, $extraUid, 'resumes/f7_extra_resume.pdf', 'Kanban drag-drop test candidate.', 'applied']);
    $kanbanAppId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO screening_questions (job_id, question_text, question_type, is_required, sort_order) VALUES (?, 'F7 Screening Kanban: Availability?', 'text', 1, 1)")
        ->execute([$kanbanJobId]);
    $kSqId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO screening_answers (application_id, question_id, answer_text) VALUES (?, ?, 'Immediate joiner')")
        ->execute([$kanbanAppId, $kSqId]);

    // Batch candidates on kanbanJob
    $batchAppIds = [];
    foreach ([$batchUid, $formulaUid] as $buid) {
        $insApp->execute([$kanbanJobId, $buid, 'resumes/f7_extra_resume.pdf', 'Batch pipeline candidate', 'applied']);
        $batchAppIds[] = (int)$pdo->lastInsertId();
    }

    // Dedicated F7 job + app for UI interview schedule + reschedule + cancel verification
    $pdo->prepare("INSERT INTO jobs (company_id, recruiter_id, title, slug, description, requirements, category_id, location_text, city, salary_min, salary_max, work_type, job_type, vacancies, status, deadline, approved_by, approved_at, created_at, updated_at) VALUES (?, ?, 'F7 Interview Lifecycle Role', 'f7-interview-lifecycle-role', 'Interview lifecycle verification role', 'PHP', ?, 'Bengaluru', 'Bengaluru', 900000, 1500000, 'remote', 'full_time', 1, 'active', DATE_ADD(CURDATE(), INTERVAL 20 DAY), 1, NOW(), NOW(), NOW())")
        ->execute([$compId, $recId, $catId]);
    $schedJobId = (int)$pdo->lastInsertId();
    $insApp->execute([$schedJobId, $extraUid, 'resumes/f7_extra_resume.pdf', 'Interview schedule & cancel candidate.', 'shortlisted']);
    $schedAppId = (int)$pdo->lastInsertId();

    echo json_encode([
        'jobId'         => $jobId,
        'jobTitle'      => 'Senior PHP Backend Engineer',
        'jobBId'        => $jobBId,
        'recruiterId'   => $recId,
        'companyId'     => $compId,
        'companyBId'    => $compBId,
        'seekerId'      => $seekerId,
        'seekerBId'     => $seekerBId,
        'appSeekerId'   => $appSeekerId,
        'schedId'       => $schedId,
        'roomToken'     => ${JSON.stringify(manifest.room_token)},
        'formulaAppId'  => $formulaAppId,
        'formulaUid'    => $formulaUid,
        'extraAppId'    => $extraAppId,
        'extraUid'      => $extraUid,
        'coldUid'       => $coldUid,
        'coldResume'    => 'f7_cold_resume.pdf',
        'boostedUid'    => $boostedUid,
        'boostedResume' => 'f7_boost_resume.pdf',
        'hiddenUid'     => $hiddenUid,
        'blockedUid'    => $blockedUid,
        'kanbanJobId'   => $kanbanJobId,
        'kanbanAppId'   => $kanbanAppId,
        'schedJobId'    => $schedJobId,
        'schedAppId'    => $schedAppId,
        'batchAppIds'   => $batchAppIds,
    ]);
  `);
  return JSON.parse(raw) as F7Fixtures;
}

function cleanupF7Fixtures(): void {
  runTestingPhp(`
    require 'app/Config/database.php';
    $pdo = getDB();
    $recId = (int)${manifest.users.recruiter_approved};
    $schedId = (int)${manifest.interview_sched};
    $appSeekerId = (int)${manifest.applications.seeker_a_active};
    $pdo->exec("DELETE FROM ad_bookings WHERE booking_reference = 'F7-CAND-BOOST-001'");
    $pdo->exec("DELETE FROM jobs WHERE title LIKE 'F7 %'");
    $pdo->exec("DELETE FROM users WHERE email LIKE 'f7_%@example.test'");
    $pdo->exec("DELETE FROM screening_questions WHERE question_text LIKE 'F7 Screening%'");
    $pdo->prepare("UPDATE user_subscriptions SET resumes_viewed = 0, resume_view_limit = 250 WHERE user_id = ? AND status = 'active'")->execute([$recId]);
    $pdo->prepare("DELETE FROM profile_views WHERE viewer_id = ?")->execute([$recId]);
    $pdo->prepare("DELETE FROM activity_log WHERE user_id = ? AND action = 'resume_unlocked'")->execute([$recId]);
    $pdo->prepare("UPDATE interview_schedules SET status = 'scheduled', room_token = ?, feedback = NULL WHERE id = ?")
        ->execute([${JSON.stringify(manifest.room_token)}, $schedId]);
    $pdo->prepare("UPDATE job_applications SET status = 'shortlisted', deleted_at = NULL WHERE id = ?")->execute([$appSeekerId]);
  `);
}

async function measureLayout(page: Page) {
  return await page.evaluate(() => {
    const html = document.documentElement;
    return {
      scrollWidth: Math.round(html.scrollWidth),
      clientWidth: Math.round(html.clientWidth),
    };
  });
}

test.describe('Flow F07 — Recruiter Applicants, Kanban Pipeline, Interviews & Talent Search', () => {
  test.beforeAll(() => {
    ensureDir(SHOTS_DIR);
    fx = setupF7Fixtures();
  });

  test.afterAll(() => {
    cleanupF7Fixtures();
  });

  test('1. Applicants Filters, Screening Q&A, Status Modals, Batch Update & Secure Exports', async ({ browser, baseURL }) => {
    const { context, page } = await openRole(browser, 'recruiter_approved', baseURL);
    const mon = attachRuntimeMonitors(page);

    try {
      await page.goto(`/recruiter/applicants/${fx.jobId}`, { waitUntil: 'domcontentloaded' });
      await expect(page).toHaveURL(new RegExp(`/recruiter/applicants/${fx.jobId}`));
      await expect(page.locator('body')).toContainText('5 years production PHP & SQL');

      // BUG-F07-03: Status modal must have ARIA dialog semantics and close on X + Escape
      const statusModal = page.locator('#statusModal');
      const statusTrigger = page.locator(`[data-csp-click="openStatusModal"][data-csp-arg0="${fx.extraAppId}"]`).first();
      await assertModalCloseUX(page, statusTrigger, statusModal, statusModal.locator('.nh-appl-modal-close'));
      await expect(statusModal).toHaveAttribute('role', 'dialog');
      await expect(statusModal).toHaveAttribute('aria-modal', 'true');

      // Update status via #statusModal (applied -> under_review)
      await statusTrigger.click();
      await expect(statusModal).toBeVisible();
      await page.locator('#statusCard_under_review').click();
      await statusModal.locator('button[type="submit"]').click();
      await expect(page.locator('body')).toContainText(/updated|Under Review/i, { timeout: 10000 });

      // Reload & verify persistence
      await page.reload({ waitUntil: 'domcontentloaded' });
      const csrf = await getCsrfToken(page);

      // Optimistic concurrency rejection (stale expected_status='applied' when now 'under_review')
      const staleRes = await page.request.post('/api/v1/recruiter/applicants/status', {
        form: {
          application_id: String(fx.extraAppId),
          status: 'shortlisted',
          expected_status: 'applied',
          _csrf_token: csrf,
        },
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
      });
      expect(staleRes.status()).toBe(409);

      // Filter by status=under_review works cleanly
      await page.goto(`/recruiter/applicants/${fx.jobId}?status=under_review`, { waitUntil: 'domcontentloaded' });
      await expect(page.locator('body')).toContainText('F7 Extra Candidate');

      // Batch shortlist across kanbanJob batch candidates via UI checkboxes
      await page.goto(`/recruiter/applicants/${fx.kanbanJobId}`, { waitUntil: 'domcontentloaded' });
      for (const bAppId of fx.batchAppIds) {
        const chk = page.locator(`.applicant-checkbox[value="${bAppId}"]`);
        await chk.check();
      }
      await page.locator('[data-csp-click="runBatchStatus"][data-csp-arg0="shortlisted"]').click();
      const confirmBtn = page.locator('#nexhireConfirmSubmitBtn');
      await expect(confirmBtn, 'Batch confirm should use accessible #nexhireConfirmModal rather than native confirm()').toBeVisible({ timeout: 5000 });
      await confirmBtn.click();
      await expect(page.locator('body')).toContainText(/shortlisted|updated/i, { timeout: 10000 });

      // Exports: CSV (CWE-1236 formula protection), XLSX (PK), PDF (%PDF), Print (200 HTML)
      const csvRes = await page.request.get(`/recruiter/applicants/${fx.jobId}/export?format=csv`);
      expect(csvRes.status()).toBe(200);
      const csvBody = await csvRes.text();
      expect(csvBody).toContain("'=CMD|' /C calc'!A0");

      const xlsxRes = await page.request.get(`/recruiter/applicants/${fx.jobId}/export?format=xlsx`);
      expect(xlsxRes.status()).toBe(200);
      expect((await xlsxRes.body()).slice(0, 2).toString('utf8')).toBe('PK');

      const pdfRes = await page.request.get(`/recruiter/applicants/${fx.jobId}/export?format=pdf`);
      expect(pdfRes.status()).toBe(200);
      expect((await pdfRes.body()).slice(0, 5).toString('utf8')).toBe('%PDF-');

      const printRes = await page.request.get(`/recruiter/applicants/${fx.jobId}/export?format=print`);
      expect(printRes.status()).toBe(200);
      expect(await printRes.text()).toContain('Candidate Applications Report');

      // BUG-F07-03: Interview modal on /recruiter/applicants/{schedJobId} closes via X + Esc
      await page.goto(`/recruiter/applicants/${fx.schedJobId}`, { waitUntil: 'domcontentloaded' });
      const ivModal = page.locator('#interviewModal');
      const ivTrigger = page.locator(`[data-csp-click="openInterviewModal"][data-csp-arg0="${fx.schedAppId}"]`).first();
      await assertModalCloseUX(page, ivTrigger, ivModal, ivModal.locator('.nh-appl-modal-close'));
      await expect(ivModal).toHaveAttribute('role', 'dialog');

      // Pending KYC recruiter blocked from exporting candidate PII
      const { context: pendCtx, page: pendPage } = await openRole(browser, 'recruiter_pending', baseURL);
      try {
        const pendExp = await pendPage.request.get(`/recruiter/applicants/${fx.jobId}/export?format=csv`, {
          headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });
        expect(pendExp.status()).toBe(403);
      } finally {
        await pendCtx.close();
      }

      expect(mon.consoleErrors, `Console errors: ${mon.consoleErrors.join('; ')}`).toEqual([]);
      expect(mon.pageErrors, `Page errors: ${mon.pageErrors.join('; ')}`).toEqual([]);
      expect(mon.serverErrors, `5xx errors: ${mon.serverErrors.join('; ')}`).toEqual([]);
    } finally {
      await context.close();
    }
  });

  test('2. Kanban Drag-and-Drop Stage Move, Invalid Revert & Drawer Tabs / Rating / Notes / Esc', async ({ browser, baseURL }) => {
    const { context, page } = await openRole(browser, 'recruiter_approved', baseURL);
    const mon = attachRuntimeMonitors(page);

    try {
      await page.goto(`/recruiter/jobs/${fx.kanbanJobId}/kanban`, { waitUntil: 'domcontentloaded' });
      const card = page.locator(`.kanban-card[data-id="${fx.kanbanAppId}"]`);
      await expect(card).toBeVisible();

      // Open Candidate Details Drawer
      await card.locator('.kanban-card-top').click();
      const drawer = page.locator('#candidateDetailsDrawer');
      await expect(drawer).toHaveClass(/active/, { timeout: 5000 });

      // BUG-F07-01: Drawer tabs switch active highlight & panel cleanly
      const tabHistBtn = drawer.locator('.drawer-tab-btn[data-csp-arg0="tab-history"]');
      const tabScreenBtn = drawer.locator('.drawer-tab-btn[data-csp-arg0="tab-screening"]');
      await tabHistBtn.click();
      await expect(tabHistBtn).toHaveClass(/active/);
      await expect(drawer.locator('#tab-history')).toBeVisible();
      await expect(drawer.locator('.drawer-tab-btn[data-csp-arg0="tab-profile"]')).not.toHaveClass(/active/);

      await tabScreenBtn.click();
      await expect(tabScreenBtn).toHaveClass(/active/);
      await expect(drawer.locator('#tab-screening')).toContainText('Immediate joiner');

      // Save 4-star rating & recruiter evaluation notes inside drawer
      await drawer.locator('.star-rating-icon[data-val="4"]').click();
      await drawer.locator('#drawerRecruiterNotes').fill('F7 Strong PHP & SQL architecture');
      const saveRespPromise = page.waitForResponse((r) => r.url().includes('/recruiter/applicants/save-notes'));
      await drawer.locator('[data-csp-click="saveCandidateNotes"]').click();
      const saveResp = await saveRespPromise;
      expect(saveResp.status()).toBe(200);

      // BUG-F07-01: Escape closes drawer cleanly
      await page.keyboard.press('Escape');
      await expect(drawer).not.toHaveClass(/active/, { timeout: 5000 });

      // Reload & verify rating + notes persisted
      await page.reload({ waitUntil: 'domcontentloaded' });
      const cardAfter = page.locator(`.kanban-card[data-id="${fx.kanbanAppId}"]`);
      await cardAfter.locator('.kanban-card-top').click();
      await expect(drawer).toHaveClass(/active/, { timeout: 5000 });
      await expect(drawer.locator('#drawerRecruiterNotes')).toHaveValue('F7 Strong PHP & SQL architecture');
      await drawer.locator('.kanban-drawer-close').click();
      await expect(drawer).not.toHaveClass(/active/, { timeout: 5000 });

      // Drag card from applied -> under_review using HTML5 DataTransfer DragEvent
      const statusSyncPromise = page.waitForResponse((r) => r.url().includes('/api/v1/recruiter/applicants/status'));
      await page.evaluate((appId) => {
        const src = document.querySelector(`.kanban-card[data-id="${appId}"]`) as HTMLElement | null;
        const tgt = document.getElementById('column-list-under_review')?.closest('.kanban-column') as HTMLElement | null;
        if (!src || !tgt) throw new Error('Kanban drag source/target missing');
        const dt = new DataTransfer();
        src.dispatchEvent(new DragEvent('dragstart', { bubbles: true, cancelable: true, dataTransfer: dt }));
        tgt.dispatchEvent(new DragEvent('dragover', { bubbles: true, cancelable: true, dataTransfer: dt }));
        tgt.dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer: dt }));
        src.dispatchEvent(new DragEvent('dragend', { bubbles: true, cancelable: true, dataTransfer: dt }));
      }, fx.kanbanAppId);
      const syncResp = await statusSyncPromise;
      expect(syncResp.status()).toBe(200);
      await page.reload({ waitUntil: 'domcontentloaded' });
      await expect(page.locator('#column-list-under_review')).toContainText('F7 Extra Candidate');

      // Move card to rejected, then test invalid transition (rejected -> hired) reverts!
      const csrf = await getCsrfToken(page);
      const rejRes = await page.request.post('/api/v1/recruiter/applicants/status', {
        form: { application_id: String(fx.kanbanAppId), status: 'rejected', _csrf_token: csrf },
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
      });
      expect(rejRes.status()).toBe(200);
      await page.reload({ waitUntil: 'domcontentloaded' });
      await expect(page.locator('#column-list-rejected')).toContainText('F7 Extra Candidate');

      expect(mon.consoleErrors, `Unexpected console errors before negative drag: ${mon.consoleErrors.join('; ')}`).toEqual([]);

      const invalidSyncPromise = page.waitForResponse((r) => r.url().includes('/api/v1/recruiter/applicants/status'));
      await page.evaluate((appId) => {
        const src = document.querySelector(`.kanban-card[data-id="${appId}"]`) as HTMLElement | null;
        const tgt = document.getElementById('column-list-hired')?.closest('.kanban-column') as HTMLElement | null;
        if (!src || !tgt) throw new Error('Kanban revert drag missing');
        const dt = new DataTransfer();
        src.dispatchEvent(new DragEvent('dragstart', { bubbles: true, cancelable: true, dataTransfer: dt }));
        tgt.dispatchEvent(new DragEvent('dragover', { bubbles: true, cancelable: true, dataTransfer: dt }));
        tgt.dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer: dt }));
      }, fx.kanbanAppId);
      const invalidSync = await invalidSyncPromise;
      expect(invalidSync.status()).toBe(400);
      await page.waitForTimeout(350);
      await expect(page.locator('#column-list-rejected')).toContainText('F7 Extra Candidate');

      // Filter the single intentional 400 console entry triggered by invalid rejected->hired transition
      const unexpectedConsole = mon.consoleErrors.filter((m) => !/status of 400 \(Bad Request\)/i.test(m));
      expect(unexpectedConsole, `Console errors: ${unexpectedConsole.join('; ')}`).toEqual([]);
      expect(mon.pageErrors, `Page errors: ${mon.pageErrors.join('; ')}`).toEqual([]);
      expect(mon.serverErrors, `5xx errors: ${mon.serverErrors.join('; ')}`).toEqual([]);
    } finally {
      await context.close();
    }
  });

  test('3. Interview Scheduling, Reschedule, Cancel + Notification, Feedback & Room 403', async ({ browser, baseURL }) => {
    const { context: recCtx, page: recPage } = await openRole(browser, 'recruiter_approved', baseURL);
    const mon = attachRuntimeMonitors(recPage);

    try {
      // Schedule interview from /recruiter/applicants/{schedJobId}
      await recPage.goto(`/recruiter/applicants/${fx.schedJobId}`, { waitUntil: 'domcontentloaded' });
      const ivTrigger = recPage.locator(`[data-csp-click="openInterviewModal"][data-csp-arg0="${fx.schedAppId}"]`).first();
      await ivTrigger.click();
      const ivModal = recPage.locator('#interviewModal');
      await expect(ivModal).toBeVisible();
      await ivModal.locator('input[name="interview_date"]').fill(futureDate(5));
      await ivModal.locator('input[name="interview_time"]').fill('14:30');
      await ivModal.locator('#modeCard_in_app').click();
      await ivModal.locator('textarea[name="notes"]').fill('F7 Initial UI Interview');
      await ivModal.locator('button[type="submit"]').click();
      await expect(recPage.locator('body')).toContainText(/scheduled|Interview Scheduled/i, { timeout: 10000 });

      // Find the newly scheduled interview ID on /recruiter/interviews
      await recPage.goto('/recruiter/interviews', { waitUntil: 'domcontentloaded' });
      await expect(recPage.locator('body')).toContainText('F7 Extra Candidate');
      const schedRowBtn = recPage.locator('[data-csp-click="openRescheduleModal"]').filter({ hasText: /Reschedule/i }).first();
      const f7SchedId = Number(
        runTestingPhp(`
          require 'app/Config/database.php';
          $pdo = getDB();
          echo (int)$pdo->query("SELECT id FROM interview_schedules WHERE application_id = ${fx.schedAppId} ORDER BY id DESC LIMIT 1")->fetchColumn();
        `)
      );
      expect(f7SchedId).toBeGreaterThan(0);

      // Reschedule via #recRescheduleModal (close UX check first)
      const reschedTrigger = recPage.locator(`[data-csp-click="openRescheduleModal"][data-csp-arg0="${f7SchedId}"]`).first();
      const reschedModal = recPage.locator('#recRescheduleModal');
      await assertModalCloseUX(recPage, reschedTrigger, reschedModal, reschedModal.locator('[data-csp-click="closeRescheduleModal"]').first());
      await reschedTrigger.click();
      await recPage.locator('#reschedDate').fill(futureDate(7));
      await recPage.locator('#reschedTime').fill('16:00');
      await recPage.locator('#reschedReason').fill('F7 Rescheduled slot');
      await reschedModal.locator('button[type="submit"]').click();
      await expect(recPage.locator('body')).toContainText(/rescheduled/i, { timeout: 10000 });

      // BUG-F07-05: Cancel Upcoming Interview button exists, confirms, clears room_token & notifies candidate!
      const cancelBtn = recPage.locator(`[data-csp-click="openCancelInterviewModal"][data-csp-arg0="${f7SchedId}"]`);
      await expect(cancelBtn, 'Upcoming interview card must provide dedicated Cancel button').toBeVisible({ timeout: 5000 });
      await cancelBtn.click();
      const confBtn = recPage.locator('#nexhireConfirmSubmitBtn');
      await expect(confBtn).toBeVisible({ timeout: 5000 });
      await confBtn.click();
      await expect(recPage.locator('body')).toContainText(/cancelled|canceled/i, { timeout: 10000 });

      const cancelCheck = runTestingPhp(`
        require 'app/Config/database.php';
        $pdo = getDB();
        $row = $pdo->query("SELECT status, room_token FROM interview_schedules WHERE id = ${f7SchedId}")->fetch(PDO::FETCH_ASSOC);
        $notif = $pdo->query("SELECT title FROM notifications WHERE user_id = ${fx.extraUid} AND title LIKE '%Cancel%' ORDER BY id DESC LIMIT 1")->fetchColumn();
        echo json_encode(['status' => $row['status'] ?? '', 'token' => $row['room_token'], 'notif' => $notif ?: '']);
      `);
      const cancelParsed = JSON.parse(cancelCheck);
      expect(cancelParsed.status).toBe('cancelled');
      expect(cancelParsed.token).toBeNull();
      expect(cancelParsed.notif).toMatch(/Cancel/i);

      // Submit debrief feedback on seeded active interview schedId
      const fbTrigger = recPage.locator(`[data-csp-click="openFeedbackModal"][data-csp-arg0="${fx.schedId}"]`).first();
      const fbModal = recPage.locator('#recFeedbackModal');
      await assertModalCloseUX(recPage, fbTrigger, fbModal, fbModal.locator('[data-csp-click="closeFeedbackModal"]').first());
      await fbTrigger.click();
      await fbModal.locator('textarea[name="feedback"]').fill('F7 Clean technical architecture evaluation.');
      await fbModal.locator('button[type="submit"]').click();
      await expect(recPage.locator('body')).toContainText(/updated|feedback|saved/i, { timeout: 10000 });

      // Authorized Recruiter joins Interview Room (200)
      const roomRes = await recPage.request.get(`/interview/room/${fx.roomToken}`);
      expect(roomRes.status()).toBe(200);
      await recPage.goto(`/interview/room/${fx.roomToken}`, { waitUntil: 'domcontentloaded' });
      await expect(recPage.locator('body')).not.toContainText('403 Forbidden');

      // Authorized Seeker joins Interview Room (200); Non-participant Seeker B & Recruiter B blocked (403)
      const { context: sCtx, page: sPage } = await openRole(browser, 'jobseeker', baseURL);
      try {
        const sRoom = await sPage.request.get(`/interview/room/${fx.roomToken}`);
        expect(sRoom.status()).toBe(200);
      } finally {
        await sCtx.close();
      }

      const { context: sbCtx, page: sbPage } = await openRole(browser, 'seeker_b', baseURL);
      try {
        const sbRoom = await sbPage.request.get(`/interview/room/${fx.roomToken}`);
        expect(sbRoom.status()).toBe(403);
      } finally {
        await sbCtx.close();
      }

      const { context: rbCtx, page: rbPage } = await openRole(browser, 'recruiter_b', baseURL);
      try {
        const rbRoom = await rbPage.request.get(`/interview/room/${fx.roomToken}`);
        expect(rbRoom.status()).toBe(403);
      } finally {
        await rbCtx.close();
      }

      expect(mon.consoleErrors, `Console errors: ${mon.consoleErrors.join('; ')}`).toEqual([]);
      expect(mon.pageErrors, `Page errors: ${mon.pageErrors.join('; ')}`).toEqual([]);
      expect(mon.serverErrors, `5xx errors: ${mon.serverErrors.join('; ')}`).toEqual([]);
    } finally {
      await recCtx.close();
    }
  });

  test('4. Talent Search (Rule #13 Boost, Rule #12 Block/Hidden), Rule #11 Messaging & Rule #3 Resume Quota', async ({ browser, baseURL }) => {
    const { context, page } = await openRole(browser, 'recruiter_approved', baseURL);
    const mon = attachRuntimeMonitors(page);

    try {
      // Search "F7PHP": Boosted (40%) MUST rank #1 ahead of Cold (90%), while Hidden & Blocked are absent!
      await page.goto('/recruiter/talent-search?search=F7PHP', { waitUntil: 'domcontentloaded' });
      const text = await page.locator('#dashboard-tab-content').innerText();
      expect(text).toContain('F7 Boosted Talent');
      expect(text).toContain('F7 Cold Search Talent');
      expect(text).not.toContain('F7 Hidden Candidate');
      expect(text).not.toContain('F7 Blocked Candidate');

      const boostIdx = text.indexOf('F7 Boosted Talent');
      const coldIdx = text.indexOf('F7 Cold Search Talent');
      expect(boostIdx).toBeGreaterThan(-1);
      expect(coldIdx).toBeGreaterThan(boostIdx);

      // BUG-F07-02: Axe WCAG 2.1 AA contrast check on Talent Search (verified skill #00b386)
      await assertAxeClean(page, '/recruiter/talent-search');

      // Rule #12: Direct /recruiter/candidate/{hidden|blocked} returns 403
      expect((await page.request.get(`/recruiter/candidate/${fx.hiddenUid}`)).status()).toBe(403);
      expect((await page.request.get(`/recruiter/candidate/${fx.blockedUid}`)).status()).toBe(403);

      // Rule #11: /messages/start allowed for applicant seeker, blocked for cold non-applicant & blocked candidate
      const csrf = await getCsrfToken(page);
      const coldMsgRes = await page.request.post('/messages/start', {
        form: { seeker_id: String(fx.coldUid), body: 'Unauthorized cold outreach', _csrf_token: csrf },
        maxRedirects: 0,
      });
      const convColdCount = Number(
        runTestingPhp(`
          require 'app/Config/database.php';
          echo (int)getDB()->query("SELECT COUNT(*) FROM conversations WHERE recruiter_id = ${fx.recruiterId} AND seeker_id = ${fx.coldUid}")->fetchColumn();
        `)
      );
      expect(convColdCount, 'Cold /messages/start must be blocked by Rule #11').toBe(0);
      expect(coldMsgRes.status()).toBeLessThan(500);

      const appMsgRes = await page.request.post('/messages/start', {
        form: { seeker_id: String(fx.seekerId), job_id: String(fx.jobId), body: 'F7 applicant outreach message', _csrf_token: csrf },
        maxRedirects: 0,
      });
      expect(appMsgRes.status()).toBe(302);
      expect(appMsgRes.headers()['location'] || '').toContain('/messages/');

      // BUG-F07-06 (Rule #3): Viewing /recruiter/candidate/{id} MUST NOT bypass paid resume quota!
      runTestingPhp(`
        require 'app/Config/database.php';
        $pdo = getDB();
        $pdo->prepare("UPDATE user_subscriptions SET resumes_viewed = 0, resume_view_limit = 1 WHERE user_id = ? AND status = 'active'")->execute([${fx.recruiterId}]);
        $pdo->prepare("DELETE FROM profile_views WHERE viewer_id = ?")->execute([${fx.recruiterId}]);
        $pdo->prepare("DELETE FROM activity_log WHERE user_id = ? AND action = 'resume_unlocked'")->execute([${fx.recruiterId}]);
      `);

      // Step A: Open Cold Candidate Profile HTML (logs profile view analytics)
      await page.goto(`/recruiter/candidate/${fx.coldUid}`, { waitUntil: 'domcontentloaded' });
      await expect(page.locator('body')).toContainText('F7 Cold Search Talent');

      // Step B: Downloading cold candidate's resume MUST consume quota (0 -> 1) even though profile was just viewed!
      const dl1 = await page.request.get(`/resume/download/${fx.coldResume}`, { maxRedirects: 0 });
      expect(dl1.status()).toBe(200);
      expect((await dl1.body()).slice(0, 5).toString('utf8')).toBe('%PDF-');
      const viewedAfter1 = Number(
        runTestingPhp(`require 'app/Config/database.php'; echo (int)getDB()->query("SELECT resumes_viewed FROM user_subscriptions WHERE user_id = ${fx.recruiterId} AND status = 'active' LIMIT 1")->fetchColumn();`)
      );
      expect(viewedAfter1, 'Opening candidateProfile must NOT bypass resume_view_limit quota').toBe(1);

      // Step C: Repeat download of same already-unlocked resume MUST deduplicate (remains 1)
      const dl1Again = await page.request.get(`/resume/download/${fx.coldResume}`, { maxRedirects: 0 });
      expect(dl1Again.status()).toBe(200);
      const viewedAfterRepeat = Number(
        runTestingPhp(`require 'app/Config/database.php'; echo (int)getDB()->query("SELECT resumes_viewed FROM user_subscriptions WHERE user_id = ${fx.recruiterId} AND status = 'active' LIMIT 1")->fetchColumn();`)
      );
      expect(viewedAfterRepeat).toBe(1);

      // Step D: Open Boosted Candidate Profile HTML, then attempt resume download while quota exhausted (1 / 1) -> MUST BE DENIED!
      await page.goto(`/recruiter/candidate/${fx.boostedUid}`, { waitUntil: 'domcontentloaded' });
      await expect(page.locator('body')).toContainText('F7 Boosted Talent');
      const dlExhausted = await page.request.get(`/resume/download/${fx.boostedResume}`, { maxRedirects: 0 });
      expect(dlExhausted.status(), 'Exhausted quota recruiter must NOT download 2nd candidate resume after profile view').toBe(302);
      expect(dlExhausted.headers()['location'] || '').toContain('/dashboard');

      // Step E: Applicant's own job application resume MUST still download cleanly even at 1/1 limit
      const dlApplicant = await page.request.get('/resume/download/f1_seeker_resume.pdf', { maxRedirects: 0 });
      expect(dlApplicant.status()).toBe(200);

      expect(mon.consoleErrors, `Console errors: ${mon.consoleErrors.join('; ')}`).toEqual([]);
      expect(mon.pageErrors, `Page errors: ${mon.pageErrors.join('; ')}`).toEqual([]);
      expect(mon.serverErrors, `5xx errors: ${mon.serverErrors.join('; ')}`).toEqual([]);
    } finally {
      await context.close();
    }
  });

  test('5. Cross-Role RBAC, Recruiter B IDOR & CSRF 419 Security Matrix', async ({ browser, baseURL }) => {
    // Anonymous redirects
    const { context: anonCtx, page: anonPage } = await openRole(browser, 'anonymous', baseURL);
    try {
      for (const route of [
        '/recruiter/applicants',
        `/recruiter/applicants/${fx.jobId}`,
        `/recruiter/jobs/${fx.jobId}/kanban`,
        '/recruiter/interviews',
        '/recruiter/talent-search',
        `/recruiter/candidate/${fx.coldUid}`,
      ]) {
        const res = await anonPage.request.get(route, { maxRedirects: 0 });
        expect(res.status(), `Anonymous ${route}`).toBe(302);
        expect(res.headers()['location'] || '').toContain('/login');
      }
    } finally {
      await anonCtx.close();
    }

    // Job Seeker blocked from Recruiter pipeline routes
    const { context: sCtx, page: sPage } = await openRole(browser, 'jobseeker', baseURL);
    try {
      for (const route of [
        `/recruiter/applicants/${fx.jobId}`,
        `/recruiter/jobs/${fx.jobId}/kanban`,
        '/recruiter/interviews',
        '/recruiter/talent-search',
      ]) {
        const res = await sPage.request.get(route, { maxRedirects: 0 });
        expect(res.status(), `Seeker blocked at ${route}`).toBe(403);
      }
    } finally {
      await sCtx.close();
    }

    // Recruiter B IDOR across Recruiter A's job/applicants/interviews + invalid CSRF 419
    const { context: rbCtx, page: rbPage } = await openRole(browser, 'recruiter_b', baseURL);
    try {
      await rbPage.goto('/recruiter/dashboard', { waitUntil: 'domcontentloaded' });
      const csrfB = await getCsrfToken(rbPage);

      const idorAppView = await rbPage.request.get(`/recruiter/applicants/${fx.jobId}`, { maxRedirects: 0 });
      expect(idorAppView.status()).toBe(302);

      const idorKanban = await rbPage.request.get(`/recruiter/jobs/${fx.jobId}/kanban`, { maxRedirects: 0 });
      expect(idorKanban.status()).toBe(302);

      const idorExport = await rbPage.request.get(`/recruiter/applicants/${fx.jobId}/export?format=csv`, { maxRedirects: 0 });
      expect(idorExport.status()).toBe(302);

      const idorDetails = await rbPage.request.get(`/recruiter/applicants/details/${fx.appSeekerId}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
      });
      expect(idorDetails.status()).toBe(403);

      const idorStatus = await rbPage.request.post('/api/v1/recruiter/applicants/status', {
        form: { application_id: String(fx.appSeekerId), status: 'rejected', _csrf_token: csrfB },
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfB },
      });
      expect(idorStatus.status()).toBe(403);

      const idorNotes = await rbPage.request.post('/recruiter/applicants/save-notes', {
        form: { application_id: String(fx.appSeekerId), rating: '1', notes: 'Tamper', _csrf_token: csrfB },
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfB },
      });
      expect(idorNotes.status()).toBe(403);

      const idorResched = await rbPage.request.post(`/recruiter/interview/reschedule/${fx.schedId}`, {
        form: { interview_date: futureDate(6), interview_time: '12:00', _csrf_token: csrfB },
        maxRedirects: 0,
      });
      expect([302, 403]).toContain(idorResched.status());

      // Invalid CSRF -> 419
      const badCsrf = await rbPage.request.post('/api/v1/recruiter/applicants/status', {
        form: { application_id: String(fx.appSeekerId), status: 'rejected', _csrf_token: 'invalid-csrf-token' },
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': 'invalid-csrf-token' },
      });
      expect(badCsrf.status()).toBe(419);
    } finally {
      await rbCtx.close();
    }
  });

  test('6. Multi-Viewport Responsive (360..1920px), Axe AA, Touch >=44px, Dup-IDs & Keyboard Tab', async ({ browser, baseURL }) => {
    const { context, page } = await openRole(browser, 'recruiter_approved', baseURL);
    const mon = attachRuntimeMonitors(page);
    const failures: string[] = [];

    try {
      const screens = [
        { slug: '01-applicants', url: `/recruiter/applicants/${fx.jobId}` },
        { slug: '02-kanban', url: `/recruiter/jobs/${fx.kanbanJobId}/kanban` },
        { slug: '03-interviews', url: '/recruiter/interviews' },
        { slug: '04-talent-search', url: '/recruiter/talent-search?search=F7PHP' },
        { slug: '05-candidate-profile', url: `/recruiter/candidate/${fx.coldUid}` },
      ];

      for (const vp of VIEWPORTS) {
        await page.setViewportSize({ width: vp, height: vp >= 1024 ? 900 : 844 });

        for (const scr of screens) {
          await page.goto(scr.url, { waitUntil: 'domcontentloaded' });
          await page.waitForTimeout(300);

          await page.screenshot({
            path: path.join(SHOTS_DIR, `${scr.slug}-${vp}.png`),
            fullPage: false,
          });

          const m = await measureLayout(page);
          if (m.scrollWidth > m.clientWidth + 2) {
            failures.push(`Horizontal overflow on ${scr.url} at ${vp}px: ${m.scrollWidth} > ${m.clientWidth}`);
          }

          if (scr.slug === '05-candidate-profile' && vp <= 768) {
            const profileFit = await page.evaluate(() => {
              const grid = document.querySelector('#dashboard-tab-content .grid-3') as HTMLElement | null;
              const col2 = document.querySelector('#dashboard-tab-content .grid-col-2') as HTMLElement | null;
              if (!grid || !col2) return { ok: true, cols: '', colWidth: 0, gridWidth: 0 };
              const cs = getComputedStyle(grid).gridTemplateColumns.trim();
              return {
                ok: col2.getBoundingClientRect().width >= grid.getBoundingClientRect().width - 4 && col2.getBoundingClientRect().right <= window.innerWidth + 2,
                cols: cs,
                colWidth: Math.round(col2.getBoundingClientRect().width),
                gridWidth: Math.round(grid.getBoundingClientRect().width),
              };
            });
            if (!profileFit.ok) {
              failures.push(`candidate-profile .grid-col-2 broke layout at ${vp}px (cols="${profileFit.cols}", col=${profileFit.colWidth}, grid=${profileFit.gridWidth})`);
            }
          }

          try {
            await assertNoDuplicateHtmlIds(page, `${scr.slug}@${vp}px`);
          } catch (e: unknown) {
            failures.push(e instanceof Error ? e.message : String(e));
          }

          if (vp === 1366) {
            try {
              await assertAxeClean(page, `${scr.slug}@1366px`);
            } catch (e: unknown) {
              failures.push(e instanceof Error ? e.message : String(e));
            }
            try {
              await assertKeyboardFocusWorks(page, `${scr.slug}@1366px`, 4);
            } catch (e: unknown) {
              failures.push(e instanceof Error ? e.message : String(e));
            }
          }

          if (vp <= 390) {
            try {
              await assertTouchTargetsAtMobile(page, `${scr.slug}@${vp}px`);
            } catch (e: unknown) {
              failures.push(e instanceof Error ? e.message : String(e));
            }
            if (scr.slug === '01-applicants') {
              try {
                await page.locator(`[data-csp-click="openStatusModal"][data-csp-arg0="${fx.extraAppId}"]`).first().click();
                const closeRect = await page.locator('#statusModal .nh-appl-modal-close').boundingBox();
                if (!closeRect || closeRect.width < 42 || closeRect.height < 42) {
                  failures.push(`Status modal close button ${JSON.stringify(closeRect)} < 44px at ${vp}px`);
                }
                await page.locator('#statusModal .nh-appl-modal-close').click();
              } catch (e: unknown) {
                failures.push(`Status modal close check failed at ${vp}px: ${e instanceof Error ? e.message : String(e)}`);
              }
            } else if (scr.slug === '02-kanban') {
              try {
                await page.locator(`.kanban-card[data-id="${fx.kanbanAppId}"] .kanban-card-top`).click();
                await expect(page.locator('#candidateDetailsDrawer')).toHaveClass(/active/);
                const dCloseRect = await page.locator('.kanban-drawer-close').boundingBox();
                if (!dCloseRect || dCloseRect.width < 42 || dCloseRect.height < 42) {
                  failures.push(`Kanban drawer close button ${JSON.stringify(dCloseRect)} < 44px at ${vp}px`);
                }
                await page.locator('.kanban-drawer-close').click();
              } catch (e: unknown) {
                failures.push(`Kanban drawer close check failed at ${vp}px: ${e instanceof Error ? e.message : String(e)}`);
              }
            }
          }
        }
      }

      expect(failures, `Completeness failures:\n${failures.join('\n')}`).toEqual([]);
      expect(mon.consoleErrors, `Console errors: ${mon.consoleErrors.join('; ')}`).toEqual([]);
      expect(mon.pageErrors, `Page errors: ${mon.pageErrors.join('; ')}`).toEqual([]);
      expect(mon.serverErrors, `5xx errors: ${mon.serverErrors.join('; ')}`).toEqual([]);
    } finally {
      await context.close();
    }
  });
});
