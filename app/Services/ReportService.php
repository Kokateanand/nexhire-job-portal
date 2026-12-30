<?php
namespace App\Services;

use PDO;
use Exception;
use Cache;
use TeamAccessService;

/**
 * NexHire - Comprehensive Report & Analytics Service
 * 
 * Provides centralized reporting logic for both Platform Admin and Employers/Recruiters.
 * Enforces strict role-based and ownership-based data isolation:
 * - Admin has full platform visibility with multi-faceted filtering.
 * - Recruiters strictly see only their own jobs, applications, candidate history, and activity.
 * 
 * Domains covered:
 * 1. Users Report (Admin only)
 * 2. Jobs Report (Admin & Recruiter)
 * 3. Recruiters Report (Admin & Recruiter)
 * 4. Applications Report (Admin & Recruiter)
 * 5. Activity Report (Admin & Recruiter)
 * 6. Summary Dashboard (Admin & Recruiter, 7/30/90 days trend & period comparison)
 */
class ReportService {

    private static function resolveAccessibleCompanyId(int $userId, string $role): int {
        if ($role !== 'recruiter' || $userId <= 0) {
            return 0;
        }
        if (!class_exists('TeamAccessService') && file_exists(__DIR__ . '/TeamAccessService.php')) {
            require_once __DIR__ . '/TeamAccessService.php';
        }
        return (class_exists('TeamAccessService') && TeamAccessService::isEnabled())
            ? TeamAccessService::getAccessibleCompanyId($userId)
            : 0;
    }

    /**
     * Parse date range and compute equivalent previous period for comparison.
     *
     * @param array $filters
     * @param int $defaultDays
     * @return array{date_from: string, date_to: string, cur_start: string, cur_end: string, prev_start: string, prev_end: string, days: int}
     */
    public static function parseDatePeriods(array $filters, int $defaultDays = 30): array {
        $now = time();
        $dateTo = !empty($filters['date_to']) ? trim((string)$filters['date_to']) : date('Y-m-d', $now);
        $dateFrom = !empty($filters['date_from']) ? trim((string)$filters['date_from']) : date('Y-m-d', strtotime("-{$defaultDays} days", $now));

        // Normalize inverted date range
        if ($dateFrom > $dateTo) {
            $tmp = $dateFrom;
            $dateFrom = $dateTo;
            $dateTo = $tmp;
        }

        $curStart = $dateFrom . ' 00:00:00';
        $curEnd = $dateTo . ' 23:59:59';

        $curStartTime = strtotime($curStart);
        $curEndTime = strtotime($curEnd);
        $durationSeconds = max(86400, $curEndTime - $curStartTime + 1);
        $days = (int) round($durationSeconds / 86400);

        $prevEndTime = $curStartTime - 1;
        $prevStartTime = $prevEndTime - $durationSeconds + 1;

        $prevStart = date('Y-m-d H:i:s', $prevStartTime);
        $prevEnd = date('Y-m-d H:i:s', $prevEndTime);

        return [
            'date_from'  => $dateFrom,
            'date_to'    => $dateTo,
            'cur_start'  => $curStart,
            'cur_end'    => $curEnd,
            'prev_start' => $prevStart,
            'prev_end'   => $prevEnd,
            'days'       => $days
        ];
    }

    /**
     * Calculate percentage delta between current and previous periods.
     */
    public static function calculateDelta(float|int $current, float|int $previous): array {
        $current = (float)$current;
        $previous = (float)$previous;

        if ($previous == 0.0) {
            $pct = $current > 0 ? 100.0 : 0.0;
        } else {
            $pct = round((($current - $previous) / $previous) * 100, 1);
        }

        return [
            'current'    => $current,
            'previous'   => $previous,
            'diff'       => $current - $previous,
            'percentage' => $pct,
            'direction'  => $pct > 0 ? 'up' : ($pct < 0 ? 'down' : 'flat')
        ];
    }

    // =========================================================================
    // 1. USERS REPORT (Admin only)
    // =========================================================================

    public static function getUsersReport(array $filters, string $role = 'admin', int $userId = 0): array {
        if ($role !== 'admin') {
            throw new Exception("Unauthorized: Users report is reserved for Platform Administrators.");
        }

        $db = getDB();
        $periods = self::parseDatePeriods($filters);

        $where = ["u.created_at >= :dfrom", "u.created_at <= :dto"];
        $params = [
            'dfrom' => $periods['cur_start'],
            'dto'   => $periods['cur_end'],
        ];

        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $where[] = "u.status = :status";
            $params['status'] = $filters['status'];
        }
        if (!empty($filters['user_role']) && $filters['user_role'] !== 'all') {
            $where[] = "u.role = :user_role";
            $params['user_role'] = $filters['user_role'];
        }
        if (!empty($filters['q'])) {
            $rawQ = trim($filters['q']);
            $qVal = '%' . $rawQ . '%';
            $qDigits = preg_replace('/\D/', '', $rawQ);
            $mobHash = strlen($qDigits) >= 10 ? \App\Core\Crypto::blindIndex($rawQ, 'users.mobile', true) : null;
            if ($mobHash !== null) {
                $where[] = "(u.full_name LIKE :q1 OR u.email LIKE :q2 OR u.mobile_hash = :q_mhash OR (u.mobile_hash IS NULL AND u.mobile LIKE :q3))";
                $params['q_mhash'] = $mobHash;
            } else {
                $where[] = "(u.full_name LIKE :q1 OR u.email LIKE :q2 OR (u.mobile_hash IS NULL AND u.mobile LIKE :q3))";
            }
            $params['q1'] = $qVal;
            $params['q2'] = $qVal;
            $params['q3'] = $qVal;
        }
        $where[] = "u.deleted_at IS NULL";

        $whereClause = implode(" AND ", $where);

        // Fetch user records
        $sql = "
            SELECT u.id, u.full_name, u.email, u.mobile, u.role, u.status,
                   u.created_at, u.last_login_at
            FROM users u
            WHERE {$whereClause}
            ORDER BY u.created_at DESC
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            if (!empty($r['mobile']) && is_string($r['mobile'])) {
                $r['mobile'] = \App\Core\Crypto::decryptField($r['mobile'], 'users.mobile', false);
            }
        }
        unset($r);

        // Calculate Totals directly from rows to ensure 100% exact equality: totals === sum(rows)
        $totalUsers = count($rows);
        $activeCount = 0;
        $inactiveCount = 0;
        $blockedCount = 0;
        $jobseekerCount = 0;
        $recruiterCount = 0;

        foreach ($rows as $r) {
            $st = $r['status'] ?? '';
            $rl = $r['role'] ?? '';

            if ($st === 'active') {
                $activeCount++;
            } elseif (in_array($st, ['suspended', 'banned', 'deleted'], true)) {
                $blockedCount++;
            } else {
                $inactiveCount++; // unverified, pending, pending_verification
            }

            if ($rl === 'jobseeker') {
                $jobseekerCount++;
            } elseif ($rl === 'recruiter') {
                $recruiterCount++;
            }
        }

        // Previous period count for comparison
        $prevParams = [
            'dfrom' => $periods['prev_start'],
            'dto'   => $periods['prev_end']
        ];
        $prevWhere = ["u.created_at >= :dfrom", "u.created_at <= :dto"];
        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $prevWhere[] = "u.status = :status";
            $prevParams['status'] = $filters['status'];
        }
        if (!empty($filters['user_role']) && $filters['user_role'] !== 'all') {
            $prevWhere[] = "u.role = :user_role";
            $prevParams['user_role'] = $filters['user_role'];
        }
        $prevStmt = $db->prepare("SELECT COUNT(*) FROM users u WHERE " . implode(" AND ", $prevWhere));
        $prevStmt->execute($prevParams);
        $prevTotal = (int)$prevStmt->fetchColumn();

        $delta = self::calculateDelta($totalUsers, $prevTotal);

        return [
            'periods'  => $periods,
            'filters'  => $filters,
            'totals'   => [
                'total_users'     => $totalUsers,
                'active_users'    => $activeCount,
                'inactive_users'  => $inactiveCount,
                'blocked_users'   => $blockedCount,
                'jobseekers'      => $jobseekerCount,
                'recruiters'      => $recruiterCount,
                'delta'           => $delta
            ],
            'rows'     => $rows,
            'headers'  => ['User ID', 'Full Name', 'Email Address', 'Mobile Number', 'Role', 'Status', 'Registered Date', 'Last Login']
        ];
    }

    // =========================================================================
    // 2. JOBS REPORT (Admin & Recruiter)
    // =========================================================================

    public static function getJobsReport(array $filters, string $role = 'admin', int $userId = 0): array {
        $db = getDB();
        $periods = self::parseDatePeriods($filters);
        $accessibleCompanyId = self::resolveAccessibleCompanyId($userId, $role);

        $where = ["j.created_at >= :dfrom", "j.created_at <= :dto", "j.deleted_at IS NULL"];
        $params = [
            'dfrom' => $periods['cur_start'],
            'dto'   => $periods['cur_end'],
        ];

        // Security check: Recruiter can strictly only access own jobs or accessible company's jobs
        if ($role === 'recruiter') {
            if ($accessibleCompanyId > 0) {
                $where[] = "(j.recruiter_id = :recruiter_id OR j.company_id = :company_id)";
                $params['recruiter_id'] = $userId;
                $params['company_id'] = $accessibleCompanyId;
            } else {
                $where[] = "j.recruiter_id = :recruiter_id";
                $params['recruiter_id'] = $userId;
            }
        } elseif (!empty($filters['recruiter_id']) && $filters['recruiter_id'] !== 'all') {
            $where[] = "j.recruiter_id = :recruiter_id";
            $params['recruiter_id'] = (int)$filters['recruiter_id'];
        }

        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $where[] = "j.status = :status";
            $params['status'] = $filters['status'];
        }
        if (!empty($filters['category_id']) && $filters['category_id'] !== 'all') {
            $where[] = "j.category_id = :category_id";
            $params['category_id'] = (int)$filters['category_id'];
        }
        if (!empty($filters['location']) && $filters['location'] !== 'all') {
            $where[] = "(j.city = :loc OR j.location_text LIKE :loc_like)";
            $params['loc'] = trim($filters['location']);
            $params['loc_like'] = '%' . trim($filters['location']) . '%';
        }
        if (!empty($filters['q'])) {
            $where[] = "(j.title LIKE :q1 OR c.name LIKE :q2 OR j.client_company_name LIKE :q3)";
            $qVal = '%' . trim($filters['q']) . '%';
            $params['q1'] = $qVal;
            $params['q2'] = $qVal;
            $params['q3'] = $qVal;
        }

        $whereClause = implode(" AND ", $where);

        $sql = "
            SELECT j.id, j.title, j.city, j.location_text, j.status, j.views_count,
                   j.created_at, j.deadline as expires_at,
                   COALESCE(jc.name, 'General') as category_name,
                   COALESCE(c.name, j.client_company_name, 'Direct Employer') as company_name,
                   u.full_name as recruiter_name,
                   u.email as recruiter_email
            FROM jobs j
            LEFT JOIN companies c ON j.company_id = c.id
            LEFT JOIN job_categories jc ON j.category_id = jc.id
            LEFT JOIN users u ON j.recruiter_id = u.id
            WHERE {$whereClause}
            ORDER BY j.created_at DESC
        ";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Batch-load application counts per job ID in one indexed query instead of correlated subqueries
        $jobIds = array_values(array_unique(array_filter(array_map(
            static fn(array $r): int => (int)($r['id'] ?? 0),
            $rows
        ))));
        $appCounts = [];
        if (!empty($jobIds)) {
            $ph = implode(',', array_fill(0, count($jobIds), '?'));
            $cntStmt = $db->prepare("SELECT job_id, COUNT(*) AS cnt FROM job_applications WHERE job_id IN ({$ph}) AND deleted_at IS NULL GROUP BY job_id");
            $cntStmt->execute($jobIds);
            foreach ($cntStmt->fetchAll(PDO::FETCH_ASSOC) as $ac) {
                $appCounts[(int)$ac['job_id']] = (int)$ac['cnt'];
            }
        }
        foreach ($rows as &$jRow) {
            $jRow['applications_count'] = $appCounts[(int)($jRow['id'] ?? 0)] ?? 0;
        }
        unset($jRow);

        // Compute exact totals directly from rows
        $totalJobs = count($rows);
        $activeJobs = 0;
        $expiredJobs = 0;
        $closedJobs = 0;
        $draftJobs = 0;
        $totalViews = 0;
        $totalApplications = 0;

        foreach ($rows as $r) {
            $st = $r['status'] ?? '';
            if ($st === 'active') $activeJobs++;
            elseif ($st === 'expired') $expiredJobs++;
            elseif ($st === 'closed') $closedJobs++;
            elseif ($st === 'draft') $draftJobs++;

            $totalViews += (int)($r['views_count'] ?? 0);
            $totalApplications += (int)($r['applications_count'] ?? 0);
        }

        $avgAppsPerJob = $totalJobs > 0 ? round($totalApplications / $totalJobs, 1) : 0.0;

        // Previous period count for comparison
        $prevParams = [
            'dfrom' => $periods['prev_start'],
            'dto'   => $periods['prev_end']
        ];
        $prevWhere = ["j.created_at >= :dfrom", "j.created_at <= :dto", "j.deleted_at IS NULL"];
        if ($role === 'recruiter') {
            if ($accessibleCompanyId > 0) {
                $prevWhere[] = "(j.recruiter_id = :recruiter_id OR j.company_id = :company_id)";
                $prevParams['recruiter_id'] = $userId;
                $prevParams['company_id'] = $accessibleCompanyId;
            } else {
                $prevWhere[] = "j.recruiter_id = :recruiter_id";
                $prevParams['recruiter_id'] = $userId;
            }
        } elseif (!empty($filters['recruiter_id']) && $filters['recruiter_id'] !== 'all') {
            $prevWhere[] = "j.recruiter_id = :recruiter_id";
            $prevParams['recruiter_id'] = (int)$filters['recruiter_id'];
        }
        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $prevWhere[] = "j.status = :status";
            $prevParams['status'] = $filters['status'];
        }
        $prevStmt = $db->prepare("SELECT COUNT(*) FROM jobs j WHERE " . implode(" AND ", $prevWhere));
        $prevStmt->execute($prevParams);
        $prevTotal = (int)$prevStmt->fetchColumn();

        $delta = self::calculateDelta($totalJobs, $prevTotal);

        return [
            'periods'  => $periods,
            'filters'  => $filters,
            'totals'   => [
                'total_jobs'         => $totalJobs,
                'active_jobs'        => $activeJobs,
                'expired_jobs'       => $expiredJobs,
                'closed_jobs'        => $closedJobs,
                'draft_jobs'         => $draftJobs,
                'total_views'        => $totalViews,
                'total_applications' => $totalApplications,
                'avg_apps_per_job'   => $avgAppsPerJob,
                'delta'              => $delta
            ],
            'rows'     => $rows,
            'headers'  => ['Job ID', 'Job Title', 'Company Name', 'Recruiter', 'Category', 'Location', 'Status', 'Views', 'Applications', 'Posted Date', 'Expires Date']
        ];
    }

    // =========================================================================
    // 3. RECRUITERS REPORT (Admin & Recruiter)
    // =========================================================================

    public static function getRecruitersReport(array $filters, string $role = 'admin', int $userId = 0): array {
        $db = getDB();
        $periods = self::parseDatePeriods($filters);
        $accessibleCompanyId = self::resolveAccessibleCompanyId($userId, $role);

        $where = ["u.role = 'recruiter'", "u.created_at >= :dfrom", "u.created_at <= :dto"];
        $params = [
            'dfrom' => $periods['cur_start'],
            'dto'   => $periods['cur_end']
        ];

        // Security check: Recruiter strictly sees only their own or seated company teammates' employer metrics
        if ($role === 'recruiter') {
            if ($accessibleCompanyId > 0) {
                $where[] = "(u.id = :uid OR rp.company_id = :cid)";
                $params['uid'] = $userId;
                $params['cid'] = $accessibleCompanyId;
            } else {
                $where[] = "u.id = :uid";
                $params['uid'] = $userId;
            }
        } else {
            if (!empty($filters['status']) && $filters['status'] !== 'all') {
                if ($filters['status'] === 'approved' || $filters['status'] === 'verified') {
                    $where[] = "(c.is_verified = 1 OR rp.owner_document_status IN ('approved', 'verified'))";
                } elseif ($filters['status'] === 'pending') {
                    $where[] = "(COALESCE(c.is_verified, 0) = 0 AND COALESCE(rp.owner_document_status, 'not_submitted') NOT IN ('approved', 'verified') AND u.status IN ('pending', 'active'))";
                } elseif ($filters['status'] === 'suspended') {
                    $where[] = "u.status = 'suspended'";
                }
            }
            if (!empty($filters['q'])) {
                $where[] = "(u.full_name LIKE :q1 OR u.email LIKE :q2 OR c.name LIKE :q3)";
                $qVal = '%' . trim($filters['q']) . '%';
                $params['q1'] = $qVal;
                $params['q2'] = $qVal;
                $params['q3'] = $qVal;
            }
        }

        $where[] = "u.deleted_at IS NULL";
        $where[] = "(c.id IS NULL OR c.deleted_at IS NULL)";
        $whereClause = implode(" AND ", $where);

        $sql = "
            SELECT u.id, u.full_name, u.email, u.mobile, u.status as user_status, u.created_at,
                   COALESCE(c.name, 'Independent Recruiter') as company_name,
                   c.industry, c.city,
                   COALESCE(c.is_verified, 0) as recruiter_verified,
                   COALESCE(c.is_verified, 0) as company_verified,
                   (SELECT COUNT(*) FROM jobs j WHERE j.recruiter_id = u.id AND j.deleted_at IS NULL) as jobs_posted_count,
                   (SELECT COUNT(*) FROM job_applications ja INNER JOIN jobs j ON ja.job_id = j.id WHERE j.recruiter_id = u.id AND j.deleted_at IS NULL AND ja.deleted_at IS NULL) as applications_received_count
            FROM users u
            LEFT JOIN recruiter_profiles rp ON u.id = rp.user_id
            LEFT JOIN companies c ON rp.company_id = c.id
            WHERE {$whereClause}
            ORDER BY u.created_at DESC
        ";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            if (!empty($r['mobile']) && is_string($r['mobile'])) {
                $r['mobile'] = \App\Core\Crypto::decryptField($r['mobile'], 'users.mobile', false);
            }
        }
        unset($r);

        // Sum up exact totals
        $totalRecruiters = count($rows);
        $verifiedCount = 0;
        $pendingCount = 0;
        $suspendedCount = 0;
        $totalJobsPosted = 0;
        $totalAppsReceived = 0;

        foreach ($rows as $r) {
            $isVer = ((int)$r['recruiter_verified'] === 1 || (int)$r['company_verified'] === 1);
            if ($isVer) $verifiedCount++;
            elseif ($r['user_status'] === 'suspended') $suspendedCount++;
            else $pendingCount++;

            $totalJobsPosted += (int)($r['jobs_posted_count'] ?? 0);
            $totalAppsReceived += (int)($r['applications_received_count'] ?? 0);
        }

        // Previous period count for comparison
        $prevParams = [
            'dfrom' => $periods['prev_start'],
            'dto'   => $periods['prev_end']
        ];
        $prevWhere = ["u.role = 'recruiter'", "u.created_at >= :dfrom", "u.created_at <= :dto", "u.deleted_at IS NULL"];
        $prevJoin = "";
        if ($role === 'recruiter') {
            if ($accessibleCompanyId > 0) {
                $prevJoin = " LEFT JOIN recruiter_profiles rp ON u.id = rp.user_id";
                $prevWhere[] = "(u.id = :uid OR rp.company_id = :cid)";
                $prevParams['uid'] = $userId;
                $prevParams['cid'] = $accessibleCompanyId;
            } else {
                $prevWhere[] = "u.id = :uid";
                $prevParams['uid'] = $userId;
            }
        }
        $prevStmt = $db->prepare("SELECT COUNT(*) FROM users u{$prevJoin} WHERE " . implode(" AND ", $prevWhere));
        $prevStmt->execute($prevParams);
        $prevTotal = (int)$prevStmt->fetchColumn();

        $delta = self::calculateDelta($totalRecruiters, $prevTotal);

        return [
            'periods'  => $periods,
            'filters'  => $filters,
            'totals'   => [
                'total_recruiters'     => $totalRecruiters,
                'verified_recruiters'  => $verifiedCount,
                'pending_recruiters'   => $pendingCount,
                'suspended_recruiters' => $suspendedCount,
                'total_jobs_posted'    => $totalJobsPosted,
                'total_apps_received'  => $totalAppsReceived,
                'delta'                => $delta
            ],
            'rows'     => $rows,
            'headers'  => ['Recruiter ID', 'Full Name', 'Email Address', 'Company Name', 'Industry', 'City', 'Verification Status', 'Jobs Posted', 'Applications Received', 'Joined Date']
        ];
    }

    // =========================================================================
    // 4. APPLICATIONS REPORT (Admin & Recruiter)
    // =========================================================================

    public static function getApplicationsReport(array $filters, string $role = 'admin', int $userId = 0): array {
        $db = getDB();
        $periods = self::parseDatePeriods($filters);
        $accessibleCompanyId = self::resolveAccessibleCompanyId($userId, $role);

        $where = ["ja.applied_at >= :dfrom", "ja.applied_at <= :dto", "ja.deleted_at IS NULL", "j.deleted_at IS NULL"];
        $params = [
            'dfrom' => $periods['cur_start'],
            'dto'   => $periods['cur_end']
        ];

        // Security check: Recruiter strictly sees only applications for their own or seated company's jobs
        if ($role === 'recruiter') {
            if ($accessibleCompanyId > 0) {
                $where[] = "(j.recruiter_id = :recruiter_id OR j.company_id = :company_id)";
                $params['recruiter_id'] = $userId;
                $params['company_id'] = $accessibleCompanyId;
            } else {
                $where[] = "j.recruiter_id = :recruiter_id";
                $params['recruiter_id'] = $userId;
            }
        } elseif (!empty($filters['recruiter_id']) && $filters['recruiter_id'] !== 'all') {
            $where[] = "j.recruiter_id = :recruiter_id";
            $params['recruiter_id'] = (int)$filters['recruiter_id'];
        }

        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $where[] = "ja.status = :status";
            $params['status'] = $filters['status'];
        }
        if (!empty($filters['job_id']) && $filters['job_id'] !== 'all') {
            $where[] = "ja.job_id = :job_id";
            $params['job_id'] = (int)$filters['job_id'];
        }
        if (!empty($filters['q'])) {
            $where[] = "(u.full_name LIKE :q1 OR u.email LIKE :q2 OR j.title LIKE :q3)";
            $qVal = '%' . trim($filters['q']) . '%';
            $params['q1'] = $qVal;
            $params['q2'] = $qVal;
            $params['q3'] = $qVal;
        }

        $whereClause = implode(" AND ", $where);

        $sql = "
            SELECT ja.id, ja.status, ja.rating, ja.applied_at,
                   j.id as job_id, j.title as job_title,
                   COALESCE(c.name, j.client_company_name, 'Direct Employer') as company_name,
                   u.id as candidate_id, u.full_name as candidate_name, u.email as candidate_email,
                   (SELECT COUNT(*) FROM job_applications ja2 WHERE ja2.jobseeker_id = ja.jobseeker_id AND ja2.deleted_at IS NULL) as candidate_history_count
            FROM job_applications ja
            INNER JOIN jobs j ON ja.job_id = j.id
            LEFT JOIN companies c ON j.company_id = c.id
            INNER JOIN users u ON ja.jobseeker_id = u.id
            WHERE {$whereClause}
            ORDER BY ja.applied_at DESC
        ";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Sum up exact totals
        $totalApps = count($rows);
        $underReviewCount = 0;
        $shortlistedCount = 0;
        $interviewCount = 0;
        $hiredCount = 0;
        $rejectedCount = 0;

        foreach ($rows as $r) {
            $st = $r['status'] ?? '';
            if (in_array($st, ['applied', 'under_review'], true)) $underReviewCount++;
            elseif ($st === 'shortlisted') $shortlistedCount++;
            elseif (str_starts_with($st, 'interview')) $interviewCount++;
            elseif (in_array($st, ['hired', 'joined', 'offered', 'selected'], true)) $hiredCount++;
            elseif (in_array($st, ['rejected', 'offer_rescinded', 'withdrawn'], true)) $rejectedCount++;
        }

        // Previous period count for comparison
        $prevParams = [
            'dfrom' => $periods['prev_start'],
            'dto'   => $periods['prev_end']
        ];
        $prevWhere = ["ja.applied_at >= :dfrom", "ja.applied_at <= :dto", "ja.deleted_at IS NULL", "j.deleted_at IS NULL"];
        if ($role === 'recruiter') {
            if ($accessibleCompanyId > 0) {
                $prevWhere[] = "(j.recruiter_id = :recruiter_id OR j.company_id = :company_id)";
                $prevParams['recruiter_id'] = $userId;
                $prevParams['company_id'] = $accessibleCompanyId;
            } else {
                $prevWhere[] = "j.recruiter_id = :recruiter_id";
                $prevParams['recruiter_id'] = $userId;
            }
        } elseif (!empty($filters['recruiter_id']) && $filters['recruiter_id'] !== 'all') {
            $prevWhere[] = "j.recruiter_id = :recruiter_id";
            $prevParams['recruiter_id'] = (int)$filters['recruiter_id'];
        }
        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $prevWhere[] = "ja.status = :status";
            $prevParams['status'] = $filters['status'];
        }
        $prevSql = "SELECT COUNT(*) FROM job_applications ja INNER JOIN jobs j ON ja.job_id = j.id WHERE " . implode(" AND ", $prevWhere);
        $prevStmt = $db->prepare($prevSql);
        $prevStmt->execute($prevParams);
        $prevTotal = (int)$prevStmt->fetchColumn();

        $delta = self::calculateDelta($totalApps, $prevTotal);

        return [
            'periods'  => $periods,
            'filters'  => $filters,
            'totals'   => [
                'total_applications' => $totalApps,
                'under_review'       => $underReviewCount,
                'shortlisted'        => $shortlistedCount,
                'interviews'         => $interviewCount,
                'hired'              => $hiredCount,
                'rejected'           => $rejectedCount,
                'delta'              => $delta
            ],
            'rows'     => $rows,
            'headers'  => ['Application ID', 'Job Title', 'Company Name', 'Candidate Name', 'Candidate Email', 'Status', 'Candidate Total Applications', 'Applied Date']
        ];
    }

    // =========================================================================
    // 5. ACTIVITY REPORT (Admin & Recruiter)
    // =========================================================================

    public static function getActivityReport(array $filters, string $role = 'admin', int $userId = 0): array {
        $db = getDB();
        $periods = self::parseDatePeriods($filters);

        $where = ["a.created_at >= :dfrom", "a.created_at <= :dto"];
        $params = [
            'dfrom' => $periods['cur_start'],
            'dto'   => $periods['cur_end']
        ];

        // Security check: Recruiter strictly sees only their own activity
        if ($role === 'recruiter') {
            $where[] = "a.user_id = :uid";
            $params['uid'] = $userId;
        }

        if (!empty($filters['activity_type']) && $filters['activity_type'] !== 'all') {
            $actType = strtolower(trim($filters['activity_type']));
            if ($actType === 'login' || $actType === 'logins') {
                $where[] = "(a.action LIKE '%login%' AND a.action NOT LIKE '%failed%')";
            } elseif ($actType === 'failed_login' || $actType === 'failed_logins') {
                $where[] = "(a.action LIKE '%failed%' OR a.action = 'auth.login_failed')";
            } elseif ($actType === 'import' || $actType === 'imports') {
                $where[] = "a.action LIKE '%import%'";
            } elseif ($actType === 'export' || $actType === 'exports') {
                $where[] = "a.action LIKE '%export%'";
            } elseif ($actType === 'backup' || $actType === 'backups') {
                $where[] = "a.action LIKE '%backup%'";
            } else {
                $where[] = "a.action = :act";
                $params['act'] = $actType;
            }
        }

        if (!empty($filters['q'])) {
            $where[] = "(a.action LIKE :q1 OR a.description LIKE :q2 OR a.actor_email LIKE :q3 OR a.ip_address LIKE :q4)";
            $qVal = '%' . trim($filters['q']) . '%';
            $params['q1'] = $qVal;
            $params['q2'] = $qVal;
            $params['q3'] = $qVal;
            $params['q4'] = $qVal;
        }

        $whereClause = implode(" AND ", $where);

        // Compute exact period totals in SQL without loading thousands of unpaginated DOM rows
        $aggSql = "
            SELECT
                COUNT(*) as total_events,
                COALESCE(SUM(CASE WHEN (LOWER(a.action) LIKE '%login%' AND LOWER(a.action) NOT LIKE '%failed%' AND a.action != 'auth.login_failed') THEN 1 ELSE 0 END), 0) as logins,
                COALESCE(SUM(CASE WHEN (LOWER(a.action) LIKE '%failed%' OR a.action = 'auth.login_failed') THEN 1 ELSE 0 END), 0) as failed_logins,
                COALESCE(SUM(CASE WHEN LOWER(a.action) LIKE '%import%' THEN 1 ELSE 0 END), 0) as imports,
                COALESCE(SUM(CASE WHEN LOWER(a.action) LIKE '%export%' THEN 1 ELSE 0 END), 0) as exports,
                COALESCE(SUM(CASE WHEN LOWER(a.action) LIKE '%backup%' THEN 1 ELSE 0 END), 0) as backups
            FROM activity_log a
            WHERE {$whereClause}
        ";
        $aggStmt = $db->prepare($aggSql);
        $aggStmt->execute($params);
        $aggRow = $aggStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $totalEvents      = (int)($aggRow['total_events'] ?? 0);
        $loginCount       = (int)($aggRow['logins'] ?? 0);
        $failedLoginCount = (int)($aggRow['failed_logins'] ?? 0);
        $importCount      = (int)($aggRow['imports'] ?? 0);
        $exportCount      = (int)($aggRow['exports'] ?? 0);
        $backupCount      = (int)($aggRow['backups'] ?? 0);

        $rowLimit = !empty($filters['for_export']) ? 5000 : 250;
        $sql = "
            SELECT a.id, a.user_id, a.actor_email, a.actor_role, a.action, a.category,
                   a.description, a.ip_address, a.user_agent, a.created_at,
                   u.full_name as user_name
            FROM activity_log a
            LEFT JOIN users u ON a.user_id = u.id
            WHERE {$whereClause}
            ORDER BY a.id DESC
            LIMIT {$rowLimit}
        ";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Previous period count for comparison
        $prevParams = [
            'dfrom' => $periods['prev_start'],
            'dto'   => $periods['prev_end']
        ];
        $prevWhere = ["a.created_at >= :dfrom", "a.created_at <= :dto"];
        if ($role === 'recruiter') {
            $prevWhere[] = "a.user_id = :uid";
            $prevParams['uid'] = $userId;
        }
        $prevStmt = $db->prepare("SELECT COUNT(*) FROM activity_log a WHERE " . implode(" AND ", $prevWhere));
        $prevStmt->execute($prevParams);
        $prevTotal = (int)$prevStmt->fetchColumn();

        $delta = self::calculateDelta($totalEvents, $prevTotal);

        return [
            'periods'  => $periods,
            'filters'  => $filters,
            'totals'   => [
                'total_events'  => $totalEvents,
                'logins'        => $loginCount,
                'failed_logins' => $failedLoginCount,
                'imports'       => $importCount,
                'exports'       => $exportCount,
                'backups'       => $backupCount,
                'delta'         => $delta
            ],
            'rows'     => $rows,
            'headers'  => ['Event ID', 'Date & Time', 'Actor Name', 'Email', 'Role', 'Action', 'Category', 'Description', 'IP Address']
        ];
    }

    // =========================================================================
    // 6. SUMMARY DASHBOARD (7/30/90 Days Trend & KPI Comparison)
    // =========================================================================

    public static function getSummaryDashboard(int $days = 30, string $role = 'admin', int $userId = 0): array {
        if (!in_array($days, [7, 30, 90], true)) {
            $days = 30;
        }

        $accessibleCompanyId = self::resolveAccessibleCompanyId($userId, $role);
        $cacheKey = "report_summary_{$role}_{$userId}_{$accessibleCompanyId}_{$days}";
        return Cache::remember($cacheKey, 60, function() use ($days, $role, $userId, $accessibleCompanyId) {
            $db = getDB();
            $periods = self::parseDatePeriods(['date_from' => date('Y-m-d', strtotime("-{$days} days")), 'date_to' => date('Y-m-d')], $days);

            if ($role === 'admin') {
                // Platform Admin Overview (prepared statements across all date bounds)
                $countUsersRange = $db->prepare("SELECT COUNT(*) FROM users WHERE created_at >= ? AND created_at <= ?");
                $countUsersRange->execute([$periods['cur_start'], $periods['cur_end']]);
                $curReg = (int)$countUsersRange->fetchColumn();
                $countUsersRange->execute([$periods['prev_start'], $periods['prev_end']]);
                $prevReg = (int)$countUsersRange->fetchColumn();

                $countJobsRange = $db->prepare("SELECT COUNT(*) FROM jobs WHERE created_at >= ? AND created_at <= ?");
                $countJobsRange->execute([$periods['cur_start'], $periods['cur_end']]);
                $curJobs = (int)$countJobsRange->fetchColumn();
                $countJobsRange->execute([$periods['prev_start'], $periods['prev_end']]);
                $prevJobs = (int)$countJobsRange->fetchColumn();

                $countAppsRange = $db->prepare("SELECT COUNT(*) FROM job_applications WHERE applied_at >= ? AND applied_at <= ?");
                $countAppsRange->execute([$periods['cur_start'], $periods['cur_end']]);
                $curApps = (int)$countAppsRange->fetchColumn();
                $countAppsRange->execute([$periods['prev_start'], $periods['prev_end']]);
                $prevApps = (int)$countAppsRange->fetchColumn();

                // Total active users & jobs currently (respecting expiration deadlines)
                $totalUsers = (int)$db->query("SELECT COUNT(*) FROM users WHERE status != 'deleted'")->fetchColumn();
                $activeJobs = (int)$db->query("SELECT COUNT(*) FROM jobs WHERE status = 'active' AND (deadline IS NULL OR deadline >= CURDATE())")->fetchColumn();
                $totalRecruiters = (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'recruiter'")->fetchColumn();

                // Trend series (daily aggregation)
                $trendStmt = $db->prepare("
                    SELECT DATE(created_at) as dt, COUNT(*) as cnt
                    FROM users
                    WHERE created_at >= ? AND created_at <= ?
                    GROUP BY DATE(created_at)
                    ORDER BY dt ASC
                ");
                $trendStmt->execute([$periods['cur_start'], $periods['cur_end']]);
                $userTrend = $trendStmt->fetchAll(PDO::FETCH_KEY_PAIR);

                $jobTrendStmt = $db->prepare("
                    SELECT DATE(created_at) as dt, COUNT(*) as cnt
                    FROM jobs
                    WHERE created_at >= ? AND created_at <= ?
                    GROUP BY DATE(created_at)
                    ORDER BY dt ASC
                ");
                $jobTrendStmt->execute([$periods['cur_start'], $periods['cur_end']]);
                $jobTrend = $jobTrendStmt->fetchAll(PDO::FETCH_KEY_PAIR);

                $appTrendStmt = $db->prepare("
                    SELECT DATE(applied_at) as dt, COUNT(*) as cnt
                    FROM job_applications
                    WHERE applied_at >= ? AND applied_at <= ?
                    GROUP BY DATE(applied_at)
                    ORDER BY dt ASC
                ");
                $appTrendStmt->execute([$periods['cur_start'], $periods['cur_end']]);
                $appTrend = $appTrendStmt->fetchAll(PDO::FETCH_KEY_PAIR);

                // Build uniform daily timeline
                $timeline = [];
                $step = 86400;
                $tCurrent = strtotime($periods['cur_start']);
                $tEnd = strtotime($periods['cur_end']);

                while ($tCurrent <= $tEnd) {
                    $dtKey = date('Y-m-d', $tCurrent);
                    $timeline[] = [
                        'date'         => $dtKey,
                        'label'        => date('d M', $tCurrent),
                        'users'        => (int)($userTrend[$dtKey] ?? 0),
                        'jobs'         => (int)($jobTrend[$dtKey] ?? 0),
                        'applications' => (int)($appTrend[$dtKey] ?? 0),
                    ];
                    $tCurrent += $step;
                }

                return [
                    'days'       => $days,
                    'periods'    => $periods,
                    'role'       => 'admin',
                    'cards'      => [
                        'users' => [
                            'label'    => 'New User Registrations',
                            'total'    => $curReg,
                            'delta'    => self::calculateDelta($curReg, $prevReg),
                            'icon'     => 'fas fa-user-plus',
                            'variant'  => 'primary'
                        ],
                        'jobs' => [
                            'label'    => 'Jobs Posted',
                            'total'    => $curJobs,
                            'delta'    => self::calculateDelta($curJobs, $prevJobs),
                            'icon'     => 'fas fa-briefcase',
                            'variant'  => 'info'
                        ],
                        'applications' => [
                            'label'    => 'Job Applications Received',
                            'total'    => $curApps,
                            'delta'    => self::calculateDelta($curApps, $prevApps),
                            'icon'     => 'fas fa-file-signature',
                            'variant'  => 'accent'
                        ],
                        'platform_active_jobs' => [
                            'label'    => 'Current Active Jobs',
                            'total'    => $activeJobs,
                            'delta'    => ['percentage' => 0, 'direction' => 'flat'],
                            'icon'     => 'fas fa-check-circle',
                            'variant'  => 'warning'
                        ]
                    ],
                    'timeline'   => $timeline
                ];
            } else {
                // Recruiter Scoped Overview (company-scoped for active teammates, fail-closed for unseated)
                $recParams = ['uid' => $userId, 'c_start' => $periods['cur_start'], 'c_end' => $periods['cur_end']];
                $prevRecParams = ['uid' => $userId, 'p_start' => $periods['prev_start'], 'p_end' => $periods['prev_end']];
                $actJobsParams = ['uid' => $userId];
                $jobScopePlain = 'recruiter_id = :uid';
                $jobScopeAlias = 'j.recruiter_id = :uid';

                if ($accessibleCompanyId > 0) {
                    $recParams['cid'] = $accessibleCompanyId;
                    $prevRecParams['cid'] = $accessibleCompanyId;
                    $actJobsParams['cid'] = $accessibleCompanyId;
                    $jobScopePlain = '(recruiter_id = :uid OR company_id = :cid)';
                    $jobScopeAlias = '(j.recruiter_id = :uid OR j.company_id = :cid)';
                }

                // Jobs posted by recruiter / accessible company
                $curJobsStmt = $db->prepare("SELECT COUNT(*) FROM jobs WHERE {$jobScopePlain} AND deleted_at IS NULL AND created_at >= :c_start AND created_at <= :c_end");
                $curJobsStmt->execute($recParams);
                $curJobs = (int)$curJobsStmt->fetchColumn();

                $prevJobsStmt = $db->prepare("SELECT COUNT(*) FROM jobs WHERE {$jobScopePlain} AND deleted_at IS NULL AND created_at >= :p_start AND created_at <= :p_end");
                $prevJobsStmt->execute($prevRecParams);
                $prevJobs = (int)$prevJobsStmt->fetchColumn();

                // Applications received for recruiter's / accessible company's jobs
                $curAppsStmt = $db->prepare("
                    SELECT COUNT(*) FROM job_applications ja
                    INNER JOIN jobs j ON ja.job_id = j.id
                    WHERE {$jobScopeAlias} AND j.deleted_at IS NULL AND ja.deleted_at IS NULL AND ja.applied_at >= :c_start AND ja.applied_at <= :c_end
                ");
                $curAppsStmt->execute($recParams);
                $curApps = (int)$curAppsStmt->fetchColumn();

                $prevAppsStmt = $db->prepare("
                    SELECT COUNT(*) FROM job_applications ja
                    INNER JOIN jobs j ON ja.job_id = j.id
                    WHERE {$jobScopeAlias} AND j.deleted_at IS NULL AND ja.deleted_at IS NULL AND ja.applied_at >= :p_start AND ja.applied_at <= :p_end
                ");
                $prevAppsStmt->execute($prevRecParams);
                $prevApps = (int)$prevAppsStmt->fetchColumn();

                // Shortlisted / Hired candidates
                $curHiresStmt = $db->prepare("
                    SELECT COUNT(*) FROM job_applications ja
                    INNER JOIN jobs j ON ja.job_id = j.id
                    WHERE {$jobScopeAlias} AND j.deleted_at IS NULL AND ja.deleted_at IS NULL AND ja.status IN ('shortlisted', 'hired', 'joined')
                      AND ja.applied_at >= :c_start AND ja.applied_at <= :c_end
                ");
                $curHiresStmt->execute($recParams);
                $curHires = (int)$curHiresStmt->fetchColumn();

                $prevHiresStmt = $db->prepare("
                    SELECT COUNT(*) FROM job_applications ja
                    INNER JOIN jobs j ON ja.job_id = j.id
                    WHERE {$jobScopeAlias} AND j.deleted_at IS NULL AND ja.deleted_at IS NULL AND ja.status IN ('shortlisted', 'hired', 'joined')
                      AND ja.applied_at >= :p_start AND ja.applied_at <= :p_end
                ");
                $prevHiresStmt->execute($prevRecParams);
                $prevHires = (int)$prevHiresStmt->fetchColumn();

                // Active job postings
                $actJobsStmt = $db->prepare("SELECT COUNT(*) FROM jobs WHERE {$jobScopePlain} AND deleted_at IS NULL AND status = 'active'");
                $actJobsStmt->execute($actJobsParams);
                $activeJobs = (int)$actJobsStmt->fetchColumn();

                // Recruiter trend timeline
                $trendJobsStmt = $db->prepare("
                    SELECT DATE(created_at) as dt, COUNT(*) as cnt
                    FROM jobs
                    WHERE {$jobScopePlain} AND deleted_at IS NULL AND created_at >= :c_start AND created_at <= :c_end
                    GROUP BY DATE(created_at)
                    ORDER BY dt ASC
                ");
                $trendJobsStmt->execute($recParams);
                $jobTrend = $trendJobsStmt->fetchAll(PDO::FETCH_KEY_PAIR);

                $trendAppsStmt = $db->prepare("
                    SELECT DATE(ja.applied_at) as dt, COUNT(*) as cnt
                    FROM job_applications ja
                    INNER JOIN jobs j ON ja.job_id = j.id
                    WHERE {$jobScopeAlias} AND j.deleted_at IS NULL AND ja.deleted_at IS NULL AND ja.applied_at >= :c_start AND ja.applied_at <= :c_end
                    GROUP BY DATE(ja.applied_at)
                    ORDER BY dt ASC
                ");
                $trendAppsStmt->execute($recParams);
                $appTrend = $trendAppsStmt->fetchAll(PDO::FETCH_KEY_PAIR);

                $timeline = [];
                $step = 86400;
                $tCurrent = strtotime($periods['cur_start']);
                $tEnd = strtotime($periods['cur_end']);

                while ($tCurrent <= $tEnd) {
                    $dtKey = date('Y-m-d', $tCurrent);
                    $timeline[] = [
                        'date'         => $dtKey,
                        'label'        => date('d M', $tCurrent),
                        'jobs'         => (int)($jobTrend[$dtKey] ?? 0),
                        'applications' => (int)($appTrend[$dtKey] ?? 0),
                    ];
                    $tCurrent += $step;
                }

                return [
                    'days'       => $days,
                    'periods'    => $periods,
                    'role'       => 'recruiter',
                    'cards'      => [
                        'jobs' => [
                            'label'    => 'My Jobs Posted',
                            'total'    => $curJobs,
                            'delta'    => self::calculateDelta($curJobs, $prevJobs),
                            'icon'     => 'fas fa-briefcase',
                            'variant'  => 'primary'
                        ],
                        'applications' => [
                            'label'    => 'Applications Received',
                            'total'    => $curApps,
                            'delta'    => self::calculateDelta($curApps, $prevApps),
                            'icon'     => 'fas fa-user-check',
                            'variant'  => 'accent'
                        ],
                        'shortlisted' => [
                            'label'    => 'Shortlisted & Hired',
                            'total'    => $curHires,
                            'delta'    => self::calculateDelta($curHires, $prevHires),
                            'icon'     => 'fas fa-award',
                            'variant'  => 'info'
                        ],
                        'active_jobs' => [
                            'label'    => 'Active Postings Currently',
                            'total'    => $activeJobs,
                            'delta'    => ['percentage' => 0, 'direction' => 'flat'],
                            'icon'     => 'fas fa-bullhorn',
                            'variant'  => 'warning'
                        ]
                    ],
                    'timeline'   => $timeline
                ];
            }
        });
    }

    // =========================================================================
    // EXPORT ADAPTER (Converts Report Data to Universal Format for Exporter)
    // =========================================================================

    public static function getExportData(string $role, string $type, array $filters, int $userId): array {
        $type = strtolower(trim($type));

        switch ($type) {
            case 'users':
                $data = self::getUsersReport($filters, $role, $userId);
                $kpis = [
                    ['label' => 'Total Users in Period', 'value' => number_format($data['totals']['total_users'])],
                    ['label' => 'Active Users', 'value' => number_format($data['totals']['active_users'])],
                    ['label' => 'Inactive / Pending Users', 'value' => number_format($data['totals']['inactive_users'])],
                    ['label' => 'Blocked / Suspended Users', 'value' => number_format($data['totals']['blocked_users'])],
                ];
                $rows = array_map(function($r) {
                    return [
                        'id'         => '#' . $r['id'],
                        'name'       => $r['full_name'],
                        'email'      => $r['email'],
                        'mobile'     => $r['mobile'] ?: '-',
                        'role'       => ucfirst($r['role']),
                        'status'     => ucfirst($r['status']),
                        'created_at' => date('Y-m-d H:i', strtotime($r['created_at'])),
                        'last_login' => $r['last_login_at'] ? date('Y-m-d H:i', strtotime($r['last_login_at'])) : '-'
                    ];
                }, $data['rows']);
                return [
                    'title'    => 'Platform Users Growth & Registration Report',
                    'subtitle' => 'Period: ' . $data['periods']['date_from'] . ' to ' . $data['periods']['date_to'],
                    'back_url' => url('/admin/reports?tab=users'),
                    'kpis'     => $kpis,
                    'headers'  => $data['headers'],
                    'rows'     => $rows
                ];

            case 'jobs':
                $data = self::getJobsReport($filters, $role, $userId);
                $kpis = [
                    ['label' => 'Total Jobs in Period', 'value' => number_format($data['totals']['total_jobs'])],
                    ['label' => 'Active Postings', 'value' => number_format($data['totals']['active_jobs'])],
                    ['label' => 'Total Views', 'value' => number_format($data['totals']['total_views'])],
                    ['label' => 'Total Applications', 'value' => number_format($data['totals']['total_applications'])],
                    ['label' => 'Avg Apps per Job', 'value' => $data['totals']['avg_apps_per_job']],
                ];
                $rows = array_map(function($r) {
                    return [
                        'id'           => '#' . $r['id'],
                        'title'        => $r['title'],
                        'company'      => $r['company_name'],
                        'recruiter'    => $r['recruiter_name'] ?: 'Direct',
                        'category'     => $r['category_name'],
                        'location'     => $r['city'] ?: ($r['location_text'] ?: 'Flexible'),
                        'status'       => ucfirst($r['status']),
                        'views'        => (int)$r['views_count'],
                        'applications' => (int)$r['applications_count'],
                        'created_at'   => date('Y-m-d', strtotime($r['created_at'])),
                        'expires_at'   => $r['expires_at'] ? date('Y-m-d', strtotime($r['expires_at'])) : '-'
                    ];
                }, $data['rows']);
                return [
                    'title'    => ($role === 'recruiter' ? 'My Employer Jobs Performance Report' : 'Platform Jobs Performance & Postings Report'),
                    'subtitle' => 'Period: ' . $data['periods']['date_from'] . ' to ' . $data['periods']['date_to'],
                    'back_url' => url(($role === 'recruiter' ? '/recruiter/reports?tab=jobs' : '/admin/reports?tab=jobs')),
                    'kpis'     => $kpis,
                    'headers'  => $data['headers'],
                    'rows'     => $rows
                ];

            case 'recruiters':
                $data = self::getRecruitersReport($filters, $role, $userId);
                $kpis = [
                    ['label' => 'Total Recruiters', 'value' => number_format($data['totals']['total_recruiters'])],
                    ['label' => 'Verified Employers', 'value' => number_format($data['totals']['verified_recruiters'])],
                    ['label' => 'Pending Verification', 'value' => number_format($data['totals']['pending_recruiters'])],
                    ['label' => 'Total Jobs Posted', 'value' => number_format($data['totals']['total_jobs_posted'])],
                    ['label' => 'Total Applications Received', 'value' => number_format($data['totals']['total_apps_received'])],
                ];
                $rows = array_map(function($r) {
                    $isVer = ((int)$r['recruiter_verified'] === 1 || (int)$r['company_verified'] === 1);
                    return [
                        'id'           => '#' . $r['id'],
                        'name'         => $r['full_name'],
                        'email'        => $r['email'],
                        'company'      => $r['company_name'],
                        'industry'     => $r['industry'] ?: 'General',
                        'city'         => $r['city'] ?: '-',
                        'status'       => $isVer ? 'Verified' : 'Pending',
                        'jobs_posted'  => (int)$r['jobs_posted_count'],
                        'apps_received'=> (int)$r['applications_received_count'],
                        'joined_at'    => date('Y-m-d', strtotime($r['created_at']))
                    ];
                }, $data['rows']);
                return [
                    'title'    => 'Recruiters & Employers Verification & Performance Report',
                    'subtitle' => 'Period: ' . $data['periods']['date_from'] . ' to ' . $data['periods']['date_to'],
                    'back_url' => url('/admin/reports?tab=recruiters'),
                    'kpis'     => $kpis,
                    'headers'  => $data['headers'],
                    'rows'     => $rows
                ];

            case 'applications':
                $data = self::getApplicationsReport($filters, $role, $userId);
                $kpis = [
                    ['label' => 'Total Applications in Period', 'value' => number_format($data['totals']['total_applications'])],
                    ['label' => 'Under Review / Pending', 'value' => number_format($data['totals']['under_review'])],
                    ['label' => 'Shortlisted / Interviews', 'value' => number_format($data['totals']['shortlisted'] + $data['totals']['interviews'])],
                    ['label' => 'Hired / Selected', 'value' => number_format($data['totals']['hired'])],
                    ['label' => 'Rejected / Withdrawn', 'value' => number_format($data['totals']['rejected'])],
                ];
                $rows = array_map(function($r) {
                    return [
                        'id'         => '#' . $r['id'],
                        'job_title'  => $r['job_title'],
                        'company'    => $r['company_name'],
                        'candidate'  => $r['candidate_name'],
                        'email'      => $r['candidate_email'],
                        'status'     => ucfirst(str_replace('_', ' ', $r['status'])),
                        'user_history'=> (int)$r['candidate_history_count'] . ' applications',
                        'applied_at' => date('Y-m-d H:i', strtotime($r['applied_at']))
                    ];
                }, $data['rows']);
                return [
                    'title'    => ($role === 'recruiter' ? 'Candidate Applications Pipeline Report' : 'Platform Applications Pipeline Report'),
                    'subtitle' => 'Period: ' . $data['periods']['date_from'] . ' to ' . $data['periods']['date_to'],
                    'back_url' => url(($role === 'recruiter' ? '/recruiter/reports?tab=applications' : '/admin/reports?tab=applications')),
                    'kpis'     => $kpis,
                    'headers'  => $data['headers'],
                    'rows'     => $rows
                ];

            case 'activity':
                $filters['for_export'] = true;
                $data = self::getActivityReport($filters, $role, $userId);
                $kpis = [
                    ['label' => 'Total Activity Events', 'value' => number_format($data['totals']['total_events'])],
                    ['label' => 'Successful Logins', 'value' => number_format($data['totals']['logins'])],
                    ['label' => 'Failed Logins', 'value' => number_format($data['totals']['failed_logins'])],
                    ['label' => 'Imports & Exports', 'value' => number_format($data['totals']['imports'] + $data['totals']['exports'])],
                    ['label' => 'Backups & System Operations', 'value' => number_format($data['totals']['backups'])],
                ];
                $rows = array_map(function($r) {
                    return [
                        'id'          => '#' . $r['id'],
                        'timestamp'   => date('Y-m-d H:i:s', strtotime($r['created_at'])),
                        'actor'       => $r['user_name'] ?: ($r['actor_email'] ?: 'System'),
                        'email'       => $r['actor_email'] ?: '-',
                        'role'        => ucfirst($r['actor_role'] ?: 'user'),
                        'action'      => $r['action'],
                        'category'    => ucfirst($r['category'] ?: 'general'),
                        'description' => $r['description'] ?: '-',
                        'ip_address'  => $r['ip_address'] ?: '-'
                    ];
                }, $data['rows']);
                return [
                    'title'    => ($role === 'recruiter' ? 'My Employer Account Activity Log' : 'Platform Audit Trail & Security Activity Report'),
                    'subtitle' => 'Period: ' . $data['periods']['date_from'] . ' to ' . $data['periods']['date_to'],
                    'back_url' => url(($role === 'recruiter' ? '/recruiter/reports?tab=activity' : '/admin/reports?tab=activity')),
                    'kpis'     => $kpis,
                    'headers'  => $data['headers'],
                    'rows'     => $rows
                ];

            case 'summary':
                $days = (int)($filters['days'] ?? 30);
                $data = self::getSummaryDashboard($days, $role, $userId);
                $kpis = [];
                foreach ($data['cards'] as $k => $c) {
                    $kpis[] = ['label' => $c['label'], 'value' => number_format($c['total'])];
                }
                $headers = ['Date', 'Metric Name', 'Count'];
                $rows = [];
                foreach ($data['timeline'] as $t) {
                    if ($role === 'admin') {
                        $rows[] = ['date' => $t['date'], 'metric' => 'User Registrations', 'count' => $t['users']];
                        $rows[] = ['date' => $t['date'], 'metric' => 'Jobs Posted', 'count' => $t['jobs']];
                        $rows[] = ['date' => $t['date'], 'metric' => 'Applications', 'count' => $t['applications']];
                    } else {
                        $rows[] = ['date' => $t['date'], 'metric' => 'Jobs Posted', 'count' => $t['jobs']];
                        $rows[] = ['date' => $t['date'], 'metric' => 'Applications Received', 'count' => $t['applications']];
                    }
                }
                return [
                    'title'    => ($role === 'recruiter' ? 'Employer Executive Summary Report' : 'Platform Executive Summary Report'),
                    'subtitle' => "Performance Breakdown for the Past {$days} Days",
                    'back_url' => url(($role === 'recruiter' ? '/recruiter/reports?tab=summary' : '/admin/reports?tab=summary')),
                    'kpis'     => $kpis,
                    'headers'  => $headers,
                    'rows'     => $rows
                ];

            default:
                throw new Exception("Unsupported report type: {$type}");
        }
    }
}
