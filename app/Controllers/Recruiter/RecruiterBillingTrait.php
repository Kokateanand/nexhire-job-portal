<?php
/**
 * NexHire - Recruiter Billing & Subscription Trait
 * Encapsulates plans, checkout, payments, coupons, auto-renew, and invoice generation.
 */
trait RecruiterBillingTrait {

    public function billing(): void {
        $this->requireRole(ROLE_RECRUITER);
        $userId = (int)Session::userId();
        if ($userId <= 0) {
            $this->redirect(url('/login'));
            return;
        }
        if (!TeamAccessService::hasPermission($userId, 'manage_billing')) {
            $this->flash('error', 'Only Company Owners or Team Admins can access subscription & billing management.');
            $this->redirect(url('/recruiter/dashboard'));
            return;
        }
        $db = getDB();

        $quota = $this->getSubscriptionQuota($userId);

        // Fetch full payment & transaction history
        $payStmt = $db->prepare("
            SELECT p.*, s.starts_at, s.ends_at, sp.name as plan_name, sp.duration_days, sp.job_post_limit
            FROM payments p
            LEFT JOIN user_subscriptions s ON p.subscription_id = s.id
            LEFT JOIN subscription_plans sp ON s.plan_id = sp.id
            WHERE p.user_id = :uid
            ORDER BY p.created_at DESC
        ");
        $payStmt->execute(['uid' => $userId]);
        $payments = $payStmt->fetchAll(PDO::FETCH_ASSOC);

        // Company and User details for invoice branding
        $company = (new Company())->getByRecruiterId($userId) ?: [];
        $user = (new User())->findById($userId) ?: [];

        $this->view('recruiter.billing', [
            'pageTitle' => 'Billing & Purchase History',
            'quota' => $quota,
            'payments' => $payments,
            'company' => $company,
            'user' => $user
        ], 'dashboard');
    }


    public function plans(): void {
        $this->requireRole(ROLE_RECRUITER);
        $userId = (int)Session::userId();
        if ($userId <= 0) {
            $this->redirect(url('/login'));
            return;
        }
        
        $db = getDB();
        // Load active non-deleted plans
        $stmt = $db->query("SELECT * FROM subscription_plans WHERE is_active = 1 AND deleted_at IS NULL ORDER BY sort_order ASC");
        $plans = $stmt->fetchAll();
        
        $quota = $this->getSubscriptionQuota($userId);
        $activeSub = $quota['sub'] ?? null;
        $remainingDays = 0;
        if ($activeSub && !empty($activeSub['ends_at']) && strtotime((string)$activeSub['ends_at']) > time()) {
            $remainingDays = max(1, (int)ceil((strtotime((string)$activeSub['ends_at']) - time()) / 86400));
        }
        
        // Check if user has claimed a trial
        $trialStmt = $db->prepare("SELECT COUNT(*) as c FROM user_subscriptions WHERE user_id = :uid AND is_trial = 1");
        $trialStmt->execute(['uid' => $userId]);
        $hasUsedTrial = $trialStmt->fetch()['c'] > 0;
        
        $this->view('recruiter.plans', [
            'pageTitle'     => 'Subscription Pricing Plans',
            'plans'         => $plans,
            'activeSub'     => $activeSub,
            'remainingDays' => $remainingDays,
            'quota'         => $quota,
            'hasUsedTrial'  => $hasUsedTrial
        ], 'dashboard');
    }


    public function toggleAutoRenew(): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;
        
        $db = getDB();
        $userId = (int)Session::userId();
        if ($userId <= 0) {
            $this->redirect(url('/login'));
            return;
        }
        
        // Find active subscription
        $subStmt = $db->prepare("SELECT * FROM user_subscriptions WHERE user_id = :uid AND status = 'active' AND ends_at > NOW() LIMIT 1");
        $subStmt->execute(['uid' => $userId]);
        $activeSub = $subStmt->fetch();
        
        if (!$activeSub) {
            $chkPrev = $db->prepare("SELECT status, ends_at FROM user_subscriptions WHERE user_id = :uid ORDER BY id DESC LIMIT 1");
            $chkPrev->execute(['uid' => $userId]);
            $prev = $chkPrev->fetch();
            $err = 'No active subscription found.';
            if ($prev && $prev['status'] === 'cancelled') {
                $err = 'Cannot toggle auto-renew: subscription has already been cancelled.';
            } elseif ($prev && (strtotime($prev['ends_at']) <= time() || $prev['status'] === 'expired')) {
                $err = 'Cannot toggle auto-renew: subscription has expired.';
            }
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $err], 400);
                return;
            }
            $this->flash('error', $err);
            $this->redirect(url('/recruiter/plans'));
            return;
        }
        
        $newAutoRenew = $activeSub['auto_renew'] ? 0 : 1;
        
        $db->prepare("UPDATE user_subscriptions SET auto_renew = :val WHERE id = :id")
           ->execute(['val' => $newAutoRenew, 'id' => $activeSub['id']]);
           
        logActivity('subscription_autorenew_toggled', "Auto-renew set to " . ($newAutoRenew ? 'ON' : 'OFF') . " for subscription #{$activeSub['id']}");
        
        if ($this->isAjax()) {
            $this->json([
                'success'    => true, 
                'auto_renew' => $newAutoRenew,
                'message'    => $newAutoRenew ? 'Auto-renewal enabled successfully.' : 'Auto-renewal disabled.'
            ]);
            return;
        }
        
        $this->flash('success', 'Auto-renewal status updated.');
        $this->redirect(url('/recruiter/plans'));
    }


    public function cancelSubscription(): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;
        
        $db = getDB();
        $userId = (int)Session::userId();
        $db->beginTransaction();
        try {
            // Find active subscription with row-locking
            $subStmt = $db->prepare("SELECT s.*, p.price FROM user_subscriptions s JOIN subscription_plans p ON s.plan_id = p.id WHERE s.user_id = :uid AND s.status = 'active' AND s.ends_at > NOW() LIMIT 1 FOR UPDATE");
            $subStmt->execute(['uid' => $userId]);
            $activeSub = $subStmt->fetch();
            
            if (!$activeSub) {
                $db->rollBack();
                $chkPrev = $db->prepare("SELECT status, ends_at FROM user_subscriptions WHERE user_id = :uid ORDER BY id DESC LIMIT 1");
                $chkPrev->execute(['uid' => $userId]);
                $prev = $chkPrev->fetch();
                if ($prev && $prev['status'] === 'cancelled') {
                    $this->flash('warning', 'Your subscription is already cancelled.');
                } elseif ($prev && (strtotime($prev['ends_at']) <= time() || $prev['status'] === 'expired')) {
                    $this->flash('error', 'Cannot cancel subscription: your subscription has already expired.');
                } else {
                    $this->flash('error', 'No active subscription found.');
                }
                $this->redirect(url('/recruiter/plans'));
                return;
            }
            
            $cancelReason = trim($this->input('cancel_reason', ''));
            $otherReason = trim($this->input('other_reason', ''));
            if ($cancelReason === 'Other' && !empty($otherReason)) {
                $cancelReason = 'Other: ' . $otherReason;
            }
            if (empty($cancelReason)) {
                $cancelReason = 'Not specified';
            }
            
            $requestRefund = (int)$this->input('request_refund', 0);
            
            // Refund policy eligibility check
            $purchaseAgeDays = (time() - strtotime($activeSub['starts_at'])) / 86400;
            $isRefundEligible = ($purchaseAgeDays <= 14) && 
                                ($activeSub['jobs_posted'] <= 2) && 
                                ($activeSub['resumes_viewed'] <= 5) && 
                                ($activeSub['price'] > 0) &&
                                ($activeSub['is_trial'] == 0);
            
            if ($requestRefund && $isRefundEligible) {
                // Immediate cancellation with pending refund request
                $db->prepare("UPDATE user_subscriptions SET 
                    status = 'cancelled', 
                    auto_renew = 0, 
                    cancel_reason = :reason, 
                    cancelled_at = NOW(), 
                    refund_requested = 1, 
                    refund_status = 'requested' 
                    WHERE id = :id")
                   ->execute([
                       'reason' => $cancelReason,
                       'id' => $activeSub['id']
                   ]);
                
                logActivity('subscription_refund_requested', "Refund requested and subscription #{$activeSub['id']} immediately cancelled. Reason: {$cancelReason}");
                $this->flash('success', 'Your subscription has been cancelled immediately and a refund request has been logged for review.');
            } elseif ($requestRefund) {
                // User requested refund but is ineligible under policy
                $reasons = [];
                if ($purchaseAgeDays > 14) $reasons[] = 'plan purchased more than 14 days ago';
                if ($activeSub['jobs_posted'] > 2) $reasons[] = 'more than 2 jobs posted (' . $activeSub['jobs_posted'] . ')';
                if ($activeSub['resumes_viewed'] > 5) $reasons[] = 'more than 5 resumes viewed (' . $activeSub['resumes_viewed'] . ')';
                if ($activeSub['is_trial']) $reasons[] = 'free trial plans are not eligible for refunds';
                if ($activeSub['price'] <= 0) $reasons[] = 'promotional/free plans have no refundable payment';
                $reasonText = implode(', ', $reasons);

                // Standard cancellation applied without refund
                $db->prepare("UPDATE user_subscriptions SET 
                    auto_renew = 0, 
                    cancel_reason = :reason, 
                    cancelled_at = NOW() 
                    WHERE id = :id")
                   ->execute([
                       'reason' => $cancelReason . ' (Ineligible Refund: ' . $reasonText . ')',
                       'id' => $activeSub['id']
                   ]);

                logActivity('subscription_refund_ineligible', "Refund ineligible for subscription #{$activeSub['id']}: {$reasonText}");
                $this->flash('warning', 'Refund Ineligible: ' . ucfirst($reasonText) . '. Standard cancellation applied; auto-renewal is disabled and your access remains until billing cycle ends.');
            } else {
                // Standard cancellation (keeps active until ends_at)
                $db->prepare("UPDATE user_subscriptions SET 
                    auto_renew = 0, 
                    cancel_reason = :reason, 
                    cancelled_at = NOW() 
                    WHERE id = :id")
                   ->execute([
                       'reason' => $cancelReason,
                       'id' => $activeSub['id']
                   ]);
                   
                logActivity('subscription_cancelled_standard', "Subscription #{$activeSub['id']} cancelled standard (no auto-renew). Reason: {$cancelReason}");
                $this->flash('success', 'Your subscription auto-renewal has been disabled. You will keep premium access until the end of your billing cycle.');
            }
            
            $db->commit();
        } catch (Exception $e) {
            $db->rollBack();
            error_log("Subscription cancellation error: " . $e->getMessage());
            $this->flash('error', 'An error occurred during subscription cancellation. Please try again.');
        }
        
        $this->redirect(url('/recruiter/plans'));
    }


    public function subscribePlan(): void {
        $this->requireRole(ROLE_RECRUITER); if (!$this->validateCsrf()) return;
        
        $userId = (int)Session::userId();
        if (!RateLimiter::checkPaid('plan_subscribe', $userId, 10, 60)) {
            $this->render429('Too many subscription attempts. Please wait a moment before trying again.', ['retry_in' => 60, 'limit' => 10]);
            return;
        }

        $planId = (int) $this->input('plan_id');
        $couponCode = strtoupper(trim($this->input('coupon_code', '')));
        
        $db = getDB();
        
        // Select plan details - must be active and not soft-deleted
        $stmt = $db->prepare("SELECT * FROM subscription_plans WHERE id = :id AND is_active = 1 AND deleted_at IS NULL LIMIT 1");
        $stmt->execute(['id' => $planId]);
        $plan = $stmt->fetch();
        
        if (!$plan) {
            $this->flash('error', 'Invalid or inactive plan selected.');
            $this->redirect(url('/recruiter/plans'));
            return;
        }

        // Check active paid subscription (require explicit confirmation if submitted from UI guard; carry over days on proceed)
        $activePaidStmt = $db->prepare("
            SELECT s.*, sp.name AS plan_name
            FROM user_subscriptions s
            LEFT JOIN subscription_plans sp ON s.plan_id = sp.id
            WHERE s.user_id = :uid AND s.status = 'active' AND s.is_trial = 0 AND s.ends_at > NOW()
            ORDER BY s.ends_at DESC LIMIT 1
        ");
        $activePaidStmt->execute(['uid' => $userId]);
        $activePaidSub = $activePaidStmt->fetch(PDO::FETCH_ASSOC);
        if ($activePaidSub && $this->input('require_active_confirm') === '1' && $this->input('confirm_repurchase') !== '1') {
            $remDays = max(1, (int)ceil((strtotime((string)$activePaidSub['ends_at']) - time()) / 86400));
            $this->flash('warning', 'You already have an active ' . ($activePaidSub['plan_name'] ?? 'paid') . " plan ({$remDays} days remaining). Please confirm extension or upgrade before checkout.");
            $this->redirect(url('/recruiter/plans'));
            return;
        }

        // Downgrade capacity warning: check active jobs against new plan's job_post_limit
        $activeJobsStmt = $db->prepare("SELECT COUNT(*) FROM jobs WHERE recruiter_id = :uid AND status IN ('active', 'pending_review') AND deleted_at IS NULL");
        $activeJobsStmt->execute(['uid' => $userId]);
        $activeJobsCount = (int)$activeJobsStmt->fetchColumn();
        $targetJobLimit = isset($plan['job_post_limit']) ? (int)$plan['job_post_limit'] : null;
        if ($targetJobLimit !== null && $activeJobsCount > $targetJobLimit) {
            if ($this->input('require_active_confirm') === '1' && $this->input('confirm_downgrade') !== '1') {
                $this->flash('warning', "Downgrade Warning: You currently have {$activeJobsCount} active job(s), while the '{$plan['name']}' plan allows up to {$targetJobLimit}. Existing jobs will pause or block new posts until active slots free up. Confirm to proceed.");
                $this->redirect(url('/recruiter/plans'));
                return;
            }
            $this->flash('warning', "Note: You currently have {$activeJobsCount} active jobs exceeding this plan's {$targetJobLimit}-job quota.");
        }

        $price = (float)$plan['price'];
        $discount = 0.00;
        $couponApplied = null;

        if (!empty($couponCode)) {
            $cRes = RecruiterSubscriptionService::calculateCouponDiscount($couponCode, $price, $userId);
            if (!$cRes['valid']) {
                $this->flash('error', $cRes['error']);
                $this->redirect(url('/recruiter/plans'));
                return;
            }
            $discount = $cRes['discount_amount'];
            $couponApplied = $cRes['coupon'];
        }

        $finalPrice = max(0.00, round($price - $discount, 2));

        // Subscriptions with a non-zero price MUST go through real payment checkout
        if ($finalPrice > 0) {
            Session::set('checkout_plan_id', $planId);
            Session::set('checkout_amount', $finalPrice);
            Session::set('checkout_discount', $discount);
            Session::set('checkout_coupon', $couponApplied ? $couponApplied['code'] : null);
            Session::remove('checkout_gateway_order_id');
            if ($activePaidSub) {
                $remDays = max(1, (int)ceil((strtotime((string)$activePaidSub['ends_at']) - time()) / 86400));
                $this->flash('info', 'Heads up: You currently have an active ' . ($activePaidSub['plan_name'] ?? 'subscription') . " ({$remDays} days remaining). Completing this purchase will add your remaining {$remDays} days to the new period.");
            }
            $this->redirect(url('/recruiter/checkout'));
            return;
        }

        require_once ROOT_PATH . '/app/Services/PaymentService.php';
        // Only 100% discounted or zero-amount promotional plans can activate directly
        $db->beginTransaction();
        try {
            if ($couponApplied) {
                $cLock = $db->prepare("SELECT * FROM coupons WHERE id = :id LIMIT 1 FOR UPDATE");
                $cLock->execute(['id' => $couponApplied['id']]);
                $lockedC = $cLock->fetch(PDO::FETCH_ASSOC);
                $expiredNow = !$lockedC
                    || !(int)($lockedC['is_active'] ?? 0)
                    || (!empty($lockedC['expires_at']) && strtotime((string)$lockedC['expires_at']) <= time())
                    || ($lockedC['max_uses'] !== null && (int)$lockedC['used_count'] >= (int)$lockedC['max_uses']);
                if ($expiredNow) {
                    $db->rollBack();
                    $this->flash('error', 'The coupon expired or reached its usage limit. Please choose another coupon.');
                    $this->redirect(url('/recruiter/plans'));
                    return;
                }
            }

            // Create payment record for free/100% coupon activation with unique invoice number
            $freeTx = 'FREE-' . strtoupper(uniqid());
            $invoiceNo = PaymentService::generateUniqueInvoiceNumber($db);
            $curCode = PaymentService::getConfiguredCurrencyCode();
            $paymentId = (new PaymentService($db))->recordTransaction([
                'user_id'         => $userId,
                'amount'          => 0.00,
                'discount_amount' => $discount,
                'currency'        => $curCode,
                'payment_method'  => '100% Coupon / Free',
                'gateway'         => 'coupon',
                'transaction_id'  => $freeTx,
                'invoice_number'  => $invoiceNo,
                'coupon_code'     => $couponApplied ? $couponApplied['code'] : null,
                'entity_type'     => 'subscription',
                'entity_id'       => $planId,
                'status'          => 'paid',
            ]);
            
            // Create subscription (preserving any remaining paid days)
            $subAct = PaymentService::activateSubscriptionPeriodInTx($db, $userId, $plan, $paymentId, false);
            $subscriptionId = (int)$subAct['subscription_id'];

            // Link payments table's subscription_id
            $db->prepare("UPDATE payments SET subscription_id = :sid WHERE id = :pid")
               ->execute(['sid' => $subscriptionId, 'pid' => $paymentId]);

            // Increment coupon use count with max_uses concurrency guard
            if ($couponApplied) {
                $updCoupon = $db->prepare("UPDATE coupons SET used_count = used_count + 1 WHERE id = :id AND (max_uses IS NULL OR used_count < max_uses)");
                $updCoupon->execute(['id' => $couponApplied['id']]);
                if ($updCoupon->rowCount() === 0) {
                    $db->rollBack();
                    $this->flash('error', 'The coupon usage limit was reached. Please choose another coupon.');
                    $this->redirect(url('/recruiter/plans'));
                    return;
                }
            }

            $db->commit();
            
            // Send Invoice/Bill Email to user
            $user = $this->currentUser();
            if ($user) {
                $this->sendInvoiceEmail($user, $plan, 0.00, $discount, $couponApplied ? $couponApplied['code'] : null, '100% Coupon / Free', $freeTx, $invoiceNo);
            }
            
            $this->flash('success', 'Successfully activated ' . $plan['name'] . ' plan!');
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Free/coupon plan activation error: " . $e->getMessage());
            $this->flash('error', 'Plan activation failed. Please try again.');
        }

        $this->redirect(url('/recruiter/dashboard'));
    }


    public function validateCoupon(): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;

        $userId = (int)Session::userId();
        $ip = RateLimiter::getClientIp();
        if (!RateLimiter::check('coupon_validate_' . $userId, 10, 60) || !RateLimiter::check('coupon_validate_ip_' . $ip, 20, 60)) {
            $this->json(['success' => false, 'error' => 'Too many coupon validation attempts. Please wait a moment.'], 429);
            return;
        }

        $code = strtoupper(trim($this->input('code', '')));
        $planId = (int)$this->input('plan_id');
        
        if (empty($code)) {
            $this->json(['success' => false, 'error' => 'Coupon code is required.'], 400);
            return;
        }
        
        $basePrice = 0.0;
        if ($planId > 0) {
            $db = getDB();
            $planStmt = $db->prepare("SELECT price FROM subscription_plans WHERE id = :id AND is_active = 1 AND deleted_at IS NULL LIMIT 1");
            $planStmt->execute(['id' => $planId]);
            $basePrice = (float)($planStmt->fetchColumn() ?: 0.0);
        }

        $cRes = RecruiterSubscriptionService::calculateCouponDiscount($code, $basePrice, $userId);
        if (!$cRes['valid']) {
            $this->json(['success' => false, 'error' => $cRes['error']], 400);
            return;
        }
        
        $this->json([
            'success' => true,
            'code' => $cRes['code'],
            'discount_percent' => $cRes['discount_percent'],
            'discount_amount' => $cRes['discount_amount'],
            'final_amount' => $cRes['final_amount']
        ]);
    }


    public function startTrial(): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;
        
        $planId = (int)$this->input('plan_id');
        // Strictly enforce authenticated session user ID - ignore any client-side user_id
        $userId = (int)Session::userId();
        
        $db = getDB();
        
        $db->beginTransaction();
        try {
            // Row-lock user to serialize trial requests, prevent race conditions, and check account status
            $uStmt = $db->prepare("SELECT id, status FROM users WHERE id = :uid FOR UPDATE");
            $uStmt->execute(['uid' => $userId]);
            $user = $uStmt->fetch();

            if (!$user || $user['status'] !== 'active') {
                $db->rollBack();
                $status = $user ? $user['status'] : 'non-existent';
                $this->flash('error', "Your account is {$status}. Free trial is only available for active recruiter accounts.");
                $this->redirect(url('/recruiter/plans'));
                return;
            }

            // Existing paid subscription guard: Active paid plans cannot be downgraded or clobbered by free trials
            $chkPaid = $db->prepare("SELECT id FROM user_subscriptions WHERE user_id = :uid AND status = 'active' AND is_trial = 0 AND ends_at > NOW() LIMIT 1");
            $chkPaid->execute(['uid' => $userId]);
            if ($chkPaid->fetch()) {
                $db->rollBack();
                $this->flash('error', 'You currently hold an active paid subscription. Free trials cannot override active paid plans.');
                $this->redirect(url('/recruiter/plans'));
                return;
            }

            // Check if user has already claimed a trial before (including expired ones) inside transaction
            $chk = $db->prepare("SELECT COUNT(*) as c FROM user_subscriptions WHERE user_id = :uid AND is_trial = 1");
            $chk->execute(['uid' => $userId]);
            if ($chk->fetch()['c'] > 0) {
                $db->rollBack();
                $this->flash('error', 'You have already claimed a free trial subscription on this account.');
                $this->redirect(url('/recruiter/plans'));
                return;
            }
            
            $stmt = $db->prepare("SELECT * FROM subscription_plans WHERE id = :id AND is_active = 1 AND deleted_at IS NULL LIMIT 1");
            $stmt->execute(['id' => $planId]);
            $plan = $stmt->fetch();
            
            if (!$plan) {
                $db->rollBack();
                $this->flash('error', 'Invalid or inactive plan selected.');
                $this->redirect(url('/recruiter/plans'));
                return;
            }
            
            // Expire older active subscriptions
            $db->prepare("UPDATE user_subscriptions SET status = 'expired' WHERE user_id = :uid AND status = 'active'")
               ->execute(['uid' => $userId]);

            require_once ROOT_PATH . '/app/Services/PaymentService.php';
            // Create free payment record with unique invoice number
            $curCode = PaymentService::getConfiguredCurrencyCode();
            $trialTx = 'TRIAL-' . strtoupper(uniqid());
            $paymentId = (new PaymentService($db))->recordTransaction([
                'user_id'        => $userId,
                'amount'         => 0.00,
                'currency'       => $curCode,
                'status'         => 'paid',
                'payment_method' => 'Free Trial',
                'gateway'        => 'trial',
                'transaction_id' => $trialTx,
                'entity_type'    => 'subscription',
                'entity_id'      => $planId,
            ]);
            
            // Create trial subscription for 14 days
            $subStmt = $db->prepare("INSERT INTO user_subscriptions (user_id, plan_id, starts_at, ends_at, status, payment_id, is_trial, auto_renew) VALUES (:uid, :pid, NOW(), DATE_ADD(NOW(), INTERVAL 14 DAY), 'active', :pay_id, 1, 0)");
            $subStmt->execute([
                'uid' => $userId,
                'pid' => $planId,
                'pay_id' => $paymentId
            ]);
            $subscriptionId = $db->lastInsertId();

            // Link payments table's subscription_id
            $db->prepare("UPDATE payments SET subscription_id = :sid WHERE id = :pid")
               ->execute(['sid' => $subscriptionId, 'pid' => $paymentId]);
            
            $db->commit();
            logActivity('trial_started', "Free trial started for plan: {$plan['name']}");
            $this->flash('success', 'Your 14-day Free Trial of the ' . $plan['name'] . ' plan is now active!');
        } catch (Exception $e) {
            $db->rollBack();
            error_log("Free trial activation error: " . $e->getMessage());
            $this->flash('error', 'Failed to activate trial. Please try again.');
        }
        
        $this->redirect(url('/recruiter/plans'));
    }


    public function checkout(): void {
        $this->requireRole(ROLE_RECRUITER);
        
        $planId = Session::get('checkout_plan_id');
        $amount = Session::get('checkout_amount');
        $discount = Session::get('checkout_discount', 0.00);
        $coupon = Session::get('checkout_coupon', null);
        
        // Generate Idempotency Key if not already present
        $idempotencyKey = Session::get('checkout_idempotency_key');
        if (empty($idempotencyKey)) {
            $idempotencyKey = bin2hex(random_bytes(16));
            Session::set('checkout_idempotency_key', $idempotencyKey);
        }
        
        if (!$planId || $amount === null) {
            $this->flash('error', 'No active checkout session. Please select a plan.');
            $this->redirect(url('/recruiter/plans'));
            return;
        }
        
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM subscription_plans WHERE id = :id AND is_active = 1 AND deleted_at IS NULL LIMIT 1");
        $stmt->execute(['id' => $planId]);
        $plan = $stmt->fetch();
        
        if (!$plan) {
            $this->flash('error', 'Invalid plan or plan has been deactivated.');
            $this->redirect(url('/recruiter/plans'));
            return;
        }

        // Authoritative server-side price recalculation from database to prevent session desynchronization
        $basePrice = (float)$plan['price'];
        $validatedDiscount = 0.00;
        $validatedCoupon = null;
        if (!empty($coupon)) {
            $cRes = RecruiterSubscriptionService::calculateCouponDiscount($coupon, $basePrice, (int)Session::userId());
            if ($cRes['valid']) {
                $validatedDiscount = $cRes['discount_amount'];
                $validatedCoupon = $cRes['code'];
            } else {
                $this->flash('warning', 'Applied promo coupon expired or reached its usage limit; order total updated.');
            }
        }
        $amount = max(0.00, round($basePrice - $validatedDiscount, 2));
        $discount = $validatedDiscount;
        $coupon = $validatedCoupon;
        Session::set('checkout_amount', $amount);
        Session::set('checkout_discount', $discount);
        Session::set('checkout_coupon', $coupon);
        
        require_once ROOT_PATH . '/app/Services/PaymentService.php';
        require_once ROOT_PATH . '/app/Services/ReferralService.php';

        $userId = (int)Session::userId();
        $applyWallet = ((string)$this->input('apply_wallet', Session::get('checkout_apply_wallet', '0'))) === '1';
        Session::set('checkout_apply_wallet', $applyWallet ? '1' : '0');

        $walletPreview = ReferralService::previewCheckoutRedemption($userId, $amount);
        $walletCreditsApplied = ($applyWallet && $walletPreview['enabled']) ? $walletPreview['max_usable'] : 0.0;
        $payableAfterCredits = max(0.0, round($amount - $walletCreditsApplied, 2));
        Session::set('checkout_wallet_credits', $walletCreditsApplied);

        $requestedGw = trim((string)$this->input('gateway', Session::get('checkout_gateway', '')));
        if ($requestedGw !== '') {
            Session::set('checkout_gateway', $requestedGw);
        }

        $checkoutCtx = PaymentService::prepareCheckoutContext(
            $requestedGw ?: getSetting('payment_gateway', 'razorpay'),
            $payableAfterCredits,
            'rcpt_' . uniqid(),
            [
                'user_id'         => $userId,
                'plan_id'         => $planId,
                'coupon_code'     => (string)$coupon,
                'discount_amount' => (string)$discount,
                'wallet_credits'  => (string)$walletCreditsApplied,
                'idempotency_key' => $idempotencyKey,
            ]
        );

        $gateway = $checkoutCtx['gateway'];
        $stripePublishable = $checkoutCtx['stripe_publishable_key'];
        $stripeClientSecret = $checkoutCtx['stripe_client_secret'];
        $razorpayId = $checkoutCtx['razorpay_key_id'];
        $razorpayOrderId = $checkoutCtx['razorpay_order_id'];
        $isMockMode = $checkoutCtx['is_mock_mode'];

        if (!empty($razorpayOrderId)) {
            Session::set('checkout_gateway_order_id', $razorpayOrderId);
        }

        if ($payableAfterCredits > 0 && $isMockMode && defined('APP_ENV') && APP_ENV === 'production') {
            $this->flash('error', 'Payment gateway is currently unavailable. Please contact support.');
            $this->redirect(url('/recruiter/plans'));
            return;
        }

        // Active subscription warning & remaining days carry-over info for checkout UI
        $activeSubStmt = $db->prepare("
            SELECT s.*, sp.name AS plan_name
            FROM user_subscriptions s
            LEFT JOIN subscription_plans sp ON s.plan_id = sp.id
            WHERE s.user_id = :uid AND s.status = 'active' AND s.is_trial = 0 AND s.ends_at > NOW()
            ORDER BY s.ends_at DESC LIMIT 1
        ");
        $activeSubStmt->execute(['uid' => $userId]);
        $activePaidSub = $activeSubStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        $carryOverDays = 0;
        if ($activePaidSub && !empty($activePaidSub['ends_at'])) {
            $carryOverDays = max(1, (int)ceil((strtotime((string)$activePaidSub['ends_at']) - time()) / 86400));
        }
        
        $this->view('recruiter.checkout', [
            'pageTitle'             => 'Plan Checkout',
            'plan'                  => $plan,
            'amount'                => $amount,
            'payableAmount'         => $payableAfterCredits,
            'walletPreview'         => $walletPreview,
            'applyWallet'           => $applyWallet,
            'walletCreditsApplied'  => $walletCreditsApplied,
            'discount'              => $discount,
            'coupon'                => $coupon,
            'gateway'               => $gateway,
            'availableGateways'     => $checkoutCtx['available_gateways'],
            'isMockMode'            => $isMockMode,
            'stripePublishableKey'  => $stripePublishable,
            'stripeClientSecret'    => $stripeClientSecret,
            'razorpayKeyId'         => $razorpayId,
            'razorpayOrderId'       => $razorpayOrderId,
            'idempotencyKey'        => $idempotencyKey,
            'activePaidSub'         => $activePaidSub,
            'carryOverDays'         => $carryOverDays,
            'user'                  => $this->currentUser()
        ], 'dashboard');
    }


    public function confirmPayment(): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;
        
        $userId = (int)Session::userId();
        if (!RateLimiter::checkPaid('payment_confirm', $userId, 10, 60)) {
            $this->render429('Too many payment confirmation requests. Please wait a moment.', ['retry_in' => 60, 'limit' => 10]);
            return;
        }

        $planId = Session::get('checkout_plan_id');
        $amount = Session::get('checkout_amount');
        $discount = Session::get('checkout_discount', 0.00);
        $coupon = Session::get('checkout_coupon', null);
        
        if (!$planId || $amount === null) {
            $this->flash('error', 'Checkout session has expired. Please select your plan again.');
            $this->redirect(url('/recruiter/plans'));
            return;
        }
        
        $db = getDB();
        
        // Retrieve and validate Idempotency Key (Double click & retry safeguard; stale > 5 min auto-expires)
        $idempotencyKey = trim($this->input('idempotency_key', '')) ?: Session::get('checkout_idempotency_key');
        if (!empty($idempotencyKey)) {
            $ikStmt = $db->prepare("SELECT status, created_at, updated_at FROM idempotency_keys WHERE idempotency_key = :key LIMIT 1");
            $ikStmt->execute(['key' => $idempotencyKey]);
            $existingKey = $ikStmt->fetch(PDO::FETCH_ASSOC);
            
            if ($existingKey) {
                if ($existingKey['status'] === 'processing') {
                    $refTs = strtotime((string)($existingKey['created_at'] ?: $existingKey['updated_at'] ?: 'now'));
                    if ($refTs !== false && (time() - $refTs) > 300) {
                        // Stale 'processing' (> 5 minutes) treated as failed so user can retry cleanly
                        $db->prepare("UPDATE idempotency_keys SET status = 'failed', updated_at = NOW() WHERE idempotency_key = :key AND status = 'processing'")
                           ->execute(['key' => $idempotencyKey]);
                        $db->prepare("DELETE FROM idempotency_keys WHERE idempotency_key = :key AND status = 'failed'")
                           ->execute(['key' => $idempotencyKey]);
                    } else {
                        $this->flash('warning', 'Your payment is currently being processed. Please wait a moment.');
                        $this->redirect(url('/recruiter/dashboard'));
                        return;
                    }
                } elseif (in_array($existingKey['status'], ['success', 'paid'], true)) {
                    $this->flash('success', 'Your subscription is already active!');
                    $this->redirect(url('/recruiter/dashboard'));
                    return;
                } elseif ($existingKey['status'] === 'failed') {
                    // Delete failed key to allow retry
                    $db->prepare("DELETE FROM idempotency_keys WHERE idempotency_key = :key")
                       ->execute(['key' => $idempotencyKey]);
                }
            }
            
            // Atomic insertion to prevent race conditions
            try {
                $db->prepare("INSERT INTO idempotency_keys (idempotency_key, status) VALUES (:key, 'processing')")
                   ->execute(['key' => $idempotencyKey]);
            } catch (PDOException $e) {
                if (str_contains($e->getMessage(), 'Duplicate entry') || $e->getCode() == 23000) {
                    $this->flash('warning', 'Your payment is currently being processed. Please wait a moment.');
                    $this->redirect(url('/recruiter/dashboard'));
                    return;
                }
                throw $e;
            }
        }
        $stmt = $db->prepare("SELECT * FROM subscription_plans WHERE id = :id AND is_active = 1 AND deleted_at IS NULL LIMIT 1");
        $stmt->execute(['id' => $planId]);
        $plan = $stmt->fetch();
        
        if (!$plan) {
            if (!empty($idempotencyKey)) {
                $db->prepare("UPDATE idempotency_keys SET status = 'failed' WHERE idempotency_key = :key")->execute(['key' => $idempotencyKey]);
            }
            $this->flash('error', 'Plan has expired or is invalid.');
            $this->redirect(url('/recruiter/plans'));
            return;
        }

        // Authoritative server-side price recalculation from database
        $basePrice = (float)$plan['price'];
        $validatedDiscount = 0.00;
        $validatedCouponCode = null;

        if (!empty($coupon)) {
            $cRes = RecruiterSubscriptionService::calculateCouponDiscount($coupon, $basePrice, $userId);
            if ($cRes['valid']) {
                $validatedDiscount = $cRes['discount_amount'];
                $validatedCouponCode = $cRes['code'];
            } else {
                // Coupon expired or exceeded limit before confirmation completed — fail closed before checkout fulfillment!
                if (!empty($idempotencyKey)) {
                    $db->prepare("UPDATE idempotency_keys SET status = 'failed' WHERE idempotency_key = :key")->execute(['key' => $idempotencyKey]);
                }
                Session::remove('checkout_coupon');
                Session::set('checkout_discount', 0.00);
                Session::set('checkout_amount', $basePrice);
                $this->flash('error', ($cRes['error'] ?? 'Promo coupon is no longer valid or has expired.') . ' Order total has been refreshed.');
                $this->redirect(url('/recruiter/checkout'));
                return;
            }
        }

        // Overwrite amount and discount with server-verified calculations
        $amount = max(0.00, round($basePrice - $validatedDiscount, 2));
        $discount = $validatedDiscount;
        $coupon = $validatedCouponCode;
        
        require_once ROOT_PATH . '/app/Services/PaymentService.php';
        require_once ROOT_PATH . '/app/Services/ReferralService.php';

        $applyWallet = ((string)$this->input('apply_wallet', Session::get('checkout_apply_wallet', '0'))) === '1';
        $walletCredits = 0.0;
        if ($applyWallet && ReferralService::isWalletCheckoutEnabled()) {
            $wPrev = ReferralService::previewCheckoutRedemption($userId, $amount);
            $walletCredits = (float)($wPrev['max_usable'] ?? 0.0);
        }
        $gatewayPayable = max(0.0, round($amount - $walletCredits, 2));

        $gateway = strtolower(trim((string)(Session::get('checkout_gateway') ?: getSetting('payment_gateway', 'razorpay'))));
        $paymentMethod = strtolower(trim((string)$this->input('payment_method', '')));

        // Disallow simulated payment method entirely
        if ($paymentMethod === 'simulated' || $gateway === 'simulated') {
            if (!empty($idempotencyKey)) {
                $db->prepare("UPDATE idempotency_keys SET status = 'failed' WHERE idempotency_key = :key")
                   ->execute(['key' => $idempotencyKey]);
            }
            $this->flash('error', 'Simulated payments are strictly disabled. Subscriptions must be activated via verified payment gateway.');
            $this->redirect(url('/recruiter/plans'));
            return;
        }

        $success = false;
        $transactionId = null;

        if ($gatewayPayable <= 0.0 && $walletCredits > 0 && $paymentMethod === 'wallet') {
            $success = true;
            $transactionId = 'TXN_WALLET_' . strtoupper(bin2hex(random_bytes(6)));
        } else {
            $allowedGateways = PaymentService::getAvailableGateways();
            $methodMatches = ($paymentMethod === $gateway)
                || ($paymentMethod !== '' && in_array($paymentMethod, $allowedGateways, true) && Session::get('checkout_gateway') === $paymentMethod);

            if (!$methodMatches || !PaymentService::hasGatewayCredentials($paymentMethod) || !PaymentService::isGatewayEnabled($paymentMethod)) {
                if (!empty($idempotencyKey)) {
                    $db->prepare("UPDATE idempotency_keys SET status = 'failed' WHERE idempotency_key = :key")
                       ->execute(['key' => $idempotencyKey]);
                }
                $this->flash('error', 'Security Alert: Payment gateway credentials missing or method mismatch.');
                $this->redirect(url('/recruiter/plans'));
                return;
            }

            $verifyRes = PaymentService::verifyGatewayCheckoutSubmission(
                $paymentMethod,
                $gatewayPayable,
                $_POST,
                url('/recruiter/checkout/phonepe-return'),
                $userId,
                [
                    'scope'           => 'plan',
                    'plan_id'         => (int)$planId,
                    'coupon'          => $coupon,
                    'discount'        => $discount,
                    'amount'          => $amount,
                    'wallet_credits'  => $walletCredits,
                    'gateway_payable' => $gatewayPayable,
                    'idempotency_key' => $idempotencyKey,
                ]
            );

            if (!empty($verifyRes['redirect_url'])) {
                if (!empty($idempotencyKey)) {
                    $db->prepare("DELETE FROM idempotency_keys WHERE idempotency_key = :key")->execute(['key' => $idempotencyKey]);
                }
                $this->redirect($verifyRes['redirect_url']);
                return;
            }

            if (!empty($verifyRes['verified'])) {
                $success = true;
                $transactionId = $verifyRes['transaction_id'];
            } else {
                $success = false;
            }
        }

        $this->fulfillSubscriptionCheckout(
            $db,
            $success,
            $transactionId,
            $userId,
            $plan,
            (int)$planId,
            (float)$amount,
            (float)$discount,
            $coupon,
            (float)$walletCredits,
            (float)$gatewayPayable,
            $paymentMethod,
            $idempotencyKey
        );
    }

    /**
     * PhonePe HTTP GET return handler for Plan Checkouts (S2S verified)
     */
    public function phonepeReturn(): void {
        $this->requireRole(ROLE_RECRUITER);
        $userId = (int)Session::userId();
        $txnId = trim((string)($this->input('pp_txn') ?: Session::get('phonepe_txn_id', '')));

        if ($txnId === '') {
            $this->flash('error', 'Missing PhonePe transaction reference.');
            $this->redirect(url('/recruiter/plans'));
            return;
        }

        require_once ROOT_PATH . '/app/Services/PaymentService.php';
        require_once ROOT_PATH . '/app/Services/ReferralService.php';

        $ctx = PaymentService::getPendingPhonePeContext($txnId);
        if (!$ctx || (int)($ctx['user_id'] ?? 0) !== $userId || ($ctx['scope'] ?? '') !== 'plan') {
            $planId = (int)Session::get('checkout_plan_id', 0);
            $amount = (float)Session::get('checkout_amount', 0);
            $discount = (float)Session::get('checkout_discount', 0);
            $coupon = Session::get('checkout_coupon', null);
            $walletCredits = (float)Session::get('checkout_wallet_credits', 0);
            $gatewayPayable = max(0.0, round($amount - $walletCredits, 2));
            $idempotencyKey = Session::get('checkout_idempotency_key');
        } else {
            $planId = (int)($ctx['plan_id'] ?? 0);
            $amount = (float)($ctx['amount'] ?? 0);
            $discount = (float)($ctx['discount'] ?? 0);
            $coupon = $ctx['coupon'] ?? null;
            $walletCredits = (float)($ctx['wallet_credits'] ?? 0);
            $gatewayPayable = (float)($ctx['gateway_payable'] ?? max(0.0, round($amount - $walletCredits, 2)));
            $idempotencyKey = $ctx['idempotency_key'] ?? null;
        }

        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM subscription_plans WHERE id = :id AND is_active = 1 AND deleted_at IS NULL LIMIT 1");
        $stmt->execute(['id' => $planId]);
        $plan = $stmt->fetch();
        if (!$plan) {
            $this->flash('error', 'Referenced subscription plan not found.');
            $this->redirect(url('/recruiter/plans'));
            return;
        }

        // Handle webhook-already-completed race gracefully
        $doneStmt = $db->prepare("SELECT id FROM payments WHERE transaction_id = ? AND status IN ('paid', 'success') LIMIT 1");
        $doneStmt->execute([$txnId]);
        if ($doneStmt->fetch()) {
            Session::remove('checkout_plan_id');
            Session::remove('checkout_amount');
            Session::remove('checkout_discount');
            Session::remove('checkout_coupon');
            Session::remove('phonepe_txn_id');
            Session::remove('checkout_idempotency_key');
            $this->flash('success', 'Successfully subscribed to ' . $plan['name'] . ' plan via PhonePe!');
            $this->redirect(url('/recruiter/dashboard'));
            return;
        }

        $verifyRes = PaymentService::verifyGatewayCheckoutSubmission(
            'phonepe',
            $gatewayPayable,
            ['pp_txn' => $txnId, 'transactionId' => $txnId, 'code' => 'PAYMENT_SUCCESS'],
            url('/recruiter/checkout/phonepe-return'),
            $userId
        );

        $this->fulfillSubscriptionCheckout(
            $db,
            !empty($verifyRes['verified']),
            $verifyRes['transaction_id'] ?? null,
            $userId,
            $plan,
            $planId,
            $amount,
            $discount,
            $coupon,
            $walletCredits,
            $gatewayPayable,
            'phonepe',
            $idempotencyKey
        );
    }

    /**
     * Shared atomic subscription checkout fulfillment for Razorpay, Stripe, PhonePe, and Wallet
     */
    private function fulfillSubscriptionCheckout(
        PDO $db,
        bool $success,
        ?string $transactionId,
        int $userId,
        array $plan,
        int $planId,
        float $amount,
        float $discount,
        ?string $coupon,
        float $walletCredits,
        float $gatewayPayable,
        string $paymentMethod,
        ?string $idempotencyKey = null
    ): void {
        if ($success) {
            $db->beginTransaction();
            try {
                require_once ROOT_PATH . '/app/Services/PaymentService.php';
                // Replay attack prevention: Row-locked verification within active transaction
                $chkTx = $db->prepare("SELECT id, user_id, status, subscription_id FROM payments WHERE transaction_id = :tx FOR UPDATE");
                $chkTx->execute(['tx' => $transactionId]);
                $existingTx = $chkTx->fetch(PDO::FETCH_ASSOC);
                if ($existingTx) {
                    if ((int)($existingTx['user_id'] ?? 0) === $userId
                        && PaymentService::isPaidStatus((string)($existingTx['status'] ?? ''))
                        && !empty($existingTx['subscription_id'])
                    ) {
                        if (!empty($idempotencyKey)) {
                            $db->prepare("UPDATE idempotency_keys SET status = 'success' WHERE idempotency_key = :key")
                               ->execute(['key' => $idempotencyKey]);
                        }
                        $db->commit();
                        Session::remove('checkout_plan_id');
                        Session::remove('checkout_amount');
                        Session::remove('checkout_discount');
                        Session::remove('checkout_coupon');
                        Session::remove('phonepe_txn_id');
                        Session::remove('checkout_idempotency_key');
                        Session::remove('checkout_gateway_order_id');
                        $this->flash('success', 'Your payment was confirmed and your ' . ($plan['name'] ?? 'subscription') . ' plan is active!');
                        $this->redirect(url('/recruiter/dashboard'));
                        return;
                    }
                    $db->rollBack();
                    if (!empty($idempotencyKey)) {
                        $db->prepare("UPDATE idempotency_keys SET status = 'failed' WHERE idempotency_key = :key")
                           ->execute(['key' => $idempotencyKey]);
                    }
                    $this->flash('error', 'Security Alert: This payment transaction has already been processed and cannot be reused.');
                    $this->redirect(url('/recruiter/dashboard'));
                    return;
                }

                // Deduct wallet credits atomically if applied
                $actualCreditsUsed = 0.0;
                if ($walletCredits > 0) {
                    $redeemRes = ReferralService::redeemForCheckout(
                        $userId,
                        $amount,
                        'checkout_redemption',
                        'subscription_plan',
                        (int)$planId,
                        'Applied wallet credits toward ' . ($plan['name'] ?? 'Subscription') . ' plan'
                    );
                    $actualCreditsUsed = (float)($redeemRes['credits_used'] ?? 0.0);
                    if ($actualCreditsUsed + $gatewayPayable + 0.01 < $amount) {
                        $db->rollBack();
                        if (!empty($idempotencyKey)) {
                            $db->prepare("UPDATE idempotency_keys SET status = 'failed' WHERE idempotency_key = :key")
                               ->execute(['key' => $idempotencyKey]);
                        }
                        $this->flash('error', 'Insufficient wallet credits remaining. Please retry checkout.');
                        $this->redirect(url('/recruiter/checkout'));
                        return;
                    }
                }

                // Atomically lock & increment coupon use count (checks expiration + max_uses inside TX!)
                if (!empty($coupon)) {
                    $cLockStmt = $db->prepare("SELECT * FROM coupons WHERE code = :code LIMIT 1 FOR UPDATE");
                    $cLockStmt->execute(['code' => $coupon]);
                    $lockedC = $cLockStmt->fetch(PDO::FETCH_ASSOC);
                    $couponInvalid = !$lockedC
                        || !(int)($lockedC['is_active'] ?? 0)
                        || (!empty($lockedC['expires_at']) && strtotime((string)$lockedC['expires_at']) <= time())
                        || ($lockedC['max_uses'] !== null && (int)$lockedC['used_count'] >= (int)$lockedC['max_uses']);
                    if ($couponInvalid) {
                        $db->rollBack();
                        if (!empty($idempotencyKey)) {
                            $db->prepare("UPDATE idempotency_keys SET status = 'failed' WHERE idempotency_key = :key")
                               ->execute(['key' => $idempotencyKey]);
                        }
                        $this->flash('error', 'The promo coupon expired or reached its usage limit. Please review your checkout.');
                        $this->redirect(url('/recruiter/plans'));
                        return;
                    }
                    $updCoupon = $db->prepare("UPDATE coupons SET used_count = used_count + 1 WHERE id = :id AND (max_uses IS NULL OR used_count < max_uses)");
                    $updCoupon->execute(['id' => $lockedC['id']]);
                    if ($updCoupon->rowCount() === 0) {
                        $db->rollBack();
                        if (!empty($idempotencyKey)) {
                            $db->prepare("UPDATE idempotency_keys SET status = 'failed' WHERE idempotency_key = :key")
                               ->execute(['key' => $idempotencyKey]);
                        }
                        $this->flash('error', 'The coupon usage limit was reached. Please try again with a valid coupon.');
                        $this->redirect(url('/recruiter/plans'));
                        return;
                    }
                }

                require_once ROOT_PATH . '/app/Services/PaymentService.php';
                $curCode = PaymentService::getConfiguredCurrencyCode();
                $gwSlug = strtolower(strtok($paymentMethod, ' +') ?: 'razorpay');
                $gatewayOrderId = trim((string)(Session::get('checkout_gateway_order_id', '') ?: ($this->input('razorpay_order_id', '') ?: $transactionId)));
                $invoiceNo = PaymentService::generateUniqueInvoiceNumber($db);
                $paymentMethodLabel = ucfirst($paymentMethod) . ($actualCreditsUsed > 0 ? ' + Wallet' : ' Gateway');

                // Promote pre-created 'created'/'pending' row if present, else insert new 'paid' payment
                $pendingPayId = 0;
                if ($gatewayOrderId !== '' && PaymentService::tableHasColumn($db, 'payments', 'gateway_order_id')) {
                    $poStmt = $db->prepare("SELECT id FROM payments WHERE gateway_order_id = :goid AND user_id = :uid AND status IN ('created', 'pending') ORDER BY id DESC LIMIT 1 FOR UPDATE");
                    $poStmt->execute(['goid' => $gatewayOrderId, 'uid' => $userId]);
                    $pendingPayId = (int)($poStmt->fetchColumn() ?: 0);
                }

                if ($pendingPayId > 0) {
                    $db->prepare("
                        UPDATE payments
                        SET amount = :amt,
                            currency = :curr,
                            status = 'paid',
                            payment_method = :method,
                            transaction_id = :tx,
                            coupon_code = :coupon,
                            discount_amount = :discount,
                            reconciled_at = NOW(),
                            needs_attention = 0,
                            updated_at = NOW()
                        WHERE id = :id
                    ")->execute([
                        'amt'      => $gatewayPayable,
                        'curr'     => $curCode,
                        'method'   => $paymentMethodLabel,
                        'tx'       => $transactionId,
                        'coupon'   => $coupon,
                        'discount' => round($discount + $actualCreditsUsed, 2),
                        'id'       => $pendingPayId,
                    ]);
                    $invRowStmt = $db->prepare("SELECT invoice_number FROM payments WHERE id = ?");
                    $invRowStmt->execute([$pendingPayId]);
                    $invoiceNo = (string)($invRowStmt->fetchColumn() ?: $invoiceNo);
                    $paymentId = $pendingPayId;
                } else {
                    $paymentId = (new PaymentService($db))->recordTransaction([
                        'user_id'          => $userId,
                        'amount'           => $gatewayPayable,
                        'discount_amount'  => round($discount + $actualCreditsUsed, 2),
                        'currency'         => $curCode,
                        'payment_method'   => $paymentMethodLabel,
                        'gateway'          => $gwSlug,
                        'gateway_order_id' => $gatewayOrderId !== '' ? $gatewayOrderId : null,
                        'transaction_id'   => $transactionId,
                        'invoice_number'   => $invoiceNo,
                        'coupon_code'      => $coupon,
                        'entity_type'      => 'subscription',
                        'entity_id'        => $planId,
                        'status'           => 'paid',
                    ]);
                }

                // Activate subscription preserving remaining paid days when renewing/upgrading!
                $subAct = PaymentService::activateSubscriptionPeriodInTx($db, $userId, $plan, (int)$paymentId, false);
                $subscriptionId = (int)$subAct['subscription_id'];

                // Link payments table's subscription_id
                $db->prepare("UPDATE payments SET subscription_id = :sid WHERE id = :pid")
                   ->execute(['sid' => $subscriptionId, 'pid' => $paymentId]);

                if (!empty($idempotencyKey)) {
                    $db->prepare("UPDATE idempotency_keys SET status = 'success' WHERE idempotency_key = :key")
                       ->execute(['key' => $idempotencyKey]);
                }

                $db->commit();
                
                // Send Invoice/Bill Email to user
                $user = $this->currentUser();
                if ($user && $plan) {
                    $this->sendInvoiceEmail($user, $plan, $amount, $discount, $coupon, ucfirst($paymentMethod) . ' Gateway', (string)$transactionId, $invoiceNo);
                }
                
                // Clear checkout session variables
                Session::remove('checkout_plan_id');
                Session::remove('checkout_amount');
                Session::remove('checkout_discount');
                Session::remove('checkout_coupon');
                Session::remove('phonepe_txn_id');
                Session::remove('checkout_idempotency_key');
                Session::remove('checkout_gateway_order_id');
                
                $msg = 'Successfully subscribed to ' . $plan['name'] . ' plan!';
                if (!empty($subAct['carry_over_days']) && $subAct['carry_over_days'] > 0) {
                    $msg .= ' (' . (int)$subAct['carry_over_days'] . ' remaining days carried forward!)';
                }
                $this->flash('success', $msg);
                $this->redirect(url('/recruiter/dashboard'));
                return;
            } catch (PDOException $e) {
                $db->rollBack();
                if (!empty($idempotencyKey)) {
                    $db->prepare("UPDATE idempotency_keys SET status = 'failed' WHERE idempotency_key = :key")
                       ->execute(['key' => $idempotencyKey]);
                }
                if (str_contains($e->getMessage(), 'Duplicate entry') || $e->getCode() == 23000) {
                    $this->flash('error', 'Security Alert: This payment transaction has already been processed and cannot be reused.');
                    $this->redirect(url('/recruiter/dashboard'));
                    return;
                }
                error_log("Payment activation PDOException: " . $e->getMessage());
                $this->flash('error', 'Subscription activation failed. Please contact support if your payment was deducted.');
            } catch (Exception $e) {
                $db->rollBack();
                if (!empty($idempotencyKey)) {
                    $db->prepare("UPDATE idempotency_keys SET status = 'failed' WHERE idempotency_key = :key")
                       ->execute(['key' => $idempotencyKey]);
                }
                error_log("Payment activation Exception: " . $e->getMessage());
                $this->flash('error', 'Subscription activation failed. Please contact support if your payment was deducted.');
            }
        } else {
            if (!empty($idempotencyKey)) {
                $db->prepare("UPDATE idempotency_keys SET status = 'failed' WHERE idempotency_key = :key")
                   ->execute(['key' => $idempotencyKey]);
            }
            $this->flash('error', 'Payment verification failed. Please try again.');
        }
        
        $this->redirect(url('/recruiter/plans'));
    }


    private function sendInvoiceEmail(array $user, array $plan, float $amount, float $discount, ?string $coupon, string $paymentMethod, string $transactionId, string $invoiceNumber = ''): void {
        $billSite = function_exists('getSetting') ? (trim((string)getSetting('site_name', APP_NAME)) ?: APP_NAME) : APP_NAME;
        $subject = "Payment Receipt & Invoice" . ($invoiceNumber !== '' ? " ({$invoiceNumber})" : '') . " - {$billSite}";
        
        $price = (float)$plan['price'];
        $taxPct = class_exists('PaymentService') ? PaymentService::getTaxPercentage() : (float)(function_exists('getSetting') ? getSetting('tax_percentage', '18.00') : 18.0);
        $currencySym = class_exists('PaymentService') ? PaymentService::getConfiguredCurrencySymbol() : (function_exists('getSetting') ? (string)getSetting('currency_symbol', '₹') : '₹');
        $billSlug = preg_replace('/[^a-z0-9]+/i', '', strtolower($billSite)) ?: 'portal';
        $billEmail = function_exists('getSetting') ? getSetting('contact_email', getSetting('site_email', 'support@' . $billSlug . '.com')) : ('support@' . $billSlug . '.com');
        $tax = round($amount * ($taxPct / 100), 2);
        $subtotal = round($amount - $tax, 2);
        
        $body = '
        <div style="font-family:\'Inter\',sans-serif; max-width:600px; margin:0 auto; padding:30px; background:#f8f9fa; border-radius:16px; border:1px solid #e2e8f0;">
            <!-- Header -->
            <table style="width:100%; border-bottom:2px solid #e2e8f0; padding-bottom:20px; margin-bottom:24px;">
                <tr>
                    <td>
                        <h1 style="color:#6c63ff; margin:0; font-size:24px; font-weight:800; font-family:\'Outfit\',sans-serif;">' . htmlspecialchars($billSite, ENT_QUOTES, 'UTF-8') . '</h1>
                        <p style="color:#718096; margin:4px 0 0 0; font-size:12px;">Invoice & Payment Receipt</p>
                    </td>
                    <td style="text-align:right; vertical-align:top;">
                        <p style="font-size:12px; color:#a0aec0; margin:0;">Receipt Date:</p>
                        <p style="font-size:14px; font-weight:700; color:#4a5568; margin:2px 0 0 0;">' . date('d M Y') . '</p>
                    </td>
                </tr>
            </table>

            <!-- Intro -->
            <div style="background:#fff; padding:24px; border-radius:12px; box-shadow:0 4px 6px rgba(0,0,0,0.01); border:1px solid #edf2f7; margin-bottom:24px;">
                <h3 style="margin-top:0; color:#2d3748; font-size:16px;">Hi ' . htmlspecialchars($user['full_name']) . ',</h3>
                <p style="color:#4a5568; font-size:14px; line-height:1.6; margin-bottom:0;">
                    Thank you for your payment! Your subscription to the <strong>' . htmlspecialchars($plan['name']) . '</strong> plan is now active. Below is your detailed billing invoice receipt.
                </p>
            </div>

            <!-- Receipt Card -->
            <div style="background:#fff; border-radius:12px; border:1px solid #edf2f7; overflow:hidden; box-shadow:0 4px 6px rgba(0,0,0,0.01);">
                <div style="background:#edf2f7; padding:16px 24px; font-weight:700; font-size:14px; color:#4a5568;">
                    Billing Details
                </div>
                <div style="padding:24px;">
                    <table style="width:100%; border-collapse:collapse; font-size:14px;">
                        <tr>
                            <td style="padding:8px 0; color:#718096;">Plan Purchased:</td>
                            <td style="padding:8px 0; text-align:right; font-weight:700; color:#2d3748;">' . htmlspecialchars($plan['name']) . '</td>
                        </tr>
                        <tr>
                            <td style="padding:8px 0; color:#718096;">Payment Method:</td>
                            <td style="padding:8px 0; text-align:right; font-weight:600; color:#4a5568;">' . htmlspecialchars($paymentMethod) . '</td>
                        </tr>
                        ' . ($invoiceNumber !== '' ? '
                        <tr>
                            <td style="padding:8px 0; color:#718096;">Invoice Number:</td>
                            <td style="padding:8px 0; text-align:right; font-family:monospace; font-weight:700; color:#2d3748; font-size:13px;">' . htmlspecialchars($invoiceNumber) . '</td>
                        </tr>' : '') . '
                        <tr>
                            <td style="padding:8px 0; color:#718096;">Transaction ID:</td>
                            <td style="padding:8px 0; text-align:right; font-family:monospace; color:#4a5568; font-size:12px;">' . htmlspecialchars($transactionId) . '</td>
                        </tr>
                        ' . (!empty($coupon) ? '
                        <tr>
                            <td style="padding:8px 0; color:#e53e3e;">Coupon Applied:</td>
                            <td style="padding:8px 0; text-align:right; font-weight:600; color:#e53e3e;">' . htmlspecialchars($coupon) . ' (-' . htmlspecialchars($currencySym) . number_format($discount, 2) . ')</td>
                        </tr>' : '') . '
                        <tr style="border-top:1px solid #edf2f7; border-bottom:1px solid #edf2f7;">
                            <td style="padding:12px 0; font-weight:700; color:#2d3748;">Total Amount Paid:</td>
                            <td style="padding:12px 0; text-align:right; font-size:18px; font-weight:800; color:#6c63ff;">' . htmlspecialchars($currencySym) . number_format($amount, 2) . '</td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- Footer -->
            <div style="text-align:center; margin-top:24px; color:#a0aec0; font-size:12px;">
                <p style="margin:0;">If you have any questions, please contact our support team at ' . htmlspecialchars($billEmail, ENT_QUOTES, 'UTF-8') . '.</p>
                <p style="margin:8px 0 0 0;">' . (function_exists('renderCopyrightText') ? renderCopyrightText() : '&copy; ' . date('Y') . ' ' . htmlspecialchars(function_exists('siteBrandName') ? siteBrandName() : 'Job Portal') . '. All rights reserved.') . '</p>
            </div>
        </div>';
        
        try {
            if (class_exists('Mailer') || file_exists(__DIR__ . '/../../Core/Mailer.php')) {
                require_once __DIR__ . '/../../Core/Mailer.php';
                Mailer::queue($user['email'], $user['full_name'], $subject, $body, 1);
            }
        } catch (Exception $e) {
            error_log("RecruiterBillingTrait: Failed to queue receipt email: " . $e->getMessage());
        }
    }

    /**
     * User self-service verification button: "I paid but my plan is not active".
     * Queries gateways directly for pending/created transactions belonging to this user.
     */
    public function verifyPendingPayments(): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;

        $userId = (int)Session::userId();
        if (!RateLimiter::checkPaid('verify_pending_payments', $userId, 10, 60)) {
            $this->render429('Too many verification checks. Please wait a minute before checking again.', ['retry_in' => 60, 'limit' => 10]);
            return;
        }

        $paymentId = (int)$this->input('payment_id', 0);
        $rawReturn = (string)$this->input('return_to', 'billing');
        $returnTo = match ($rawReturn) {
            'plans' => '/recruiter/plans',
            'ads'   => '/recruiter/ads',
            default => '/recruiter/billing',
        };

        require_once ROOT_PATH . '/app/Services/PaymentReconciliationService.php';
        $res = \App\Services\PaymentReconciliationService::reconcilePendingPayments(
            0,
            20,
            $userId,
            $paymentId > 0 ? $paymentId : null
        );

        if ($res['fulfilled'] > 0) {
            Session::remove('checkout_plan_id');
            Session::remove('checkout_amount');
            Session::remove('checkout_discount');
            Session::remove('checkout_coupon');
            Session::remove('checkout_idempotency_key');
            Session::remove('checkout_gateway_order_id');
            Session::remove('phonepe_txn_id');
            $this->flash('success', "Verified! {$res['fulfilled']} payment(s) confirmed with the gateway and your plan/booking is now active.");
        } elseif ($res['flagged'] > 0) {
            $this->flash('warning', 'We confirmed your payment at the gateway, but fulfilment requires manual review (or an automatic refund was initiated). Our team has been alerted.');
        } elseif ($res['failed'] > 0) {
            $this->flash('error', 'The gateway confirmed the pending payment did not complete or was declined. No active charge was applied.');
        } elseif ($res['checked'] > 0) {
            $this->flash('info', 'Checked your pending payment(s) with the gateway, and they are still awaiting confirmation. If money was deducted, wait a few minutes or contact support with your transaction ID.');
        } else {
            $this->flash('info', 'No pending payments needing gateway verification were found on your account.');
        }

        $this->redirect(url($returnTo));
    }

    /**
     * Cancel / Abort active checkout session cleanly
     */
    public function cancelCheckout(): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;
        $idempotencyKey = Session::get('checkout_idempotency_key');
        if (!empty($idempotencyKey)) {
            $db = getDB();
            $db->prepare("DELETE FROM idempotency_keys WHERE idempotency_key = :k AND status = 'processing'")
               ->execute(['k' => $idempotencyKey]);
        }
        Session::remove('checkout_plan_id');
        Session::remove('checkout_amount');
        Session::remove('checkout_discount');
        Session::remove('checkout_coupon');
        Session::remove('checkout_idempotency_key');
        Session::remove('checkout_gateway_order_id');
        Session::remove('checkout_wallet_credits');
        Session::remove('checkout_apply_wallet');
        Session::remove('phonepe_txn_id');

        $this->flash('info', 'Checkout session was cancelled.');
        $this->redirect(url('/recruiter/plans'));
    }

}
