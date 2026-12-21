<?php
/**
 * NexHire - Job Seeker Controller
 * Orchestrates seeker dashboard and composes application & settings traits
 */
require_once __DIR__ . '/JobSeeker/SeekerApplicationTrait.php';
require_once __DIR__ . '/JobSeeker/SeekerSettingsTrait.php';

class JobSeekerController extends Controller {
    use SeekerApplicationTrait, SeekerSettingsTrait;

    public function __construct() { $this->requireRole(ROLE_JOBSEEKER); }

    public function dashboard(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        $userId = Session::userId();
        $profileModel = new Profile();
        $appModel = new Application();
        
        $profile = $profileModel->getByUserId($userId);
        $completion = $profile ? (int)($profile['profile_completion'] ?? 0) : 0;
        if ($completion === 0 && $profile) {
            $completion = $profileModel->calculateCompletion($userId);
        }
        $statusCounts = $appModel->countBySeekerStatus($userId);
        $recentApps = $appModel->getBySeeker($userId, 1);
        
        $skills = $profile ? $profileModel->getSkills($profile['id']) : [];
        $education = $profile ? $profileModel->getEducation($profile['id']) : [];
        $experience = $profile ? $profileModel->getExperience($profile['id']) : [];

        $insights = $this->seekerAccountService()->getDashboardInsights((int)$userId, 5);
        $userPrefCats = $insights['userPrefCats'];
        $prefCatIds = $insights['prefCatIds'];

        if ($profile) {
            SeekerPreferenceService::primeSeekerContextFromProfile($userId, $profile, $skills, count($experience), $prefCatIds);
        }
        $seekerContext = SeekerPreferenceService::getSeekerContext($userId);
        $recommendedJobs = SeekerPreferenceService::getRecommendedJobsForSeeker($userId, 6);

        $totalViews = $insights['totalViews'];
        $upcomingInterviewsCount = $insights['upcomingInterviewsCount'];
        $nextInterview = $insights['nextInterview'];
        
        $this->view('jobseeker.dashboard', [
            'pageTitle'               => 'Dashboard',
            'profile'                 => $profile,
            'completion'              => $completion,
            'statusCounts'            => $statusCounts,
            'totalApplied'            => array_sum($statusCounts),
            'recentApps'              => $recentApps['data'] ?? [],
            'latestJobs'              => $recommendedJobs,
            'allCategories'           => (new Category())->getActive(),
            'userPrefCats'            => $userPrefCats,
            'education'               => $education,
            'skills'                  => $skills,
            'experience'              => $experience,
            'totalViews'              => $totalViews,
            'upcomingInterviewsCount' => $upcomingInterviewsCount,
            'nextInterview'           => $nextInterview,
            'seekerContext'           => $seekerContext,
        ], 'dashboard');
    }

    public function fraudReports(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        $userId = Session::userId();
        $page = max(1, (int)($this->input('page', 1)));
        $reports = FraudReportService::getReportsByUser($userId, $page, 15);

        $this->view('jobseeker.fraud-reports', [
            'pageTitle' => 'My Safety Reports',
            'reports'   => $reports
        ], 'dashboard');
    }

    public function boostProfile(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (class_exists('AdMarketplaceService') || file_exists(dirname(__DIR__) . '/Services/AdMarketplaceService.php')) {
            require_once dirname(__DIR__) . '/Services/AdMarketplaceService.php';
        }
        if (!AdMarketplaceService::isJobseekerAdsEnabled()) {
            $this->flash('info', 'Candidate profile boost promotions are temporarily unavailable.');
            $this->redirect(url('/seeker/dashboard'));
            return;
        }

        $userId = (int)Session::userId();
        $profile = (new Profile())->findByUserId($userId);
        $activeCampaigns = AdMarketplaceService::getCandidateBoostCampaigns($userId);

        $placement = AdMarketplaceService::getPlacementBySlug('candidate_boost');
        $packages = $placement ? AdMarketplaceService::getPackages((int)$placement['id']) : [];

        $this->view('jobseeker.boost-profile', [
            'pageTitle'       => 'Boost My Profile — Stand Out to Employers',
            'profile'         => $profile,
            'activeCampaigns' => $activeCampaigns,
            'placement'       => $placement,
            'packages'        => $packages,
        ], 'dashboard');
    }

    public function holdBoostProfile(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        if (class_exists('AdMarketplaceService') || file_exists(dirname(__DIR__) . '/Services/AdMarketplaceService.php')) {
            require_once dirname(__DIR__) . '/Services/AdMarketplaceService.php';
        }
        if (!AdMarketplaceService::isJobseekerAdsEnabled()) {
            $this->flash('error', 'Candidate profile boost promotions are temporarily unavailable.');
            $this->redirect(url('/seeker/dashboard'));
            return;
        }

        $userId      = (int)Session::userId();
        if (!RateLimiter::checkPaid('boost_hold', $userId, 10, 60)) {
            $this->render429('Too many profile boost hold requests. Please wait a moment.', ['retry_in' => 60, 'limit' => 10]);
            return;
        }
        $placementId = (int)$this->input('placement_id');
        $packageId   = (int)$this->input('package_id');
        $startDate   = trim((string)$this->input('start_date', date('Y-m-d')));

        if (empty($startDate) || strtotime($startDate) < strtotime(date('Y-m-d'))) {
            $startDate = date('Y-m-d');
        }

        $res = AdMarketplaceService::createSoftHold($userId, $placementId, 'candidate_profile', $userId, $packageId, $startDate);

        if (!$res['success']) {
            $this->flash('error', $res['error']);
            $this->redirect(url('/seeker/boost-profile'));
            return;
        }

        $booking = $res['booking'];
        $this->redirect(url("/seeker/boost-profile/checkout/{$booking['booking_reference']}"));
    }

    public function checkoutBoostProfile(string $ref): void {
        $this->requireRole(ROLE_JOBSEEKER);
        $userId = (int)Session::userId();

        $booking = AdMarketplaceService::getBookingByReference($ref);

        if (!$booking || (int)$booking['user_id'] !== $userId) {
            $this->flash('error', 'Boost reservation not found.');
            $this->redirect(url('/seeker/boost-profile'));
            return;
        }

        if ($booking['status'] !== 'cart') {
            $this->flash('info', 'This booking has already been processed.');
            $this->redirect(url('/seeker/boost-profile'));
            return;
        }

        require_once ROOT_PATH . '/app/Services/PaymentService.php';
        $prep = PaymentService::prepareHoldBookingCheckout(
            (int)$userId,
            $booking,
            'candidate_boost',
            trim((string)$this->input('gateway', '')),
            ((string)$this->input('apply_wallet', '0')) === '1'
        );
        if (!empty($prep['expired'])) {
            $this->flash('error', 'Your 15-minute soft hold has expired. Please select your boost dates again.');
            $this->redirect(url('/seeker/boost-profile'));
            return;
        }

        $this->view('jobseeker.boost-checkout', array_merge([
            'pageTitle' => 'Checkout — Boost Profile',
            'booking'   => $booking,
            'user'      => $this->currentUser(),
        ], $prep['view_data']), 'dashboard');
    }

    public function confirmBoostProfile(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        $userId    = (int)Session::userId();
        if (!RateLimiter::checkPaid('boost_confirm', $userId, 10, 60)) {
            $this->render429('Too many profile boost payment confirmation requests. Please wait a moment.', ['retry_in' => 60, 'limit' => 10]);
            return;
        }

        require_once ROOT_PATH . '/app/Services/PaymentService.php';
        require_once ROOT_PATH . '/app/Services/ReferralService.php';

        $bookingId = (int)$this->input('booking_id');
        if ($bookingId <= 0) {
            $bookingId = (int)Session::get('boost_checkout_booking_id', 0);
        }
        $booking = AdMarketplaceService::getBookingById($bookingId);
        if (!$booking || (int)$booking['user_id'] !== $userId) {
            $this->flash('error', 'Boost reservation not found.');
            $this->redirect(url('/seeker/boost-profile'));
            return;
        }
        Session::set('boost_checkout_booking_id', $bookingId);

        $db = getDB();
        $idempotencyKey = trim((string)$this->input('idempotency_key', '')) ?: (string)Session::get('boost_checkout_idempotency_key', '');
        if ($idempotencyKey !== '') {
            $lockRes = PaymentService::acquireIdempotencyLock($db, $idempotencyKey, 300);
            if (empty($lockRes['acquired'])) {
                $this->flash(
                    ($lockRes['reason'] ?? '') === 'completed' ? 'success' : 'warning',
                    ($lockRes['reason'] ?? '') === 'completed'
                        ? 'Your profile boost is already active!'
                        : 'Your boost payment is currently being processed. Please wait a moment.'
                );
                $this->redirect(url('/seeker/boost-profile'));
                return;
            }
        }

        $totalAmt = (float)$booking['total_amount'];
        $applyWallet = ((string)$this->input('apply_wallet', '0')) === '1';
        $walletCredits = 0.0;
        if ($applyWallet && ReferralService::isWalletCheckoutEnabled()) {
            $wPrev = ReferralService::previewCheckoutRedemption($userId, $totalAmt);
            $walletCredits = (float)($wPrev['max_usable'] ?? 0.0);
        }
        $payableAmount = max(0.0, round($totalAmt - $walletCredits, 2));

        $method = strtolower(trim((string)$this->input('payment_method', '')));
        $txId = '';

        if ($payableAmount <= 0.0 && $walletCredits > 0 && $method === 'wallet') {
            $txId = 'TXN_BOOST_WALLET_' . strtoupper(bin2hex(random_bytes(6)));
        } elseif (in_array($method, ['razorpay', 'stripe', 'phonepe'], true) && PaymentService::hasGatewayCredentials($method) && PaymentService::isGatewayEnabled($method)) {
            $verifyRes = PaymentService::verifyGatewayCheckoutSubmission(
                $method,
                $payableAmount,
                $_POST,
                url('/seeker/boost-profile/phonepe-return'),
                $userId,
                [
                    'scope'          => 'boost',
                    'booking_id'     => $bookingId,
                    'booking_ref'    => (string)$booking['booking_reference'],
                    'wallet_credits' => $walletCredits,
                ]
            );
            if (!empty($verifyRes['redirect_url'])) {
                PaymentService::releaseIdempotencyLock($db, $idempotencyKey, 'delete');
                $this->redirect($verifyRes['redirect_url']);
                return;
            }
            if (empty($verifyRes['verified'])) {
                PaymentService::releaseIdempotencyLock($db, $idempotencyKey, 'failed');
                $this->flash('error', $verifyRes['error'] ?? 'Boost payment verification failed.');
                $this->redirect(url("/seeker/boost-profile/checkout/{$booking['booking_reference']}"));
                return;
            }
            $txId = (string)$verifyRes['transaction_id'];
        } else {
            if (defined('APP_ENV') && APP_ENV === 'production') {
                PaymentService::releaseIdempotencyLock($db, $idempotencyKey, 'failed');
                $this->flash('error', 'Live payment gateway must verify payment before boosting profile.');
                $this->redirect(url("/seeker/boost-profile/checkout/{$booking['booking_reference']}"));
                return;
            }
            $txId = 'TXN_BOOST_' . strtoupper(bin2hex(random_bytes(6)));
        }

        $this->finalizeBoostCheckout($bookingId, $userId, $txId, $method ?: 'upi', $walletCredits);
        if ($idempotencyKey !== '') {
            $doneCheck = AdMarketplaceService::getBookingById($bookingId);
            $okStatus = $doneCheck && in_array($doneCheck['status'] ?? '', ['active', 'scheduled', 'paid_pending_review', 'completed'], true);
            PaymentService::releaseIdempotencyLock($db, $idempotencyKey, $okStatus ? 'success' : 'failed');
            if ($okStatus) {
                Session::remove('boost_checkout_idempotency_key');
            }
        }
    }

    /**
     * PhonePe HTTP GET return handler for Candidate Profile Boosts (S2S verified)
     */
    public function phonepeBoostReturn(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        $userId = (int)Session::userId();
        $txnId = trim((string)($this->input('pp_txn') ?: Session::get('phonepe_txn_id', '')));

        if ($txnId === '') {
            $this->flash('error', 'Missing PhonePe transaction reference.');
            $this->redirect(url('/seeker/boost-profile'));
            return;
        }

        require_once ROOT_PATH . '/app/Services/PaymentService.php';
        require_once ROOT_PATH . '/app/Services/ReferralService.php';

        $ctx = PaymentService::getPendingPhonePeContext($txnId);
        $bookingId = (int)(($ctx && (int)($ctx['user_id'] ?? 0) === $userId) ? ($ctx['booking_id'] ?? 0) : Session::get('boost_checkout_booking_id', 0));
        $booking = AdMarketplaceService::getBookingById($bookingId);
        if (!$booking || (int)$booking['user_id'] !== $userId) {
            $this->flash('error', 'Boost reservation not found.');
            $this->redirect(url('/seeker/boost-profile'));
            return;
        }

        if (in_array($booking['status'], ['active', 'scheduled', 'paid_pending_review', 'completed'], true)) {
            Session::remove('boost_checkout_booking_id');
            Session::remove('phonepe_txn_id');
            $this->flash('success', 'Your profile boost is active!');
            $this->redirect(url('/seeker/boost-profile'));
            return;
        }

        $walletCredits = (float)($ctx['wallet_credits'] ?? 0.0);
        $payableAmount = max(0.0, round((float)$booking['total_amount'] - $walletCredits, 2));

        $verifyRes = PaymentService::verifyGatewayCheckoutSubmission(
            'phonepe',
            $payableAmount,
            ['pp_txn' => $txnId, 'transactionId' => $txnId, 'code' => 'PAYMENT_SUCCESS'],
            url('/seeker/boost-profile/phonepe-return'),
            $userId
        );
        if (empty($verifyRes['verified'])) {
            $this->flash('error', $verifyRes['error'] ?? 'PhonePe boost payment verification failed.');
            $this->redirect(url("/seeker/boost-profile/checkout/{$booking['booking_reference']}"));
            return;
        }

        Session::remove('phonepe_txn_id');
        $this->finalizeBoostCheckout($bookingId, $userId, (string)$verifyRes['transaction_id'], 'phonepe', $walletCredits);
    }

    private function finalizeBoostCheckout(int $bookingId, int $userId, string $txId, string $method, float $walletCredits): void {
        $booking = AdMarketplaceService::getBookingById($bookingId);
        $payablePaise = $booking ? (int)round(max(0.0, (float)$booking['total_amount'] - $walletCredits) * 100) : 0;

        $res = AdMarketplaceService::confirmBookingPayment($bookingId, $userId, [
            'transaction_id'             => $txId,
            'payment_method'             => $method,
            'wallet_credits_used'        => $walletCredits,
            'allow_expired_if_slot_free' => ($method !== 'wallet' && $booking && !empty($booking['hold_expires_at'])),
        ]);

        if (empty($res['success']) && !empty($res['slot_taken']) && $booking) {
            $lateRes = (new PaymentService())->activateAdBookingFromPayment(
                $userId,
                $bookingId,
                (string)$booking['booking_reference'],
                $payablePaise,
                $txId,
                ucfirst($method) . ' Gateway',
                $walletCredits
            );
            Session::remove('boost_checkout_booking_id');
            if (!empty($lateRes['data']['refunded'])) {
                $this->flash('warning', 'Your 15-minute hold expired and that boost slot was taken; your payment has been automatically refunded.');
            } else {
                $this->flash('error', $lateRes['data']['message'] ?? 'Hold expired and slot was taken. Billing admins have been alerted for refund.');
            }
            $this->redirect(url('/seeker/boost-profile'));
            return;
        }

        Session::remove('boost_checkout_booking_id');

        if (!$res['success']) {
            $this->flash('error', $res['error']);
            $this->redirect(url('/seeker/boost-profile'));
            return;
        }

        $this->flash('success', 'Payment successful! Your profile boost is now active.');
        $this->redirect(url('/seeker/boost-profile'));
    }

    /**
     * View/Download GST Tax Invoice for Candidate Profile Boost
     */
    public function boostInvoice(string $id): void {
        $this->requireRole(ROLE_JOBSEEKER);
        $userId = (int)Session::userId();
        $bookingId = (int)$id;

        if (class_exists('AdMarketplaceService') || file_exists(dirname(__DIR__) . '/Services/AdMarketplaceService.php')) {
            require_once dirname(__DIR__) . '/Services/AdMarketplaceService.php';
        }

        $booking = AdMarketplaceService::getBookingById($bookingId);
        if (!$booking || (int)$booking['user_id'] !== $userId) {
            $this->flash('error', 'Invoice not found.');
            $this->redirect(url('/seeker/boost-profile'));
            return;
        }

        require_once dirname(__DIR__) . '/Services/InvoiceService.php';
        $invoice = \App\Services\InvoiceService::prepareInvoiceViewModel($booking, ROLE_JOBSEEKER);

        $this->view('recruiter.ads.invoice', [
            'pageTitle' => "GST Tax Invoice — {$booking['booking_reference']}",
            'booking'   => $booking,
            'invoice'   => $invoice,
        ], 'dashboard');
    }

    /**
     * My Scheduled Interviews Hub (Seeker)
     */
    public function interviews(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        $userId = (int)Session::userId();
        if (!class_exists('InterviewService')) {
            require_once dirname(__DIR__) . '/Services/InterviewService.php';
        }
        $ivData = (new InterviewService())->getSeekerInterviews($userId);

        $this->view('jobseeker.interviews', [
            'pageTitle'  => 'My Interviews',
            'upcoming'   => $ivData['upcoming'],
            'past'       => $ivData['past'],
            'totalCount' => $ivData['totalCount'],
        ], 'dashboard');
    }

    /**
     * Seeker Refer & Earn & Credit Wallet Hub
     */
    public function referrals(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!ReferralService::isEnabled()) {
            $this->flash('info', 'Referral program is currently paused by administrator.');
            $this->redirect(url('/seeker/dashboard'));
            return;
        }

        $userId = (int)Session::userId();
        $summary = ReferralService::getWalletSummary($userId);
        $this->view('referrals.index', [
            'pageTitle'      => 'Refer & Earn — Credit Wallet',
            'summary'        => $summary,
            'dashboardUrl'   => url('/seeker/dashboard'),
            'roleLabel'      => 'Candidate',
            'referrerReward' => ReferralService::getReferrerReward(),
            'refereeReward'  => ReferralService::getRefereeReward(),
        ], 'dashboard');
    }

    /**
     * Seeker self-service verification button: "I paid but my boost is not active".
     */
    public function verifyPendingPayments(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        $userId = (int)Session::userId();
        if (!RateLimiter::checkPaid('verify_pending_payments_seeker', $userId, 10, 60)) {
            $this->render429('Too many verification checks. Please wait a minute before checking again.', ['retry_in' => 60, 'limit' => 10]);
            return;
        }

        require_once ROOT_PATH . '/app/Services/PaymentReconciliationService.php';
        $res = \App\Services\PaymentReconciliationService::reconcilePendingPayments(0, 20, $userId);

        if ($res['fulfilled'] > 0) {
            Session::remove('boost_checkout_booking_id');
            Session::remove('phonepe_txn_id');
            $this->flash('success', "Verified! {$res['fulfilled']} payment(s) confirmed with the gateway and your profile boost is now active.");
        } elseif ($res['flagged'] > 0) {
            $this->flash('warning', 'We confirmed your payment at the gateway, but fulfilment requires review or an automatic refund was initiated. Billing support has been alerted.');
        } elseif ($res['failed'] > 0) {
            $this->flash('error', 'The gateway confirmed the pending payment did not complete or was declined. No active charge was applied.');
        } elseif ($res['checked'] > 0) {
            $this->flash('info', 'Checked your pending payment(s) with the gateway, and they are still awaiting confirmation.');
        } else {
            $this->flash('info', 'No pending payments needing gateway verification were found on your account.');
        }

        $this->redirect(url('/seeker/boost-profile'));
    }
}

