<?php

namespace App\Services;

use AdMarketplaceService;
use App\Core\Crypto;
use CandidateProfileService;
use PDO;
use Profile;
use ProfileViewService;
use RateLimiter;
use TeamAccessService;

/**
 * Recruiter dashboard, analytics, talent search, candidate profile access, and reports filter service.
 */
class RecruiterWorkspaceService {

    /**
     * Load dashboard aggregate job/application counts and upcoming scheduled interview.
     *
     * @return array{totalJobs: int, activeJobs: int, totalApps: int, nextInterview: array<string, mixed>|null}
     */
    public static function getDashboardAggregates(int $userId): array {
        $db = getDB();
        $accessibleCompanyId = (class_exists('TeamAccessService') && TeamAccessService::isEnabled())
            ? TeamAccessService::getAccessibleCompanyId($userId)
            : 0;
        $jobScopeSql = ($accessibleCompanyId > 0) ? '(recruiter_id = ? OR company_id = ?)' : 'recruiter_id = ?';
        $jobScopeParams = ($accessibleCompanyId > 0) ? [$userId, $accessibleCompanyId] : [$userId];

        $jobAgg = $db->prepare("
            SELECT 
                COUNT(*) as total_jobs,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_jobs
            FROM jobs 
            WHERE {$jobScopeSql} AND status != 'deleted' AND deleted_at IS NULL
        ");
        $jobAgg->execute($jobScopeParams);
        $jStats = $jobAgg->fetch(PDO::FETCH_ASSOC) ?: ['total_jobs' => 0, 'active_jobs' => 0];

        $appScopeSql = ($accessibleCompanyId > 0) ? '(j.recruiter_id = ? OR j.company_id = ?)' : 'j.recruiter_id = ?';
        $appAgg = $db->prepare("
            SELECT COUNT(*) 
            FROM job_applications a
            JOIN jobs j ON a.job_id = j.id
            WHERE {$appScopeSql} AND j.deleted_at IS NULL AND a.deleted_at IS NULL
        ");
        $appAgg->execute($jobScopeParams);
        $totalApps = (int)$appAgg->fetchColumn();

        $nextInterview = null;
        try {
            $ivStmt = $db->prepare("
                SELECT i.*, j.title as job_title, c.name as company_name,
                       u_seek.full_name as seeker_name, u_seek.email as seeker_email
                FROM interview_schedules i
                JOIN job_applications a ON i.application_id = a.id
                JOIN jobs j ON a.job_id = j.id
                LEFT JOIN companies c ON j.company_id = c.id
                LEFT JOIN users u_seek ON a.jobseeker_id = u_seek.id
                WHERE {$appScopeSql}
                  AND i.status IN ('scheduled', 'rescheduled', 'in_progress')
                  AND i.interview_date >= CURRENT_DATE()
                ORDER BY i.interview_date ASC, i.interview_time ASC
                LIMIT 1
            ");
            $ivStmt->execute($jobScopeParams);
            $nextInterview = $ivStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (\Throwable $e) {
            error_log('[RecruiterWorkspaceService::getDashboardAggregates] Upcoming interview load error: ' . $e->getMessage());
        }

        return [
            'totalJobs'     => (int)($jStats['total_jobs'] ?? 0),
            'activeJobs'    => (int)($jStats['active_jobs'] ?? 0),
            'totalApps'     => $totalApps,
            'nextInterview' => $nextInterview,
        ];
    }

    /**
     * Compute company-scoped recruiter analytics metrics for web & API endpoints.
     *
     * @return array{
     *     jobs: array<int, array<string, mixed>>,
     *     totalViews: int|float,
     *     totalApps: int|float,
     *     avgConversion: float|int,
     *     activeJobs: int
     * }
     */
    public static function computeAnalyticsMetrics(int $userId, string $fromDate, string $toDate): array {
        $db = getDB();
        $accessibleCompanyId = (class_exists('TeamAccessService') && TeamAccessService::isEnabled())
            ? TeamAccessService::getAccessibleCompanyId($userId)
            : 0;

        $dateConditions = '';
        $params = ['uid' => $userId];
        $scopeSql = 'j.recruiter_id = :uid';
        if ($accessibleCompanyId > 0) {
            $scopeSql = '(j.recruiter_id = :uid OR j.company_id = :cid)';
            $params['cid'] = $accessibleCompanyId;
        }

        if ($fromDate !== '' && strtotime($fromDate) !== false) {
            $dateConditions .= ' AND j.created_at >= :from_date';
            $params['from_date'] = $fromDate . ' 00:00:00';
        }
        if ($toDate !== '' && strtotime($toDate) !== false) {
            $dateConditions .= ' AND j.created_at <= :to_date';
            $params['to_date'] = $toDate . ' 23:59:59';
        }

        $stmt = $db->prepare("
            SELECT j.id, j.title, j.status, j.views_count, j.applications_count, 
                   j.created_at, j.deadline, j.is_featured, j.is_urgent,
                   COUNT(DISTINCT a.id) as total_apps,
                   SUM(CASE WHEN a.status='shortlisted' THEN 1 ELSE 0 END) as shortlisted,
                   SUM(CASE WHEN a.status='interview' THEN 1 ELSE 0 END) as interviews,
                   SUM(CASE WHEN a.status='offered' THEN 1 ELSE 0 END) as offers
            FROM jobs j
            LEFT JOIN job_applications a ON a.job_id = j.id AND a.deleted_at IS NULL
            WHERE {$scopeSql} AND j.deleted_at IS NULL AND j.status NOT IN ('deleted', 'removed') {$dateConditions}
            GROUP BY j.id ORDER BY j.created_at DESC
        ");
        $stmt->execute($params);
        $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $totalViews = array_sum(array_column($jobs, 'views_count'));
        $totalApps = array_sum(array_column($jobs, 'total_apps'));
        $avgConversion = $totalViews > 0 ? round(($totalApps / $totalViews) * 100, 1) : 0;

        return [
            'jobs'          => $jobs,
            'totalViews'    => $totalViews,
            'totalApps'     => $totalApps,
            'avgConversion' => $avgConversion,
            'activeJobs'    => count(array_filter($jobs, static fn (array $j): bool => $j['status'] === 'active')),
        ];
    }

    /**
     * Search visible jobseeker profiles respecting company blocking and contact masking.
     *
     * @return array{seekers: array<int, array<string, mixed>>, total: int}
     */
    public static function searchTalent(
        int $recruiterId,
        string $search,
        string $city,
        int $expMin,
        int $expMax,
        string $jobType,
        int $page,
        int $perPage
    ): array {
        $db = getDB();
        $offset = ($page - 1) * $perPage;
        $conditions = ["jp.is_visible_to_recruiters = 1", "u.status = 'active'", "u.role = 'jobseeker'"];
        $params = [];

        $recCompStmt = $db->prepare('SELECT company_id FROM recruiter_profiles WHERE user_id = ? LIMIT 1');
        $recCompStmt->execute([$recruiterId]);
        $recCompRow = $recCompStmt->fetch(PDO::FETCH_ASSOC);
        $recCompanyId = $recCompRow ? (int)($recCompRow['company_id'] ?? 0) : 0;
        if ($recCompanyId > 0) {
            $conditions[] = 'NOT EXISTS (SELECT 1 FROM blocked_companies bc WHERE bc.user_id = jp.user_id AND bc.company_id = :rec_company_id)';
            $params['rec_company_id'] = $recCompanyId;
        }

        if ($search !== '') {
            $conditions[] = '(u.full_name LIKE :s OR jp.profile_headline LIKE :s2 OR EXISTS (
                SELECT 1 FROM jobseeker_skills js 
                WHERE js.profile_id = jp.id 
                  AND (js.skill_name = :s_exact OR js.skill_name LIKE :s_prefix OR js.skill_name LIKE :s3)
            ))';
            $params['s'] = "%{$search}%";
            $params['s2'] = "%{$search}%";
            $params['s_exact'] = $search;
            $params['s_prefix'] = "{$search}%";
            $params['s3'] = "%{$search}%";
        }
        if ($city !== '') {
            $conditions[] = 'jp.city LIKE :city';
            $params['city'] = "%{$city}%";
        }
        if ($expMin > 0) {
            $conditions[] = 'jp.total_experience_years >= :expMin';
            $params['expMin'] = $expMin;
        }
        if ($expMax < 99) {
            $conditions[] = 'jp.total_experience_years <= :expMax';
            $params['expMax'] = $expMax;
        }
        if ($jobType !== '') {
            $conditions[] = 'jp.preferred_job_type = :jt';
            $params['jt'] = $jobType;
        }

        $where = implode(' AND ', $conditions);

        $countStmt = $db->prepare("SELECT COUNT(*) as total FROM jobseeker_profiles jp JOIN users u ON u.id = jp.user_id WHERE {$where}");
        $countStmt->execute($params);
        $countRow = $countStmt->fetch(PDO::FETCH_ASSOC);
        $total = (int)($countRow['total'] ?? 0);

        $stmt = $db->prepare("
            SELECT u.full_name, u.email, jp.profile_headline AS headline, jp.total_experience_years AS experience_years, 
                   jp.city AS current_city, jp.profile_completion, jp.resume_path, jp.user_id, jp.hide_contact_info,
                   (SELECT GROUP_CONCAT(CONCAT(js.skill_name, ':', js.is_verified)) FROM jobseeker_skills js WHERE js.profile_id = jp.id) AS skills,
                   EXISTS (
                       SELECT 1 FROM ad_bookings ab
                       JOIN ad_placements ap ON ab.placement_id = ap.id
                       WHERE ab.promoted_type = 'candidate_profile'
                         AND ab.promoted_id = jp.user_id
                         AND ab.status = 'active'
                         AND CURDATE() BETWEEN ab.start_date AND ab.end_date
                   ) AS is_boosted
            FROM jobseeker_profiles jp JOIN users u ON u.id = jp.user_id
            WHERE {$where}
            ORDER BY is_boosted DESC, jp.profile_completion DESC LIMIT :lim OFFSET :off
        ");
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $seekers = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        if (!class_exists('CandidateProfileService')) {
            require_once __DIR__ . '/CandidateProfileService.php';
        }
        foreach ($seekers as &$seeker) {
            if (!empty($seeker['hide_contact_info'])) {
                if (CandidateProfileService::isContactHiddenForRecruiter($seeker, (int)$seeker['user_id'], $recruiterId)) {
                    $seeker['email'] = '[Protected by Candidate]';
                    $seeker['contact_hidden'] = true;
                }
            }
        }
        unset($seeker);

        return [
            'seekers' => $seekers,
            'total'   => $total,
        ];
    }

    /**
     * Authorize, record views/boost impressions, and load full candidate profile for recruiter viewing.
     *
     * @return array{
     *     status: 'not_found'|'blocked'|'private'|'ok',
     *     candidate?: array<string, mixed>,
     *     skills?: array<int, array<string, mixed>>,
     *     education?: array<int, array<string, mixed>>,
     *     experience?: array<int, array<string, mixed>>,
     *     projects?: array<int, array<string, mixed>>,
     *     certifications?: array<int, array<string, mixed>>,
     *     languages?: array<int, array<string, mixed>>,
     *     achievements?: array<int, array<string, mixed>>,
     *     contactHidden?: bool
     * }
     */
    public static function getCandidateProfileForRecruiter(int $recruiterId, int $candidateId): array {
        $db = getDB();
        $candStmt = $db->prepare("
            SELECT jp.*, u.full_name, u.email, u.mobile, u.profile_photo, u.status as user_status
            FROM jobseeker_profiles jp
            JOIN users u ON jp.user_id = u.id
            WHERE jp.user_id = :cid AND u.role = 'jobseeker' AND u.status = 'active' AND u.deleted_at IS NULL
            LIMIT 1
        ");
        $candStmt->execute(['cid' => $candidateId]);
        $candidate = Crypto::decryptRow($candStmt->fetch(PDO::FETCH_ASSOC) ?: null, [
            'mobile'        => 'users.mobile',
            'date_of_birth' => 'jobseeker_profiles.date_of_birth',
            'address'       => 'jobseeker_profiles.address',
        ], false);

        if (!$candidate) {
            return ['status' => 'not_found'];
        }

        $candUserId = (int)$candidate['user_id'];

        $recStmt = $db->prepare('SELECT company_id FROM recruiter_profiles WHERE user_id = ? LIMIT 1');
        $recStmt->execute([$recruiterId]);
        $recComp = $recStmt->fetch(PDO::FETCH_ASSOC);
        $recCompanyId = $recComp ? (int)($recComp['company_id'] ?? 0) : 0;

        if ($recCompanyId > 0) {
            $blockStmt = $db->prepare('SELECT 1 FROM blocked_companies WHERE user_id = ? AND company_id = ? LIMIT 1');
            $blockStmt->execute([$candUserId, $recCompanyId]);
            if ($blockStmt->fetch(PDO::FETCH_ASSOC)) {
                return ['status' => 'blocked'];
            }
        }

        $isVisible = ($candidate['is_visible_to_recruiters'] === null || (int)$candidate['is_visible_to_recruiters'] === 1);
        if (!$isVisible) {
            $accessibleCompanyId = (class_exists('TeamAccessService') && TeamAccessService::isEnabled())
                ? TeamAccessService::getAccessibleCompanyId($recruiterId)
                : 0;
            if ($accessibleCompanyId > 0) {
                $appCheck = $db->prepare("
                    SELECT 1 FROM job_applications a
                    JOIN jobs j ON a.job_id = j.id
                    WHERE a.jobseeker_id = ? AND (j.recruiter_id = ? OR j.company_id = ?) AND a.status NOT IN ('withdrawn') AND a.deleted_at IS NULL AND j.deleted_at IS NULL
                    LIMIT 1
                ");
                $appCheck->execute([$candUserId, $recruiterId, $accessibleCompanyId]);
            } else {
                $appCheck = $db->prepare("
                    SELECT 1 FROM job_applications a
                    JOIN jobs j ON a.job_id = j.id
                    WHERE a.jobseeker_id = ? AND j.recruiter_id = ? AND a.status NOT IN ('withdrawn') AND a.deleted_at IS NULL AND j.deleted_at IS NULL
                    LIMIT 1
                ");
                $appCheck->execute([$candUserId, $recruiterId]);
            }
            if (!$appCheck->fetch(PDO::FETCH_ASSOC)) {
                return ['status' => 'private'];
            }
        }

        ProfileViewService::recordView($candUserId, $recruiterId, 'recruiter');

        $stmtBoost = $db->prepare("
            SELECT id FROM ad_bookings 
            WHERE promoted_type = 'candidate_profile' 
              AND promoted_id = ? 
              AND status = 'active' 
              AND CURDATE() BETWEEN start_date AND end_date
            LIMIT 1
        ");
        $stmtBoost->execute([$candUserId]);
        $boostBookingId = (int)$stmtBoost->fetchColumn();
        if ($boostBookingId > 0 && (class_exists('AdMarketplaceService') || file_exists(__DIR__ . '/AdMarketplaceService.php'))) {
            if (!class_exists('AdMarketplaceService')) {
                require_once __DIR__ . '/AdMarketplaceService.php';
            }
            AdMarketplaceService::recordImpression($boostBookingId, RateLimiter::getClientIp(), $_SERVER['HTTP_USER_AGENT'] ?? null);
        }

        $profModel = new Profile();
        $profileId = (int)$candidate['id'];
        $skills = $profModel->getSkills($profileId);
        $education = $profModel->getEducation($profileId);
        $experience = $profModel->getExperience($profileId);
        $projects = $profModel->getProjects($profileId);
        $certifications = $profModel->getCertifications($profileId);
        $languages = $profModel->getLanguages($profileId);
        $achievements = $profModel->getAchievements($profileId);

        if (!class_exists('CandidateProfileService')) {
            require_once __DIR__ . '/CandidateProfileService.php';
        }
        $contactHidden = CandidateProfileService::isContactHiddenForRecruiter($candidate, $candUserId, $recruiterId);
        if ($contactHidden) {
            $candidate['email'] = '[Protected by Candidate]';
            $candidate['mobile'] = '[Protected by Candidate]';
            $candidate['address'] = '[Protected]';
            $candidate['contact_hidden'] = true;
        } else {
            $candidate['contact_hidden'] = false;
        }

        return [
            'status'         => 'ok',
            'candidate'      => $candidate,
            'skills'         => $skills,
            'education'      => $education,
            'experience'     => $experience,
            'projects'       => $projects,
            'certifications' => $certifications,
            'languages'      => $languages,
            'achievements'   => $achievements,
            'contactHidden'  => $contactHidden,
        ];
    }

    /**
     * Load job categories, scoped job list, and distinct city filter options for recruiter reports.
     *
     * @return array{categories: array<int, array<string, mixed>>, myJobs: array<int, array<string, mixed>>, citiesList: array<int, string>}
     */
    public static function getReportsFilterOptions(int $userId): array {
        $db = getDB();
        $categories = $db->query('SELECT id, name FROM job_categories ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $accessibleCompanyId = (class_exists('TeamAccessService') && TeamAccessService::isEnabled())
            ? TeamAccessService::getAccessibleCompanyId($userId)
            : 0;

        if ($accessibleCompanyId > 0) {
            $myJobsStmt = $db->prepare('SELECT id, title FROM jobs WHERE (recruiter_id = :uid OR company_id = :cid) ORDER BY id DESC');
            $myJobsStmt->execute(['uid' => $userId, 'cid' => $accessibleCompanyId]);
            $myJobs = $myJobsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $citiesStmt = $db->prepare("SELECT DISTINCT city FROM jobs WHERE (recruiter_id = :uid OR company_id = :cid) AND city IS NOT NULL AND city != '' ORDER BY city ASC");
            $citiesStmt->execute(['uid' => $userId, 'cid' => $accessibleCompanyId]);
            $citiesList = $citiesStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
        } else {
            $myJobsStmt = $db->prepare('SELECT id, title FROM jobs WHERE recruiter_id = :uid ORDER BY id DESC');
            $myJobsStmt->execute(['uid' => $userId]);
            $myJobs = $myJobsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $citiesStmt = $db->prepare("SELECT DISTINCT city FROM jobs WHERE recruiter_id = :uid AND city IS NOT NULL AND city != '' ORDER BY city ASC");
            $citiesStmt->execute(['uid' => $userId]);
            $citiesList = $citiesStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
        }

        return [
            'categories' => $categories,
            'myJobs'     => $myJobs,
            'citiesList' => $citiesList,
        ];
    }
}
