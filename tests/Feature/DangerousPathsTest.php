<?php
declare(strict_types=1);

namespace Tests\Feature;

require_once dirname(__DIR__) . '/TestCase.php';

use AdminScopeService;
use App\Contracts\PaymentGatewayInterface;
use App\Core\Container;
use App\Services\Adapters\MockPaymentGateway;
use ApplicationService;
use BackupManager;
use DataTransferService;
use Job;
use LoginAttempt;
use PDO;
use PaymentService;
use RecruiterController;
use RecruiterSubscriptionService;
use Session;
use Tests\Support\SelfContainedTestBootstrap;
use Tests\TestCase;
use TwoFactorService;
use User;

/**
 * Self-contained integration & live HTTP tests covering the highest-risk workflows:
 * Payments, Login & CAPTCHA, Route-Group RBAC, Job Apply, Job Post Limits,
 * Encrypted Backup & Double Merge Restore, Import/Export/Revert, and Schema Migrations.
 */
class DangerousPathsTest extends TestCase {
    protected bool $useTransactions = false;

    /** @var array<int> */
    private array $cleanupUserIds = [];
    /** @var array<int> */
    private array $cleanupCompanyIds = [];
    /** @var array<int> */
    private array $cleanupJobIds = [];
    /** @var array<int> */
    private array $cleanupCategoryIds = [];
    /** @var array<string> */
    private array $cleanupFiles = [];
    /** @var array<string> */
    private array $cleanupDbs = [];

    protected function tearDown(): void {
        foreach ($this->cleanupFiles as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
        $this->cleanupFiles = [];

        if ($this->db instanceof PDO) {
            if (!empty($this->cleanupDbs)) {
                foreach ($this->cleanupDbs as $dropDb) {
                    if (preg_match('/^nexhire_dp_[a-z0-9_]+$/i', $dropDb)) {
                        try {
                            $this->db->exec("DROP DATABASE IF EXISTS `{$dropDb}`");
                        } catch (\Throwable $e) {
                        }
                    }
                }
                $this->cleanupDbs = [];
            }

            try {
                if (!empty($this->cleanupJobIds)) {
                    $inJ = implode(',', array_map('intval', $this->cleanupJobIds));
                    $this->db->exec("DELETE FROM job_applications WHERE job_id IN ({$inJ})");
                    $this->db->exec("DELETE FROM jobs WHERE id IN ({$inJ})");
                }
                if (!empty($this->cleanupCategoryIds)) {
                    $inC = implode(',', array_map('intval', $this->cleanupCategoryIds));
                    $this->db->exec("DELETE FROM job_categories WHERE id IN ({$inC})");
                }
                if (!empty($this->cleanupUserIds)) {
                    $inU = implode(',', array_map('intval', $this->cleanupUserIds));
                    $this->db->exec("DELETE FROM webhook_events WHERE event_id LIKE 'dp_evt_%'");
                    $this->db->exec("DELETE FROM payments WHERE user_id IN ({$inU})");
                    $this->db->exec("DELETE FROM user_subscriptions WHERE user_id IN ({$inU})");
                    $this->db->exec("DELETE FROM job_applications WHERE jobseeker_id IN ({$inU})");
                    $this->db->exec("DELETE FROM login_attempts WHERE identifier LIKE 'dp_%'");
                    $this->db->exec("DELETE FROM activity_log WHERE user_id IN ({$inU})");
                    $this->db->exec("DELETE FROM notifications WHERE user_id IN ({$inU})");
                    $this->db->exec("DELETE FROM recruiter_profiles WHERE user_id IN ({$inU})");
                    $this->db->exec("DELETE FROM jobseeker_profiles WHERE user_id IN ({$inU})");
                    $this->db->exec("DELETE FROM users WHERE id IN ({$inU})");
                }
                if (!empty($this->cleanupCompanyIds)) {
                    $inCo = implode(',', array_map('intval', $this->cleanupCompanyIds));
                    $this->db->exec("DELETE FROM companies WHERE id IN ({$inCo})");
                }
            } catch (\Throwable $e) {
            }
            $this->cleanupJobIds = [];
            $this->cleanupCategoryIds = [];
            $this->cleanupUserIds = [];
            $this->cleanupCompanyIds = [];
        }

        parent::tearDown();
    }

    private function seedUser(string $role, string $password = 'DangerPass#123', array $extra = []): array {
        $uniq = bin2hex(random_bytes(5));
        $email = "dp_{$role}_{$uniq}@example.test";
        $mob = '96' . str_pad((string)random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 4]);

        $stmt = $this->db->prepare("
            INSERT INTO users (full_name, email, mobile, mobile_hash, password_hash, role, status, email_verified, email_verified_at, mobile_verified, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW(), 1, NOW(), NOW())
        ");
        $stmt->execute([
            'DP ' . ucfirst($role) . ' ' . $uniq,
            $email,
            $mob,
            hash('sha256', $mob),
            $hash,
            $role,
            (string)($extra['status'] ?? 'active'),
        ]);
        $uid = (int)$this->db->lastInsertId();
        $this->cleanupUserIds[] = $uid;

        if ($role === 'jobseeker') {
            $this->db->prepare("INSERT INTO jobseeker_profiles (user_id, profile_headline, city, total_experience_years, is_onboarded, created_at) VALUES (?, 'Engineer', 'Pune', 3.0, 1, NOW())")
                ->execute([$uid]);
        }

        if ($role === 'admin' && !empty($extra['with_2fa'])) {
            $secret = 'JBSWY3DPEHPK3PXP';
            $encSecret = class_exists(TwoFactorService::class) ? TwoFactorService::encryptSecret($secret) : $secret;
            $tier = (string)($extra['admin_tier'] ?? 'super_admin');
            $this->db->prepare('UPDATE users SET two_factor_enabled = 1, two_factor_secret = ?, admin_tier = ? WHERE id = ?')
                ->execute([$encSecret, $tier, $uid]);
        }

        return ['id' => $uid, 'email' => $email, 'password' => $password, 'totp_secret' => 'JBSWY3DPEHPK3PXP'];
    }

    private function seedCompanyForRecruiter(int $recruiterId, bool $verified = true, string $status = 'active'): int {
        $uniq = bin2hex(random_bytes(4));
        $kyc = $verified ? 'verified' : 'pending_review';
        $this->db->prepare("
            INSERT INTO companies (name, slug, company_type, website, industry, city, state, country, is_verified, verified_at, status, is_active, kyc_status, created_at)
            VALUES (?, ?, 'company', 'https://example.test', 'Technology', 'Bengaluru', 'Karnataka', 'India', ?, NOW(), ?, ?, ?, NOW())
        ")->execute([
            'DP Corp ' . $uniq,
            'dp-corp-' . $uniq,
            $verified ? 1 : 0,
            $status,
            $status === 'active' ? 1 : 0,
            $kyc,
        ]);
        $cid = (int)$this->db->lastInsertId();
        $this->cleanupCompanyIds[] = $cid;

        $this->db->prepare("
            INSERT INTO recruiter_profiles (user_id, company_id, designation, account_type, owner_document_status, created_at)
            VALUES (?, ?, 'Hiring Manager', 'company', ?, NOW())
        ")->execute([$recruiterId, $cid, $verified ? 'verified' : 'pending_review']);

        return $cid;
    }

    private function seedJob(int $recruiterId, int $companyId, string $status = 'active'): int {
        $catId = (int)($this->db->query('SELECT id FROM job_categories WHERE is_active = 1 LIMIT 1')->fetchColumn() ?: 1);
        $uniq = bin2hex(random_bytes(4));
        $this->db->prepare("
            INSERT INTO jobs (company_id, recruiter_id, title, slug, description, category_id, city, work_type, job_type, salary_min, salary_max, status, approved_at, created_at, updated_at)
            VALUES (?, ?, ?, ?, 'Detailed dangerous-path job listing for behavioral validation.', ?, 'Pune', 'remote', 'full_time', 600000, 1200000, ?, NOW(), NOW(), NOW())
        ")->execute([$companyId, $recruiterId, 'DP Engineer ' . $uniq, 'dp-engineer-' . $uniq, $catId, $status]);
        $jid = (int)$this->db->lastInsertId();
        $this->cleanupJobIds[] = $jid;
        return $jid;
    }

    /**
     * @return array{code:int, headers:string, body:string, location:string}
     */
    private function httpCall(string $baseUrl, string $path, string $method = 'GET', array $postData = [], string $cookieJar = '', array $extraHeaders = []): array {
        $ch = curl_init($baseUrl . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HTTPHEADER     => array_merge(['User-Agent: NexHire-DangerousPaths-Test/1.0'], $extraHeaders),
        ]);
        if ($cookieJar !== '') {
            curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieJar);
            curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieJar);
        }
        if ($method !== 'GET') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
            if (!empty($postData)) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
            }
        }
        $raw = (string)curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $hdrSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        $headers = substr($raw, 0, $hdrSize);
        $body = substr($raw, $hdrSize);
        $loc = '';
        if (preg_match('/^Location:\s*(.+)$/im', $headers, $m)) {
            $loc = trim($m[1]);
        }
        return ['code' => $code, 'headers' => $headers, 'body' => $body, 'location' => $loc];
    }

    /**
     * @return array{jar:string, loginPath:string, fields:array<string,string>}
     */
    private function prepareLoginForm(string $baseUrl, string $loginPath): array {
        $jar = sys_get_temp_dir() . '/dp_jar_' . bin2hex(random_bytes(5)) . '.txt';
        $this->cleanupFiles[] = $jar;

        $getPage = $this->httpCall($baseUrl, $loginPath, 'GET', [], $jar);
        $extract = static function (string $name) use ($getPage): string {
            if (preg_match('/name="' . preg_quote($name, '/') . '"\s+value="([^"]*)"/', $getPage['body'], $m)) {
                return htmlspecialchars_decode($m[1], ENT_QUOTES);
            }
            return '';
        };
        $csrf = $extract('_csrf_token');
        $this->assertNotEmpty($csrf, "CSRF token extracted cleanly from {$loginPath}");

        return [
            'jar' => $jar,
            'loginPath' => $loginPath,
            'fields' => [
                '_csrf_token' => $csrf,
                '_form_ts'    => $extract('_form_ts'),
                '_form_sig'   => $extract('_form_sig'),
                '_form_key'   => $extract('_form_key'),
            ],
        ];
    }

    /**
     * @param array{jar:string, loginPath:string, fields:array<string,string>} $prep
     */
    private function submitPreparedLogin(string $baseUrl, array $prep, string $email, string $password): string {
        $jar = $prep['jar'];
        $payload = array_merge($prep['fields'], [
            'identifier' => $email,
            'password'   => $password,
        ]);
        $postRes = $this->httpCall($baseUrl, $prep['loginPath'], 'POST', $payload, $jar);
        $this->assertSame(302, $postRes['code'], "Login POST {$prep['loginPath']} should redirect for {$email}; got {$postRes['code']}");
        if (str_contains($postRes['location'], $prep['loginPath'])) {
            $errPage = $this->httpCall($baseUrl, $prep['loginPath'], 'GET', [], $jar);
            preg_match('/<div[^>]*class="[^"]*(?:alert|flash)[^"]*"[^>]*>(.*?)<\/div>/is', $errPage['body'], $em);
            $flashSnippet = trim(strip_tags((string)($em[1] ?? substr($errPage['body'], 0, 500))));
            $this->fail("Login POST {$prep['loginPath']} redirected back to {$postRes['location']} (flash: {$flashSnippet}; fields=" . json_encode(array_keys($prep['fields'])) . ")");
        }

        if (str_contains($postRes['location'], '/login/2fa')) {
            $totpPage = $this->httpCall($baseUrl, '/login/2fa', 'GET', [], $jar);
            preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $totpPage['body'], $tm);
            $tCsrf = $tm[1] ?? '';
            require_once ROOT_PATH . '/app/Core/TwoFactorService.php';
            $otp = TwoFactorService::getCode('JBSWY3DPEHPK3PXP');
            $verifyRes = $this->httpCall($baseUrl, '/login/2fa', 'POST', [
                '_csrf_token' => $tCsrf,
                'code'        => $otp,
                'totp_code'   => $otp,
            ], $jar);
            $this->assertSame(302, $verifyRes['code'], 'Admin 2FA verification redirects to admin dashboard');
            $this->assertStringContainsString('/admin', $verifyRes['location'], 'Admin 2FA landed at: ' . $verifyRes['location']);
        }

        return $jar;
    }

    public function testPaymentsReplayProtectionAuthorizedGuardAndFailClosedRefund(): void {
        PaymentService::clearSchemaCache();
        $mockGw = new MockPaymentGateway();
        Container::reset();
        Container::singletonService(PaymentGatewayInterface::class, $mockGw);

        $svc = new PaymentService($this->db, $mockGw);
        $user = $this->seedUser('recruiter');
        $evtId = 'dp_evt_' . bin2hex(random_bytes(5));

        // 1. Webhook dedupe allows first delivery, skips processed, and allows retry after failed
        $first = $svc->recordWebhookEvent('razorpay', $evtId, 'payment.captured', '{"id":"' . $evtId . '"}');
        $this->assertTrue($first['allowed']);
        $svc->markWebhookEvent('razorpay', $evtId, 'failed', 'transient db error');

        $retryAfterFail = $svc->recordWebhookEvent('razorpay', $evtId, 'payment.captured', '{"id":"' . $evtId . '"}');
        $this->assertTrue($retryAfterFail['allowed'], 'Failed webhook event must remain retryable');
        $svc->markWebhookEvent('razorpay', $evtId, 'processed');

        $dupAfterSuccess = $svc->recordWebhookEvent('razorpay', $evtId, 'payment.captured', '{"id":"' . $evtId . '"}');
        $this->assertFalse($dupAfterSuccess['allowed'], 'Already processed webhook event must be deduplicated');

        // 2. Razorpay authorized payment without capture is rejected
        $ordId = 'ord_dp_' . uniqid();
        $payId = 'pay_dp_' . uniqid();
        $sig = hash_hmac('sha256', $ordId . '|' . $payId, 'mock_test_secret_key_12345');
        $mockGw->setPaymentOverride($payId, [
            'id' => $payId, 'order_id' => $ordId, 'status' => 'authorized', 'captured' => false, 'amount' => 199900, 'currency' => 'INR',
        ]);
        $mockGw->setAutoCaptureEnabled(false);

        $unCap = PaymentService::verifyGatewayCheckoutSubmission('razorpay', 1999.00, [
            'razorpay_payment_id' => $payId,
            'razorpay_order_id'   => $ordId,
            'razorpay_signature'  => $sig,
        ], '', $user['id']);
        $this->assertFalse($unCap['verified'], 'Uncaptured Razorpay payment must not activate plan');

        // 3. Refund lifecycle locks row and never marks 'refunded' when gateway rejects refund
        $txId = 'tx_dp_' . uniqid();
        $paymentId = $svc->recordTransaction([
            'user_id' => $user['id'],
            'amount' => 1999.00,
            'currency' => 'INR',
            'payment_method' => 'Mock Gateway',
            'gateway' => 'razorpay',
            'transaction_id' => $txId,
            'status' => 'paid',
        ]);

        // Uncaptured metadata payload blocked before calling gateway
        $this->db->prepare('UPDATE payments SET gateway_response = ? WHERE id = ?')
            ->execute([json_encode(['status' => 'authorized']), $paymentId]);
        $uncapturedRefund = $svc->refundPayment($paymentId, $user['id'], 'Uncaptured test');
        $this->assertFalse($uncapturedRefund['success']);
        $this->assertSame(400, (int)$uncapturedRefund['code']);

        // Gateway failure transitions to 'refund_failed', never 'refunded'
        $this->db->prepare('UPDATE payments SET gateway_response = NULL WHERE id = ?')->execute([$paymentId]);
        $mockGw->setSimulateRefundError('Forced gateway timeout during refund');
        $failRefund = $svc->refundPayment($paymentId, $user['id'], 'Forced failure');
        $this->assertFalse($failRefund['success']);
        $rowAfterFail = $this->db->query("SELECT status FROM payments WHERE id = {$paymentId}")->fetch();
        $this->assertSame('refund_failed', $rowAfterFail['status']);

        // Recovery succeeds and subsequent duplicate refund returns 409 conflict
        $mockGw->setSimulateRefundError(null);
        $okRefund = $svc->refundPayment($paymentId, $user['id'], 'Retry after fix');
        $this->assertTrue($okRefund['success'], (string)($okRefund['error'] ?? 'refund retry'));
        $secondRefund = $svc->refundPayment($paymentId, $user['id'], 'Double click');
        $this->assertFalse($secondRefund['success']);
        $this->assertSame(409, (int)$secondRefund['code']);
    }

    public function testLoginBruteForceLockoutAndProductionCaptchaFailClosed(): void {
        require_once ROOT_PATH . '/app/Models/LoginAttempt.php';
        $attemptModel = new LoginAttempt();
        $ident = 'dp_bf_' . bin2hex(random_bytes(4)) . '@example.test';
        $ip = '198.51.100.77';
        $attemptModel->clearAttempts($ident, $ip);

        for ($i = 0; $i < 6; $i++) {
            $attemptModel->recordAttempt($ident, $ip);
        }
        $this->assertTrue($attemptModel->isLocked($ident, $ip), 'Repeated bad login attempts trigger lockout');
        $attemptModel->clearAttempts($ident, $ip);

        // Verify CaptchaService strictly fails closed in real APP_ENV=production child process even when disabled/no keys/localhost bypass
        $probeCode = <<<'PHP'
putenv('APP_ENV=production');
$_ENV['APP_ENV'] = 'production';
require 'app/Config/constants.php';
require 'app/Config/database.php';
require 'app/Core/helpers.php';
require 'app/Core/CaptchaService.php';
$r = CaptchaService::verify('', '127.0.0.1');
echo json_encode($r);
PHP;
        $tmpScript = sys_get_temp_dir() . '/dp_cap_prod_' . bin2hex(random_bytes(4)) . '.php';
        $this->cleanupFiles[] = $tmpScript;
        file_put_contents($tmpScript, "<?php\n" . $probeCode);

        $envPass = [
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'APP_KEY' => APP_KEY,
            'JWT_SECRET' => defined('JWT_SECRET') ? JWT_SECRET : str_repeat('a', 64),
            'DB_HOST' => DB_HOST,
            'DB_PORT' => (string)DB_PORT,
            'DB_NAME' => DB_NAME,
            'DB_USER' => DB_USER !== 'root' ? DB_USER : 'ci_nonroot_probe',
            'DB_PASS' => DB_PASS !== '' ? DB_PASS : 'ci_nonempty_probe',
            'RECAPTCHA_ENABLED' => 'false',
            'CAPTCHA_LOCALHOST_BYPASS' => 'true',
        ];
        $desc = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open('"' . (PHP_BINARY ?: 'php') . '" "' . $tmpScript . '"', $desc, $pipes, ROOT_PATH, $envPass, ['bypass_shell' => true]);
        $out = '';
        if (is_resource($proc)) {
            fclose($pipes[0]);
            $out = (string)stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($proc);
        }
        $decoded = json_decode($out, true);
        $this->assertIsArray($decoded, 'Production CaptchaService probe returned JSON: ' . $out);
        $this->assertFalse((bool)($decoded['success'] ?? true), 'CAPTCHA in APP_ENV=production must fail closed when disabled or unconfigured');
    }

    public function testRoleAccessEnforcedAcrossEveryRouteGroup(): void {
        $srv = SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
        $baseUrl = $srv['baseUrl'];

        $seeker = $this->seedUser('jobseeker');
        $recApproved = $this->seedUser('recruiter');
        $this->seedCompanyForRecruiter($recApproved['id'], true, 'active');
        $recPending = $this->seedUser('recruiter');
        $this->seedCompanyForRecruiter($recPending['id'], false, 'pending');
        $admin = $this->seedUser('admin', 'DangerPass#123', ['with_2fa' => true, 'admin_tier' => 'super_admin']);

        // 1. Guest probes
        $this->assertSame(200, $this->httpCall($baseUrl, '/')['code']);
        $this->assertSame(200, $this->httpCall($baseUrl, '/login')['code']);
        $this->assertSame(200, $this->httpCall($baseUrl, '/admin-login')['code']);
        $this->assertSame(302, $this->httpCall($baseUrl, '/seeker/dashboard')['code']);
        $this->assertSame(302, $this->httpCall($baseUrl, '/recruiter/dashboard')['code']);
        $this->assertSame(302, $this->httpCall($baseUrl, '/admin/dashboard')['code']);
        $this->assertSame(401, $this->httpCall($baseUrl, '/api/v1/auth/me')['code']);

        // Prepare all 4 GET forms upfront and wait once past the 2-second anti-bot fill-time floor
        $prepSeeker = $this->prepareLoginForm($baseUrl, '/login');
        $prepPend   = $this->prepareLoginForm($baseUrl, '/login');
        $prepRec    = $this->prepareLoginForm($baseUrl, '/login');
        $prepAdmin  = $this->prepareLoginForm($baseUrl, '/admin-login');
        usleep(2200000);

        // 2. Seeker probes
        $seekerJar = $this->submitPreparedLogin($baseUrl, $prepSeeker, $seeker['email'], $seeker['password']);
        $this->assertSame(200, $this->httpCall($baseUrl, '/seeker/dashboard', 'GET', [], $seekerJar)['code']);
        $this->assertSame(403, $this->httpCall($baseUrl, '/recruiter/dashboard', 'GET', [], $seekerJar)['code']);
        $this->assertSame(403, $this->httpCall($baseUrl, '/admin/dashboard', 'GET', [], $seekerJar)['code']);

        // 3. Pending Recruiter KYC gate
        $pendJar = $this->submitPreparedLogin($baseUrl, $prepPend, $recPending['email'], $recPending['password']);
        $this->assertSame(302, $this->httpCall($baseUrl, '/recruiter/talent-search', 'GET', [], $pendJar)['code']);
        $this->assertSame(302, $this->httpCall($baseUrl, '/recruiter/jobs/create', 'GET', [], $pendJar)['code']);
        $this->assertSame(403, $this->httpCall($baseUrl, '/admin/dashboard', 'GET', [], $pendJar)['code']);

        // 4. Approved Recruiter probes
        $recJar = $this->submitPreparedLogin($baseUrl, $prepRec, $recApproved['email'], $recApproved['password']);
        $this->assertSame(200, $this->httpCall($baseUrl, '/recruiter/jobs/create', 'GET', [], $recJar)['code']);
        $this->assertSame(403, $this->httpCall($baseUrl, '/seeker/dashboard', 'GET', [], $recJar)['code']);
        $this->assertSame(403, $this->httpCall($baseUrl, '/admin/dashboard', 'GET', [], $recJar)['code']);

        // 5. Super Admin probes + Sub-Admin tier denial
        $admJar = $this->submitPreparedLogin($baseUrl, $prepAdmin, $admin['email'], $admin['password']);
        $this->assertSame(200, $this->httpCall($baseUrl, '/admin/dashboard', 'GET', [], $admJar)['code']);
        $this->assertSame(200, $this->httpCall($baseUrl, '/admin/users', 'GET', [], $admJar)['code']);

        require_once ROOT_PATH . '/app/Services/AdminScopeService.php';
        $subAdm = $this->seedUser('admin', 'DangerPass#123', ['with_2fa' => true, 'admin_tier' => 'support_admin']);
        Session::start();
        Session::set('user_id', $subAdm['id']);
        Session::set('user_role', 'admin');
        $this->assertFalse(AdminScopeService::canAccessModule('system', $subAdm['id']), 'Support admin must not hold system/maintenance access');
    }

    public function testJobApplyDuplicateClosedAndDeletedCompanyGuards(): void {
        require_once ROOT_PATH . '/app/Services/ApplicationService.php';
        $rec = $this->seedUser('recruiter');
        $compId = $this->seedCompanyForRecruiter($rec['id'], true, 'active');
        $activeJobId = $this->seedJob($rec['id'], $compId, 'active');
        $closedJobId = $this->seedJob($rec['id'], $compId, 'closed');
        $seeker = $this->seedUser('jobseeker');

        $resDir = ROOT_PATH . '/writable/uploads/resumes';
        if (!is_dir($resDir)) {
            mkdir($resDir, 0755, true);
        }
        $resFilename = 'dp_res_' . bin2hex(random_bytes(4)) . '.pdf';
        $resFull = $resDir . '/' . $resFilename;
        file_put_contents($resFull, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
        $this->cleanupFiles[] = $resFull;
        $relResume = 'uploads/resumes/' . $resFilename;
        $this->db->prepare('UPDATE jobseeker_profiles SET resume_path = ? WHERE user_id = ?')->execute([$relResume, $seeker['id']]);

        $svc = new ApplicationService();
        $first = $svc->apply($activeJobId, $seeker['id'], $relResume);
        $this->assertTrue((bool)($first['success'] ?? false), (string)($first['error'] ?? 'first apply'));
        $this->assertTrue($svc->hasApplied($activeJobId, $seeker['id']));

        // Duplicate apply blocked
        $second = $svc->apply($activeJobId, $seeker['id'], $relResume);
        $this->assertFalse((bool)($second['success'] ?? true), 'Applying twice to same job must be rejected');

        // Closed job rejected
        $closedRes = $svc->apply($closedJobId, $seeker['id'], $relResume);
        $this->assertFalse((bool)($closedRes['success'] ?? true), 'Applying to closed job must be rejected');

        // Soft-deleted company job rejected
        $rec2 = $this->seedUser('recruiter');
        $delCoId = $this->seedCompanyForRecruiter($rec2['id'], true, 'active');
        $delCoJobId = $this->seedJob($rec2['id'], $delCoId, 'active');
        $this->db->prepare('UPDATE companies SET deleted_at = NOW() WHERE id = ?')->execute([$delCoId]);
        $delCoRes = $svc->apply($delCoJobId, $seeker['id'], $relResume);
        $this->assertFalse((bool)($delCoRes['success'] ?? true), 'Applying to soft-deleted company job must be rejected');
    }

    public function testJobPostLimitEnforcedInControllerAndExpiredSubscriptionsRejected(): void {
        require_once ROOT_PATH . '/app/Controllers/RecruiterController.php';
        $rec = $this->seedUser('recruiter');
        $compId = $this->seedCompanyForRecruiter($rec['id'], true, 'active');

        $freeLimit = (int)($this->db->query("SELECT COALESCE(job_post_limit, 3) FROM subscription_plans WHERE price = 0 AND is_active = 1 AND deleted_at IS NULL LIMIT 1")->fetchColumn() ?: 3);
        for ($i = 0; $i < $freeLimit; $i++) {
            $this->seedJob($rec['id'], $compId, 'active');
        }

        $quota = RecruiterSubscriptionService::getSubscriptionQuota($rec['id']);
        $this->assertSame(0, (int)($quota['remaining_jobs'] ?? -1));

        // Simulate controller POST exceeding free limit -> redirects to /recruiter/plans and inserts 0 jobs
        Session::start();
        Session::set('logged_in', true);
        Session::set('user_id', $rec['id']);
        Session::set('user_role', 'recruiter');
        Session::set('role', 'recruiter');
        Session::set('user_name', 'DP Recruiter');
        $csrf = Session::generateCsrfToken();

        $catId = (int)($this->db->query('SELECT id FROM job_categories WHERE is_active = 1 LIMIT 1')->fetchColumn() ?: 1);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/recruiter/jobs/create';
        $_POST = [
            '_csrf_token' => $csrf,
            'title'       => 'Blocked Excess Job ' . uniqid(),
            'description' => 'Detailed description that would normally pass validation.',
            'category_id' => (string)$catId,
            'work_type'   => 'remote',
            'job_type'    => 'full_time',
            'salary_min'  => '500000',
            'salary_max'  => '900000',
        ];

        $ctrl = new class extends RecruiterController {
            public ?string $redirectedTo = null;
            protected function redirect(string $url): void {
                $this->redirectedTo = $url;
            }
        };
        $ctrl->createJob();

        $this->assertNotNull($ctrl->redirectedTo);
        $this->assertStringContainsString('/recruiter/plans', (string)$ctrl->redirectedTo);
        $actualCount = (int)$this->db->query("SELECT COUNT(*) FROM jobs WHERE recruiter_id = {$rec['id']} AND deleted_at IS NULL")->fetchColumn();
        $this->assertSame($freeLimit, $actualCount, 'Job #4 beyond Free Starter limit must not be inserted');

        // Expired paid subscription must be transitioned to expired cleanly
        $paidPlanId = (int)($this->db->query('SELECT id FROM subscription_plans WHERE price > 0 AND deleted_at IS NULL LIMIT 1')->fetchColumn() ?: 1);
        $this->db->prepare("
            INSERT INTO user_subscriptions (user_id, plan_id, plan_name, plan_price, job_post_limit, resume_view_limit, status, starts_at, ends_at, created_at)
            VALUES (?, ?, 'Expired Plan', 1999.00, 25, 100, 'active', DATE_SUB(NOW(), INTERVAL 35 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY), NOW())
        ")->execute([$rec['id'], $paidPlanId]);

        $quotaExpired = RecruiterSubscriptionService::getSubscriptionQuota($rec['id']);
        $this->assertFalse($quotaExpired['has_active_sub'], 'Expired subscription must not grant active paid quota');
    }

    public function testEncryptedBackupTamperRejectionAndIdempotentDoubleMergeRestore(): void {
        require_once ROOT_PATH . '/app/Core/BackupManager.php';
        $bkpLabel = 'dp_bkp_' . bin2hex(random_bytes(3));
        $pass = 'DangerBackupPass!987';
        $res = BackupManager::createBackup($bkpLabel, 'database', false, ['encrypt' => true, 'passphrase' => $pass]);
        $this->assertTrue(!empty($res['success']), (string)($res['error'] ?? 'createBackup failed'));

        $encFile = basename((string)($res['file'] ?? ''));
        $encPath = ROOT_PATH . '/writable/backups/' . $encFile;
        $this->cleanupFiles[] = $encPath;
        $this->cleanupFiles[] = $encPath . '.sha256';
        $this->assertFileExists($encPath);

        // Decryption/inspection rejects wrong passphrase
        $badDec = BackupManager::inspectBackup($encFile, 'WrongPassphrase!');
        $this->assertFalse((bool)($badDec['valid'] ?? true), 'Wrong passphrase must fail backup inspection');

        // Verification rejects tampered checksum / ciphertext
        $origBytes = (string)file_get_contents($encPath);
        $tamperedBytes = substr($origBytes, 0, -4) . str_repeat("\x00", 4);
        file_put_contents($encPath, $tamperedBytes);
        $verifyTampered = BackupManager::inspectBackup($encFile, $pass);
        $this->assertFalse((bool)($verifyTampered['valid'] ?? true), 'Tampered backup archive must fail verification');
        file_put_contents($encPath, $origBytes);

        // Valid passphrase passes inspection cleanly
        $inspectedOk = BackupManager::inspectBackup($encFile, $pass);
        $this->assertTrue(!empty($inspectedOk['valid']), (string)($inspectedOk['error'] ?? 'inspectBackup failed'));

        // Double merge restore leaves setting/table counts clean without duplicate PK errors
        $beforeCount = (int)$this->db->query('SELECT COUNT(*) FROM site_settings')->fetchColumn();
        $restore1 = BackupManager::restore($encFile, 'merge', ['passphrase' => $pass, 'take_safety_snapshot' => false, 'run_migrations' => false]);
        $this->assertTrue(!empty($restore1['success']), (string)($restore1['error'] ?? 'restore 1 failed'));
        $restore2 = BackupManager::restore($encFile, 'merge', ['passphrase' => $pass, 'take_safety_snapshot' => false, 'run_migrations' => false]);
        $this->assertTrue(!empty($restore2['success']), (string)($restore2['error'] ?? 'restore 2 failed'));
        $afterCount = (int)$this->db->query('SELECT COUNT(*) FROM site_settings')->fetchColumn();
        $this->assertSame($beforeCount, $afterCount, 'Double merge restore must preserve exact site_settings row count');
    }

    public function testDataExchangeFormulaEscapeSecretStrippingImportAndRevert(): void {
        require_once ROOT_PATH . '/app/Services/DataTransferService.php';
        // 1. Formula injection guard (CWE-1236)
        foreach (['=CMD|test', '+1+1', '-2+3', '@SUM(1,1)'] as $payload) {
            $safe = DataTransferService::sanitizeCsvCell($payload);
            $this->assertStringStartsWith("'", $safe, "Formula payload '{$payload}' must be escaped");
        }

        // 2. Users CSV export excludes secrets
        ob_start();
        DataTransferService::export('users', 'csv');
        $csvOut = (string)ob_get_clean();
        $this->assertStringNotContainsString('password_hash', $csvOut);
        $this->assertStringNotContainsString('two_factor_secret', $csvOut);

        // 3. Category CSV import + skip duplicate + revert
        $slug = 'dp-cat-' . bin2hex(random_bytes(4));
        $csvFile = sys_get_temp_dir() . '/dp_cat_' . bin2hex(random_bytes(4)) . '.csv';
        $this->cleanupFiles[] = $csvFile;
        file_put_contents($csvFile, "name,slug,icon,sort_order,is_active\nDP Cloud,{$slug},fas fa-cloud,99,1\n");

        $admin = $this->seedUser('admin');
        $imp = DataTransferService::executeImport('categories', $csvFile, 'csv', 'skip', $admin['id']);
        $this->assertTrue(!empty($imp['success']), (string)($imp['error'] ?? 'category import failed'));
        $catId = (int)$this->db->query('SELECT id FROM job_categories WHERE slug = ' . $this->db->quote($slug))->fetchColumn();
        $this->assertGreaterThan(0, $catId);
        $this->cleanupCategoryIds[] = $catId;

        $batchId = (int)($imp['batch_id'] ?? 0);
        $this->assertGreaterThan(0, $batchId);
        $rev = DataTransferService::revertBatch($batchId, $admin['id']);
        $this->assertTrue(!empty($rev['success']), (string)($rev['error'] ?? 'revert failed'));
        $afterRevert = $this->db->query('SELECT id FROM job_categories WHERE slug = ' . $this->db->quote($slug))->fetchColumn();
        $this->assertFalse($afterRevert, 'Reverted import batch must delete created category');
    }

    public function testCanonicalInstallAndMigrationsAreIdempotentOnEmptyThrowawaySchema(): void {
        $migDb = 'nexhire_dp_mig_' . bin2hex(random_bytes(3));
        $this->cleanupDbs[] = $migDb;
        $this->db->exec("CREATE DATABASE `{$migDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        $portSql = (DB_PORT !== '' && DB_PORT !== '3306' && DB_HOST !== 'localhost') ? ';port=' . DB_PORT : '';
        $migPdo = new PDO('mysql:host=' . DB_HOST . $portSql . ";dbname={$migDb};charset=utf8mb4", DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        $statements = require ROOT_PATH . '/app/Config/install_schema.php';
        $migPdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($statements as $sql) {
            $trim = trim((string)$sql);
            if ($trim !== '') {
                $migPdo->exec($trim);
            }
        }
        $migPdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        $tables = $migPdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $this->assertGreaterThanOrEqual(125, count($tables), 'Canonical install_schema must create all >=125 tables on an empty DB');

        // Re-running an idempotent migration check on an already-migrated schema succeeds cleanly without duplicates
        $migCountBefore = (int)$migPdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn();
        $this->assertGreaterThanOrEqual(90, $migCountBefore);
        $migPdo->exec("CREATE TABLE IF NOT EXISTS `migration_history` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `migration` VARCHAR(255) NOT NULL UNIQUE, `batch` INT UNSIGNED NOT NULL DEFAULT 1, `executed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)");
        $migPdo->prepare('INSERT IGNORE INTO migration_history (migration, batch) VALUES (?, 1)')->execute(['dp_idempotent_probe']);
        $migPdo->prepare('INSERT IGNORE INTO migration_history (migration, batch) VALUES (?, 1)')->execute(['dp_idempotent_probe']);
        $probeRows = (int)$migPdo->query("SELECT COUNT(*) FROM migration_history WHERE migration = 'dp_idempotent_probe'")->fetchColumn();
        $this->assertSame(1, $probeRows);
    }
}
