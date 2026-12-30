<?php
namespace Tests\Unit;

require_once dirname(__DIR__) . '/TestCase.php';

use Tests\TestCase;
use App\Services\CommunityService;
use App\Services\WebPushService;
use App\Core\SsrfProtector;
use AdMarketplaceService;
use RecruiterSubscriptionService;
use InvoiceService;
use CalendarInviteService;
use DocumentParserService;
use BackupManager;
use PDO;

/**
 * Regression suite covering every confirmed P0-P3 defect discovered during the
 * skeptical independent production-readiness audit (Areas A-K).
 */
class SkepticalAuditFixesRegressionTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        $activeDb = (string)(getenv('DB_TEST_NAME') ?: getenv('DB_NAME') ?: '');
        if (strcasecmp($activeDb, 'nexhire_db') === 0) {
            $this->fail('Refusing to run SkepticalAuditFixesRegressionTest against nexhire_db.');
        }
    }

    public function testCouponDiscountIgnoresUnpaidCreatedAndPendingRows(): void {
        if (!$this->db) {
            $this->markTestSkipped('DB unavailable.');
            return;
        }
        $uniq = strtoupper(bin2hex(random_bytes(3)));
        $code = 'SKP' . $uniq;
        $userId = (int)$this->db->query("SELECT id FROM users WHERE role = 'recruiter' AND deleted_at IS NULL LIMIT 1")->fetchColumn();
        if ($userId <= 0) {
            $this->markTestSkipped('No seeded recruiter user.');
            return;
        }

        $this->db->prepare("
            INSERT INTO coupons (code, discount_percent, max_uses, max_uses_per_user, used_count, is_active, created_at)
            VALUES (?, 50.00, 10, 1, 0, 1, NOW())
        ")->execute([$code]);

        $this->db->prepare("
            INSERT INTO payments (user_id, amount, currency, payment_method, gateway, transaction_id, coupon_code, status, created_at)
            VALUES (?, 500.00, 'INR', 'stripe', 'stripe', ?, ?, 'created', NOW())
        ")->execute([$userId, 'pi_pending_' . $uniq, $code]);

        $res = RecruiterSubscriptionService::calculateCouponDiscount($code, 1000.00, $userId);
        $this->assertTrue($res['valid'] ?? false, 'BUG-AB-02: created/pending checkout row must not poison per-user coupon check: ' . ($res['error'] ?? ''));
    }

    public function testAdPackageBindingCandidatePlacementAndXssUrlValidation(): void {
        if (!$this->db) {
            $this->markTestSkipped('DB unavailable.');
            return;
        }
        require_once dirname(__DIR__, 2) . '/app/Services/AdMarketplaceService.php';
        $recId = (int)$this->db->query("SELECT id FROM users WHERE role = 'recruiter' AND deleted_at IS NULL LIMIT 1")->fetchColumn();
        $seekId = (int)$this->db->query("SELECT id FROM users WHERE role = 'jobseeker' AND deleted_at IS NULL LIMIT 1")->fetchColumn();
        $homePl = $this->db->query("SELECT id FROM ad_placements WHERE slug = 'homepage_featured' LIMIT 1")->fetchColumn();
        $boostPl = $this->db->query("SELECT id FROM ad_placements WHERE slug = 'candidate_boost' LIMIT 1")->fetchColumn();
        if (!$recId || !$seekId || !$homePl || !$boostPl) {
            $this->markTestSkipped('Missing ad placement or user fixtures.');
            return;
        }
        $boostPkg = $this->db->prepare("SELECT id FROM ad_packages WHERE placement_id = ? AND is_active = 1 LIMIT 1");
        $boostPkg->execute([$boostPl]);
        $boostPkgId = (int)($boostPkg->fetchColumn() ?: 0);
        if ($boostPkgId <= 0) {
            $this->markTestSkipped('No active candidate_boost package.');
            return;
        }

        // BUG-AB-08: Seeker cannot book homepage_featured for candidate_profile
        $r1 = AdMarketplaceService::createSoftHold($seekId, (int)$homePl, 'candidate_profile', $seekId, $boostPkgId, date('Y-m-d', strtotime('+2 days')));
        $this->assertFalse($r1['success'] ?? true, 'BUG-AB-08: candidate_profile must be rejected on homepage_featured.');

        // BUG-AB-08: Recruiter cannot pay candidate_boost package price for homepage_featured placement
        $r2 = AdMarketplaceService::createSoftHold($recId, (int)$homePl, 'banner_image', 0, $boostPkgId, date('Y-m-d', strtotime('+2 days')), [
            'headline' => 'Hijack Attempt',
            'creative_path' => '/uploads/ads/test.webp',
            'destination_url' => 'https://example.com',
        ]);
        $this->assertFalse($r2['success'] ?? true, 'BUG-AB-08: mismatched placement_id/package_id must be rejected.');

        // BUG-AB-09: Quotes/event attributes rejected in destination_url
        $homePkg = $this->db->prepare("SELECT id FROM ad_packages WHERE placement_id = ? AND is_active = 1 LIMIT 1");
        $homePkg->execute([$homePl]);
        $homePkgId = (int)($homePkg->fetchColumn() ?: 0);
        if ($homePkgId > 0) {
            $r3 = AdMarketplaceService::createSoftHold($recId, (int)$homePl, 'banner_image', 0, $homePkgId, date('Y-m-d', strtotime('+2 days')), [
                'headline' => 'XSS URL Test',
                'creative_path' => '/uploads/ads/test.webp',
                'destination_url' => 'https://example.com/" onmouseover="alert(1)',
            ]);
            $this->assertFalse($r3['success'] ?? true, 'BUG-AB-09: quoted XSS destination_url must be rejected.');
        }
    }

    public function testInvoiceServiceCartAndExpiredAreNotPaid(): void {
        require_once dirname(__DIR__, 2) . '/app/Services/InvoiceService.php';
        $cartVm = InvoiceService::prepareInvoiceViewModel(['id' => 1, 'status' => 'cart', 'payment_status' => '']);
        $expVm = InvoiceService::prepareInvoiceViewModel(['id' => 2, 'status' => 'expired', 'payment_status' => '']);
        $this->assertNotSame('Paid & Confirmed', $cartVm['status_label'] ?? '');
        $this->assertSame('Expired', $expVm['status_label'] ?? '');
    }

    public function testSsrfProtectorBlocksIpv4TranslatedIpv6(): void {
        require_once dirname(__DIR__, 2) . '/app/Core/SsrfProtector.php';
        $err = null;
        $this->assertFalse(SsrfProtector::isSafeUrl('http://[::ffff:0:7f00:1]/admin', false, $err), 'DFG-02: ::ffff:0:7f00:1 must be blocked.');
        $this->assertFalse(SsrfProtector::isSafeUrl('http://[::ffff:0:a9fe:a9fe]/latest/meta-data/', false, $err), 'DFG-02: ::ffff:0:a9fe:a9fe must be blocked.');
        $this->assertFalse(SsrfProtector::isSafeUrl('http://[::127.0.0.1]/', false, $err), 'DFG-02: deprecated IPv4-compatible ::127.0.0.1 must be blocked.');
    }

    public function testCalendarIcsStripsCrlfFromAttendeeAndOrganizerNames(): void {
        require_once dirname(__DIR__, 2) . '/app/Services/CalendarInviteService.php';
        $ics = CalendarInviteService::buildIcsContent([
            'id' => 999,
            'interview_date' => date('Y-m-d', strtotime('+3 days')),
            'interview_time' => '10:00:00',
            'duration_minutes' => 45,
            'type' => 'online',
            'meeting_link' => 'https://meet.example.com/abc',
            'job_title' => 'Engineer',
            'seeker_name' => "Jane\r\nSUMMARY:Injected",
            'seeker_email' => 'jane@example.com',
        ]);
        $this->assertStringNotContainsString("\nSUMMARY:Injected", $ics, 'DFG-10: CRLF injection in CN= must be stripped.');
    }

    public function testCommunityInactiveAndLeaveMemberCountGuards(): void {
        if (!$this->db) {
            $this->markTestSkipped('DB unavailable.');
            return;
        }
        $uid = (int)$this->db->query("SELECT id FROM users WHERE deleted_at IS NULL LIMIT 1")->fetchColumn();
        if ($uid <= 0) {
            $this->markTestSkipped('No seeded user.');
            return;
        }
        $uniq = bin2hex(random_bytes(3));
        $this->db->prepare("INSERT INTO communities (name, slug, is_active, member_count, post_count) VALUES (?, ?, 1, 5, 0)")
                 ->execute(['Test Comm ' . $uniq, 'test-comm-' . $uniq]);
        $cid = (int)$this->db->lastInsertId();

        // CEH-E-03: non-member leave must not decrement member_count
        CommunityService::leaveCommunity($cid, $uid);
        $cnt = (int)$this->db->query("SELECT member_count FROM communities WHERE id = {$cid}")->fetchColumn();
        $this->assertSame(5, $cnt, 'CEH-E-03: non-member leave must not decrement member_count.');

        // Join, post, disable community, assert fail-closed
        CommunityService::joinCommunity($cid, $uid);
        $this->assertTrue(CommunityService::createPost($cid, $uid, 'Hi', 'Hello world', 'discussion'));
        $pid = (int)$this->db->query("SELECT id FROM community_posts WHERE community_id = {$cid} ORDER BY id DESC LIMIT 1")->fetchColumn();
        $this->db->prepare("INSERT INTO community_replies (post_id, user_id, content, status) VALUES (?, ?, 'Reply 1', 'active')")->execute([$pid, $uid]);

        // Hidden post must not leak replies via pollReplies (CEH-E-02)
        $this->db->prepare("UPDATE community_posts SET status = 'hidden' WHERE id = ?")->execute([$pid]);
        $this->assertSame([], CommunityService::pollReplies($pid, 0), 'CEH-E-02: hidden post must not leak replies.');

        // Reactivate post, disable community -> all endpoints fail closed (CEH-E-01)
        $this->db->prepare("UPDATE community_posts SET status = 'active' WHERE id = ?")->execute([$pid]);
        $this->db->prepare("UPDATE communities SET is_active = 0 WHERE id = ?")->execute([$cid]);
        $this->assertFalse(CommunityService::createPost($cid, $uid, 'Blocked', 'Should fail', 'discussion'));
        $this->assertNull(CommunityService::getPostDetail($pid));
        $this->assertNull(CommunityService::addReply($pid, $uid, 'User', 'Blocked reply'));
        $this->assertNull(CommunityService::togglePostLike($pid, $uid));
        $this->assertSame([], CommunityService::pollReplies($pid, 0));
    }

    public function testWebPushRejectsInvalidKeyLengths(): void {
        $res = WebPushService::saveSubscription(1, [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/test-endpoint',
            'keys' => ['p256dh' => 'dG9vc2hvcnQ', 'auth' => 'dG9vc2hvcnQ'],
        ]);
        $this->assertFalse($res['success'] ?? true, 'CEH-H-01: invalid key byte lengths must be rejected.');
    }

    public function testHtaccessExemptsVendorFontawesomeAndMinifiedAssetsFresh(): void {
        $root = dirname(__DIR__, 2);
        $ht = (string)file_get_contents($root . '/.htaccess');
        $this->assertStringContainsString('!^/vendor/fontawesome/', $ht, 'BUG-I-01: root .htaccess must exempt /vendor/fontawesome/.');

        $sw = (string)file_get_contents($root . '/public/sw.js');
        $this->assertStringContainsString("!RAW_ICON.startsWith('//')", $sw, 'CEH-H-01: sw.js must block protocol-relative icon URLs.');
        $this->assertStringNotContainsString("'/seeker/saved-jobs'", $sw, 'CEH-H-01: sw.js must not cache authenticated saved-jobs page.');

        $irJs = (string)file_get_contents($root . '/public/js/modules/interview-room.min.js');
        $this->assertStringContainsString('csrf_token:CSRF_TOKEN', preg_replace('/\s+/', '', $irJs) ?? $irJs, 'DFG-06: interview-room.min.js must send CSRF token.');

        $faCss = (string)file_get_contents($root . '/public/vendor/fontawesome/css/all.min.css');
        $this->assertStringNotContainsString('fa-v4compatibility.ttf', $faCss, 'BUG-K-02: dead fa-v4compatibility.ttf reference removed.');

        $cronSrc = substr((string)file_get_contents($root . '/app/Controllers/PageController.php'), strpos((string)file_get_contents($root . '/app/Controllers/PageController.php'), 'function runHostingerCron'), 900);
        $this->assertStringNotContainsString("hash('sha256', APP_KEY)", $cronSrc, 'DFG-01: runHostingerCron must not fall back to sha256(APP_KEY).');
    }

    public function testMigrationSortOrdersMigrateDateAfterLegacyAndDocumentParserFallback(): void {
        require_once dirname(__DIR__, 2) . '/app/Core/BackupManager.php';
        $files = [
            'migrate_2026_11_29_audit_remediation' => 'x',
            '2026_09_14_003_self_service_ads_marketplace' => 'x',
            'migrate_phase1' => 'x',
            'migrate_seo_phase1_core' => 'x',
        ];
        BackupManager::sortMigrationKeys($files);
        $keys = array_keys($files);
        $this->assertLessThan(array_search('migrate_2026_11_29_audit_remediation', $keys, true), array_search('2026_09_14_003_self_service_ads_marketplace', $keys, true), 'BUG-J-02: migrate_2026_11_29 must sort after 2026_09_14.');
        $this->assertSame('migrate_phase1', $keys[0]);

        require_once dirname(__DIR__, 2) . '/app/Services/DocumentParserService.php';
        $this->assertTrue(method_exists(DocumentParserService::class, 'pdfToText'));
    }
}

SkepticalAuditFixesRegressionTest::runSuite();
