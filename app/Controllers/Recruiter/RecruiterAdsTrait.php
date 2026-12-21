<?php
/**
 * NexHire - Recruiter Ads & Promotion Marketplace Trait
 * 
 * Handles self-service job promotion booking, slot inventory calendar checks,
 * multi-format ads (sponsored jobs, banner images, company spotlights),
 * 15-minute soft-hold checkout, 18% GST invoicing, pause/resume/duplicate,
 * and campaign performance analytics.
 */

trait RecruiterAdsTrait {

    /**
     * Recruiter Promote / Ads Dashboard
     */
    public function ads(): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!AdMarketplaceService::isAdvertisingEnabled()) {
            $this->flash('info', 'Self-service advertising is currently disabled by site administrator.');
            $this->redirect(url('/recruiter/dashboard'));
            return;
        }
        $userId = (int)Session::userId();
        if (class_exists('TeamAccessService') && !TeamAccessService::hasPermission($userId, 'manage_ads')) {
            $this->flash('error', 'Your team role does not have permission to manage advertising campaigns.');
            $this->redirect(url('/recruiter/dashboard'));
            return;
        }

        $campaigns = AdMarketplaceService::getBookingsByUser($userId);

        $totalImpressions = 0;
        $totalUniqueImpressions = 0;
        $totalClicks = 0;
        $totalUniqueClicks = 0;
        $totalSpend = 0.0;
        $activeCount = 0;
        $pausedCount = 0;
        $pendingCount = 0;
        $scheduledCount = 0;
        $completedCount = 0;
        $rejectedCount = 0;
        $cancelledCount = 0;
        $draftCount = 0;

        foreach ($campaigns as $c) {
            $totalImpressions += (int)($c['impressions_count'] ?? 0);
            $totalUniqueImpressions += (int)($c['unique_impressions_count'] ?? 0);
            $totalClicks += (int)($c['clicks_count'] ?? 0);
            $totalUniqueClicks += (int)($c['unique_clicks_count'] ?? 0);

            if (in_array($c['status'], ['active', 'completed', 'paid_pending_review', 'scheduled', 'approved_pending_start'], true)) {
                $totalSpend += (float)($c['total_amount'] ?? 0.0);
            }

            if ($c['status'] === 'active') {
                if (!empty($c['is_paused'])) {
                    $pausedCount++;
                } else {
                    $activeCount++;
                }
            } elseif ($c['status'] === 'paid_pending_review') {
                $pendingCount++;
            } elseif (in_array($c['status'], ['scheduled', 'approved_pending_start'], true)) {
                $scheduledCount++;
            } elseif ($c['status'] === 'completed') {
                $completedCount++;
            } elseif (in_array($c['status'], ['rejected', 'rejected_refunded'], true)) {
                $rejectedCount++;
            } elseif ($c['status'] === 'cancelled') {
                $cancelledCount++;
            } elseif ($c['status'] === 'cart') {
                $draftCount++;
            }
        }

        $avgCtr = $totalImpressions > 0 ? round(($totalClicks / $totalImpressions) * 100, 2) : 0.00;

        $this->view('recruiter.ads.index', [
            'pageTitle'              => 'Promote & Ads Marketplace',
            'campaigns'              => $campaigns,
            'activeCount'            => $activeCount,
            'pausedCount'            => $pausedCount,
            'pendingCount'           => $pendingCount,
            'scheduledCount'         => $scheduledCount,
            'completedCount'         => $completedCount,
            'rejectedCount'          => $rejectedCount,
            'cancelledCount'         => $cancelledCount,
            'draftCount'             => $draftCount,
            'totalSpend'             => $totalSpend,
            'totalImpressions'       => $totalImpressions,
            'totalUniqueImpressions' => $totalUniqueImpressions,
            'totalClicks'            => $totalClicks,
            'totalUniqueClicks'      => $totalUniqueClicks,
            'avgCtr'                 => $avgCtr,
        ], 'dashboard');
    }

    /**
     * Promote Job / Create Campaign Wizard
     */
    public function promoteJob(?string $jobId = null): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!AdMarketplaceService::isAdvertisingEnabled()) {
            $this->flash('info', 'Self-service advertising is currently disabled by site administrator.');
            $this->redirect(url('/recruiter/dashboard'));
            return;
        }
        $userId = (int)Session::userId();
        if (class_exists('TeamAccessService') && !TeamAccessService::hasPermission($userId, 'manage_ads')) {
            $this->flash('error', 'Your team role does not have permission to create advertising campaigns.');
            $this->redirect(url('/recruiter/dashboard'));
            return;
        }
        // Ensure company exists & is verified
        $company = (new Company())->getByRecruiterId($userId);

        if (!$company || (int)($company['is_active'] ?? 1) === 0 || in_array($company['status'] ?? '', ['inactive', 'suspended'], true)) {
            $this->flash('error', 'Your employer account is currently suspended or inactive.');
            $this->redirect(url('/recruiter/dashboard'));
            return;
        }

        if ((int)$company['is_verified'] !== 1) {
            $this->flash('warning', 'Company KYC verification is required to launch advertising campaigns. Please complete company document verification first.');
            $this->redirect(url('/recruiter/company'));
            return;
        }

        // Fetch active jobs owned by this recruiter or their company team workspace + categories
        $companyId = (int)($company['id'] ?? (class_exists('TeamAccessService') ? TeamAccessService::getAccessibleCompanyId($userId) : 0));
        $useTeamWorkspace = $companyId > 0 && class_exists('TeamAccessService') && TeamAccessService::isEnabled();
        $promoteCtx = AdMarketplaceService::getRecruiterPromoteContext($userId, $companyId, $useTeamWorkspace);
        $activeJobs = $promoteCtx['activeJobs'];
        $categories = $promoteCtx['categories'];

        $placements = AdMarketplaceService::getPlacements(true);
        $packages = AdMarketplaceService::getPackages(null, true);

        $selectedJobId = (int)($jobId ?: $this->input('job_id', !empty($activeJobs) ? $activeJobs[0]['id'] : 0));

        $this->view('recruiter.ads.promote', [
            'pageTitle'      => 'Create Campaign — Placement & Targeting',
            'activeJobs'     => $activeJobs,
            'selectedJobId'  => $selectedJobId,
            'company'        => $company,
            'categories'     => $categories,
            'placements'     => $placements,
            'packages'       => $packages,
        ], 'dashboard');
    }

    /**
     * API: Check Slot Availability & Price Breakdown for dynamic date/slot selection
     */
    public function apiCheckAdAvailability(): void {
        if (!Session::isLoggedIn()) {
            $this->json(['error' => 'Authentication required.'], 401);
            return;
        }
        if (!$this->validateCsrf()) return;

        $placementId = (int)$this->input('placement_id');
        $packageId   = (int)$this->input('package_id');
        $startDate   = trim((string)$this->input('start_date', date('Y-m-d')));

        if (strtotime($startDate) < strtotime(date('Y-m-d'))) {
            $startDate = date('Y-m-d');
        }

        $pkg = AdMarketplaceService::getPackageById($packageId);
        if (!$pkg) {
            $this->json(['error' => 'Invalid package selected.'], 400);
            return;
        }

        $durationDays = (int)$pkg['duration_days'];
        $endDate = date('Y-m-d', strtotime("{$startDate} + " . ($durationDays - 1) . " days"));

        $avail = AdMarketplaceService::checkAvailability($placementId, $startDate, $endDate);

        $taxPct = class_exists('PaymentService') ? PaymentService::getTaxPercentage() : (float)(function_exists('getSetting') ? getSetting('tax_percentage', '18.00') : 18.0);
        $basePrice = (float)$pkg['price'];
        $gstAmount = round($basePrice * ($taxPct / 100), 2);
        $totalAmount = round($basePrice + $gstAmount, 2);

        $curSym = class_exists('PaymentService') ? PaymentService::getConfiguredCurrencySymbol() : (function_exists('currencySymbol') ? currencySymbol() : '₹');
        $this->json([
            'success'             => true,
            'available'           => $avail['available'],
            'reason'              => $avail['reason'],
            'max_concurrent'      => $avail['max_concurrent'],
            'max_overlapping'     => $avail['max_overlapping'],
            'next_available_date' => $avail['next_available_date'],
            'start_date'          => $startDate,
            'end_date'            => $endDate,
            'duration_days'       => $durationDays,
            'base_price'          => $basePrice,
            'gst_amount'          => $gstAmount,
            'total_amount'        => $totalAmount,
            'formatted_base'      => $curSym . number_format($basePrice, 2),
            'formatted_gst'       => $curSym . number_format($gstAmount, 2),
            'formatted_total'     => $curSym . number_format($totalAmount, 2),
        ]);
    }

    /**
     * Process Soft Hold and Route to Checkout
     * Handles multi-ad-types: sponsored_job, banner_image, company_spotlight
     */
    public function holdAdSlot(): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;
        if (!AdMarketplaceService::isAdvertisingEnabled()) {
            $this->flash('error', 'Self-service advertising is currently disabled by site administrator.');
            $this->redirect(url('/recruiter/dashboard'));
            return;
        }

        $userId      = (int)Session::userId();
        if (class_exists('TeamAccessService') && !TeamAccessService::hasPermission($userId, 'manage_ads')) {
            $this->flash('error', 'Your team role does not have permission to book advertising campaigns.');
            $this->redirect(url('/recruiter/dashboard'));
            return;
        }
        $placementId = (int)$this->input('placement_id');
        $packageId   = (int)$this->input('package_id');
        $startDate   = trim((string)$this->input('start_date', date('Y-m-d')));
        $adType      = trim((string)$this->input('ad_type', 'sponsored_job'));

        if (empty($startDate) || strtotime($startDate) < strtotime(date('Y-m-d'))) {
            $startDate = date('Y-m-d');
        }

        $campaignData = [
            'campaign_name'      => trim((string)$this->input('campaign_name', '')),
            'campaign_objective' => trim((string)$this->input('campaign_objective', 'traffic')),
            'ad_type'            => $adType,
            'headline'           => trim((string)$this->input('headline', '')),
            'description_text'   => trim((string)$this->input('description_text', '')),
            'destination_url'    => trim((string)$this->input('destination_url', '')),
            'target_devices'     => trim((string)$this->input('target_devices', 'all')),
        ];

        // Target locations & categories
        $locations = $this->input('target_locations');
        if (!empty($locations)) {
            $campaignData['target_locations'] = is_array($locations) ? $locations : array_filter(array_map('trim', explode(',', (string)$locations)));
        }
        $categories = $this->input('target_categories');
        if (!empty($categories)) {
            $campaignData['target_categories'] = is_array($categories) ? $categories : array_filter(array_map('trim', explode(',', (string)$categories)));
        }

        $promotedType = 'job';
        $promotedId = 0;

        if ($adType === 'banner_image') {
            $promotedType = 'banner_image';
            $promotedId = 0;

            // Handle Banner Image Creative Upload
            if (!empty($_FILES['creative_image']['tmp_name'])) {
                require_once dirname(__DIR__, 2) . '/Services/FileManager.php';
                $maxImg = function_exists('getMaxImageBytes') ? getMaxImageBytes() : (2 * 1024 * 1024);
                $uploadRes = FileManager::upload(
                    $_FILES['creative_image'],
                    'ads',
                    ['image/jpeg', 'image/png', 'image/webp'],
                    $maxImg
                );

                if (!$uploadRes['success']) {
                    $this->flash('error', 'Banner upload failed: ' . ($uploadRes['error'] ?? 'Invalid image file.'));
                    $this->redirect(url('/recruiter/ads/promote'));
                    return;
                }

                $campaignData['creative_path'] = '/' . ltrim($uploadRes['path'], '/');
            } else {
                $this->flash('error', 'Please upload a banner creative image for your ad campaign.');
                $this->redirect(url('/recruiter/ads/promote'));
                return;
            }

            if (empty($campaignData['headline'])) {
                $this->flash('error', 'Campaign headline is required.');
                $this->redirect(url('/recruiter/ads/promote'));
                return;
            }

            if (empty($campaignData['destination_url'])) {
                $this->flash('error', 'Destination URL is required for banner advertising.');
                $this->redirect(url('/recruiter/ads/promote'));
                return;
            }
        } elseif ($adType === 'company_spotlight') {
            $company = (new Company())->getByRecruiterId($userId);
            $companyId = (int)($company['id'] ?? 0);

            if (!$companyId) {
                $this->flash('error', 'No verified company profile found.');
                $this->redirect(url('/recruiter/ads/promote'));
                return;
            }

            $promotedType = 'company_spotlight';
            $promotedId = $companyId;
        } else {
            // Default: sponsored_job
            $promotedType = 'job';
            $promotedId = (int)$this->input('job_id');
            if ($promotedId <= 0) {
                $this->flash('error', 'Please select an active job to promote.');
                $this->redirect(url('/recruiter/ads/promote'));
                return;
            }
        }

        $res = AdMarketplaceService::createSoftHold(
            $userId,
            $placementId,
            $promotedType,
            $promotedId,
            $packageId,
            $startDate,
            $campaignData
        );

        if (!$res['success']) {
            $this->flash('error', $res['error']);
            $this->redirect(url('/recruiter/ads/promote' . ($promotedId > 0 ? "?job_id={$promotedId}" : "")));
            return;
        }

        $booking = $res['booking'];
        $this->redirect(url("/recruiter/ads/checkout/{$booking['booking_reference']}"));
    }

    /**
     * Checkout Screen for Soft-Held Ad Booking
     */
    public function checkoutAd(string $ref): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!AdMarketplaceService::isAdvertisingEnabled()) {
            $this->flash('info', 'Self-service advertising is currently disabled by site administrator.');
            $this->redirect(url('/recruiter/dashboard'));
            return;
        }
        $userId = (int)Session::userId();

        $booking = AdMarketplaceService::getBookingByReference($ref);

        if (!$booking || (int)$booking['user_id'] !== $userId) {
            $this->flash('error', 'Promotion booking not found.');
            $this->redirect(url('/recruiter/ads'));
            return;
        }

        if ($booking['status'] !== 'cart') {
            $this->flash('info', 'This booking has already been processed.');
            $this->redirect(url('/recruiter/ads'));
            return;
        }

        require_once ROOT_PATH . '/app/Services/PaymentService.php';
        $prep = PaymentService::prepareHoldBookingCheckout(
            (int)$userId,
            $booking,
            'ad_promotion',
            trim((string)$this->input('gateway', '')),
            ((string)$this->input('apply_wallet', '0')) === '1'
        );
        if (!empty($prep['expired'])) {
            $this->flash('error', 'Your 15-minute soft hold has expired. Please select your promotion dates again.');
            $this->redirect(url("/recruiter/ads/promote?job_id={$booking['promoted_id']}"));
            return;
        }

        $this->view('recruiter.ads.checkout', array_merge([
            'pageTitle' => 'Checkout — ' . $booking['booking_reference'],
            'booking'   => $booking,
            'user'      => $this->currentUser(),
        ], $prep['view_data']), 'dashboard');
    }

    /**
     * Confirm Ad Booking Payment
     */
    public function confirmAdPayment(): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;

        $userId    = (int)Session::userId();
        if (!RateLimiter::checkPaid('ad_payment_confirm', $userId, 10, 60)) {
            $this->render429('Too many ad payment requests. Please wait a moment.', ['retry_in' => 60, 'limit' => 10]);
            return;
        }

        require_once ROOT_PATH . '/app/Services/PaymentService.php';
        require_once ROOT_PATH . '/app/Services/ReferralService.php';

        $bookingId = (int)$this->input('booking_id');
        if ($bookingId <= 0) {
            $bookingId = (int)Session::get('ad_checkout_booking_id', 0);
        }
        $booking = AdMarketplaceService::getBookingById($bookingId);
        if (!$booking || (int)$booking['user_id'] !== $userId) {
            $this->flash('error', 'Promotion booking not found.');
            $this->redirect(url('/recruiter/ads'));
            return;
        }
        Session::set('ad_checkout_booking_id', $bookingId);

        $db = getDB();
        $idempotencyKey = trim((string)$this->input('idempotency_key', '')) ?: (string)Session::get('ad_checkout_idempotency_key', '');
        if ($idempotencyKey !== '') {
            $lockRes = PaymentService::acquireIdempotencyLock($db, $idempotencyKey, 300);
            if (empty($lockRes['acquired'])) {
                $this->flash(
                    ($lockRes['reason'] ?? '') === 'completed' ? 'success' : 'warning',
                    ($lockRes['reason'] ?? '') === 'completed'
                        ? 'Your promotion payment is already confirmed!'
                        : 'Your promotion payment is currently being processed. Please wait a moment.'
                );
                $this->redirect(url('/recruiter/ads'));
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
            $txId = 'TXN_AD_WALLET_' . strtoupper(bin2hex(random_bytes(6)));
        } elseif (in_array($method, ['razorpay', 'stripe', 'phonepe'], true) && PaymentService::hasGatewayCredentials($method) && PaymentService::isGatewayEnabled($method)) {
            $verifyRes = PaymentService::verifyGatewayCheckoutSubmission(
                $method,
                $payableAmount,
                $_POST,
                url('/recruiter/ads/checkout/phonepe-return'),
                $userId,
                [
                    'scope'          => 'ad',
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
                $this->flash('error', $verifyRes['error'] ?? 'Ad payment verification failed.');
                $this->redirect(url("/recruiter/ads/checkout/{$booking['booking_reference']}"));
                return;
            }
            $txId = (string)$verifyRes['transaction_id'];
        } else {
            // Non-production dev sandbox or missing gateway config guard
            if (defined('APP_ENV') && APP_ENV === 'production') {
                PaymentService::releaseIdempotencyLock($db, $idempotencyKey, 'failed');
                $this->flash('error', 'Live payment gateway must verify ad payment before activation.');
                $this->redirect(url("/recruiter/ads/checkout/{$booking['booking_reference']}"));
                return;
            }
            $txId = 'TXN_AD_' . strtoupper(bin2hex(random_bytes(6)));
        }

        $this->finalizeAdBookingCheckout($bookingId, $userId, $txId, $method ?: 'card', $walletCredits);
        if ($idempotencyKey !== '') {
            $doneCheck = AdMarketplaceService::getBookingById($bookingId);
            $okStatus = $doneCheck && in_array($doneCheck['status'] ?? '', ['active', 'scheduled', 'paid_pending_review', 'completed'], true);
            PaymentService::releaseIdempotencyLock($db, $idempotencyKey, $okStatus ? 'success' : 'failed');
            if ($okStatus) {
                Session::remove('ad_checkout_idempotency_key');
            }
        }
    }

    /**
     * PhonePe HTTP GET return handler for Ad Promotions (S2S verified)
     */
    public function phonepeAdReturn(): void {
        $this->requireRole(ROLE_RECRUITER);
        $userId = (int)Session::userId();
        $txnId = trim((string)($this->input('pp_txn') ?: Session::get('phonepe_txn_id', '')));

        if ($txnId === '') {
            $this->flash('error', 'Missing PhonePe transaction reference.');
            $this->redirect(url('/recruiter/ads'));
            return;
        }

        require_once ROOT_PATH . '/app/Services/PaymentService.php';
        require_once ROOT_PATH . '/app/Services/ReferralService.php';

        $ctx = PaymentService::getPendingPhonePeContext($txnId);
        $bookingId = (int)(($ctx && (int)($ctx['user_id'] ?? 0) === $userId) ? ($ctx['booking_id'] ?? 0) : Session::get('ad_checkout_booking_id', 0));
        $booking = AdMarketplaceService::getBookingById($bookingId);
        if (!$booking || (int)$booking['user_id'] !== $userId) {
            $this->flash('error', 'Promotion booking not found.');
            $this->redirect(url('/recruiter/ads'));
            return;
        }

        if (in_array($booking['status'], ['active', 'scheduled', 'paid_pending_review', 'completed'], true)) {
            Session::remove('ad_checkout_booking_id');
            Session::remove('phonepe_txn_id');
            $this->flash('success', 'Your promotion payment is already confirmed!');
            $this->redirect(url('/recruiter/ads'));
            return;
        }

        $walletCredits = (float)($ctx['wallet_credits'] ?? 0.0);
        $payableAmount = max(0.0, round((float)$booking['total_amount'] - $walletCredits, 2));

        $verifyRes = PaymentService::verifyGatewayCheckoutSubmission(
            'phonepe',
            $payableAmount,
            ['pp_txn' => $txnId, 'transactionId' => $txnId, 'code' => 'PAYMENT_SUCCESS'],
            url('/recruiter/ads/checkout/phonepe-return'),
            $userId
        );
        if (empty($verifyRes['verified'])) {
            $this->flash('error', $verifyRes['error'] ?? 'PhonePe ad payment verification failed.');
            $this->redirect(url("/recruiter/ads/checkout/{$booking['booking_reference']}"));
            return;
        }

        Session::remove('phonepe_txn_id');
        $this->finalizeAdBookingCheckout($bookingId, $userId, (string)$verifyRes['transaction_id'], 'phonepe', $walletCredits);
    }

    private function finalizeAdBookingCheckout(int $bookingId, int $userId, string $txId, string $method, float $walletCredits): void {
        $booking = AdMarketplaceService::getBookingById($bookingId);
        $payablePaise = $booking ? (int)round(max(0.0, (float)$booking['total_amount'] - $walletCredits) * 100) : 0;

        // If gateway captured payment (not 0-amount wallet) and hold expired, route through PaymentService so
        // free slots recover or taken slots trigger an automatic refund + buyer & admin notification!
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
            Session::remove('ad_checkout_booking_id');
            if (!empty($lateRes['data']['refunded'])) {
                $this->flash('warning', 'Your 15-minute hold expired and that slot was taken; your payment has been automatically refunded.');
            } else {
                $this->flash('error', $lateRes['data']['message'] ?? 'Hold expired and slot was taken. Billing admins have been alerted for refund.');
            }
            $this->redirect(url('/recruiter/ads'));
            return;
        }

        Session::remove('ad_checkout_booking_id');

        if (!$res['success']) {
            $this->flash('error', $res['error']);
            $this->redirect(url('/recruiter/ads'));
            return;
        }

        if (!empty($res['auto_approved'])) {
            $this->flash('success', "Payment successful! Your promotion has been fast-track auto-approved and is now active.");
        } else {
            $this->flash('success', "Payment successful! Your promotion request has been submitted to moderation for quality review.");
        }

        $this->redirect(url('/recruiter/ads'));
    }

    /**
     * Campaign Analytics View
     */
    public function adAnalytics(string $id): void {
        $this->requireRole(ROLE_RECRUITER);
        $userId = (int)Session::userId();
        $bookingId = (int)$id;

        $booking = AdMarketplaceService::getBookingById($bookingId);
        if (!$booking || (int)$booking['user_id'] !== $userId) {
            $this->flash('error', 'Campaign not found.');
            $this->redirect(url('/recruiter/ads'));
            return;
        }

        $dailyAnalytics    = AdMarketplaceService::getDailyAnalytics($bookingId);
        $statusHistory     = AdMarketplaceService::getStatusHistory($bookingId);
        $availablePackages = AdMarketplaceService::getPackages((int)$booking['placement_id']);

        $this->view('recruiter.ads.analytics', [
            'pageTitle'         => "Campaign Analytics — {$booking['booking_reference']}",
            'booking'           => $booking,
            'dailyAnalytics'    => $dailyAnalytics,
            'statusHistory'     => $statusHistory,
            'availablePackages' => $availablePackages,
        ], 'dashboard');
    }

    /**
     * Pause Ad Campaign
     */
    public function pauseAd(string $id): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;

        $userId = (int)Session::userId();
        $bookingId = (int)$id;

        $res = AdMarketplaceService::pauseCampaign($bookingId, $userId, false);
        if ($res['success']) {
            $this->flash('success', 'Campaign has been temporarily paused.');
        } else {
            $this->flash('error', $res['error'] ?? 'Failed to pause campaign.');
        }

        $this->redirect(url('/recruiter/ads'));
    }

    /**
     * Resume Paused Ad Campaign
     */
    public function resumeAd(string $id): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;

        $userId = (int)Session::userId();
        $bookingId = (int)$id;

        $res = AdMarketplaceService::resumeCampaign($bookingId, $userId, false);
        if ($res['success']) {
            $this->flash('success', 'Campaign has been resumed.');
        } else {
            $this->flash('error', $res['error'] ?? 'Failed to resume campaign.');
        }

        $this->redirect(url('/recruiter/ads'));
    }

    /**
     * Duplicate Ad Campaign
     */
    public function duplicateAd(string $id): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;

        $userId = (int)Session::userId();
        $bookingId = (int)$id;

        $res = AdMarketplaceService::duplicateCampaign($bookingId, $userId);
        if ($res['success']) {
            $booking = $res['booking'];
            $this->flash('success', 'Campaign duplicated. Review your dates and complete checkout to activate.');
            $this->redirect(url("/recruiter/ads/checkout/{$booking['booking_reference']}"));
            return;
        } else {
            $this->flash('error', $res['error'] ?? 'Failed to duplicate campaign.');
            $this->redirect(url('/recruiter/ads'));
        }
    }

    /**
     * Safe Preview Endpoint (excludes impression tracking)
     */
    public function previewAd(string $id): void {
        $this->requireRole(ROLE_RECRUITER);
        $userId = (int)Session::userId();
        $bookingId = (int)$id;

        $booking = AdMarketplaceService::getBookingById($bookingId);
        if (!$booking || (int)$booking['user_id'] !== $userId) {
            $this->json(['error' => 'Campaign not found.'], 404);
            return;
        }

        $this->json([
            'success' => true,
            'booking' => $booking,
        ]);
    }

    /**
     * Recruiter: Export advertiser campaigns as CSV
     */
    public function exportAds(): void {
        $this->requireRole(ROLE_RECRUITER);
        $userId = (int)Session::userId();

        $campaigns = AdMarketplaceService::getBookingsByUser($userId);

        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="my_ad_campaigns_' . date('Y-m-d') . '.csv"');
            header('Pragma: no-cache');
            header('Expires: 0');
        }

        $curCode = class_exists('PaymentService') ? PaymentService::getConfiguredCurrencyCode() : 'INR';
        $taxLabel = class_exists('PaymentService') ? rtrim(rtrim(number_format(PaymentService::getTaxPercentage(), 2, '.', ''), '0'), '.') : '18';
        $out = fopen('php://output', 'w');
        fputcsv($out, [
            'Campaign Reference', 'Promoted Job / Item', 'Placement', 'Duration',
            'Start Date', 'End Date', 'Status', 'Paused', "Base Price ({$curCode})", "GST {$taxLabel}% ({$curCode})", "Total Paid ({$curCode})",
            'Impressions', 'Unique Reach', 'Clicks', 'Unique Clicks', 'CTR (%)'
        ]);

        foreach ($campaigns as $c) {
            $imp = (int)($c['impressions_count'] ?? 0);
            $clk = (int)($c['clicks_count'] ?? 0);
            $ctr = $imp > 0 ? round(($clk / $imp) * 100, 2) : 0.00;

            fputcsv($out, [
                $c['booking_reference'],
                $c['job_title'] ?: ('Item #' . $c['promoted_id']),
                $c['placement_name'],
                ($c['duration_days'] ?? '7') . ' Days',
                $c['start_date'],
                $c['end_date'],
                $c['status'],
                !empty($c['is_paused']) ? 'Yes' : 'No',
                number_format((float)$c['base_price'], 2, '.', ''),
                number_format((float)$c['gst_amount'], 2, '.', ''),
                number_format((float)$c['total_amount'], 2, '.', ''),
                $imp,
                (int)($c['unique_impressions_count'] ?? 0),
                $clk,
                (int)($c['unique_clicks_count'] ?? 0),
                $ctr . '%'
            ]);
        }

        fclose($out);
        exit;
    }

    /**
     * Extend an existing campaign with another duration package
     */
    public function extendAd(string $id): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;

        $userId = (int)Session::userId();
        $packageId = (int)$this->input('package_id');
        $res = AdMarketplaceService::extendCampaign((int)$id, $userId, $packageId);

        if (!$res['success']) {
            $this->flash('error', $res['error']);
            $this->redirect(url('/recruiter/ads/analytics/' . $id));
            return;
        }

        $newBooking = $res['booking'];
        $this->redirect(url('/recruiter/ads/checkout/' . $newBooking['booking_reference']));
    }

    /**
     * Cancel Ad Campaign
     */
    public function cancelAd(string $id): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;

        $userId = (int)Session::userId();
        $bookingId = (int)$id;

        $res = AdMarketplaceService::cancelBooking($bookingId, $userId, false, 'Cancelled by recruiter');
        if ($res['success']) {
            $this->flash('success', 'Campaign cancelled and slot inventory released.');
        } else {
            $this->flash('error', $res['error'] ?? 'Failed to cancel campaign.');
        }

        $this->redirect(url('/recruiter/ads'));
    }

    /**
     * View/Download 18% GST Invoice
     */
    public function adInvoice(string $id): void {
        $this->requireRole(ROLE_RECRUITER);
        $userId = (int)Session::userId();
        $bookingId = (int)$id;

        $booking = AdMarketplaceService::getBookingById($bookingId);
        if (!$booking || (int)$booking['user_id'] !== $userId) {
            $this->flash('error', 'Invoice not found.');
            $this->redirect(url('/recruiter/ads'));
            return;
        }

        require_once dirname(__DIR__, 2) . '/Services/InvoiceService.php';
        $invoice = \App\Services\InvoiceService::prepareInvoiceViewModel($booking, ROLE_RECRUITER);

        $this->view('recruiter.ads.invoice', [
            'pageTitle' => "GST Tax Invoice — {$booking['booking_reference']}",
            'booking'   => $booking,
            'invoice'   => $invoice,
        ], 'dashboard');
    }
}
