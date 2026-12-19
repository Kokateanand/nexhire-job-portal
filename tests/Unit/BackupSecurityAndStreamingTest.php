<?php
declare(strict_types=1);

namespace Tests\Unit;

require_once dirname(__DIR__) . '/TestCase.php';
require_once dirname(__DIR__, 2) . '/app/Core/BackupManager.php';
require_once dirname(__DIR__, 2) . '/app/Services/AdminScopeService.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AdminSystemController.php';

use AdminScopeService;
use AdminSystemController;
use BackupManager;
use Controller;
use PDO;
use ReflectionMethod;
use ReflectionProperty;
use Session;
use Tests\TestCase;

class BackupSecurityTestController extends AdminSystemController {
    public array $jsonResult = [];
    public int $jsonStatus = 200;
    public ?string $redirectedTo = null;

    protected function json(array $data, int $statusCode = 200): void {
        $this->jsonResult = $data;
        $this->jsonStatus = $statusCode;
    }

    protected function redirect(string $url): void {
        $this->redirectedTo = $url;
    }

    protected function flash(string $type, string $message): void {
        $_SESSION['flash_' . $type] = $message;
    }

    protected function isAjax(): bool {
        return true;
    }
}

class BackupSecurityAndStreamingTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        AdminScopeService::clearUserContextCache();
        AdminScopeService::clearSessionScope();
        $ref = new ReflectionProperty(Controller::class, 'cachedCurrentUser');
        $ref->setAccessible(true);
        $ref->setValue(null, null);
    }

    public function testAdminScopeServiceFailsClosedOnUnknownTierAndNonAdminRole(): void {
        // Unknown non-empty tier must fail closed to minimal support_admin modules, never super_admin
        $unknownModules = AdminScopeService::getDefaultModulesForTier('unrecognized_custom_tier');
        $this->assertNotContains('maintenance', $unknownModules);
        $this->assertNotContains('system', $unknownModules);
        $this->assertContains('users', $unknownModules);

        // Session tier override with unknown tier fails closed with is_super_admin = false
        AdminScopeService::setSessionScope('support_typo', []);
        $ctxUnknown = AdminScopeService::getAdminContext(null);
        $this->assertFalse($ctxUnknown['is_super_admin']);
        $this->assertEquals('support_admin', $ctxUnknown['role']);
        AdminScopeService::clearSessionScope();

        // Non-admin user ID queried via DB never escalates to super_admin
        $recruiterId = (int)$this->db->query("SELECT id FROM users WHERE role = 'recruiter' LIMIT 1")->fetchColumn();
        if ($recruiterId > 0) {
            $recCtx = AdminScopeService::getAdminContext($recruiterId);
            $this->assertFalse($recCtx['is_super_admin']);
            $this->assertSame([], $recCtx['allowed_modules']);
        }
    }

    public function testAssertSuperAdminMaintenanceBlocksRecruiterAndSupportAdmin(): void {
        $uid = bin2hex(random_bytes(3));
        $pwHash = password_hash('TierGuard!99', PASSWORD_BCRYPT);

        $this->db->prepare("INSERT INTO users (full_name, email, password_hash, role, admin_tier, status, email_verified, created_at) VALUES (?, ?, ?, 'admin', 'support', 'active', 1, NOW())")
                 ->execute(['Sub Admin', "sub_{$uid}@example.com", $pwHash]);
        $subId = (int)$this->db->lastInsertId();

        $recId = (int)$this->db->query("SELECT id FROM users WHERE role = 'recruiter' LIMIT 1")->fetchColumn();

        try {
            if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
                @session_start();
            }
            $_SERVER['REQUEST_METHOD'] = 'POST';

            foreach ([
                [$recId, 'recruiter', 'rec@example.com', ''],
                [$subId, 'admin', "sub_{$uid}@example.com", 'support'],
            ] as [$actorId, $actorRole, $actorEmail, $actorTier]) {
                AdminScopeService::clearUserContextCache();
                AdminScopeService::clearSessionScope();
                $ref = new ReflectionProperty(Controller::class, 'cachedCurrentUser');
                $ref->setAccessible(true);
                $ref->setValue(null, null);

                $_SESSION = [
                    'user_id'    => $actorId,
                    'logged_in'  => true,
                    'user_role'  => $actorRole,
                    'role'       => $actorRole,
                    'user_email' => $actorEmail,
                    'admin_tier' => $actorTier,
                ];
                Session::generateCsrfToken();

                $ctrl = new BackupSecurityTestController();
                $_POST = [CSRF_TOKEN_NAME => Session::csrfToken(), 'backup_type' => 'database'];
                $ctrl->startChunkedBackup();
                $this->assertSame(403, $ctrl->jsonStatus, "startChunkedBackup must return 403 for {$actorRole}/{$actorTier}");
                $this->assertFalse((bool)($ctrl->jsonResult['success'] ?? true));

                $ctrl2 = new BackupSecurityTestController();
                $_POST = [CSRF_TOKEN_NAME => Session::csrfToken(), 'source_url' => 'http://localhost', 'target_url' => 'https://live.example.com', 'dry_run' => '1'];
                $ctrl2->migrateUrls();
                $this->assertSame(403, $ctrl2->jsonStatus, "migrateUrls must return 403 for {$actorRole}/{$actorTier}");
            }
        } finally {
            $this->db->prepare("DELETE FROM users WHERE id = ?")->execute([$subId]);
        }
    }

    public function testStreamSqlStatementsHandles64KiBBoundarySplitsAndResumeOffsets(): void {
        $tmpSql = tempnam(sys_get_temp_dir(), 'nh_sql_');
        $this->assertNotFalse($tmpSql);
        try {
            // Craft padding so -- comment, /* block comment */, doubled '' quote, and escaped \' land across 65,536-byte fread chunks
            $pad = str_repeat('X', 65520);
            $content = ""
                . "-- line comment before insert\n"
                . "INSERT INTO `t1` VALUES ('{$pad}''tail');\n"
                . "/* block * comment \n * split across chunk */"
                . "INSERT INTO `t2` VALUES ('ok\\'quoted;semi', '#not_comment');\n"
                . "CREATE TABLE `t3` (id INT);\n";
            file_put_contents($tmpSql, $content);

            $m = new ReflectionMethod(BackupManager::class, 'streamSqlStatements');
            $m->setAccessible(true);

            // Slice 1: stop after 1 statement and record exact byte offset
            $stmts1 = [];
            $nextOffset = 0;
            $hitEof = true;
            $cnt1 = $m->invokeArgs(null, [$tmpSql, static function (string $s) use (&$stmts1): void {
                $stmts1[] = $s;
            }, 0, 1, 0.0, &$nextOffset, &$hitEof]);

            $this->assertSame(1, $cnt1);
            $this->assertFalse($hitEof);
            $this->assertGreaterThan(65536, $nextOffset);
            $this->assertStringContainsString("''tail", $stmts1[0]);

            // Slice 2: resume from $nextOffset cleanly to EOF
            $stmts2 = [];
            $nextOffset2 = 0;
            $hitEof2 = false;
            $cnt2 = $m->invokeArgs(null, [$tmpSql, static function (string $s) use (&$stmts2): void {
                $stmts2[] = $s;
            }, $nextOffset, null, 0.0, &$nextOffset2, &$hitEof2]);

            $this->assertSame(2, $cnt2);
            $this->assertTrue($hitEof2);
            $this->assertStringContainsString("ok\\'quoted;semi", $stmts2[0]);
            $this->assertStringNotContainsString('block', $stmts2[0]);
            $this->assertSame('CREATE TABLE `t3` (id INT)', $stmts2[1]);
        } finally {
            @unlink($tmpSql);
        }
    }

    public function testChunkedMergeRestore2fIsIdempotentWithoutDuplicates(): void {
        $uid = bin2hex(random_bytes(3));
        $origTable = "site_settings";
        $stgTable = "stg_rst_{$origTable}";
        $settingKey = "phpunit_merge_{$uid}";

        $this->db->exec("DROP TABLE IF EXISTS `{$stgTable}`");
        try {
            $this->db->exec("CREATE TABLE `{$stgTable}` LIKE `{$origTable}`");
            // Seed 600 rows (> 500 chunkSize) into staging table with unique keys so we exercise multiple chunks & sub-batches
            $ins = $this->db->prepare("INSERT INTO `{$stgTable}` (`setting_key`, `setting_value`, `setting_group`, `setting_type`) VALUES (?, ?, 'general', 'text')");
            for ($i = 1; $i <= 560; $i++) {
                $ins->execute(["{$settingKey}_{$i}", "val_{$i}"]);
            }

            $m = new ReflectionMethod(BackupManager::class, 'finalizeMergeRestoreFromStaging');
            $m->setAccessible(true);

            // Execute merge twice (simulates double merge restore): second run must add 0 duplicate rows
            $m->invoke(null, $this->db, [$origTable => $stgTable], []);
            $cnt1 = (int)$this->db->query("SELECT COUNT(*) FROM `{$origTable}` WHERE setting_key LIKE " . $this->db->quote("{$settingKey}_%"))->fetchColumn();
            $this->assertSame(560, $cnt1);

            // Re-seed staging and merge a second time (finalizeMergeRestoreFromStaging drops stg table on completion)
            $this->db->exec("CREATE TABLE `{$stgTable}` LIKE `{$origTable}`");
            $ins2 = $this->db->prepare("INSERT INTO `{$stgTable}` (`setting_key`, `setting_value`, `setting_group`, `setting_type`) VALUES (?, ?, 'general', 'text')");
            for ($i = 1; $i <= 560; $i++) {
                $ins2->execute(["{$settingKey}_{$i}", "val_{$i}"]);
            }
            $m->invoke(null, $this->db, [$origTable => $stgTable], []);

            $cnt2 = (int)$this->db->query("SELECT COUNT(*) FROM `{$origTable}` WHERE setting_key LIKE " . $this->db->quote("{$settingKey}_%"))->fetchColumn();
            $this->assertSame(560, $cnt2);
        } finally {
            $this->db->exec("DROP TABLE IF EXISTS `{$stgTable}`");
            $this->db->prepare("DELETE FROM `{$origTable}` WHERE setting_key LIKE ?")->execute(["{$settingKey}_%"]);
        }
    }
}
