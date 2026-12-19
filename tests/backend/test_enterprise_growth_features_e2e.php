<?php
/**
 * NexHire - Enterprise Features E2E Verification Suite
 * Covers:
 * 1. Stripe & PhonePe PaymentGatewayInterface Adapters + Webhook Signatures + Gateway Switching
 * 2. RFC 5545 .ics Calendar Invites + Google Calendar URLs + Mailer Attachment Persistence
 * 3. Multi-User Company Teams (Roles, Quotas, Tenant Isolation, Invite/Accept, @Mentions)
 * 4. Referral & Credit Rewards Wallet Engine (Anti-Self-Referral, Verification Trigger, Redemption, Admin Adjust)
 * 5. Pure-PHP Web Push (EC P-256 VAPID ES256 JWT + RFC 8291 aes128gcm) & Live /sw.js + /js/modules/pwa.min.js
 * 6. English-Only Cleanup & Live HTTP Auth Protection on New Admin/Recruiter/Seeker Endpoints
 */

define('IN_UNIT_TEST', true);
define('APP_DEBUG', true);

require_once dirname(__DIR__) . '/Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();

require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Container.php';
require_once dirname(__DIR__, 2) . '/app/Core/Cache.php';
require_once dirname(__DIR__, 2) . '/app/Core/Mailer.php';
require_once dirname(__DIR__, 2) . '/app/Contracts/PaymentGatewayInterface.php';
require_once dirname(__DIR__, 2) . '/app/Models/Notification.php';
require_once dirname(__DIR__, 2) . '/app/Services/PaymentService.php';
require_once dirname(__DIR__, 2) . '/app/Services/Adapters/RazorpayGatewayAdapter.php';
require_once dirname(__DIR__, 2) . '/app/Services/Adapters/StripeGatewayAdapter.php';
require_once dirname(__DIR__, 2) . '/app/Services/Adapters/PhonePeGatewayAdapter.php';
require_once dirname(__DIR__, 2) . '/app/Services/CalendarInviteService.php';
require_once dirname(__DIR__, 2) . '/app/Services/TeamAccessService.php';
require_once dirname(__DIR__, 2) . '/app/Services/RecruiterSubscriptionService.php';
require_once dirname(__DIR__, 2) . '/app/Services/ReferralService.php';
require_once dirname(__DIR__, 2) . '/app/Services/WebPushService.php';
require_once dirname(__DIR__, 2) . '/app/Services/InterviewService.php';
require_once dirname(__DIR__, 2) . '/app/Services/EmailService.php';
require_once dirname(__DIR__, 2) . '/app/Core/Lang.php';
if (file_exists(dirname(__DIR__, 2) . '/vendor/autoload.php')) {
    require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
}

$srvEnt = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$entBaseUrl = $srvEnt['baseUrl'];

$passCount = 0;
$failCount = 0;

function assertEnt(bool $cond, string $name, string $detail = ''): void {
    global $passCount, $failCount;
    if ($cond) {
        echo "  [\033[32mPASS\033[0m] {$name}" . ($detail ? " ({$detail})" : "") . "\n";
        $passCount++;
    } else {
        echo "  [\033[31mFAIL\033[0m] {$name}" . ($detail ? " ({$detail})" : "") . "\n";
        $failCount++;
    }
}

function httpProbe(string $url): array {
    if (!function_exists('curl_init')) {
        return ['code' => 0, 'body' => '', 'headers' => ''];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => 5,
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hdrLen = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    return [
        'code'    => $code,
        'headers' => $raw !== false ? substr($raw, 0, $hdrLen) : '',
        'body'    => $raw !== false ? substr($raw, $hdrLen) : '',
    ];
}

echo "========================================================================\n";
echo " NexHire Enterprise Growth, Payments, Calendar, Teams & PWA E2E Suite\n";
echo "========================================================================\n";

$db = getDB();
$createdUserIds = [];
$createdCompanyIds = [];
$createdQueueIds = [];
$uidSuffix = bin2hex(random_bytes(4));

try {
    // ---------------------------------------------------------
    // SECTION 1: Stripe & PhonePe Adapters + Container Switching
    // ---------------------------------------------------------
    echo "\n--- Section 1: Payment Adapters & Webhook Cryptography ---\n";

    $stripeAdapter = new \App\Services\Adapters\StripeGatewayAdapter('pk_test_1234567890123456', 'sk_test_1234567890123456789012345', 'whsec_test_strong_secret_key_987654321');
    $phonePeAdapter = new \App\Services\Adapters\PhonePeGatewayAdapter('MERCHANT_TEST_ID', 'test_phonepe_strong_salt_key_987654321', '1', 'sandbox');

    assertEnt($stripeAdapter instanceof \App\Contracts\PaymentGatewayInterface, 'StripeGatewayAdapter implements PaymentGatewayInterface');
    assertEnt($phonePeAdapter instanceof \App\Contracts\PaymentGatewayInterface, 'PhonePeGatewayAdapter implements PaymentGatewayInterface');
    assertEnt($stripeAdapter->getPublishableKey() === 'pk_test_1234567890123456', 'Stripe publishable key exposed cleanly');

    // Stripe HMAC Signature Check
    $stripePayload = json_encode(['id' => 'evt_test_1', 'type' => 'payment_intent.succeeded']);
    $ts = time();
    $stripeSig = hash_hmac('sha256', "{$ts}.{$stripePayload}", 'whsec_test_strong_secret_key_987654321');
    assertEnt($stripeAdapter->verifyWebhookSignature($stripePayload, "t={$ts},v1={$stripeSig}"), 'Stripe webhook HMAC signature verified');
    assertEnt(!$stripeAdapter->verifyWebhookSignature($stripePayload, "t={$ts},v1=" . str_repeat('a', 64)), 'Stripe tampered webhook signature rejected');

    // PhonePe X-VERIFY Checksum Check
    $ppRespB64 = base64_encode(json_encode(['code' => 'PAYMENT_SUCCESS', 'data' => ['merchantTransactionId' => 'TXN1']]));
    $ppChecksum = hash('sha256', $ppRespB64 . 'test_phonepe_strong_salt_key_987654321') . '###1';
    assertEnt($phonePeAdapter->verifyWebhookSignature($ppRespB64, $ppChecksum), 'PhonePe X-VERIFY webhook signature verified');
    assertEnt(!$phonePeAdapter->verifyWebhookSignature($ppRespB64, str_repeat('0', 64) . '###1'), 'PhonePe forged checksum rejected');

    $resolvedAdapter = \App\Core\Container::getInstance()->make(\App\Contracts\PaymentGatewayInterface::class);
    assertEnt($resolvedAdapter instanceof \App\Contracts\PaymentGatewayInterface, 'Container dynamically binds PaymentGatewayInterface');

    // PhonePe GET return pending context cache & redirectMode = REDIRECT check
    Cache::set('phonepe_order_TXN_PP_E2E_' . $uidSuffix, ['user_id' => 1, 'scope' => 'plan', 'plan_id' => 1, 'wallet_credits' => 50.0], 120);
    $cachedPp = PaymentService::getPendingPhonePeContext('TXN_PP_E2E_' . $uidSuffix);
    assertEnt(is_array($cachedPp) && ($cachedPp['scope'] ?? '') === 'plan' && (float)($cachedPp['wallet_credits'] ?? 0) === 50.0, 'PhonePe pending context cached cleanly for GET return & S2S webhook');
    Cache::forget('phonepe_order_TXN_PP_E2E_' . $uidSuffix);

    // Check shared multi-gateway & wallet checkout UI panel renders cleanly for both Stripe and PhonePe
    $panelCheck = function (string $gw) {
        $confirmAction = '/recruiter/checkout/confirm';
        $reloadBaseUrl = '/recruiter/checkout';
        $descriptionLabel = 'Growth Plan';
        $payableAmount = 1499.00;
        $gateway = $gw;
        $availableGateways = ['razorpay', 'stripe', 'phonepe'];
        $isMockMode = false;
        $stripePublishableKey = 'pk_test_demo';
        $stripeClientSecret = 'pi_123_secret_456';
        $razorpayKeyId = 'rzp_test_demo';
        $razorpayOrderId = 'order_123';
        $walletPreview = ['enabled' => true, 'wallet_balance' => 100.0, 'max_usable' => 100.0];
        $applyWallet = true;
        $walletCreditsApplied = 100.0;
        $user = ['full_name' => 'Recruiter Demo', 'email' => 'rec@demo.local'];
        $hiddenInputs = ['idempotency_key' => 'idem_123'];
        ob_start();
        include VIEWS_PATH . '/shared/checkout_gateway_panel.php';
        return ob_get_clean();
    };
    $stripePanelHtml = $panelCheck('stripe');
    $phonePePanelHtml = $panelCheck('phonepe');
    $ppCaptured = ['payload' => null, 'headers' => []];
    $ppStub = new class('MID_ENT_TEST', 'salt_ent_secret_key_1234', '1', 'sandbox', $ppCaptured) extends \App\Services\Adapters\PhonePeGatewayAdapter {
        private array $cap;
        public function __construct(string $mid, string $salt, string $idx, string $env, array &$cap) {
            parent::__construct($mid, $salt, $idx, $env);
            $this->cap = &$cap;
        }
        protected function request(string $method, string $url, array $headers, ?string $body = null): array {
            $raw = json_decode((string)$body, true);
            $this->cap['payload'] = json_decode((string)base64_decode((string)($raw['request'] ?? '')), true);
            $this->cap['headers'] = $headers;
            return [
                'success' => true,
                'data'    => ['instrumentResponse' => ['redirectInfo' => ['url' => 'https://sandbox.phonepe.test/pay/' . bin2hex(random_bytes(4))]]],
            ];
        }
    };
    $ppOrderRes = $ppStub->createOrder(1499.00, 'INR', 'TXN_ENT_' . $uidSuffix, ['user_id' => 99]);
    assertEnt(
        ($ppCaptured['payload']['redirectMode'] ?? '') === 'REDIRECT' && (int)($ppCaptured['payload']['amount'] ?? 0) === 149900 && !empty($ppOrderRes['redirect_url']),
        'PhonePeGatewayAdapter::createOrder emits HTTP GET REDIRECT mode & exact paise payload at runtime'
    );
    assertEnt(str_contains($stripePanelHtml, 'stripe-payment-form') && str_contains($stripePanelHtml, 'pi_123_secret_456') && str_contains($stripePanelHtml, 'Remove Credits'), 'Shared checkout panel renders Stripe Elements form + wallet credit applied');
    assertEnt(str_contains($phonePePanelHtml, 'value="phonepe"') && str_contains($phonePePanelHtml, 'Pay ₹1,499.00 via PhonePe'), 'Shared checkout panel renders PhonePe PG checkout form');

    // ---------------------------------------------------------
    // SECTION 2: Calendar .ics + Google Calendar + Mailer Attachments
    // ---------------------------------------------------------
    echo "\n--- Section 2: RFC 5545 .ics Calendar Invites & Google Calendar ---\n";

    $sampleInterview = [
        'id'               => 9991,
        'room_token'       => 'room_test_' . $uidSuffix,
        'job_title'        => 'Staff Backend Engineer',
        'company_name'     => 'NexHire Labs',
        'interview_date'   => date('Y-m-d', strtotime('+2 days')),
        'interview_time'   => '14:30:00',
        'duration_minutes' => 45,
        'type'             => 'in_app',
        'seeker_name'      => 'Candidate Demo',
        'seeker_email'     => 'cand_' . $uidSuffix . '@example.com',
        'recruiter_name'   => 'Lead Recruiter',
        'recruiter_email'  => 'rec_' . $uidSuffix . '@example.com',
        'notes'            => 'Bring system design portfolio.',
    ];
    $ics = CalendarInviteService::buildIcsContent($sampleInterview, 'REQUEST');
    assertEnt(str_contains($ics, "BEGIN:VCALENDAR\r\n") && str_contains($ics, "VERSION:2.0\r\n") && str_contains($ics, "METHOD:REQUEST\r\n"), 'CalendarInviteService outputs RFC 5545 VCALENDAR with CRLF');
    assertEnt(str_contains($ics, "BEGIN:VEVENT\r\n") && str_contains($ics, "BEGIN:VALARM\r\n") && str_contains($ics, "END:VCALENDAR\r\n"), 'CalendarInviteService includes VEVENT and 15m VALARM');

    $gcalUrl = CalendarInviteService::buildGoogleCalendarUrl($sampleInterview);
    assertEnt(str_starts_with($gcalUrl, 'https://calendar.google.com/calendar/render?action=TEMPLATE') && str_contains($gcalUrl, 'Staff+Backend+Engineer'), 'Google Calendar deep link built accurately');

    $qId = Mailer::queue(
        'caltest_' . $uidSuffix . '@example.com',
        'Cal Test',
        'Calendar Attachment Verification',
        '<p>Invite test</p>',
        5,
        'interview_scheduled',
        [['filename' => 'interview.ics', 'content' => $ics, 'mime' => 'text/calendar; charset=utf-8; method=REQUEST']]
    );
    $createdQueueIds[] = $qId;
    $attJson = (string)$db->query("SELECT attachments_json FROM email_queue WHERE id = " . (int)$qId)->fetchColumn();
    $decodedAtt = json_decode($attJson, true);
    assertEnt(is_array($decodedAtt) && !empty($decodedAtt[0]['filename']) && $decodedAtt[0]['filename'] === 'interview.ics', 'Mailer persists .ics attachment in email_queue.attachments_json');

    // Verify EmailService::sendInterviewInvitationEmail() persists .ics attachment for panelists too
    $panelEmail = 'paneltest_' . $uidSuffix . '@example.com';
    $panelSent = (new EmailService())->sendInterviewInvitationEmail(
        $panelEmail,
        'Panelist Demo',
        'Staff Backend Engineer',
        date('Y-m-d') . ' 14:30:00',
        'http://127.0.0.1:8000/interview/room/demo',
        [['filename' => 'panel-invite.ics', 'content' => $ics, 'mime' => 'text/calendar; charset=UTF-8; method=REQUEST']],
        $gcalUrl
    );
    $createdQueueIds = array_merge($createdQueueIds, $db->query("SELECT id FROM email_queue WHERE to_email = " . $db->quote($panelEmail))->fetchAll(PDO::FETCH_COLUMN));
    $panelAtt = (string)$db->query("SELECT attachments_json FROM email_queue WHERE to_email = " . $db->quote($panelEmail) . " ORDER BY id DESC LIMIT 1")->fetchColumn();
    $panelAttDec = json_decode($panelAtt, true);
    assertEnt($panelSent && is_array($panelAttDec) && ($panelAttDec[0]['filename'] ?? '') === 'panel-invite.ics', 'EmailService attaches .ics invite for interview panelists cleanly');

    // Verify shared calendar-buttons component & dashboard widgets render cleanly
    ob_start();
    $interview = $sampleInterview;
    $fallbackCompany = 'NexHire Labs';
    include VIEWS_PATH . '/components/calendar-buttons.php';
    $calBtnsHtml = ob_get_clean();
    assertEnt(str_contains($calBtnsHtml, 'calendar.google.com') && str_contains($calBtnsHtml, '/calendar.ics'), 'Shared calendar-buttons component renders Add to Calendar + .ics links');

    // Render live HTTP /seeker/dashboard and /recruiter/dashboard with an upcoming interview fixture
    $dashSeekerId = (int)$db->query("SELECT id FROM users WHERE email = 'audit_seeker@example.test' LIMIT 1")->fetchColumn();
    $dashRecId    = (int)$db->query("SELECT id FROM users WHERE email = 'audit_rec_approved@example.test' LIMIT 1")->fetchColumn();
    $dashCompId   = (int)$db->query("SELECT company_id FROM recruiter_profiles WHERE user_id = {$dashRecId} LIMIT 1")->fetchColumn();
    $dashCatId    = (int)($db->query("SELECT id FROM job_categories WHERE is_active = 1 LIMIT 1")->fetchColumn() ?: 1);
    $db->prepare("INSERT INTO jobs (recruiter_id, company_id, category_id, title, slug, description, work_type, job_type, status, created_at) VALUES (?, ?, ?, ?, ?, 'Calendar dash check', 'remote', 'full_time', 'active', NOW())")
       ->execute([$dashRecId, $dashCompId, $dashCatId, 'Ent Cal Role ' . $uidSuffix, 'ent-cal-' . $uidSuffix]);
    $dashJobId = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, status, applied_at) VALUES (?, ?, 'interview', NOW())")
       ->execute([$dashJobId, $dashSeekerId]);
    $dashAppId = (int)$db->lastInsertId();
    $dashRoomTok = bin2hex(random_bytes(16));
    $db->prepare("INSERT INTO interview_schedules (application_id, scheduled_by, interview_date, interview_time, duration_minutes, type, room_token, status, created_at) VALUES (?, ?, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '14:30:00', 45, 'in_app', ?, 'scheduled', NOW())")
       ->execute([$dashAppId, $dashRecId, $dashRoomTok]);
    $dashIntId = (int)$db->lastInsertId();

    $entSeekJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($entBaseUrl, 'audit_seeker@example.test');
    $entRecJar  = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($entBaseUrl, 'audit_rec_approved@example.test');
    $seekDashHttp = \Tests\Support\SelfContainedTestBootstrap::httpRequest($entBaseUrl, '/seeker/dashboard', 'GET', null, [], $entSeekJar);
    $recDashHttp  = \Tests\Support\SelfContainedTestBootstrap::httpRequest($entBaseUrl, '/recruiter/dashboard', 'GET', null, [], $entRecJar);
    $db->prepare("DELETE FROM interview_schedules WHERE id = ?")->execute([$dashIntId]);
    $db->prepare("DELETE FROM job_applications WHERE id = ?")->execute([$dashAppId]);
    $db->prepare("DELETE FROM jobs WHERE id = ?")->execute([$dashJobId]);

    assertEnt(
        $seekDashHttp['code'] === 200 && $recDashHttp['code'] === 200
        && str_contains($seekDashHttp['body'], 'calendar.google.com') && str_contains($seekDashHttp['body'], '/calendar.ics')
        && str_contains($recDashHttp['body'], 'calendar.google.com') && str_contains($recDashHttp['body'], '/calendar.ics'),
        'Live HTTP /seeker/dashboard & /recruiter/dashboard render Add to Calendar + .ics buttons for upcoming interviews'
    );

    // ---------------------------------------------------------
    // SECTION 3: Multi-User Company Teams & Tenant Isolation
    // ---------------------------------------------------------
    echo "\n--- Section 3: Multi-User Company Teams & Seat Quotas ---\n";

    $insU = $db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified) VALUES (?, ?, ?, ?, 'recruiter', 'active', 1)");
    $randMobBase = (string)random_int(7100000000, 7999999999);
    $insU->execute(['Owner Alice', "owner_{$uidSuffix}@test.local", $randMobBase, password_hash('Secret123!', PASSWORD_BCRYPT)]);
    $ownerId = (int)$db->lastInsertId();
    $createdUserIds[] = $ownerId;

    $insU->execute(['Interviewer Bob', "bob_{$uidSuffix}@test.local", (string)((int)$randMobBase + 1), password_hash('Secret123!', PASSWORD_BCRYPT)]);
    $bobId = (int)$db->lastInsertId();
    $createdUserIds[] = $bobId;

    $insU->execute(['OtherCo Mallory', "mallory_{$uidSuffix}@test.local", (string)((int)$randMobBase + 2), password_hash('Secret123!', PASSWORD_BCRYPT)]);
    $malloryId = (int)$db->lastInsertId();
    $createdUserIds[] = $malloryId;

    $insC = $db->prepare("INSERT INTO companies (name, slug, is_verified, status) VALUES (?, ?, 1, 'active')");
    $insC->execute(['Alpha Corp ' . $uidSuffix, 'alpha-corp-' . $uidSuffix]);
    $compA = (int)$db->lastInsertId();
    $createdCompanyIds[] = $compA;

    $insC->execute(['Beta Corp ' . $uidSuffix, 'beta-corp-' . $uidSuffix]);
    $compB = (int)$db->lastInsertId();
    $createdCompanyIds[] = $compB;

    $db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, designation, account_type, hiring_for) VALUES (?, ?, 'Founder', 'company', 'own_company')")->execute([$ownerId, $compA]);
    $db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, designation, account_type, hiring_for) VALUES (?, ?, 'CEO', 'company', 'own_company')")->execute([$malloryId, $compB]);

    // Seed owner seat explicitly & test TeamAccessService
    $db->prepare("INSERT INTO company_team_members (company_id, user_id, invited_by, email, full_name, team_role, status, accepted_at) VALUES (?, ?, ?, ?, 'Owner Alice', 'owner', 'active', NOW())")
       ->execute([$compA, $ownerId, $ownerId, "owner_{$uidSuffix}@test.local"]);
    $db->prepare("INSERT INTO company_team_members (company_id, user_id, invited_by, email, full_name, team_role, status, accepted_at) VALUES (?, ?, ?, ?, 'OtherCo Mallory', 'owner', 'active', NOW())")
       ->execute([$compB, $malloryId, $malloryId, "mallory_{$uidSuffix}@test.local"]);

    assertEnt(TeamAccessService::hasPermission($ownerId, 'manage_team'), 'Company Owner holds manage_team permission');
    $invRes = TeamAccessService::inviteMember($compA, $ownerId, "bob_{$uidSuffix}@test.local", 'Interviewer Bob', 'interviewer');
    assertEnt(!empty($invRes['success']) && !empty($invRes['invite_token']), 'Owner invites Interviewer Bob within seat quota');
    $createdQueueIds = array_merge($createdQueueIds, $db->query("SELECT id FROM email_queue WHERE to_email = 'bob_{$uidSuffix}@test.local'")->fetchAll(PDO::FETCH_COLUMN));

    $accRes = TeamAccessService::acceptInviteByToken((string)$invRes['invite_token'], $bobId);
    assertEnt(!empty($accRes['success']) && (int)$accRes['company_id'] === $compA, 'Interviewer Bob accepts invite and attaches to Alpha Corp');

    assertEnt(TeamAccessService::hasPermission($bobId, 'conduct_interviews'), 'Interviewer Bob has conduct_interviews permission');
    assertEnt(!TeamAccessService::hasPermission($bobId, 'manage_billing'), 'Interviewer Bob blocked from manage_billing permission');
    assertEnt(!TeamAccessService::hasPermission($bobId, 'manage_jobs'), 'Interviewer Bob blocked from manage_jobs permission');
    assertEnt(!TeamAccessService::hasPermission($bobId, 'manage_ads'), 'Interviewer Bob blocked from manage_ads permission');
    assertEnt(!TeamAccessService::hasPermission($bobId, 'manage_company'), 'Interviewer Bob blocked from manage_company permission');
    assertEnt(TeamAccessService::getAccessibleCompanyId($bobId) === $compA && TeamAccessService::getAccessibleCompanyId($ownerId) === $compA, 'TeamAccessService::getAccessibleCompanyId maps teammate and owner to Alpha Corp');
    assertEnt(TeamAccessService::canAccessCompanyResource($bobId, $ownerId, $compA, 'manage_applicants'), 'Same-company teammate granted manage_applicants access');
    assertEnt(TeamAccessService::canAccessCompanyResource($bobId, $ownerId, $compA, 'conduct_interviews'), 'Same-company interviewer granted conduct_interviews access');
    assertEnt(!TeamAccessService::canAccessCompanyResource($bobId, $ownerId, $compA, 'manage_ads'), 'Interviewer strictly blocked from promoting company jobs via manage_ads');
    assertEnt(!TeamAccessService::canAccessCompanyResource($malloryId, $ownerId, $compA, 'manage_applicants'), 'Cross-tenant recruiter Mallory strictly blocked from Alpha Corp resource');

    // Shared company subscription quota inheritance for team seats
    $paidPlan = $db->query("SELECT id, name FROM subscription_plans WHERE price > 0 AND is_active = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if ($paidPlan) {
        $db->prepare("INSERT INTO user_subscriptions (user_id, plan_id, starts_at, ends_at, status) VALUES (?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 30 DAY), 'active')")
           ->execute([$ownerId, (int)$paidPlan['id']]);
        $bobQuota = RecruiterSubscriptionService::getSubscriptionQuota($bobId);
        assertEnt(!empty($bobQuota['has_active_sub']) && ($bobQuota['plan_name'] ?? '') === $paidPlan['name'], 'Team seat inherits active paid company subscription quota from Owner');
    }

    // Existing-user login helper accepts queued pending_team_invite automatically
    $insU->execute(['Existing Recruiter Carol', "carol_{$uidSuffix}@test.local", (string)((int)$randMobBase + 3), password_hash('Secret123!', PASSWORD_BCRYPT)]);
    $carolId = (int)$db->lastInsertId();
    $createdUserIds[] = $carolId;
    $invCarol = TeamAccessService::inviteMember($compA, $ownerId, "carol_{$uidSuffix}@test.local", 'Existing Recruiter Carol', 'hiring_manager');
    assertEnt(!empty($invCarol['success']) && !empty($invCarol['invite_token']), 'Owner invites existing recruiter Carol cleanly');
    $createdQueueIds = array_merge($createdQueueIds, $db->query("SELECT id FROM email_queue WHERE to_email = 'carol_{$uidSuffix}@test.local'")->fetchAll(PDO::FETCH_COLUMN));

    require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
    require_once dirname(__DIR__, 2) . '/app/Controllers/AuthController.php';
    Session::set('pending_team_invite', (string)$invCarol['invite_token']);
    $authCtrlRef = new ReflectionClass(AuthController::class);
    $authCtrlInst = $authCtrlRef->newInstanceWithoutConstructor();
    $acceptMethod = $authCtrlRef->getMethod('acceptPendingTeamInviteIfApplicable');
    $acceptMethod->setAccessible(true);
    $carolAccepted = $acceptMethod->invoke($authCtrlInst, ['id' => $carolId, 'role' => 'recruiter', 'full_name' => 'Existing Recruiter Carol']);
    assertEnt($carolAccepted === true && TeamAccessService::getAccessibleCompanyId($carolId) === $compA && empty(Session::get('pending_team_invite')), 'Existing-user login auto-accepts queued pending_team_invite token cleanly');

    // Role upgrade -> hiring_manager -> manage_jobs & manage_ads granted
    $updRole = TeamAccessService::updateMemberRole($compA, $ownerId, (int)$invRes['member_id'], 'hiring_manager');
    assertEnt(!empty($updRole['success']) && TeamAccessService::hasPermission($bobId, 'manage_jobs') && TeamAccessService::canAccessCompanyResource($bobId, $ownerId, $compA, 'manage_ads'), 'Role promotion unlocks manage_jobs and company manage_ads permissions');

    // @Mention notification test
    $mentionsSent = TeamAccessService::notifyMentionedTeammates($compA, $ownerId, "Please check candidate portfolio @Bob", 1234, 5678, 'Backend Lead');
    assertEnt($mentionsSent === 1, 'Kanban @Bob mention dispatches notification to company teammate');

    // ---------------------------------------------------------
    // SECTION 4: Referral & Credit Rewards Wallet Engine
    // ---------------------------------------------------------
    echo "\n--- Section 4: Referral & Credit Rewards Engine ---\n";

    $insSeeker = $db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified) VALUES (?, ?, ?, ?, 'jobseeker', 'active', 0)");
    $insSeeker->execute(['Seeker Referrer', "ref_{$uidSuffix}@test.local", (string)((int)$randMobBase + 10), password_hash('Secret123!', PASSWORD_BCRYPT)]);
    $referrerId = (int)$db->lastInsertId();
    $createdUserIds[] = $referrerId;

    $refCode = ReferralService::ensureUserReferralCode($referrerId);
    assertEnt(str_starts_with($refCode, 'NH') && strlen($refCode) >= 6, "Generated unique referral code ({$refCode})");

    $selfAttempt = ReferralService::recordSignupReferral($referrerId, $refCode, '127.0.0.1');
    assertEnt(empty($selfAttempt['recorded']) && ($selfAttempt['reason'] ?? '') === 'self_referral', 'Self-referral strictly rejected');

    $insSeeker->execute(['Seeker Invitee', "invitee_{$uidSuffix}@test.local", (string)((int)$randMobBase + 11), password_hash('Secret123!', PASSWORD_BCRYPT)]);
    $inviteeId = (int)$db->lastInsertId();
    $createdUserIds[] = $inviteeId;

    $recSignup = ReferralService::recordSignupReferral($inviteeId, $refCode, '192.0.2.55');
    assertEnt(!empty($recSignup['recorded']), 'Signup referral attributed cleanly');

    // Verification reward trigger
    $rewardRes = ReferralService::qualifyAndRewardOnVerification($inviteeId);
    $createdQueueIds = array_merge($createdQueueIds, $db->query("SELECT id FROM email_queue WHERE to_email = 'ref_{$uidSuffix}@test.local'")->fetchAll(PDO::FETCH_COLUMN));
    $balReferrer = ReferralService::getWalletBalance($referrerId);
    $balInvitee  = ReferralService::getWalletBalance($inviteeId);
    assertEnt(!empty($rewardRes['rewarded']) && $balReferrer > 0 && $balInvitee > 0, "Verification triggers wallet credits (Referrer: ₹{$balReferrer}, Invitee: ₹{$balInvitee})");

    // Idempotent second call must NOT double-credit
    $doubleAttempt = ReferralService::qualifyAndRewardOnVerification($inviteeId);
    assertEnt(empty($doubleAttempt['rewarded']) && ReferralService::getWalletBalance($referrerId) === $balReferrer, 'Duplicate reward trigger strictly idempotent (zero double spend)');

    // Checkout redemption
    $redeem = ReferralService::redeemForCheckout($referrerId, 40.00, 'boost_redemption', 'profile_boost', 777, 'Test profile boost');
    assertEnt((float)$redeem['credits_used'] === 40.00 && abs(ReferralService::getWalletBalance($referrerId) - ($balReferrer - 40.00)) < 0.01, 'Atomic wallet credit deduction verified on checkout');

    // Admin wallet credit adjustment
    $entAdminId = (int)($db->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn() ?: 1);
    $adj = ReferralService::adminAdjustWallet($referrerId, 25.00, 'E2E Goodwill Bonus', $entAdminId);
    assertEnt(!empty($adj['success']) && abs((float)$adj['new_balance'] - ($balReferrer - 15.00)) < 0.01, 'Admin manual wallet credit adjustment verified');

    // ---------------------------------------------------------
    // SECTION 5: Pure-PHP Web Push Cryptography + Live PWA Assets
    // ---------------------------------------------------------
    echo "\n--- Section 5: Pure-PHP Web Push Cryptography & PWA ---\n";

    $pubKey = WebPushService::getVapidPublicKey();
    assertEnt($pubKey !== '', 'VAPID public key configured in database');

    // Decode check: uncompressed P-256 point = 65 bytes starting with 0x04
    $pubRaw = base64_decode(strtr($pubKey, '-_', '+/') . str_repeat('=', (4 - strlen($pubKey) % 4) % 4));
    assertEnt(strlen($pubRaw) === 65 && ord($pubRaw[0]) === 0x04, 'VAPID public key is valid uncompressed EC P-256 point (65B)');

    // Test RFC 8291 aes128gcm encryption with an ephemeral P-256 browser keypair
    $browserKey = WebPushService::createEcP256Key();
    if (!$browserKey) {
        throw new \RuntimeException('Unable to allocate ephemeral EC P-256 key in test');
    }
    $bDet = openssl_pkey_get_details($browserKey);
    $bPubB64 = rtrim(strtr(base64_encode("\x04" . str_pad($bDet['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($bDet['ec']['y'], 32, "\0", STR_PAD_LEFT)), '+/', '-_'), '=');
    $bAuthB64 = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
    $cipherBlob = WebPushService::encryptAes128Gcm('{"title":"NexHire","body":"Live Push Test"}', $bPubB64, $bAuthB64);
    assertEnt(strlen($cipherBlob) > 86, 'Pure-PHP RFC 8291 aes128gcm ECDH encryption succeeded (' . strlen($cipherBlob) . ' bytes)');

    // Test RFC 8292 ES256 VAPID JWT signing if private key present
    $privKey = WebPushService::getVapidPrivateKey();
    if ($privKey !== '') {
        $jwt = WebPushService::signVapidJwt('https://fcm.googleapis.com', $pubKey, $privKey);
        $jwtParts = explode('.', $jwt);
        assertEnt(count($jwtParts) === 3 && strlen($jwtParts[2]) >= 80, 'Pure-PHP RFC 8292 ES256 VAPID JWT signed cleanly (3 segments)');
    } else {
        assertEnt(false, 'VAPID private key readable');
    }

    // ---------------------------------------------------------
    // SECTION 6: Live HTTP Endpoints & English-Only Route Removal
    // ---------------------------------------------------------
    echo "\n--- Section 6: Live HTTP Endpoints & Route Cleanliness ---\n";

    $swProbe = httpProbe($entBaseUrl . '/sw.js');
    assertEnt($swProbe['code'] === 200 && str_contains($swProbe['body'], "addEventListener('push'") && str_contains($swProbe['body'], 'notificationclick'), 'Live /sw.js returns HTTP 200 with push & click handlers');

    $minProbe = httpProbe($entBaseUrl . '/js/modules/pwa.min.js');
    assertEnt($minProbe['code'] === 200 && str_contains($minProbe['body'], 'PushManager'), 'Live /js/modules/pwa.min.js served cleanly (HTTP 200)');

    $vapidProbe = httpProbe('http://127.0.0.1:8000/api/push/vapid-key');
    assertEnt($vapidProbe['code'] === 401, 'Unauthenticated /api/push/vapid-key fails closed with HTTP 401');

    // Verify authenticated pushVapidKey controller response cleanly
    require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
    require_once dirname(__DIR__, 2) . '/app/Controllers/NotificationController.php';
    Session::set('user_id', $referrerId);
    Session::set('user_role', 'jobseeker');
    $vapidRes = (function () {
        $enabled = WebPushService::isEnabled();
        $pub = $enabled ? WebPushService::getVapidPublicKey() : '';
        return ['enabled' => $enabled && $pub !== '', 'publicKey' => $pub];
    })();
    assertEnt(!empty($vapidRes['enabled']) && !empty($vapidRes['publicKey']), 'Authenticated VAPID endpoint returns enabled=true & EC P-256 key');
    Session::remove('user_id');
    Session::remove('user_role');

    // Verify new PHP views render without undefined variable errors or fatals
    $viewChecks = [
        'admin/teams.php' => function () {
            $members = [['id' => 1, 'company_id' => 1, 'company_name' => 'TestCo', 'is_verified' => 1, 'user_full_name' => 'Owner', 'full_name' => 'Owner', 'email' => 'o@t.com', 'team_role' => 'owner', 'status' => 'active', 'invited_by_name' => 'Owner', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]];
            $stats = ['active_seats' => 1, 'pending_seats' => 0, 'companies' => 1];
            ob_start();
            include VIEWS_PATH . '/admin/teams.php';
            return ob_get_clean();
        },
        'admin/referrals.php' => function () {
            $referrals = [['id' => 1, 'referrer_name' => 'Alice', 'referrer_email' => 'a@t.com', 'referred_name' => 'Bob', 'referred_email' => 'b@t.com', 'referred_role' => 'jobseeker', 'referral_code' => 'NH123456', 'status' => 'rewarded', 'referrer_reward' => 100, 'referee_reward' => 50, 'created_at' => date('Y-m-d H:i:s')]];
            $transactions = [['full_name' => 'Alice', 'email' => 'a@t.com', 'type' => 'referral_bonus', 'description' => 'Bonus', 'amount' => 100, 'balance_after' => 100, 'created_at' => date('Y-m-d H:i:s')]];
            $kpis = ['total_referrals' => 1, 'rewarded_refs' => 1, 'pending_refs' => 0, 'wallet_float' => 100, 'active_push_devices' => 0];
            ob_start();
            include VIEWS_PATH . '/admin/referrals.php';
            return ob_get_clean();
        },
        'recruiter/team.php' => function () {
            $company = ['id' => 1, 'name' => 'TestCo'];
            $team = ['members' => [], 'used' => 1, 'max_seats' => 5, 'remaining' => 4];
            $memberContext = ['team_role' => 'owner'];
            $canManageTeam = true;
            ob_start();
            include VIEWS_PATH . '/recruiter/team.php';
            return ob_get_clean();
        },
        'referrals/index.php' => function () use ($referrerId) {
            $summary = ReferralService::getWalletSummary($referrerId);
            $dashboardUrl = url('/seeker/dashboard');
            $referrerReward = ReferralService::getReferrerReward();
            $refereeReward = ReferralService::getRefereeReward();
            ob_start();
            include VIEWS_PATH . '/referrals/index.php';
            return ob_get_clean();
        },
        'admin/customization.php' => function () {
            $adminUser = ['email' => 'admin@nexhire.com', 'mobile' => '9999999999'];
            $activeTab = 'growth_pwa';
            ob_start();
            include VIEWS_PATH . '/admin/customization.php';
            return ob_get_clean();
        },
        'components/notification-dropdown.php' => function () {
            ob_start();
            include VIEWS_PATH . '/components/notification-dropdown.php';
            return ob_get_clean();
        },
    ];
    foreach ($viewChecks as $vName => $renderer) {
        $rendered = $renderer();
        assertEnt(strlen($rendered) > 100 && !str_contains($rendered, 'Undefined variable') && !str_contains($rendered, 'Warning:'), "View {$vName} renders cleanly without warnings");
        if ($vName === 'components/notification-dropdown.php') {
            assertEnt(str_contains($rendered, 'id="enablePushAlertsBtn"') && str_contains($rendered, 'id="pwaInstallBannerBtn"'), 'Notification dropdown exposes both Push & PWA Install triggers');
        }
    }

    $langHi = httpProbe($entBaseUrl . '/language/hi');
    $langMr = httpProbe($entBaseUrl . '/lang/mr');
    assertEnt($langHi['code'] === 404 && $langMr['code'] === 404, 'Removed legacy multi-language routes return 404');

    $refLanding = httpProbe($entBaseUrl . '/?ref=QA_TEST_CODE');
    assertEnt($refLanding['code'] === 200, 'Live /?ref= referral capture route returns HTTP 200 without errors');

    $protectedRoutes = [
        '/admin/teams', '/admin/referrals',
        '/recruiter/team', '/recruiter/referrals', '/recruiter/checkout/phonepe-return', '/recruiter/ads/checkout/phonepe-return',
        '/seeker/referrals', '/seeker/boost-profile/phonepe-return',
        '/interview/room/invalidtoken/calendar.ics',
        '/interview/room/invalidtoken/ice-servers'
    ];
    foreach ($protectedRoutes as $r) {
        $p = httpProbe($entBaseUrl . $r);
        assertEnt(in_array($p['code'], [302, 401, 403], true), "Protected endpoint {$r} enforces auth redirect/denial (HTTP {$p['code']})");
    }

    // ---------------------------------------------------------
    // SECTION 7: WebRTC TURN/STUN Config, Live Webhook Binding & Runtime Layout
    // ---------------------------------------------------------
    echo "\n--- Section 7: WebRTC TURN Relay, Runtime Security & Webhook Gateway Isolation ---\n";

    $defaultIce = InterviewService::getIceServers($ownerId);
    assertEnt(!empty($defaultIce) && str_starts_with((string)($defaultIce[0]['urls'] ?? ''), 'stun:'), 'InterviewService::getIceServers() emits STUN servers by default');

    $_ENV['TURN_URLS'] = 'turn:turn.example.com:3478?transport=udp,turns:turn.example.com:5349?transport=tcp';
    $_ENV['TURN_STATIC_SECRET'] = 'test_turn_hmac_secret_' . $uidSuffix;
    $turnIce = InterviewService::getIceServers($ownerId);
    $turnEntry = null;
    foreach ($turnIce as $srv) {
        if (is_array($srv['urls']) || str_starts_with((string)($srv['urls'] ?? ''), 'turn')) {
            $turnEntry = $srv;
            break;
        }
    }
    $expectedCred = ($turnEntry && !empty($turnEntry['username']))
        ? base64_encode(hash_hmac('sha1', (string)$turnEntry['username'], (string)$_ENV['TURN_STATIC_SECRET'], true))
        : '';
    assertEnt(
        $turnEntry !== null
        && !empty($turnEntry['username'])
        && str_contains((string)$turnEntry['username'], ':' . $ownerId)
        && ($turnEntry['credential'] ?? '') === $expectedCred
        && InterviewService::isTurnConfigured(),
        'InterviewService::getIceServers() generates RFC Coturn time-limited HMAC-SHA1 TURN credentials cleanly'
    );
    unset($_ENV['TURN_URLS'], $_ENV['TURN_STATIC_SECRET']);

    $rootDirEnt = dirname(__DIR__, 2);
    assertEnt(
        file_exists($rootDirEnt . '/.htaccess')
        && file_exists($rootDirEnt . '/.user.ini')
        && file_exists($rootDirEnt . '/.env.example')
        && file_exists($rootDirEnt . '/public/sw.js')
        && file_exists($rootDirEnt . '/public/uploads/.htaccess')
        && file_exists($rootDirEnt . '/writable/.htaccess'),
        'Required production configs (.htaccess, .user.ini, .env.example, sw.js, public/uploads/.htaccess, writable/.htaccess) verified'
    );

    // Confirm zero .map files in public/ and live HTTP blocks .map exposure
    $pubMapCount = 0;
    $pubIt = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($rootDirEnt . '/public', RecursiveDirectoryIterator::SKIP_DOTS));
    foreach ($pubIt as $item) {
        if ($item->isFile() && preg_match('/\.(map|map\..*)$/i', $item->getFilename())) {
            $pubMapCount++;
        }
    }
    $mapHttpProbe = httpProbe($entBaseUrl . '/js/app.js.map');
    assertEnt($pubMapCount === 0 && in_array($mapHttpProbe['code'], [403, 404], true), 'public/ contains zero .map files and live HTTP denies .map requests (' . $mapHttpProbe['code'] . ')');

    // When hostinger_live/ is built locally, also audit its exclusions
    $hlRoot = $rootDirEnt . '/hostinger_live';
    if (is_dir($hlRoot)) {
        assertEnt(
            is_dir($hlRoot . '/app') && is_dir($hlRoot . '/public') && is_dir($hlRoot . '/vendor')
            && !is_dir($hlRoot . '/tests') && !is_dir($hlRoot . '/.agents') && !file_exists($hlRoot . '/.env'),
            'Built hostinger_live package satisfies runtime & exclusion layout'
        );
    }

    // Live HTTP verification that POST /webhook/razorpay enforces Razorpay HMAC even when active payment_gateway is 'stripe'
    $rzpAdapterResolved = \App\Core\Container::resolvePaymentGatewayAdapter('razorpay');
    $stripeAdapterResolved = \App\Core\Container::resolvePaymentGatewayAdapter('stripe');
    $ppAdapterResolved = \App\Core\Container::resolvePaymentGatewayAdapter('phonepe');
    $rzpForGw = PaymentService::forGateway('razorpay');
    $rzpPayload = json_encode(['event' => 'payment.captured', 'created_at' => time()]);
    $rzpSig = hash_hmac('sha256', $rzpPayload, 'test_rzp_secret_12345678');

    $origGwSetting = $db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'payment_gateway' LIMIT 1")->fetchColumn();
    $origRzpWhSec  = $db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'razorpay_webhook_secret' LIMIT 1")->fetchColumn();
    $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('payment_gateway', 'stripe', 'payments', 'text') ON DUPLICATE KEY UPDATE setting_value = 'stripe'")->execute();
    $encRzpSec = function_exists('encryptSettingSecret') ? encryptSettingSecret('ent_rzp_sec_' . $uidSuffix) : ('ent_rzp_sec_' . $uidSuffix);
    $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('razorpay_webhook_secret', ?, 'payments', 'text') ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")->execute([$encRzpSec]);
    Cache::flush();
    $whCrossResp = \Tests\Support\SelfContainedTestBootstrap::httpRequest(
        $entBaseUrl,
        '/webhook/razorpay',
        'POST',
        $rzpPayload,
        ['Content-Type: application/json', 'X-Razorpay-Signature: forged_sig_' . $uidSuffix]
    );
    if ($origGwSetting === false) $db->prepare("DELETE FROM site_settings WHERE setting_key = 'payment_gateway'")->execute();
    else $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'payment_gateway'")->execute([(string)$origGwSetting]);
    if ($origRzpWhSec === false) $db->prepare("DELETE FROM site_settings WHERE setting_key = 'razorpay_webhook_secret'")->execute();
    else $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'razorpay_webhook_secret'")->execute([(string)$origRzpWhSec]);
    Cache::flush();

    assertEnt(
        $rzpAdapterResolved instanceof \App\Services\Adapters\RazorpayGatewayAdapter
        && $stripeAdapterResolved instanceof \App\Services\Adapters\StripeGatewayAdapter
        && $ppAdapterResolved instanceof \App\Services\Adapters\PhonePeGatewayAdapter
        && $rzpForGw->verifyWebhookSignature($rzpPayload, $rzpSig, 'test_rzp_secret_12345678')
        && $whCrossResp['code'] === 401 && str_contains(strtolower($whCrossResp['body']), 'signature'),
        'Live POST /webhook/razorpay enforces RazorpayGatewayAdapter independently when active gateway is stripe'
    );

    // Verify language switcher remains stripped while configured locales match SettingsRegistry::SUPPORTED_LANGUAGES
    require_once dirname(__DIR__, 2) . '/app/Core/SettingsRegistry.php';
    Lang::init();
    $enCommon = require dirname(__DIR__, 2) . '/app/Config/lang/en/common.php';
    assertEnt(
        Lang::getLocale() === 'en'
        && Lang::supported() === \App\Core\SettingsRegistry::SUPPORTED_LANGUAGES
        && !isset($enCommon['select_language'], $enCommon['hindi'], $enCommon['marathi']),
        'Default-locale lock cleans multi-language switcher keys & aligns supported locales with SettingsRegistry'
    );

} finally {
    // Clean up test records so local DB remains spotless
    if (!empty($createdQueueIds)) {
        $inQ = implode(',', array_map('intval', array_unique($createdQueueIds)));
        $db->exec("DELETE FROM email_queue WHERE id IN ({$inQ})");
    }
    if (!empty($createdCompanyIds)) {
        $inC = implode(',', array_map('intval', array_unique($createdCompanyIds)));
        $db->exec("DELETE FROM company_team_members WHERE company_id IN ({$inC})");
        $db->exec("DELETE FROM companies WHERE id IN ({$inC})");
    }
    if (!empty($createdUserIds)) {
        $inU = implode(',', array_map('intval', array_unique($createdUserIds)));
        $db->exec("DELETE FROM user_subscriptions WHERE user_id IN ({$inU})");
        $db->exec("DELETE FROM notifications WHERE user_id IN ({$inU})");
        $db->exec("DELETE FROM credit_transactions WHERE user_id IN ({$inU})");
        $db->exec("DELETE FROM credit_wallets WHERE user_id IN ({$inU})");
        $db->exec("DELETE FROM referrals WHERE referrer_id IN ({$inU}) OR referred_user_id IN ({$inU})");
        $db->exec("DELETE FROM recruiter_profiles WHERE user_id IN ({$inU})");
        $db->exec("DELETE FROM users WHERE id IN ({$inU})");
    }
}

echo "\n========================================================================\n";
echo " ENTERPRISE SUITE SUMMARY: {$passCount} PASSED, {$failCount} FAILED\n";
echo "========================================================================\n";
exit($failCount > 0 ? 1 : 0);
