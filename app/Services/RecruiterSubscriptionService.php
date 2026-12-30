<?php
/**
 * Dedicated RecruiterSubscriptionService
 * Encapsulates subscription calculation, posting quota determination,
 * trial eligibility, and coupon discount validation.
 */
class RecruiterSubscriptionService {

    /**
     * Sweep and expire subscriptions that have passed their ends_at date for a single user
     */
    public static function syncExpiredSubscriptions(int $userId): int {
        $db = getDB();
        $stmt = $db->prepare("UPDATE user_subscriptions SET status = 'expired' WHERE user_id = :uid AND status = 'active' AND ends_at <= NOW()");
        $stmt->execute(['uid' => $userId]);
        return $stmt->rowCount();
    }

    /**
     * Platform-wide sweep: expire all subscriptions that have passed their ends_at date
     */
    public static function syncAllExpiredSubscriptions(): int {
        $db = getDB();
        $stmt = $db->prepare("UPDATE user_subscriptions SET status = 'expired' WHERE status = 'active' AND ends_at <= NOW()");
        $stmt->execute();
        return $stmt->rowCount();
    }

    /**
     * Unified Subscription & Quota Calculator
     * Accurately determines active plan, quota used within active subscription period,
     * remaining quota, and limits for both jobs and resumes.
     */
    public static function getSubscriptionQuota(int $userId): array {
        $db = getDB();
        self::syncExpiredSubscriptions($userId);
        $subStmt = $db->prepare("
            SELECT s.*, 
                   COALESCE(s.plan_name, p.name) as live_plan_name, 
                   COALESCE(s.plan_price, p.price) as live_price, 
                   COALESCE(s.job_post_limit, p.job_post_limit) as live_job_limit, 
                   COALESCE(s.resume_view_limit, p.resume_view_limit) as live_resume_limit, 
                   p.duration_days as live_duration, 
                   p.features as live_features, 
                   p.description as live_description
            FROM user_subscriptions s 
            LEFT JOIN subscription_plans p ON s.plan_id = p.id 
            WHERE s.user_id = :uid AND s.status = 'active' AND s.ends_at > NOW() 
            LIMIT 1
        ");
        $subStmt->execute(['uid' => $userId]);
        $sub = $subStmt->fetch();

        $sharedCompanyId = (class_exists('TeamAccessService') && TeamAccessService::isEnabled())
            ? TeamAccessService::getAccessibleCompanyId($userId)
            : 0;

        if (!$sub && $sharedCompanyId > 0) {
            $teamSubStmt = $db->prepare("
                SELECT s.*, 
                       COALESCE(s.plan_name, p.name) as live_plan_name, 
                       COALESCE(s.plan_price, p.price) as live_price, 
                       COALESCE(s.job_post_limit, p.job_post_limit) as live_job_limit, 
                       COALESCE(s.resume_view_limit, p.resume_view_limit) as live_resume_limit, 
                       p.duration_days as live_duration, 
                       p.features as live_features, 
                       p.description as live_description
                FROM user_subscriptions s 
                LEFT JOIN recruiter_profiles rp ON rp.user_id = s.user_id
                LEFT JOIN company_team_members ctm ON ctm.user_id = s.user_id AND ctm.status = 'active'
                LEFT JOIN subscription_plans p ON s.plan_id = p.id 
                WHERE (rp.company_id = :cid_rp OR ctm.company_id = :cid_ctm)
                  AND s.status = 'active' AND s.ends_at > NOW() 
                ORDER BY s.ends_at DESC
                LIMIT 1
            ");
            $teamSubStmt->execute(['cid_rp' => $sharedCompanyId, 'cid_ctm' => $sharedCompanyId]);
            $sub = $teamSubStmt->fetch();
        }

        if ($sub) {
            $planLimit = ($sub['live_job_limit'] === null) ? null : (int)$sub['live_job_limit'];
            $limitResumes = ($sub['live_resume_limit'] === null) ? null : (int)$sub['live_resume_limit'];
            $planPrice = (float)($sub['live_price'] ?? 0);
            $planName = $sub['live_plan_name'] ?: 'Purchased Plan';
            $durationDays = (int)($sub['live_duration'] ?? 30);

            $subOwnerId = (int)($sub['user_id'] ?? $userId);
            if ($sharedCompanyId > 0) {
                $countStmt = $db->prepare("SELECT COUNT(*) as c FROM jobs WHERE (recruiter_id = :uid OR company_id = :cid) AND deleted_at IS NULL AND status NOT IN ('draft', 'rejected', 'removed') AND created_at > :starts_at");
                $countStmt->execute(['uid' => $subOwnerId, 'cid' => $sharedCompanyId, 'starts_at' => $sub['starts_at']]);
            } else {
                $countStmt = $db->prepare("SELECT COUNT(*) as c FROM jobs WHERE recruiter_id = :uid AND deleted_at IS NULL AND status NOT IN ('draft', 'rejected', 'removed') AND created_at > :starts_at");
                $countStmt->execute(['uid' => $subOwnerId, 'starts_at' => $sub['starts_at']]);
            }
            $usedJobs = (int)$countStmt->fetch()['c'];
            $usedResumes = (int)($sub['resumes_viewed'] ?? 0);
            
            $sub['price'] = $planPrice;
            $sub['name'] = $planName;

            return [
                'has_active_sub' => true,
                'sub' => $sub,
                'plan_name' => $planName,
                'price' => $planPrice,
                'duration_days' => $durationDays,
                'starts_at' => $sub['starts_at'],
                'ends_at' => $sub['ends_at'],
                'auto_renew' => (int)($sub['auto_renew'] ?? 0),
                'is_trial' => (int)($sub['is_trial'] ?? 0),
                'used_jobs' => $usedJobs,
                'limit_jobs' => $planLimit,
                'remaining_jobs' => ($planLimit === null) ? null : max(0, $planLimit - $usedJobs),
                'is_jobs_unlimited' => ($planLimit === null),
                'used_resumes' => $usedResumes,
                'limit_resumes' => $limitResumes,
                'remaining_resumes' => ($limitResumes === null) ? null : max(0, $limitResumes - $usedResumes),
                'is_resumes_unlimited' => ($limitResumes === null),
                'features' => json_decode($sub['live_features'] ?? '[]', true) ?: []
            ];
        }

        // Free tier (No active paid subscription)
        $freePlanStmt = $db->query("SELECT * FROM subscription_plans WHERE price = 0 AND is_active = 1 AND deleted_at IS NULL LIMIT 1");
        $freePlan = $freePlanStmt->fetch();
        $planLimit = $freePlan ? (($freePlan['job_post_limit'] === null) ? null : (int)$freePlan['job_post_limit']) : 3;
        if ($sharedCompanyId > 0) {
            $countStmt = $db->prepare("SELECT COUNT(*) as c FROM jobs WHERE (recruiter_id = :uid OR company_id = :cid) AND status IN ('active', 'published')");
            $countStmt->execute(['uid' => $userId, 'cid' => $sharedCompanyId]);
        } else {
            $countStmt = $db->prepare("SELECT COUNT(*) as c FROM jobs WHERE recruiter_id = :uid AND status IN ('active', 'published')");
            $countStmt->execute(['uid' => $userId]);
        }
        $usedJobs = (int)$countStmt->fetch()['c'];
        $limitResumes = $freePlan ? (int)($freePlan['resume_view_limit'] ?? 0) : 0;

        return [
            'has_active_sub' => false,
            'sub' => null,
            'plan_name' => $freePlan ? $freePlan['name'] : 'Free Starter',
            'price' => 0.00,
            'duration_days' => 30,
            'starts_at' => null,
            'ends_at' => null,
            'auto_renew' => 0,
            'is_trial' => 0,
            'used_jobs' => $usedJobs,
            'limit_jobs' => $planLimit,
            'remaining_jobs' => ($planLimit === null) ? null : max(0, $planLimit - $usedJobs),
            'is_jobs_unlimited' => false,
            'used_resumes' => 0,
            'limit_resumes' => $limitResumes,
            'remaining_resumes' => $limitResumes,
            'is_resumes_unlimited' => false,
            'features' => $freePlan ? (json_decode($freePlan['features'] ?? '[]', true) ?: []) : []
        ];
    }

    /**
     * Check if user has already claimed a trial
     */
    public static function hasClaimedTrial(int $userId): bool {
        $db = getDB();
        $stmt = $db->prepare("SELECT COUNT(*) as c FROM user_subscriptions WHERE user_id = :uid AND is_trial = 1");
        $stmt->execute(['uid' => $userId]);
        return (int)$stmt->fetch()['c'] > 0;
    }

    /**
     * Validate and calculate coupon discount with comprehensive security checks
     */
    public static function calculateCouponDiscount(string $couponCode, float $baseAmount, ?int $userId = null): array {
        $code = strtoupper(trim($couponCode));
        if (empty($code)) {
            return ['valid' => false, 'error' => 'Coupon code is required.'];
        }

        // Malformed format validation: 3-50 characters, alphanumeric, underscores, hyphens only
        if (!preg_match('/^[A-Z0-9_-]{3,50}$/', $code)) {
            return ['valid' => false, 'error' => 'Malformed coupon code format.'];
        }

        $db = getDB();
        $stmt = $db->prepare("
            SELECT * FROM coupons 
            WHERE code = :code 
            LIMIT 1
        ");
        $stmt->execute(['code' => $code]);
        $coupon = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$coupon || !(int)($coupon['is_active'] ?? 0)) {
            return ['valid' => false, 'error' => 'Invalid or inactive coupon code.'];
        }

        // Future coupon check
        if (!empty($coupon['starts_at']) && strtotime($coupon['starts_at']) > time()) {
            return ['valid' => false, 'error' => 'This coupon is not yet active.'];
        }

        // Expired coupon check
        if (!empty($coupon['expires_at']) && strtotime($coupon['expires_at']) <= time()) {
            return ['valid' => false, 'error' => 'This coupon has expired.'];
        }

        // Global usage limit
        if ($coupon['max_uses'] !== null && (int)$coupon['used_count'] >= (int)$coupon['max_uses']) {
            return ['valid' => false, 'error' => 'This coupon has reached its maximum usage limit.'];
        }

        // User-specific coupon restriction
        if (!empty($coupon['user_id'])) {
            if ($userId === null || (int)$coupon['user_id'] !== (int)$userId) {
                return ['valid' => false, 'error' => 'This coupon is not valid for your account.'];
            }
        }

        // Per-user duplicate redemption limit
        if ($userId !== null) {
            $maxPerUser = isset($coupon['max_uses_per_user']) ? (int)$coupon['max_uses_per_user'] : 1;
            $userChkStmt = $db->prepare("
                SELECT COUNT(*) FROM payments 
                WHERE user_id = :uid AND coupon_code = :code AND status IN ('paid', 'success')
            ");
            $userChkStmt->execute(['uid' => $userId, 'code' => $code]);
            $userRedemptions = (int)$userChkStmt->fetchColumn();

            if ($userRedemptions >= $maxPerUser) {
                return ['valid' => false, 'error' => 'You have already redeemed this coupon code.'];
            }
        }

        // Discount percentage bounds: strictly between 0.01 and 100.00
        $discountPercent = (float)($coupon['discount_percent'] ?? 0);
        if ($discountPercent <= 0.0) {
            return ['valid' => false, 'error' => 'Coupon provides zero or invalid discount.'];
        }
        if ($discountPercent > 100.0) {
            return ['valid' => false, 'error' => 'Coupon discount cannot exceed 100%.'];
        }

        $baseAmount = max(0.00, round($baseAmount, 2));
        $discount = round(($baseAmount * $discountPercent) / 100, 2);
        $finalAmount = max(0.00, round($baseAmount - $discount, 2));

        return [
            'valid' => true,
            'coupon' => $coupon,
            'code' => $code,
            'discount_amount' => $discount,
            'final_amount' => $finalAmount,
            'discount_percent' => $discountPercent
        ];
    }
}
