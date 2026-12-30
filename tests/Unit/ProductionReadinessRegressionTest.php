<?php
namespace Tests\Unit;

require_once dirname(__DIR__) . '/TestCase.php';

use Tests\TestCase;
use App\Services\SiteSearchService;
use FraudReportService;
use Notification;
use ResumeParserService;
use PDO;

/**
 * Black-box regression tests for production-readiness audit fixes:
 * - FraudReportService::enforce(scope='company') sets is_active=0 AND status='inactive' + hides from SiteSearchService
 * - Notification::send() 60s unread deduplication (BUG-A18-02)
 * - ResumeParserService heuristic & normalization detects MySQL (BUG-A06-06)
 * - ResumeParserService::processResumeParseJob() unlinks temp file on terminal status (BUG-A06-04)
 */
class ProductionReadinessRegressionTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        $activeDb = (string)(getenv('DB_TEST_NAME') ?: getenv('DB_NAME') ?: '');
        if (strcasecmp($activeDb, 'nexhire_db') === 0) {
            $this->fail('Refusing to run ProductionReadinessRegressionTest against nexhire_db.');
        }
    }

    public function testFraudEnforceCompanySuspendsIsActiveAndStatusAndHidesFromSiteSearch(): void {
        if (!$this->db) {
            $this->markTestSkipped('Database connection unavailable.');
            return;
        }
        // FraudReportService::enforce() manages its own transaction
        if ($this->db->inTransaction()) {
            $this->db->rollBack();
        }

        $uniq = bin2hex(random_bytes(4));
        $passHash = password_hash('SmokePass#123', PASSWORD_BCRYPT, ['cost' => 4]);
        $createdUserIds = [];
        $companyId = 0;
        $jobId = 0;
        $reportId = 0;

        try {
            $insUser = $this->db->prepare("
                INSERT INTO users (full_name, email, mobile, mobile_hash, password_hash, role, status, email_verified, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, 'active', 1, NOW(), NOW())
            ");

            $recMob = '97' . str_pad((string)random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
            $insUser->execute(['Fraud Recruiter ' . $uniq, "fraud_rec_{$uniq}@example.test", $recMob, hash('sha256', $recMob), $passHash, 'recruiter']);
            $recId = (int)$this->db->lastInsertId();
            $createdUserIds[] = $recId;

            $repMob = '97' . str_pad((string)random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
            $insUser->execute(['Fraud Reporter ' . $uniq, "fraud_rep_{$uniq}@example.test", $repMob, hash('sha256', $repMob), $passHash, 'jobseeker']);
            $repId = (int)$this->db->lastInsertId();
            $createdUserIds[] = $repId;

            $admMob = '97' . str_pad((string)random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
            $insUser->execute(['Fraud Admin ' . $uniq, "fraud_adm_{$uniq}@example.test", $admMob, hash('sha256', $admMob), $passHash, 'admin']);
            $admId = (int)$this->db->lastInsertId();
            $createdUserIds[] = $admId;

            $companyName = 'FraudTargetCorp_' . $uniq;
            $this->db->prepare("
                INSERT INTO companies (name, slug, company_type, industry, city, is_verified, status, is_active, kyc_status, company_document_status, created_at)
                VALUES (?, ?, 'company', 'Technology', 'Bengaluru', 1, 'active', 1, 'verified', 'approved', NOW())
            ")->execute([$companyName, 'fraud-target-' . $uniq]);
            $companyId = (int)$this->db->lastInsertId();

            $this->db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, designation, account_type, owner_document_status, created_at) VALUES (?, ?, 'HR', 'company', 'approved', NOW())")
                     ->execute([$recId, $companyId]);

            $catId = (int)($this->db->query('SELECT id FROM job_categories LIMIT 1')->fetchColumn() ?: 1);
            $jobTitle = 'FraudTargetJob_' . $uniq;
            $this->db->prepare("
                INSERT INTO jobs (company_id, recruiter_id, title, slug, description, category_id, city, work_type, job_type, status, created_at, updated_at)
                VALUES (?, ?, ?, ?, 'Job under fraud review.', ?, 'Bengaluru', 'remote', 'full_time', 'active', NOW(), NOW())
            ")->execute([$companyId, $recId, $jobTitle, 'fraud-target-job-' . $uniq, $catId]);
            $jobId = (int)$this->db->lastInsertId();

            // Pre-condition: company & job appear in SiteSearchService
            $beforeSearch = SiteSearchService::searchEntities($companyName, 10, 10, 5, 5);
            $this->assertNotEmpty($beforeSearch['companies'], 'Company should be searchable before suspension.');

            $this->db->prepare("
                INSERT INTO fraud_reports (report_reference, reporter_id, target_type, target_id, reported_user_id, reported_company_id, reported_job_id, category, description, status, created_at)
                VALUES (?, ?, 'company', ?, ?, ?, ?, 'scam', 'Audit regression test', 'open', NOW())
            ")->execute(['FR-TST-' . strtoupper($uniq), $repId, $companyId, $recId, $companyId, $jobId]);
            $reportId = (int)$this->db->lastInsertId();

            $res = FraudReportService::enforce($reportId, 'suspend', 'company', 'Automated audit enforcement', $admId);
            $this->assertTrue($res['success'] ?? false, $res['message'] ?? 'FraudReportService::enforce failed');

            $compRow = $this->db->query("SELECT is_active, status FROM companies WHERE id = {$companyId}")->fetch(PDO::FETCH_ASSOC);
            $this->assertSame(0, (int)$compRow['is_active']);
            $this->assertSame('inactive', (string)$compRow['status']);

            $recRow = $this->db->query("SELECT status, session_version FROM users WHERE id = {$recId}")->fetch(PDO::FETCH_ASSOC);
            $this->assertSame('suspended', (string)$recRow['status']);
            $this->assertGreaterThanOrEqual(2, (int)$recRow['session_version']);

            $jobStatus = (string)$this->db->query("SELECT status FROM jobs WHERE id = {$jobId}")->fetchColumn();
            $this->assertSame('removed', $jobStatus);

            $afterSearch = SiteSearchService::searchEntities($companyName, 10, 10, 5, 5);
            $this->assertEmpty($afterSearch['companies'], 'Suspended company must be hidden from SiteSearchService.');
            $this->assertEmpty($afterSearch['jobs'], 'Removed company jobs must be hidden from SiteSearchService.');
        } finally {
            if ($reportId > 0) $this->db->prepare("DELETE FROM fraud_reports WHERE id = ?")->execute([$reportId]);
            if ($jobId > 0) $this->db->prepare("DELETE FROM jobs WHERE id = ?")->execute([$jobId]);
            if ($companyId > 0) {
                $this->db->prepare("DELETE FROM recruiter_profiles WHERE company_id = ?")->execute([$companyId]);
                $this->db->prepare("DELETE FROM companies WHERE id = ?")->execute([$companyId]);
            }
            if (!empty($createdUserIds)) {
                $ph = implode(',', array_fill(0, count($createdUserIds), '?'));
                $this->db->prepare("DELETE FROM notifications WHERE user_id IN ({$ph})")->execute($createdUserIds);
                $this->db->prepare("DELETE FROM users WHERE id IN ({$ph})")->execute($createdUserIds);
            }
        }
    }

    public function testNotificationSendDeduplicatesIdenticalUnreadWithin60Seconds(): void {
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
        $title = "Dedup Alert {$uniq}";
        $msg = "Identical notification body {$uniq}";
        $link = "/seeker/applications?t={$uniq}";

        $id1 = $notif->send($userId, $title, $msg, 'system', $link);
        $id2 = $notif->send($userId, $title, $msg, 'system', $link);

        $this->assertGreaterThan(0, $id1);
        $this->assertSame($id1, $id2, 'Second identical unread send within 60s must return existing ID.');

        $cntStmt = $this->db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = ? AND message = ?");
        $cntStmt->execute([$userId, $title, $msg]);
        $this->assertSame(1, (int)$cntStmt->fetchColumn());

        // Marking the first notification read allows a subsequent send to create a new row
        $notif->markRead($id1, $userId);
        $id3 = $notif->send($userId, $title, $msg, 'system', $link);
        $this->assertGreaterThan($id1, $id3);
    }

    public function testResumeParserDetectsMySqlInHeuristicsAndNormalization(): void {
        require_once dirname(__DIR__, 2) . '/app/Services/ResumeParserService.php';

        $text = "John Doe\njohn.doe@example.test\nSenior Backend Engineer\nBuilt scalable APIs with PHP 8, MySQL, PostgreSQL, and TypeScript.\n";
        $heuristic = ResumeParserService::parseResumeTextFallback($text);
        $heuristicSkills = array_map('strtolower', array_column($heuristic['skills_data'] ?? [], 'skill_name'));
        $this->assertContains('mysql', $heuristicSkills, 'Heuristic parser must detect MySQL skill.');

        $normalized = ResumeParserService::normalizeParsedData(['profile_data' => ['full_name' => 'John Doe']], $text);
        $normSkills = array_map('strtolower', array_column($normalized['skills_data'] ?? [], 'skill_name'));
        $this->assertContains('mysql', $normSkills, 'normalizeParsedData recovery layer must detect MySQL skill.');
    }

    public function testProcessResumeParseJobUnlinksTempFileOnCompletionAndTerminalFailure(): void {
        if (!$this->db) {
            $this->markTestSkipped('Database connection unavailable.');
            return;
        }
        require_once dirname(__DIR__, 2) . '/app/Services/ResumeParserService.php';

        $userId = (int)($this->db->query("SELECT id FROM users WHERE deleted_at IS NULL LIMIT 1")->fetchColumn() ?: 0);
        if ($userId <= 0) {
            $this->markTestSkipped('No seeded user available.');
            return;
        }

        $tempDir = dirname(__DIR__, 2) . '/writable/uploads/parse_temp';
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0755, true);
        }

        // 1. Successful completion unlinks temp file
        $okPath = $tempDir . '/unit_ok_' . bin2hex(random_bytes(4)) . '.txt';
        file_put_contents($okPath, "Jane Developer\njane@example.test\nSkills\nPHP, MySQL\nExperience\nSoftware Engineer at Acme | 2021 - Present\n");
        $okEnq = ResumeParserService::enqueueOrGetParseJob($userId, $okPath, 'txt', hash_file('sha256', $okPath));
        $okJobId = (int)$okEnq['job_id'];
        $okDone = ResumeParserService::processResumeParseJob($okJobId);
        $this->assertTrue($okDone);
        $this->assertFileDoesNotExist($okPath, 'Temp parse file must be unlinked after completed parse job.');

        // 2. Terminal failure (attempts reaches max_attempts) unlinks temp file
        $failPath = $tempDir . '/unit_fail_' . bin2hex(random_bytes(4)) . '.pdf';
        file_put_contents($failPath, 'NOT_A_VALID_PDF_CONTENT');
        $this->db->prepare("
            INSERT INTO resume_parse_jobs (user_id, file_path, file_ext, file_hash, status, attempts, max_attempts, timeout_seconds, created_at)
            VALUES (?, ?, 'pdf', ?, 'queued', 2, 3, 60, NOW())
        ")->execute([$userId, $failPath, hash_file('sha256', $failPath)]);
        $failJobId = (int)$this->db->lastInsertId();

        $failDone = ResumeParserService::processResumeParseJob($failJobId);
        $this->assertFalse($failDone);
        $failRow = ResumeParserService::findParseJobById($failJobId);
        $this->assertSame('failed', (string)($failRow['status'] ?? ''));
        $this->assertFileDoesNotExist($failPath, 'Temp parse file must be unlinked after terminal failed parse job.');
    }

    public function testSchemaParityIndexesEnumsMenusAndTimezone(): void {
        if (!$this->db) {
            $this->markTestSkipped('Database connection unavailable.');
            return;
        }

        // BUG-A21-01: Required tables & new columns exist in synced schema
        foreach (['data_import_schedules', 'email_suppressions'] as $tbl) {
            $this->assertNotEmpty(
                $this->db->query("SHOW TABLES LIKE '{$tbl}'")->fetchColumn(),
                "Table {$tbl} must exist after schema/migrations."
            );
        }
        $urCols = array_column($this->db->query('SHOW COLUMNS FROM user_resumes')->fetchAll(PDO::FETCH_ASSOC), 'Field');
        $this->assertContains('is_primary', $urCols, 'BUG-A06-05/A21-01: user_resumes.is_primary column missing.');

        $ivCols = array_column($this->db->query('SHOW COLUMNS FROM interview_schedules')->fetchAll(PDO::FETCH_ASSOC), 'Field');
        $this->assertContains('internal_notes', $ivCols, 'BUG-A13-01/A21-01: interview_schedules.internal_notes missing.');
        $this->assertContains('calendar_sequence', $ivCols, 'BUG-A13-01/A21-01: interview_schedules.calendar_sequence missing.');

        // BUG-A21-02: Targeted indexes exist
        $hasIndexOn = function (string $table, string $column): bool {
            $rows = $this->db->query("SHOW INDEX FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                if ((int)($r['Seq_in_index'] ?? 0) === 1 && ($r['Column_name'] ?? '') === $column) {
                    return true;
                }
            }
            return false;
        };
        foreach ([
            ['ad_bookings', 'package_id'],
            ['payments', 'entity_id'],
            ['payments', 'refund_id'],
            ['coupons', 'user_id'],
            ['blog_comments', 'user_id'],
            ['llm_logs', 'user_id'],
        ] as [$tbl, $col]) {
            $this->assertTrue($hasIndexOn($tbl, $col), "BUG-A21-02: Expected index on {$tbl}.{$col}.");
        }

        // BUG-A21-03: ad_bookings.status strict ENUM including 'suspended'
        $statusType = strtolower((string)$this->db->query("
            SELECT COLUMN_TYPE FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ad_bookings' AND COLUMN_NAME = 'status'
        ")->fetchColumn());
        $this->assertStringStartsWith('enum(', $statusType, 'BUG-A21-03: ad_bookings.status must be ENUM.');
        foreach (['cart', 'paid_pending_review', 'active', 'rejected_refunded', 'paused', 'suspended'] as $val) {
            $this->assertStringContainsString("'{$val}'", $statusType, "BUG-A21-03: ENUM missing '{$val}'.");
        }

        // BUG-A10-04 & BUG-A10-05: recruiter_dashboard menu sort_order deduplicated & /recruiter/reports present
        $recMenus = $this->db->query("
            SELECT link_path, sort_order FROM menus
            WHERE menu_group = 'recruiter_dashboard' AND is_active = 1
        ")->fetchAll(PDO::FETCH_ASSOC);
        $linkPaths = array_column($recMenus, 'link_path');
        $this->assertContains('/recruiter/reports', $linkPaths, 'BUG-A10-05: /recruiter/reports missing from recruiter_dashboard menu.');
        $sortOrders = array_map('intval', array_column($recMenus, 'sort_order'));
        $this->assertSame(count($sortOrders), count(array_unique($sortOrders)), 'BUG-A10-04: Duplicate sort_order in recruiter_dashboard menu.');

        // BUG-A21-04: PHP & MariaDB session timezone synchronized
        $phpTz = date_default_timezone_get();
        $expectedOffset = (new \DateTimeImmutable('now', new \DateTimeZone($phpTz)))->format('P');
        $dbTz = (string)$this->db->query("SELECT @@session.time_zone")->fetchColumn();
        $this->assertSame('Asia/Kolkata', $phpTz, 'BUG-A21-04: Default PHP timezone must be Asia/Kolkata.');
        $this->assertSame($expectedOffset, $dbTz, 'BUG-A21-04: MariaDB session time_zone must match PHP timezone offset.');
    }

    public function testFrontendAssetsMinificationPairsPresent(): void {
        $root = dirname(__DIR__, 2);

        // BUG-A24-01: Every unminified .css under public/css/ has a non-empty .min.css pair
        $cssIt = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/public/css', \FilesystemIterator::SKIP_DOTS));
        $cssCount = 0;
        foreach ($cssIt as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'css') {
                continue;
            }
            $name = $file->getFilename();
            if (str_ends_with(strtolower($name), '.min.css')) {
                continue;
            }
            $cssCount++;
            $minPath = substr($file->getPathname(), 0, -4) . '.min.css';
            $this->assertFileExists($minPath, "BUG-A24-01: Missing minified CSS pair for {$name}");
            $this->assertGreaterThan(0, filesize($minPath), "BUG-A24-01: Empty minified CSS pair for {$name}");
        }
        $this->assertGreaterThan(30, $cssCount);

        // BUG-A24-02: resume-builder.min.js genuinely minified & quill.min.js exists
        $rbFull = $root . '/public/js/resume-builder.js';
        $rbMin = $root . '/public/js/resume-builder.min.js';
        $quillMin = $root . '/public/js/libs/quill@2.0.2/quill.min.js';
        $this->assertFileExists($rbMin);
        $this->assertLessThan(filesize($rbFull), filesize($rbMin), 'BUG-A24-02: resume-builder.min.js must be smaller than resume-builder.js.');
        $this->assertFileExists($quillMin);
        $this->assertGreaterThan(10000, filesize($quillMin));
    }
}

ProductionReadinessRegressionTest::runSuite();
