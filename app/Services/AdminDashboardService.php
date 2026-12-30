<?php

namespace App\Services;

use Cache;
use PDO;
use User;

/**
 * Admin Dashboard Metrics & Telemetry Service.
 * Encapsulates cached growth, job, user, application, billing, and health queries.
 */
class AdminDashboardService {

    /**
     * Gather all summary datasets required by the Admin Dashboard view.
     *
     * @param array<string, mixed> $scope
     * @return array<string, mixed>
     */
    public static function getDashboardOverview(array $scope = []): array {
        $userModel = new User();
        $db = getDB();

        // 1. User growth monthly stats (Job Seekers vs Recruiters) for past 6 months (Cached 60s)
        $growthStats = Cache::remember('admin_growth_stats', 60, static function () use ($db): array {
            return $db->query("
                SELECT DATE_FORMAT(created_at, '%b %Y') as month_label,
                       COALESCE(SUM(CASE WHEN role = 'jobseeker' THEN 1 ELSE 0 END), 0) as seekers,
                       COALESCE(SUM(CASE WHEN role = 'recruiter' THEN 1 ELSE 0 END), 0) as recruiters
                FROM users
                WHERE status != 'deleted' AND created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
                GROUP BY DATE_FORMAT(created_at, '%Y-%m'), month_label
                ORDER BY MIN(created_at) ASC
            ")->fetchAll();
        });

        // 2. Job distribution status stats (scoped if company-restricted, otherwise cached 60s; A15-BUG-05)
        if (!empty($scope['company_id'])) {
            $jobStatusStmt = $db->prepare("SELECT status, COUNT(*) as cnt FROM jobs WHERE company_id = :scope_comp AND deleted_at IS NULL GROUP BY status");
            $jobStatusStmt->execute(['scope_comp' => $scope['company_id']]);
            $jobStatusStats = $jobStatusStmt->fetchAll();
        } else {
            $jobStatusStats = Cache::remember('admin_job_status_stats', 60, static function () use ($db): array {
                return $db->query("SELECT status, COUNT(*) as cnt FROM jobs WHERE deleted_at IS NULL GROUP BY status")->fetchAll();
            });
        }

        $totalJobs = 0;
        $activeJobs = 0;
        $pendingJobs = 0;
        foreach ($jobStatusStats as $js) {
            $cnt = (int)$js['cnt'];
            $totalJobs += $cnt;
            if ($js['status'] === 'active') {
                $activeJobs = $cnt;
            } elseif ($js['status'] === 'pending_review') {
                // A15-BUG-06: Match /admin/jobs?status=pending_review filter link
                $pendingJobs += $cnt;
            }
        }

        // 3. User counts in single aggregate query (Cached 60s)
        $userAgg = Cache::remember('admin_user_agg_counts', 60, static function () use ($db): array {
            return $db->query("
                SELECT 
                    COUNT(*) as total_users,
                    COALESCE(SUM(CASE WHEN role = 'jobseeker' THEN 1 ELSE 0 END), 0) as total_seekers,
                    COALESCE(SUM(CASE WHEN role = 'recruiter' THEN 1 ELSE 0 END), 0) as total_recruiters
                FROM users WHERE status != 'deleted'
            ")->fetch(PDO::FETCH_ASSOC) ?: [];
        });

        // 4. Recent activity logs (last 5) — cached 30s
        $recentActivity = Cache::remember('admin_recent_activity', 30, static function () use ($db): array {
            return $db->query("
                SELECT al.id, al.user_id, al.action, al.description, al.created_at, u.full_name 
                FROM activity_log al 
                LEFT JOIN users u ON al.user_id = u.id 
                ORDER BY al.id DESC 
                LIMIT 5
            ")->fetchAll();
        });

        // 5. Total applications count (scoped if company-restricted, otherwise cached 60s)
        if (!empty($scope['company_id'])) {
            $appStmt = $db->prepare("SELECT COUNT(ja.id) FROM job_applications ja JOIN jobs j ON ja.job_id = j.id WHERE j.company_id = ? AND ja.deleted_at IS NULL AND j.deleted_at IS NULL");
            $appStmt->execute([$scope['company_id']]);
            $totalApps = (int)$appStmt->fetchColumn();
        } else {
            $totalApps = (int)Cache::remember('admin_total_applications_count', 60, static function () use ($db): int {
                return (int)$db->query("SELECT COUNT(*) FROM job_applications WHERE deleted_at IS NULL")->fetchColumn();
            });
        }

        // 6. Comprehensive metrics for admin quick controls and cards (Cached 60s)
        $metrics = Cache::remember('admin_dashboard_metrics', 60, static function () use ($db): array {
            return [
                'grossRevenue'   => (float)$db->query("SELECT COALESCE(SUM(amount), 0.00) FROM payments WHERE status IN ('paid', 'success', 'refunded', 'refund_pending', 'refund_failed')")->fetchColumn(),
                'totalHires'     => (int)$db->query("SELECT COUNT(*) FROM hiring_records WHERE status IN ('hired', 'joined')")->fetchColumn(),
                'openFraudCount' => (int)$db->query("SELECT COUNT(*) FROM fraud_reports WHERE status = 'open'")->fetchColumn(),
                'pendingKycCount'=> (int)$db->query("SELECT COUNT(*) FROM companies WHERE is_verified = 0 AND deleted_at IS NULL")->fetchColumn(),
            ];
        });

        $lastRemoteBackup = null;
        if (class_exists('App\\Services\\RemoteBackupStorageService')) {
            $lastRemoteBackup = \App\Services\RemoteBackupStorageService::getLastSuccessfulUpload();
        }
        $systemHealth = AdminHealthService::getHealthReport($db);

        return [
            'pageTitle'        => 'Admin Dashboard',
            'totalUsers'       => (int)($userAgg['total_users'] ?? 0),
            'totalSeekers'     => (int)($userAgg['total_seekers'] ?? 0),
            'totalRecruiters'  => (int)($userAgg['total_recruiters'] ?? 0),
            'totalJobs'        => $totalJobs,
            'activeJobs'       => $activeJobs,
            'pendingJobs'      => $pendingJobs,
            'recentUsers'      => $userModel->recentRegistrations(10),
            'totalApps'        => $totalApps,
            'growthStats'      => $growthStats,
            'jobStatusStats'   => $jobStatusStats,
            'recentActivity'   => $recentActivity,
            'grossRevenue'     => $metrics['grossRevenue'],
            'totalHires'       => $metrics['totalHires'],
            'openFraudCount'   => $metrics['openFraudCount'],
            'pendingKycCount'  => $metrics['pendingKycCount'],
            'lastRemoteBackup' => $lastRemoteBackup,
            'systemHealth'     => $systemHealth,
        ];
    }
}
