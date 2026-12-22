<?php
/**
 * NexHire - Subscription Service
 * Domain service managing employer subscription plans, quotas, feature access,
 * trial activation, and subscription status lifecycle.
 */
class SubscriptionService {

    protected ?PDO $db = null;

    public function __construct(?PDO $db = null) {
        $this->db = $db;
    }

    /**
     * Get or lazy-load database connection
     */
    protected function getDb(): PDO {
        if ($this->db === null) {
            $this->db = getDB();
        }
        return $this->db;
    }

    /**
     * Get active quota metrics for a recruiter
     */
    public function getQuota(int $userId): array {
        return RecruiterSubscriptionService::getSubscriptionQuota($userId);
    }

    /**
     * Check if recruiter can post a new job
     */
    public function canPostJob(int $userId): bool {
        $quota = $this->getQuota($userId);
        if ($quota['is_jobs_unlimited']) {
            return true;
        }
        return ($quota['remaining_jobs'] ?? 0) > 0;
    }

    /**
     * Check if recruiter can view candidate resumes / contact details
     */
    public function canViewResume(int $userId): bool {
        $quota = $this->getQuota($userId);
        if ($quota['is_resumes_unlimited']) {
            return true;
        }
        return ($quota['remaining_resumes'] ?? 0) > 0;
    }

    /**
     * Check if user has claimed a free trial
     */
    public function hasClaimedTrial(int $userId): bool {
        return RecruiterSubscriptionService::hasClaimedTrial($userId);
    }

    /**
     * Activate a subscription plan for a user
     */
    public function activatePlan(int $userId, int $planId, int $paymentId, bool $isTrial = false): int {
        $db = $this->getDb();
        $planStmt = $db->prepare("SELECT * FROM subscription_plans WHERE id = :id LIMIT 1");
        $planStmt->execute(['id' => $planId]);
        $plan = $planStmt->fetch(PDO::FETCH_ASSOC);

        if (!$plan) {
            throw new \InvalidArgumentException("Subscription plan not found: {$planId}");
        }

        if (!class_exists('PaymentService') && file_exists(__DIR__ . '/PaymentService.php')) {
            require_once __DIR__ . '/PaymentService.php';
        }
        $act = PaymentService::activateSubscriptionPeriodInTx($db, $userId, $plan, $paymentId, $isTrial);
        return (int)$act['subscription_id'];
    }

    /**
     * Get all active public plans
     */
    public function getActivePlans(): array {
        $db = $this->getDb();
        $stmt = $db->query("SELECT id, name, slug, description, price, duration_days, job_post_limit, resume_view_limit, featured_jobs, urgent_jobs, max_team_seats, features, is_popular, is_active, sort_order, plan_name FROM subscription_plans WHERE is_active = 1 AND deleted_at IS NULL ORDER BY price ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Increment resume view count for active subscription
     */
    public function recordResumeView(int $userId): void {
        $db = $this->getDb();
        $stmt = $db->prepare("
            UPDATE user_subscriptions 
            SET resumes_viewed = resumes_viewed + 1 
            WHERE user_id = :uid AND status = 'active' AND ends_at > NOW()
            ORDER BY id DESC LIMIT 1
        ");
        $stmt->execute(['uid' => $userId]);
    }

    /**
     * Synchronize and expire overdue subscriptions for a user
     */
    public function syncExpiredSubscriptions(int $userId): int {
        return RecruiterSubscriptionService::syncExpiredSubscriptions($userId);
    }

    /**
     * Platform-wide sweep for expired subscriptions
     */
    public function syncAllExpiredSubscriptions(): int {
        return RecruiterSubscriptionService::syncAllExpiredSubscriptions();
    }

    /**
     * Validate and calculate coupon discount
     */
    public function calculateCouponDiscount(string $couponCode, float $baseAmount, ?int $userId = null): array {
        return RecruiterSubscriptionService::calculateCouponDiscount($couponCode, $baseAmount, $userId);
    }

    /**
     * Enrich subscriptions list with presentation-ready metadata (expiration state, badge classes, formatted dates).
     */
    public static function enrichSubscriptions(array $subs): array {
        $now = time();
        $enriched = [];

        foreach ($subs as $sub) {
            $endsAtTimestamp = !empty($sub['ends_at']) ? strtotime($sub['ends_at']) : 0;
            $isExpired = $endsAtTimestamp < $now;
            $status = $sub['status'] ?? 'inactive';
            $statusClass = ($status === 'active' && !$isExpired) ? 'success' : 'expired';
            $displayStatus = ($status === 'active' && !$isExpired) ? 'Active' : ($isExpired ? 'Expired' : ucfirst($status));

            $sub['is_expired'] = $isExpired;
            $sub['status_class'] = $statusClass;
            $sub['display_status'] = $displayStatus;
            $sub['user_initials'] = getInitials($sub['full_name'] ?? 'User');
            $sub['formatted_starts_at'] = !empty($sub['starts_at']) ? (function_exists('formatDate') ? formatDate((string)$sub['starts_at']) : date('M j, Y', strtotime($sub['starts_at']))) : '—';
            $sub['formatted_ends_at'] = !empty($sub['ends_at']) ? (function_exists('formatDate') ? formatDate((string)$sub['ends_at']) : date('M j, Y', strtotime($sub['ends_at']))) : '—';
            $sub['formatted_price'] = function_exists('formatCurrency') ? formatCurrency((float)($sub['price'] ?? 0)) : ('₹' . number_format((float)($sub['price'] ?? 0), 2));
            $enriched[] = $sub;
        }

        return $enriched;
    }

    /**
     * Pre-calculates revenue percentage distributions per subscription plan.
     */
    public static function enrichPlanRevenue(array $planRevenue, float $totalRevenue): array {
        $enriched = [];
        foreach ($planRevenue as $pr) {
            $total = (float)($pr['total'] ?? 0);
            $pct = $totalRevenue > 0 ? min(100, round(($total / $totalRevenue) * 100)) : 0;
            $pr['percentage'] = $pct;
            $pr['formatted_total'] = function_exists('formatCurrency') ? formatCurrency($total) : ('₹' . number_format($total, 2));
            $enriched[] = $pr;
        }
        return $enriched;
    }

    /**
     * Enriches coupons with expiration status and display labels.
     */
    public static function enrichCoupons(array $coupons): array {
        $now = time();
        $enriched = [];

        foreach ($coupons as $c) {
            $expiresAtTimestamp = !empty($c['expires_at']) ? strtotime($c['expires_at']) : 0;
            $isExpired = $expiresAtTimestamp > 0 && $expiresAtTimestamp < $now;
            $isActive = !empty($c['is_active']);

            $displayStatus = $isActive && !$isExpired ? 'Active' : ($isExpired ? 'Expired' : 'Inactive');
            $badgeClass = $isActive && !$isExpired ? 'success' : 'expired';

            $c['is_expired'] = $isExpired;
            $c['display_status'] = $displayStatus;
            $c['badge_class'] = $badgeClass;
            $c['formatted_expires_at'] = $expiresAtTimestamp > 0 ? date('M j, Y', $expiresAtTimestamp) : 'Never';
            $enriched[] = $c;
        }

        return $enriched;
    }
}

if (!class_exists('App\\Services\\SubscriptionService', false)) {
    class_alias('SubscriptionService', 'App\\Services\\SubscriptionService');
}
