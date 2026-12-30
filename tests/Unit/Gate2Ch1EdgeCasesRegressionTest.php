<?php
namespace Tests\Unit;

require_once dirname(__DIR__) . '/TestCase.php';

use Tests\TestCase;
use App\Services\ReportService;
use App\Services\SiteSearchService;
use AIGenerationService;
use DocumentParserService;
use Notification;
use ResumeParserService;
use TeamAccessService;
use Cache;
use PDO;

/**
 * Gate 2 Empirical Challenger (Shard 1) Regression Tests:
 * - BUG-A06-05: AIGenerationService::setPrimaryUserResume() boundary (0, negative, nonexistent, IDOR, valid switch)
 * - BUG-A06-06: ResumeParserService full tech stack detection + DocumentParserService::pdfToText() wide single-line MediaBox overflow
 * - BUG-A10-03: ReportService seated teammate vs unseated (company_id=NULL) vs revoked/unseated vs other company + soft-deleted exclusions
 * - BUG-A18-02: Notification::send() empty-link deduplication & 60-second expiry boundary
 * - BUG-A07-05: SiteSearchService single-emoji ('🚀'), j.slug match, LIKE wildcard ('%', '_') escaping, suspended & rejected-doc exclusion
 */
class Gate2Ch1EdgeCasesRegressionTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        $activeDb = (string)(getenv('DB_TEST_NAME') ?: getenv('DB_NAME') ?: '');
        if (strcasecmp($activeDb, 'nexhire_db') === 0) {
            $this->fail('Refusing to run Gate2Ch1EdgeCasesRegressionTest against nexhire_db.');
        }
    }

    public function testSetPrimaryUserResumeBoundaryAndIdor(): void {
        if (!$this->db) {
            $this->markTestSkipped('Database connection unavailable.');
            return;
        }
        require_once dirname(__DIR__, 2) . '/app/Services/AIGenerationService.php';
        if ($this->db->inTransaction()) {
            $this->db->rollBack();
        }

        $uniq = bin2hex(random_bytes(4));
        $passHash = password_hash('EdgePass#123', PASSWORD_BCRYPT, ['cost' => 4]);
        $userIds = [];

        try {
            $insUser = $this->db->prepare("
                INSERT INTO users (full_name, email, mobile, mobile_hash, password_hash, role, status, email_verified, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, 'jobseeker', 'active', 1, NOW(), NOW())
            ");
            $mA = '93' . str_pad((string)random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
            $insUser->execute(['Edge Seeker A', "edge_a_{$uniq}@example.test", $mA, hash('sha256', $mA), $passHash]);
            $seekerA = (int)$this->db->lastInsertId();
            $userIds[] = $seekerA;

            $mB = '93' . str_pad((string)random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
            $insUser->execute(['Edge Seeker B', "edge_b_{$uniq}@example.test", $mB, hash('sha256', $mB), $passHash]);
            $seekerB = (int)$this->db->lastInsertId();
            $userIds[] = $seekerB;

            $insRes = $this->db->prepare("INSERT INTO user_resumes (user_id, title, template, is_primary, profile_data, education_data, experience_data, skills_data, settings_data) VALUES (?, ?, '1', ?, '{}', '[]', '[]', '[]', '{}')");
            $insRes->execute([$seekerA, 'A1', 1]);
            $resA1 = (int)$this->db->lastInsertId();
            $insRes->execute([$seekerA, 'A2', 0]);
            $resA2 = (int)$this->db->lastInsertId();
            $insRes->execute([$seekerB, 'B1', 1]);
            $resB1 = (int)$this->db->lastInsertId();

            $this->assertFalse(AIGenerationService::setPrimaryUserResume(0, $seekerA));
            $this->assertFalse(AIGenerationService::setPrimaryUserResume(-5, $seekerA));
            $this->assertFalse(AIGenerationService::setPrimaryUserResume(9999999, $seekerA));
            $this->assertFalse(AIGenerationService::setPrimaryUserResume($resB1, $seekerA), 'Cross-user IDOR must be rejected.');

            $this->assertSame(1, (int)$this->db->query("SELECT is_primary FROM user_resumes WHERE id = {$resB1}")->fetchColumn());

            $this->assertTrue(AIGenerationService::setPrimaryUserResume($resA2, $seekerA));
            $this->assertSame(0, (int)$this->db->query("SELECT is_primary FROM user_resumes WHERE id = {$resA1}")->fetchColumn());
            $this->assertSame(1, (int)$this->db->query("SELECT is_primary FROM user_resumes WHERE id = {$resA2}")->fetchColumn());
            $this->assertSame(1, (int)$this->db->query("SELECT is_primary FROM user_resumes WHERE id = {$resB1}")->fetchColumn());
        } finally {
            if (!empty($userIds)) {
                $ph = implode(',', array_fill(0, count($userIds), '?'));
                $this->db->prepare("DELETE FROM user_resumes WHERE user_id IN ({$ph})")->execute($userIds);
                $this->db->prepare("DELETE FROM users WHERE id IN ({$ph})")->execute($userIds);
            }
        }
    }

    public function testResumeParserTechStackAndWideSingleLinePdfExtraction(): void {
        require_once dirname(__DIR__, 2) . '/app/Services/ResumeParserService.php';
        require_once dirname(__DIR__, 2) . '/app/Services/DocumentParserService.php';

        $text = "Alex Dev\nalex@example.test\nSenior Engineer\nStack: MySQL, PostgreSQL, SQLite, Next.js, Tailwind CSS.\n";
        $heur = ResumeParserService::parseResumeTextFallback($text);
        $heurSkills = array_map('strtolower', array_column($heur['skills_data'] ?? [], 'skill_name'));
        $norm = ResumeParserService::normalizeParsedData(['profile_data' => ['full_name' => 'Alex Dev']], $text);
        $normSkills = array_map('strtolower', array_column($norm['skills_data'] ?? [], 'skill_name'));

        foreach (['mysql', 'postgresql', 'sqlite', 'next.js', 'tailwind'] as $tech) {
            $this->assertContains($tech, $heurSkills, "Heuristic parser missing {$tech}");
            $this->assertContains($tech, $normSkills, "normalizeParsedData missing {$tech}");
        }

        // Wide single-line PDF exceeding 612pt MediaBox width
        $wideLine = "Jane Doe Senior Software Engineer Skills PHP MySQL PostgreSQL SQLite Next.js Tailwind Laravel Docker Kubernetes GraphQL TypeScript Experience Principal Engineer at Acme Corp 2020-2026 building scalable web applications and distributed systems";
        $stream = "BT\n/F1 12 Tf\n20 750 Td\n({$wideLine}) Tj\nET";
        $objs = [
            "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
            "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n",
            "4 0 obj\n<< /Length " . strlen($stream) . " >>\nstream\n{$stream}\nendstream\nendobj\n",
            "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objs as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objs); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";

        $tmpPdf = sys_get_temp_dir() . '/wide_single_line_' . bin2hex(random_bytes(4)) . '.pdf';
        file_put_contents($tmpPdf, $pdf);
        try {
            $extracted = DocumentParserService::pdfToText($tmpPdf);
            $this->assertStringContainsString('MySQL', $extracted);
            $this->assertStringContainsString('Tailwind', $extracted);
            $this->assertStringContainsString('distributed systems', $extracted);
        } finally {
            @unlink($tmpPdf);
        }
    }

    public function testReportServiceSeatedVsUnseatedAndSoftDeleteIsolation(): void {
        if (!$this->db) {
            $this->markTestSkipped('Database connection unavailable.');
            return;
        }
        require_once dirname(__DIR__, 2) . '/app/Services/ReportService.php';
        require_once dirname(__DIR__, 2) . '/app/Services/TeamAccessService.php';
        if ($this->db->inTransaction()) {
            $this->db->rollBack();
        }

        $uniq = bin2hex(random_bytes(4));
        $passHash = password_hash('RepPass#123', PASSWORD_BCRYPT, ['cost' => 4]);
        $userIds = [];
        $companyIds = [];
        $jobIds = [];

        try {
            $insUser = $this->db->prepare("
                INSERT INTO users (full_name, email, mobile, mobile_hash, password_hash, role, status, email_verified, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, 'active', 1, NOW(), NOW())
            ");
            $mkUser = function (string $name, string $role) use ($insUser, $uniq, $passHash, &$userIds): int {
                $m = '92' . str_pad((string)random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
                $insUser->execute([$name, strtolower(str_replace(' ', '_', $name)) . "_{$uniq}@example.test", $m, hash('sha256', $m), $passHash, $role]);
                $id = (int)$this->db->lastInsertId();
                $userIds[] = $id;
                return $id;
            };

            $recOwner = $mkUser('Rep Owner', 'recruiter');
            $recMate  = $mkUser('Rep Mate', 'recruiter');
            $recNoCo  = $mkUser('Rep NoCo', 'recruiter');
            $recRev   = $mkUser('Rep Revoked', 'recruiter');
            $recOther = $mkUser('Rep Other', 'recruiter');
            $seeker   = $mkUser('Rep Seeker', 'jobseeker');

            $insCo = $this->db->prepare("INSERT INTO companies (name, slug, company_type, industry, city, is_verified, status, is_active, kyc_status, company_document_status, created_at) VALUES (?, ?, 'company', 'Tech', 'Pune', 1, 'active', 1, 'verified', 'approved', NOW())");
            $insCo->execute(['RepCo1_' . $uniq, 'rep-co1-' . $uniq]);
            $co1 = (int)$this->db->lastInsertId();
            $companyIds[] = $co1;

            $insCo->execute(['RepCo2_' . $uniq, 'rep-co2-' . $uniq]);
            $co2 = (int)$this->db->lastInsertId();
            $companyIds[] = $co2;

            $insCo->execute(['RepSoloCo_' . $uniq, 'rep-solo-' . $uniq]);
            $coSolo = (int)$this->db->lastInsertId();
            $companyIds[] = $coSolo;

            $insRp = $this->db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, designation, account_type, owner_document_status, created_at) VALUES (?, ?, 'HR', 'company', 'approved', NOW())");
            $insRp->execute([$recOwner, $co1]);
            $insRp->execute([$recMate, $co1]);
            $insRp->execute([$recNoCo, null]);
            $insRp->execute([$recRev, $co1]);
            $insRp->execute([$recOther, $co2]);

            $insSeat = $this->db->prepare("INSERT INTO company_team_members (company_id, user_id, invited_by, email, full_name, team_role, status, invited_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
            $insSeat->execute([$co1, $recOwner, $recOwner, "o_{$uniq}@example.test", 'Owner', 'owner', 'active']);
            $insSeat->execute([$co1, $recMate, $recOwner, "m_{$uniq}@example.test", 'Mate', 'hiring_manager', 'active']);
            $insSeat->execute([$co1, $recRev, $recOwner, "r_{$uniq}@example.test", 'Rev', 'hiring_manager', 'revoked']);

            $catId = (int)($this->db->query("SELECT id FROM job_categories LIMIT 1")->fetchColumn() ?: 1);
            $insJob = $this->db->prepare("INSERT INTO jobs (company_id, recruiter_id, title, slug, description, category_id, city, work_type, job_type, status, created_at, updated_at, deleted_at) VALUES (?, ?, ?, ?, 'Desc', ?, 'Pune', 'remote', 'full_time', 'active', NOW(), NOW(), ?)");
            $mkJob = function (int $cid, int $rid, string $title, ?string $del = null) use ($insJob, $catId, $uniq, &$jobIds): int {
                $insJob->execute([$cid, $rid, $title, 'rep-' . $uniq . '-' . count($jobIds) . '-' . random_int(10, 99), $catId, $del]);
                $id = (int)$this->db->lastInsertId();
                $jobIds[] = $id;
                return $id;
            };

            $jOwner = $mkJob($co1, $recOwner, 'Owner Job');
            $jMate  = $mkJob($co1, $recMate, 'Mate Job');
            $jDel   = $mkJob($co1, $recOwner, 'Deleted Job', date('Y-m-d H:i:s'));
            $jSolo  = $mkJob($coSolo, $recNoCo, 'Solo Job');
            $jSoloOther = $mkJob($coSolo, $recOwner, 'SoloCo Other Job');
            $jRev   = $mkJob($co1, $recRev, 'Revoked Own Job');
            $jOther = $mkJob($co2, $recOther, 'Other Co Job');

            $insApp = $this->db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, status, applied_at, deleted_at) VALUES (?, ?, 'applied', NOW(), ?)");
            $insApp->execute([$jOwner, $seeker, null]);
            $insApp->execute([$jOwner, $mkUser('Rep Seeker 2', 'jobseeker'), date('Y-m-d H:i:s')]);
            $insApp->execute([$jMate, $seeker, null]);
            $insApp->execute([$jDel, $seeker, null]);
            $insApp->execute([$jSolo, $seeker, null]);
            $insApp->execute([$jRev, $seeker, null]);
            $insApp->execute([$jOther, $seeker, null]);

            TeamAccessService::clearMemberContextCache();
            Cache::flush();

            $filters = ['date_from' => date('Y-m-d', strtotime('-1 day')), 'date_to' => date('Y-m-d')];

            // Seated teammate sees Co1 non-deleted jobs (Owner + Mate + Rev) and excludes Deleted Job & Other Co
            $mateJobs = array_map('intval', array_column(ReportService::getJobsReport($filters, 'recruiter', $recMate)['rows'], 'id'));
            $this->assertContains($jOwner, $mateJobs);
            $this->assertContains($jMate, $mateJobs);
            $this->assertNotContains($jDel, $mateJobs);
            $this->assertNotContains($jOther, $mateJobs);

            $mateApps = ReportService::getApplicationsReport($filters, 'recruiter', $recMate)['rows'];
            $mateAppJobIds = array_map('intval', array_column($mateApps, 'job_id'));
            $this->assertNotContains($jDel, $mateAppJobIds);
            $this->assertCount(3, $mateApps); // jOwner (1 active, 1 soft-deleted excluded) + jMate + jRev

            // Unseated recruiter (company_id=NULL) sees only own job
            $noCoJobs = array_map('intval', array_column(ReportService::getJobsReport($filters, 'recruiter', $recNoCo)['rows'], 'id'));
            $this->assertSame([$jSolo], $noCoJobs);
            $this->assertNotContains($jSoloOther, $noCoJobs);

            // Revoked teammate pointing at claimed Co1 fails closed to own recruiter_id only
            $revJobs = array_map('intval', array_column(ReportService::getJobsReport($filters, 'recruiter', $recRev)['rows'], 'id'));
            $this->assertSame([$jRev], $revJobs);
            $revSummary = ReportService::getSummaryDashboard(30, 'recruiter', $recRev);
            $this->assertSame(1, (int)$revSummary['cards']['jobs']['total']);
            $this->assertSame(1, (int)$revSummary['cards']['applications']['total']);
        } finally {
            if (!empty($jobIds)) {
                $ph = implode(',', array_fill(0, count($jobIds), '?'));
                $this->db->prepare("DELETE FROM job_applications WHERE job_id IN ({$ph})")->execute($jobIds);
                $this->db->prepare("DELETE FROM jobs WHERE id IN ({$ph})")->execute($jobIds);
            }
            if (!empty($companyIds)) {
                $ph = implode(',', array_fill(0, count($companyIds), '?'));
                $this->db->prepare("DELETE FROM company_team_members WHERE company_id IN ({$ph})")->execute($companyIds);
                $this->db->prepare("DELETE FROM recruiter_profiles WHERE company_id IN ({$ph})")->execute($companyIds);
                $this->db->prepare("DELETE FROM companies WHERE id IN ({$ph})")->execute($companyIds);
            }
            if (!empty($userIds)) {
                $ph = implode(',', array_fill(0, count($userIds), '?'));
                $this->db->prepare("DELETE FROM recruiter_profiles WHERE user_id IN ({$ph})")->execute($userIds);
                $this->db->prepare("DELETE FROM users WHERE id IN ({$ph})")->execute($userIds);
            }
        }
    }

    public function testNotificationDedupEmptyLinkAndWindowBoundary(): void {
        if (!$this->db) {
            $this->markTestSkipped('Database connection unavailable.');
            return;
        }
        $userId = (int)($this->db->query("SELECT id FROM users WHERE deleted_at IS NULL LIMIT 1")->fetchColumn() ?: 0);
        if ($userId <= 0) {
            $this->markTestSkipped('No seeded user available.');
            return;
        }

        $notif = new Notification();
        $uniq = bin2hex(random_bytes(4));
        $id1 = $notif->send($userId, "EmptyLink {$uniq}", "Msg {$uniq}", 'system', '');
        $id2 = $notif->send($userId, "EmptyLink {$uniq}", "Msg {$uniq}", 'system', '');
        $this->assertSame($id1, $id2, 'Empty-link unread notification within 60s must deduplicate.');

        $idDiffLink = $notif->send($userId, "EmptyLink {$uniq}", "Msg {$uniq}", 'system', '/jobs');
        $this->assertGreaterThan($id1, $idDiffLink, 'Different link must create a new notification.');

        $this->db->prepare("UPDATE notifications SET created_at = DATE_SUB(NOW(), INTERVAL 65 SECOND) WHERE id = ?")->execute([$id1]);
        $idAfterWindow = $notif->send($userId, "EmptyLink {$uniq}", "Msg {$uniq}", 'system', '');
        $this->assertGreaterThan($idDiffLink, $idAfterWindow, 'Notification older than 60s must not block new send.');
    }

    public function testSiteSearchEmojiSlugLikeEscapingAndRejectedCompanyExclusion(): void {
        if (!$this->db) {
            $this->markTestSkipped('Database connection unavailable.');
            return;
        }
        require_once dirname(__DIR__, 2) . '/app/Services/SiteSearchService.php';
        if ($this->db->inTransaction()) {
            $this->db->rollBack();
        }

        $uniq = bin2hex(random_bytes(4));
        $passHash = password_hash('SearchPass#123', PASSWORD_BCRYPT, ['cost' => 4]);
        $userId = 0;
        $companyIds = [];
        $jobIds = [];

        try {
            $m = '91' . str_pad((string)random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
            $this->db->prepare("INSERT INTO users (full_name, email, mobile, mobile_hash, password_hash, role, status, email_verified, created_at, updated_at) VALUES ('Search Rec', ?, ?, ?, ?, 'recruiter', 'active', 1, NOW(), NOW())")
                ->execute(["srch_{$uniq}@example.test", $m, hash('sha256', $m), $passHash]);
            $userId = (int)$this->db->lastInsertId();

            $insCo = $this->db->prepare("INSERT INTO companies (name, slug, company_type, industry, city, is_verified, status, is_active, kyc_status, company_document_status, created_at) VALUES (?, ?, 'company', 'Tech', 'Mumbai', 1, ?, ?, 'verified', ?, NOW())");
            $insCo->execute(["SrchActive_{$uniq}", "srch-act-{$uniq}", 'active', 1, 'approved']);
            $coOk = (int)$this->db->lastInsertId();
            $companyIds[] = $coOk;

            $insCo->execute(["SrchRejDoc_{$uniq}", "srch-rej-{$uniq}", 'active', 1, 'rejected']);
            $coRej = (int)$this->db->lastInsertId();
            $companyIds[] = $coRej;

            $catId = (int)($this->db->query("SELECT id FROM job_categories LIMIT 1")->fetchColumn() ?: 1);
            $insJob = $this->db->prepare("INSERT INTO jobs (company_id, recruiter_id, title, slug, description, category_id, city, work_type, job_type, status, created_at, updated_at) VALUES (?, ?, ?, ?, 'Desc', ?, 'Mumbai', 'remote', 'full_time', 'active', NOW(), NOW())");
            $mkJob = function (int $cid, string $title, string $slug) use ($insJob, $userId, $catId, &$jobIds): int {
                $insJob->execute([$cid, $userId, $title, $slug, $catId]);
                $id = (int)$this->db->lastInsertId();
                $jobIds[] = $id;
                return $id;
            };

            $jEmoji = $mkJob($coOk, "🚀 Rocket {$uniq}", "rocket-{$uniq}");
            $slugToken = "slugonly-tok-{$uniq}";
            $jSlug = $mkJob($coOk, "Generic Title", $slugToken);
            $jPct = $mkJob($coOk, "100% Bonus {$uniq}", "pct-{$uniq}");
            $jPctDecoy = $mkJob($coOk, "1000 Bonus {$uniq}", "pct-decoy-{$uniq}");
            $jUnder = $mkJob($coOk, "Role_Alpha_{$uniq}", "under-{$uniq}");
            $jUnderDecoy = $mkJob($coOk, "RoleXAlphaX{$uniq}", "under-decoy-{$uniq}");
            $jRej = $mkJob($coRej, "RejectedHidden_{$uniq}", "rej-{$uniq}");

            $emojiRes = SiteSearchService::searchEntities('🚀', 20, 10, 5, 5);
            $this->assertContains($jEmoji, array_column($emojiRes['jobs'], 'id'));

            $slugRes = SiteSearchService::searchEntities($slugToken, 10, 10, 5, 5);
            $this->assertContains($jSlug, array_column($slugRes['jobs'], 'id'));

            $pctRes = SiteSearchService::searchEntities('100%', 20, 10, 5, 5);
            $pctIds = array_column($pctRes['jobs'], 'id');
            $this->assertContains($jPct, $pctIds);
            $this->assertNotContains($jPctDecoy, $pctIds, 'Percent wildcard must be escaped.');

            $underRes = SiteSearchService::searchEntities("Role_Alpha_{$uniq}", 20, 10, 5, 5);
            $underIds = array_column($underRes['jobs'], 'id');
            $this->assertContains($jUnder, $underIds);
            $this->assertNotContains($jUnderDecoy, $underIds, 'Underscore wildcard must be escaped.');

            $rejCoRes = SiteSearchService::searchEntities("SrchRejDoc_{$uniq}", 10, 10, 5, 5);
            $this->assertEmpty($rejCoRes['companies'], 'Company with rejected documents must be excluded.');

            $rejJobRes = SiteSearchService::searchEntities("RejectedHidden_{$uniq}", 10, 10, 5, 5);
            $this->assertNotContains($jRej, array_column($rejJobRes['jobs'], 'id'), 'Job under rejected-doc company must be excluded.');
        } finally {
            if (!empty($jobIds)) {
                $ph = implode(',', array_fill(0, count($jobIds), '?'));
                $this->db->prepare("DELETE FROM jobs WHERE id IN ({$ph})")->execute($jobIds);
            }
            if (!empty($companyIds)) {
                $ph = implode(',', array_fill(0, count($companyIds), '?'));
                $this->db->prepare("DELETE FROM companies WHERE id IN ({$ph})")->execute($companyIds);
            }
            if ($userId > 0) {
                $this->db->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);
            }
        }
    }

    public function testAiControllerNonNumericIdsAndBearerSeekerAccess(): void {
        if (!$this->db) {
            $this->markTestSkipped('Database connection unavailable.');
            return;
        }
        require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
        require_once dirname(__DIR__, 2) . '/app/Controllers/AIController.php';
        if ($this->db->inTransaction()) {
            $this->db->rollBack();
        }

        $uniq = bin2hex(random_bytes(4));
        $passHash = password_hash('AiCtrl#123', PASSWORD_BCRYPT, ['cost' => 4]);
        $userIds = [];
        $origServer = $_SERVER;
        $origApiUser = $GLOBALS['api_user'] ?? null;
        $hadApiUser = array_key_exists('api_user', $GLOBALS);

        try {
            $insUser = $this->db->prepare("
                INSERT INTO users (full_name, email, mobile, mobile_hash, password_hash, role, status, email_verified, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, 'active', 1, NOW(), NOW())
            ");
            $mA = '90' . str_pad((string)random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
            $insUser->execute(['AI Seeker A', "ai_a_{$uniq}@example.test", $mA, hash('sha256', $mA), $passHash, 'jobseeker']);
            $seekerA = (int)$this->db->lastInsertId();
            $userIds[] = $seekerA;

            $mB = '90' . str_pad((string)random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
            $insUser->execute(['AI Seeker B', "ai_b_{$uniq}@example.test", $mB, hash('sha256', $mB), $passHash, 'jobseeker']);
            $seekerB = (int)$this->db->lastInsertId();
            $userIds[] = $seekerB;

            $mR = '90' . str_pad((string)random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
            $insUser->execute(['AI Recruiter', "ai_r_{$uniq}@example.test", $mR, hash('sha256', $mR), $passHash, 'recruiter']);
            $recId = (int)$this->db->lastInsertId();
            $userIds[] = $recId;

            $insRes = $this->db->prepare("INSERT INTO user_resumes (user_id, title, template, is_primary, profile_data, education_data, experience_data, skills_data, settings_data) VALUES (?, ?, '1', ?, '{}', '[]', '[]', '[]', '{}')");
            $insRes->execute([$seekerA, 'Bearer A1', 1]);
            $resA1 = (int)$this->db->lastInsertId();
            $insRes->execute([$seekerA, 'Bearer A2', 0]);
            $resA2 = (int)$this->db->lastInsertId();
            $insRes->execute([$seekerB, 'Bearer B1', 1]);
            $resB1 = (int)$this->db->lastInsertId();

            $_SERVER['REQUEST_URI'] = '/api/v1/seeker/resumes/set-primary/abc';
            $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer test.jwt.token';
            $GLOBALS['api_user'] = ['id' => $seekerA, 'role' => 'jobseeker'];

            $ctrl = new \AIController();

            $capture = static function (callable $fn): array {
                ob_start();
                $fn();
                $raw = (string)ob_get_clean();
                return json_decode($raw, true) ?: [];
            };

            // Non-numeric IDs must return 404 JSON without TypeError
            $rSetPrimaryAbc = $capture(static fn () => $ctrl->setPrimaryResume('abc'));
            $this->assertFalse($rSetPrimaryAbc['success'] ?? true);
            $this->assertSame('Resume not found.', $rSetPrimaryAbc['error'] ?? '');

            $_SERVER['REQUEST_URI'] = '/api/v1/seeker/resumes/get/abc';
            $rGetAbc = $capture(static fn () => $ctrl->getResume('abc'));
            $this->assertFalse($rGetAbc['success'] ?? true);
            $this->assertSame('Resume not found.', $rGetAbc['error'] ?? '');

            $_SERVER['REQUEST_URI'] = '/api/v1/seeker/resumes/delete/abc';
            $rDelAbc = $capture(static fn () => $ctrl->deleteResume('abc'));
            $this->assertFalse($rDelAbc['success'] ?? true);
            $this->assertSame('Resume not found.', $rDelAbc['error'] ?? '');

            $_SERVER['REQUEST_URI'] = '/api/resumes/parse-status/abc';
            $rParseAbc = $capture(static fn () => $ctrl->parseStatus('abc'));
            $this->assertFalse($rParseAbc['success'] ?? true);
            $this->assertSame('Parsing job not found.', $rParseAbc['error'] ?? '');

            // Bearer Seeker A: list, set-primary owned, and IDOR blocked
            $_SERVER['REQUEST_URI'] = '/api/v1/seeker/resumes/list';
            $rList = $capture(static fn () => $ctrl->listResumes());
            $this->assertTrue($rList['success'] ?? false);
            $this->assertCount(2, $rList['resumes'] ?? []);

            $_SERVER['REQUEST_URI'] = '/api/v1/seeker/resumes/set-primary/' . $resA2;
            $rOwned = $capture(static fn () => $ctrl->setPrimaryResume((string)$resA2));
            $this->assertTrue($rOwned['success'] ?? false);
            $this->assertSame(1, (int)$this->db->query("SELECT is_primary FROM user_resumes WHERE id = {$resA2}")->fetchColumn());
            $this->assertSame(0, (int)$this->db->query("SELECT is_primary FROM user_resumes WHERE id = {$resA1}")->fetchColumn());

            $_SERVER['REQUEST_URI'] = '/api/v1/seeker/resumes/set-primary/' . $resB1;
            $rIdor = $capture(static fn () => $ctrl->setPrimaryResume((string)$resB1));
            $this->assertFalse($rIdor['success'] ?? true);
            $this->assertSame(1, (int)$this->db->query("SELECT is_primary FROM user_resumes WHERE id = {$resB1}")->fetchColumn());

            // Recruiter Bearer denied
            $GLOBALS['api_user'] = ['id' => $recId, 'role' => 'recruiter'];
            $_SERVER['REQUEST_URI'] = '/api/v1/seeker/resumes/list';
            $rRec = $capture(static fn () => $ctrl->listResumes());
            $this->assertFalse($rRec['success'] ?? true);
            $this->assertSame('Access denied.', $rRec['error'] ?? '');
        } finally {
            $_SERVER = $origServer;
            if ($hadApiUser) {
                $GLOBALS['api_user'] = $origApiUser;
            } else {
                unset($GLOBALS['api_user']);
            }
            if (!empty($userIds)) {
                $ph = implode(',', array_fill(0, count($userIds), '?'));
                $this->db->prepare("DELETE FROM user_resumes WHERE user_id IN ({$ph})")->execute($userIds);
                $this->db->prepare("DELETE FROM users WHERE id IN ({$ph})")->execute($userIds);
            }
        }
    }
}

Gate2Ch1EdgeCasesRegressionTest::runSuite();
