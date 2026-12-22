<?php
/**
 * NexHire - Referral & Credit Rewards Wallet Service
 * Manages unique invite codes, referral fraud checks, reward triggers,
 * atomic credit wallets, checkout redemptions, and Admin overrides.
 */
class ReferralService {

    public static function isEnabled(): bool {
        if (!function_exists('getSetting')) {
            return true;
        }
        return getSetting('referral_program_enabled', '1') === '1'
            && getSetting('module_referrals_enabled', '1') !== '0';
    }

    public static function isWalletCheckoutEnabled(): bool {
        return !function_exists('getSetting') || getSetting('payment_allow_wallet_credits', '1') === '1';
    }

    public static function getReferrerReward(): float {
        $val = function_exists('getSetting') ? (float)getSetting('referral_referrer_reward', '100') : 100.0;
        return max(0.0, round($val, 2));
    }

    public static function getRefereeReward(): float {
        $val = function_exists('getSetting') ? (float)getSetting('referral_referee_reward', '50') : 50.0;
        return max(0.0, round($val, 2));
    }

    public static function getRewardTrigger(): string {
        $t = function_exists('getSetting') ? strtolower(trim((string)getSetting('referral_reward_trigger', 'verified'))) : 'verified';
        return in_array($t, ['verified', 'signup'], true) ? $t : 'verified';
    }

    public static function getMaxMonthlyReferrals(): int {
        return max(1, (int)(function_exists('getSetting') ? getSetting('referral_max_monthly_per_user', '20') : 20));
    }

    public static function getMaxCheckoutDiscountPct(): int {
        return min(100, max(0, (int)(function_exists('getSetting') ? getSetting('wallet_max_checkout_discount_pct', '100') : 100)));
    }

    /**
     * Ensure the user has a unique shareable referral code (e.g. NH4K92A1)
     */
    public static function ensureUserReferralCode(int $userId): string {
        $db = getDB();
        $stmt = $db->prepare("SELECT referral_code FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $existing = trim((string)$stmt->fetchColumn());
        if ($existing !== '') {
            return $existing;
        }

        $appKey = defined('APP_KEY') ? APP_KEY : 'nexhire';
        $code = 'NH' . strtoupper(substr(hash('sha256', $userId . '_' . $appKey), 0, 6));
        try {
            $db->prepare("UPDATE users SET referral_code = ? WHERE id = ?")->execute([$code, $userId]);
            return $code;
        } catch (\Throwable $e) {
            $fallback = 'NH' . strtoupper(bin2hex(random_bytes(3)));
            $db->prepare("UPDATE users SET referral_code = ? WHERE id = ?")->execute([$fallback, $userId]);
            return $fallback;
        }
    }

    /**
     * Validate & store incoming ?ref=CODE into session for deferred signup tracking
     */
    public static function captureIncomingReferral(?string $rawCode): ?array {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9\-_]/', '', trim((string)$rawCode)));
        if ($code === '' || !self::isEnabled()) {
            return null;
        }

        $db = getDB();
        $stmt = $db->prepare("SELECT id, full_name, referral_code FROM users WHERE referral_code = ? AND status = 'active' LIMIT 1");
        $stmt->execute([$code]);
        $referrer = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$referrer) {
            return null;
        }

        if (class_exists('Session')) {
            Session::set('pending_referral_code', $referrer['referral_code']);
        }
        return $referrer;
    }

    /**
     * Record a newly registered user under a referrer's invite code (with anti-self-referral guards)
     */
    public static function recordSignupReferral(int $newUserId, ?string $explicitCode = null, ?string $clientIp = null): array {
        if (!self::isEnabled() || $newUserId <= 0) {
            return ['recorded' => false, 'reason' => 'disabled'];
        }

        $code = strtoupper(trim((string)($explicitCode ?: (class_exists('Session') ? Session::get('pending_referral_code', '') : ''))));
        if ($code === '') {
            return ['recorded' => false, 'reason' => 'no_code'];
        }

        $db = getDB();
        $refStmt = $db->prepare("SELECT id, email, mobile, last_login_ip, referral_code FROM users WHERE referral_code = ? AND status = 'active' AND deleted_at IS NULL LIMIT 1");
        $refStmt->execute([$code]);
        $referrer = \App\Core\Crypto::decryptRow($refStmt->fetch(PDO::FETCH_ASSOC) ?: null, ['mobile' => 'users.mobile'], false);
        if (!$referrer) {
            return ['recorded' => false, 'reason' => 'invalid_code'];
        }

        $referrerId = (int)$referrer['id'];
        if ($referrerId === $newUserId) {
            return ['recorded' => false, 'reason' => 'self_referral'];
        }

        $newUserStmt = $db->prepare("SELECT id, email, mobile, last_login_ip FROM users WHERE id = ? AND deleted_at IS NULL LIMIT 1");
        $newUserStmt->execute([$newUserId]);
        $newUser = \App\Core\Crypto::decryptRow($newUserStmt->fetch(PDO::FETCH_ASSOC) ?: null, ['mobile' => 'users.mobile'], false);
        if (!$newUser) {
            return ['recorded' => false, 'reason' => 'user_missing'];
        }

        // Anti-fraud check: prevent matching mobile or exact duplicate same-IP self abuse (unless CLI test)
        $ip = $clientIp ?? ($_SERVER['REMOTE_ADDR'] ?? '');
        $status = 'pending';
        $notes = null;

        if (!empty($newUser['mobile']) && !empty($referrer['mobile']) && $newUser['mobile'] === $referrer['mobile']) {
            $status = 'rejected';
            $notes = 'Auto-flagged: same mobile number as referrer';
        } elseif (!empty($ip) && !empty($referrer['last_login_ip']) && $ip === $referrer['last_login_ip'] && PHP_SAPI !== 'cli' && !defined('NEXHIRE_TESTING')) {
            // Count recent same-IP referrals within 24h
            $ipChk = $db->prepare("SELECT COUNT(*) FROM referrals WHERE referrer_id = ? AND ip_address = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)");
            $ipChk->execute([$referrerId, $ip]);
            if ((int)$ipChk->fetchColumn() >= 2) {
                $status = 'rejected';
                $notes = 'Auto-flagged: suspicious same-IP referral burst';
            }
        }

        try {
            $db->prepare("UPDATE users SET referred_by_user_id = ? WHERE id = ? AND referred_by_user_id IS NULL")
               ->execute([$referrerId, $newUserId]);

            $ins = $db->prepare("
                INSERT IGNORE INTO referrals
                (referrer_id, referred_user_id, referral_code, status, referrer_reward, referee_reward, ip_address, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([
                $referrerId,
                $newUserId,
                $referrer['referral_code'],
                $status,
                self::getReferrerReward(),
                self::getRefereeReward(),
                substr((string)$ip, 0, 45),
                $notes
            ]);

            if (class_exists('Session')) {
                Session::remove('pending_referral_code');
            }

            if ($status === 'pending' && self::getRewardTrigger() === 'signup') {
                self::qualifyAndRewardOnVerification($newUserId);
            }

            return ['recorded' => true, 'status' => $status, 'referrer_id' => $referrerId];
        } catch (\Throwable $e) {
            error_log('ReferralService::recordSignupReferral error: ' . $e->getMessage());
            return ['recorded' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Credit both referrer & referee once verification threshold completes (or admin approves)
     */
    public static function qualifyAndRewardOnVerification(int $referredUserId): array {
        if (!self::isEnabled() || $referredUserId <= 0) {
            return ['rewarded' => false, 'reason' => 'disabled'];
        }

        $db = getDB();
        $startedTx = false;
        if (!$db->inTransaction()) {
            $db->beginTransaction();
            $startedTx = true;
        }

        try {
            $stmt = $db->prepare("SELECT * FROM referrals WHERE referred_user_id = ? LIMIT 1 FOR UPDATE");
            $stmt->execute([$referredUserId]);
            $ref = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$ref || !in_array($ref['status'], ['pending', 'qualified'], true)) {
                if ($startedTx && nhInTransaction($db)) $db->commit();
                return ['rewarded' => false, 'reason' => 'not_eligible'];
            }

            $referrerId = (int)$ref['referrer_id'];
            $cap = self::getMaxMonthlyReferrals();
            $cntStmt = $db->prepare("
                SELECT COUNT(*) FROM referrals
                WHERE referrer_id = ? AND status = 'rewarded'
                  AND rewarded_at >= DATE_FORMAT(NOW(), '%Y-%m-01 00:00:00')
            ");
            $cntStmt->execute([$referrerId]);
            if ((int)$cntStmt->fetchColumn() >= $cap) {
                $db->prepare("UPDATE referrals SET status = 'qualified', notes = 'Monthly reward quota reached; awaiting admin review' WHERE id = ?")
                   ->execute([(int)$ref['id']]);
                if ($startedTx && nhInTransaction($db)) $db->commit();
                return ['rewarded' => false, 'reason' => 'monthly_cap'];
            }

            $referrerReward = (float)$ref['referrer_reward'] > 0 ? (float)$ref['referrer_reward'] : self::getReferrerReward();
            $refereeReward  = (float)$ref['referee_reward'] > 0 ? (float)$ref['referee_reward'] : self::getRefereeReward();

            $newRefBal = 0.0;
            $newSeekBal = 0.0;

            if ($referrerReward > 0) {
                $newRefBal = self::adjustWalletInTx($db, $referrerId, $referrerReward, 'referral_bonus', 'referral', (int)$ref['id'], 'Referral bonus for verified invitee #' . $referredUserId, null);
            }
            if ($refereeReward > 0) {
                $newSeekBal = self::adjustWalletInTx($db, $referredUserId, $refereeReward, 'signup_bonus', 'referral', (int)$ref['id'], 'Welcome referral credit bonus', null);
            }

            $db->prepare("
                UPDATE referrals
                SET status = 'rewarded', referrer_reward = ?, referee_reward = ?, rewarded_at = NOW()
                WHERE id = ?
            ")->execute([$referrerReward, $refereeReward, (int)$ref['id']]);

            if ($startedTx && nhInTransaction($db)) {
                $db->commit();
            }

            self::notifyRewardUsers($referrerId, $referrerReward, $newRefBal, $referredUserId, $refereeReward, $newSeekBal);

            return ['rewarded' => true, 'referrer_reward' => $referrerReward, 'referee_reward' => $refereeReward];
        } catch (\Throwable $e) {
            if ($startedTx && nhInTransaction($db)) {
                $db->rollBack();
            }
            error_log('ReferralService::qualifyAndRewardOnVerification error: ' . $e->getMessage());
            return ['rewarded' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Atomic wallet credit/debit inside caller's PDO transaction
     */
    private static function adjustWalletInTx(
        PDO $db,
        int $userId,
        float $delta,
        string $type,
        ?string $refType,
        ?int $refId,
        string $description,
        ?int $createdBy
    ): float {
        $db->prepare("INSERT IGNORE INTO credit_wallets (user_id, balance, lifetime_earned, lifetime_spent) VALUES (?, 0.00, 0.00, 0.00)")
           ->execute([$userId]);

        $wStmt = $db->prepare("SELECT balance, lifetime_earned, lifetime_spent FROM credit_wallets WHERE user_id = ? FOR UPDATE");
        $wStmt->execute([$userId]);
        $wallet = $wStmt->fetch(PDO::FETCH_ASSOC);

        $curBal = (float)($wallet['balance'] ?? 0.0);
        $newBal = round(max(0.0, $curBal + $delta), 2);
        $earned = (float)($wallet['lifetime_earned'] ?? 0.0) + ($delta > 0 ? $delta : 0.0);
        $spent  = (float)($wallet['lifetime_spent'] ?? 0.0) + ($delta < 0 ? abs($delta) : 0.0);

        $db->prepare("UPDATE credit_wallets SET balance = ?, lifetime_earned = ?, lifetime_spent = ?, updated_at = NOW() WHERE user_id = ?")
           ->execute([$newBal, round($earned, 2), round($spent, 2), $userId]);

        $db->prepare("
            INSERT INTO credit_transactions (user_id, type, amount, balance_after, reference_type, reference_id, description, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([$userId, $type, round($delta, 2), $newBal, $refType, $refId, mb_substr($description, 0, 255), $createdBy]);

        return $newBal;
    }

    private static function notifyRewardUsers(int $referrerId, float $refAmt, float $refBal, int $referredId, float $seekAmt, float $seekBal): void {
        try {
            $db = getDB();
            $notif = class_exists('Notification') ? new Notification() : null;
            $uStmt = $db->prepare("SELECT id, full_name, email, role FROM users WHERE id IN (?, ?)");
            $uStmt->execute([$referrerId, $referredId]);
            $usersById = [];
            foreach ($uStmt->fetchAll(PDO::FETCH_ASSOC) as $u) {
                $usersById[(int)$u['id']] = $u;
            }

            $siteName = function_exists('siteBrandName') ? siteBrandName() : (function_exists('getSetting') ? trim((string)getSetting('site_name', 'Job Portal')) : 'Job Portal');
            if ($siteName === '') $siteName = 'Job Portal';
            $curSym = function_exists('currencySymbol') ? currencySymbol() : (defined('DEFAULT_CURRENCY_SYMBOL') ? DEFAULT_CURRENCY_SYMBOL : '₹');
            $refAmtFmt = function_exists('formatCurrency') ? formatCurrency($refAmt) : ($curSym . number_format($refAmt, 2));
            $seekAmtFmt = function_exists('formatCurrency') ? formatCurrency($seekAmt) : ($curSym . number_format($seekAmt, 2));

            if ($refAmt > 0 && isset($usersById[$referrerId])) {
                $u = $usersById[$referrerId];
                $link = ($u['role'] === ROLE_RECRUITER) ? url('/recruiter/referrals') : url('/seeker/referrals');
                if ($notif) {
                    $notif->send($referrerId, 'Referral Credit Earned!', "You earned {$refAmtFmt} in {$siteName} wallet credits.", 'referral', $link, 'fa-gift');
                }
                if (class_exists('Mailer')) {
                    Mailer::sendTemplate('referral_reward', $u['email'], $u['full_name'], [
                        'user_name' => $u['full_name'],
                        'reward_amount' => number_format($refAmt, 2),
                        'reason' => 'your invited friend verified their account',
                        'new_balance' => number_format($refBal, 2),
                    ]);
                }
            }

            if ($seekAmt > 0 && isset($usersById[$referredId])) {
                $u = $usersById[$referredId];
                $link = ($u['role'] === ROLE_RECRUITER) ? url('/recruiter/referrals') : url('/seeker/referrals');
                if ($notif) {
                    $notif->send($referredId, 'Welcome Bonus Credited!', "{$seekAmtFmt} signup referral bonus added to your wallet.", 'referral', $link, 'fa-gift');
                }
            }
        } catch (\Throwable $e) {
            error_log('ReferralService notify error: ' . $e->getMessage());
        }
    }

    public static function getWalletBalance(int $userId): float {
        if ($userId <= 0) return 0.0;
        $db = getDB();
        $stmt = $db->prepare("SELECT balance FROM credit_wallets WHERE user_id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $val = $stmt->fetchColumn();
        return $val !== false ? round((float)$val, 2) : 0.0;
    }

    public static function previewCheckoutRedemption(int $userId, float $payableAmount): array {
        $payableAmount = max(0.0, round($payableAmount, 2));
        if (!self::isWalletCheckoutEnabled() || $payableAmount <= 0 || $userId <= 0) {
            return [
                'enabled' => self::isWalletCheckoutEnabled(),
                'wallet_balance' => self::getWalletBalance($userId),
                'max_usable' => 0.0,
                'remaining_payable' => $payableAmount,
            ];
        }

        $bal = self::getWalletBalance($userId);
        $maxPct = self::getMaxCheckoutDiscountPct();
        $capByPct = round($payableAmount * ($maxPct / 100), 2);
        $usable = min($bal, $payableAmount, $capByPct);

        return [
            'enabled' => true,
            'wallet_balance' => $bal,
            'max_usable' => round($usable, 2),
            'remaining_payable' => max(0.0, round($payableAmount - $usable, 2)),
        ];
    }

    /**
     * Atomically deduct wallet credits during checkout inside transaction
     */
    public static function redeemForCheckout(int $userId, float $orderAmount, string $txType, string $refType, int $refId, string $description): array {
        if (!self::isWalletCheckoutEnabled() || $orderAmount <= 0 || $userId <= 0) {
            return ['credits_used' => 0.0, 'remaining_payable' => max(0.0, round($orderAmount, 2))];
        }

        $db = getDB();
        $startedTx = false;
        if (!$db->inTransaction()) {
            $db->beginTransaction();
            $startedTx = true;
        }

        try {
            $db->prepare("INSERT IGNORE INTO credit_wallets (user_id, balance, lifetime_earned, lifetime_spent) VALUES (?, 0.00, 0.00, 0.00)")
               ->execute([$userId]);
            $wStmt = $db->prepare("SELECT balance FROM credit_wallets WHERE user_id = ? FOR UPDATE");
            $wStmt->execute([$userId]);
            $bal = (float)$wStmt->fetchColumn();

            $maxPct = self::getMaxCheckoutDiscountPct();
            $capByPct = round($orderAmount * ($maxPct / 100), 2);
            $usable = round(min($bal, $orderAmount, $capByPct), 2);

            if ($usable > 0) {
                self::adjustWalletInTx($db, $userId, -$usable, $txType, $refType, $refId, $description, $userId);
            }

            if ($startedTx && nhInTransaction($db)) {
                $db->commit();
            }

            return [
                'credits_used' => $usable,
                'remaining_payable' => max(0.0, round($orderAmount - $usable, 2)),
            ];
        } catch (\Throwable $e) {
            if ($startedTx && nhInTransaction($db)) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public static function getWalletSummary(int $userId): array {
        $db = getDB();
        $code = self::ensureUserReferralCode($userId);

        $wStmt = $db->prepare("SELECT balance, lifetime_earned, lifetime_spent FROM credit_wallets WHERE user_id = ? LIMIT 1");
        $wStmt->execute([$userId]);
        $wallet = $wStmt->fetch(PDO::FETCH_ASSOC) ?: ['balance' => 0.00, 'lifetime_earned' => 0.00, 'lifetime_spent' => 0.00];

        $refStmt = $db->prepare("
            SELECT r.*, u.full_name as referred_name, u.role as referred_role, u.status as user_status, u.created_at as joined_at
            FROM referrals r
            JOIN users u ON u.id = r.referred_user_id
            WHERE r.referrer_id = ?
            ORDER BY r.id DESC LIMIT 50
        ");
        $refStmt->execute([$userId]);
        $referrals = $refStmt->fetchAll(PDO::FETCH_ASSOC);

        $txStmt = $db->prepare("
            SELECT id, user_id, type, amount, balance_after, reference_type, reference_id, description, created_by, created_at FROM credit_transactions
            WHERE user_id = ?
            ORDER BY id DESC LIMIT 50
        ");
        $txStmt->execute([$userId]);
        $transactions = $txStmt->fetchAll(PDO::FETCH_ASSOC);

        $rewardedCount = 0;
        $pendingCount = 0;
        foreach ($referrals as $r) {
            if ($r['status'] === 'rewarded') $rewardedCount++;
            elseif (in_array($r['status'], ['pending', 'qualified'], true)) $pendingCount++;
        }

        return [
            'referral_code'   => $code,
            'share_url'       => (function_exists('url') ? url('/register?ref=' . urlencode($code)) : ('/register?ref=' . urlencode($code))),
            'balance'         => (float)$wallet['balance'],
            'lifetime_earned' => (float)$wallet['lifetime_earned'],
            'lifetime_spent'  => (float)$wallet['lifetime_spent'],
            'rewarded_count'  => $rewardedCount,
            'pending_count'   => $pendingCount,
            'referrals'       => $referrals,
            'transactions'    => $transactions,
        ];
    }

    public static function adminAdjustWallet(int $userId, float $delta, string $reason, int $adminId): array {
        if ($userId <= 0 || abs($delta) < 0.01) {
            return ['success' => false, 'error' => 'Invalid user or credit amount.'];
        }
        $db = getDB();
        $db->beginTransaction();
        try {
            $newBal = self::adjustWalletInTx($db, $userId, $delta, 'admin_adjustment', 'admin', $adminId, $reason ?: 'Admin wallet adjustment', $adminId);
            $db->commit();
            return ['success' => true, 'new_balance' => $newBal];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public static function adminModerateReferral(int $referralId, string $decision, int $adminId): array {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM referrals WHERE id = ? LIMIT 1");
        $stmt->execute([$referralId]);
        $ref = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$ref) {
            return ['success' => false, 'error' => 'Referral record not found.'];
        }

        if ($decision === 'reject') {
            if ($ref['status'] === 'rewarded') {
                return ['success' => false, 'error' => 'Cannot reject an already rewarded referral; adjust wallet manually if needed.'];
            }
            $db->prepare("UPDATE referrals SET status = 'rejected', notes = CONCAT(COALESCE(notes, ''), ' [Rejected by admin #', ?, ']') WHERE id = ?")
               ->execute([$adminId, $referralId]);
            return ['success' => true, 'message' => 'Referral marked as rejected.'];
        }

        if ($decision === 'approve') {
            if ($ref['status'] === 'rewarded') {
                return ['success' => true, 'message' => 'Already rewarded.'];
            }
            // Temporarily elevate status to qualified and grant credits bypassing monthly limit
            $db->beginTransaction();
            try {
                $db->prepare("UPDATE referrals SET status = 'qualified' WHERE id = ?")->execute([$referralId]);
                $referrerReward = (float)$ref['referrer_reward'] > 0 ? (float)$ref['referrer_reward'] : self::getReferrerReward();
                $refereeReward  = (float)$ref['referee_reward'] > 0 ? (float)$ref['referee_reward'] : self::getRefereeReward();
                $newRefBal = $referrerReward > 0 ? self::adjustWalletInTx($db, (int)$ref['referrer_id'], $referrerReward, 'referral_bonus', 'referral', $referralId, 'Admin approved referral reward #' . $referralId, $adminId) : 0.0;
                $newSeekBal = $refereeReward > 0 ? self::adjustWalletInTx($db, (int)$ref['referred_user_id'], $refereeReward, 'signup_bonus', 'referral', $referralId, 'Admin approved referral welcome bonus #' . $referralId, $adminId) : 0.0;
                $db->prepare("UPDATE referrals SET status = 'rewarded', rewarded_at = NOW(), notes = CONCAT(COALESCE(notes, ''), ' [Approved by admin #', ?, ']') WHERE id = ?")
                   ->execute([$adminId, $referralId]);
                $db->commit();
                self::notifyRewardUsers((int)$ref['referrer_id'], $referrerReward, $newRefBal, (int)$ref['referred_user_id'], $refereeReward, $newSeekBal);
                return ['success' => true, 'message' => 'Referral approved and credits issued.'];
            } catch (\Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                return ['success' => false, 'error' => $e->getMessage()];
            }
        }

        return ['success' => false, 'error' => 'Invalid moderation decision.'];
    }
}
