<?php
/**
 * NexHire - Job Seeker Account, Alerts & Privacy Service
 *
 * Encapsulates database operations for job seeker settings, notification preferences,
 * visibility controls, job alerts, blocked companies, profile view analytics,
 * career preferences, 2FA persistence, and GDPR data export.
 */

require_once dirname(__DIR__) . '/Core/Crypto.php';
require_once dirname(__DIR__) . '/Models/Profile.php';
require_once dirname(__DIR__) . '/Models/User.php';
require_once __DIR__ . '/SeekerPreferenceService.php';

class SeekerAccountService {

    private PDO $db;

    public function __construct(?PDO $db = null) {
        $this->db = $db ?? getDB();
    }

    /**
     * Load decoded notification preferences JSON for a jobseeker.
     *
     * @return array<string, mixed>
     */
    public function getNotificationPreferences(int $userId): array {
        $stmt = $this->db->prepare("SELECT notification_preferences FROM jobseeker_profiles WHERE user_id = ?");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $notifPrefs = !empty($row['notification_preferences']) ? json_decode($row['notification_preferences'], true) : [];
        return is_array($notifPrefs) ? $notifPrefs : [];
    }

    /**
     * Persist notification preferences and verify authoritative DB read-back.
     *
     * @return array{persisted: bool, preferences: array<string, int>, prefsJson: string}
     */
    public function updateNotificationPreferences(int $userId, int $emailJobs, int $emailApps, int $emailMarketing): array {
        $prefsArray = [
            'email_jobs'      => $emailJobs ? 1 : 0,
            'email_apps'      => $emailApps ? 1 : 0,
            'email_marketing' => $emailMarketing ? 1 : 0,
        ];
        $prefsJson = json_encode($prefsArray, JSON_UNESCAPED_SLASHES);

        $persisted = false;
        try {
            $checkStmt = $this->db->prepare("SELECT id FROM jobseeker_profiles WHERE user_id = ?");
            $checkStmt->execute([$userId]);
            $profileId = $checkStmt->fetchColumn();

            if ($profileId) {
                $updStmt = $this->db->prepare("UPDATE jobseeker_profiles SET notification_preferences = :prefs, updated_at = NOW() WHERE user_id = :uid");
                $updStmt->execute(['prefs' => $prefsJson, 'uid' => $userId]);
            } else {
                $insStmt = $this->db->prepare("INSERT INTO jobseeker_profiles (user_id, notification_preferences, created_at, updated_at) VALUES (:uid, :prefs, NOW(), NOW())");
                $insStmt->execute(['uid' => $userId, 'prefs' => $prefsJson]);
            }

            // Authoritative read-back verification against live DB state
            $verifyStmt = $this->db->prepare("SELECT notification_preferences FROM jobseeker_profiles WHERE user_id = ? LIMIT 1");
            $verifyStmt->execute([$userId]);
            $storedRaw     = $verifyStmt->fetchColumn();
            $storedDecoded = is_string($storedRaw) ? json_decode($storedRaw, true) : null;

            if (is_array($storedDecoded) &&
                (int)($storedDecoded['email_jobs'] ?? 0) === $prefsArray['email_jobs'] &&
                (int)($storedDecoded['email_apps'] ?? 0) === $prefsArray['email_apps'] &&
                (int)($storedDecoded['email_marketing'] ?? 0) === $prefsArray['email_marketing']
            ) {
                $persisted = true;
            }
        } catch (\Throwable $e) {
            error_log("Failed to update notification preferences for user {$userId}: " . $e->getMessage());
            $persisted = false;
        }

        return [
            'persisted'   => $persisted,
            'preferences' => $prefsArray,
            'prefsJson'   => $prefsJson,
        ];
    }

    /**
     * Soft-delete seeker account, revoke persistent tokens/sessions, hide recruiter visibility, and pause active job alerts.
     */
    public function deactivateAccount(int $userId): void {
        $this->db->beginTransaction();
        try {
            $this->db->prepare(
                "UPDATE users
                 SET status = 'deleted',
                     deleted_at = NOW(),
                     remember_token = NULL,
                     session_version = COALESCE(session_version, 1) + 1,
                     updated_at = NOW()
                 WHERE id = ?"
            )->execute([$userId]);
            $this->db->prepare("UPDATE job_alerts SET is_active = 0 WHERE user_id = ?")->execute([$userId]);
            $this->db->prepare("UPDATE jobseeker_profiles SET is_visible_to_recruiters = 0, updated_at = NOW() WHERE user_id = ?")->execute([$userId]);
            try {
                $this->db->prepare("DELETE FROM personal_access_tokens WHERE user_id = ?")->execute([$userId]);
            } catch (\Throwable $e) {
                $msg = strtolower($e->getMessage());
                if (!str_contains($msg, "doesn't exist") && !str_contains($msg, 'base table')) {
                    error_log('[SeekerAccountService::deactivateAccount] Token cleanup failed: ' . $e->getMessage());
                }
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Toggle jobseeker recruiter visibility flag, creating profile row if needed.
     */
    public function toggleProfileVisibility(int $userId): int {
        $stmt = $this->db->prepare("SELECT is_visible_to_recruiters FROM jobseeker_profiles WHERE user_id = :uid LIMIT 1");
        $stmt->execute(['uid' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $current = $row ? ($row['is_visible_to_recruiters'] ?? 1) : 1;
        $newVis  = $current ? 0 : 1;

        if ($row) {
            $this->db->prepare("UPDATE jobseeker_profiles SET is_visible_to_recruiters = :vis WHERE user_id = :uid")
                ->execute(['vis' => $newVis, 'uid' => $userId]);
        } else {
            (new Profile())->create(['user_id' => $userId, 'is_visible_to_recruiters' => $newVis]);
        }

        return $newVis;
    }

    /**
     * Build full view dataset for the seeker Job Alerts & Preferences page.
     *
     * @return array<string, mixed>
     */
    public function getJobAlertsPageData(int $userId): array {
        $alerts = $this->db->prepare(
            "SELECT ja.*, cat.name as category_name, st.name as location_name, dst.name as district_name
             FROM job_alerts ja
             LEFT JOIN job_categories cat ON ja.category_id = cat.id
             LEFT JOIN states st ON ja.state_id = st.id
             LEFT JOIN districts dst ON ja.district_id = dst.id
             WHERE ja.user_id = :uid ORDER BY ja.created_at DESC"
        );
        $alerts->execute(['uid' => $userId]);

        $prefStmt = $this->db->prepare(
            "SELECT cat.id, cat.name, cat.icon
             FROM jobseeker_preferred_categories jpc
             JOIN job_categories cat ON jpc.category_id = cat.id
             WHERE jpc.user_id = :uid
             ORDER BY cat.name ASC"
        );
        $prefStmt->execute(['uid' => $userId]);
        $userPrefCats   = $prefStmt->fetchAll(PDO::FETCH_ASSOC);
        $selectedCatIds = array_column($userPrefCats, 'id');

        $profile = (new Profile())->findByUserId($userId);
        [$preferredWorkTypes, $preferredJobTypes] = $this->decodeProfileTypeLists($profile);

        $alertRows    = $alerts->fetchAll(PDO::FETCH_ASSOC);
        $matchingData = SeekerPreferenceService::countMatchingJobsForUser($userId, 6);
        $alertCounts  = $matchingData['alert_counts'];
        foreach ($alertRows as &$aRow) {
            $aRow['match_count'] = (int)($alertCounts[(int)$aRow['id']] ?? 0);
        }
        unset($aRow);

        $defaultStateId = !empty($profile['state_id']) ? (int)$profile['state_id'] : 0;
        $defaultDistricts = [];
        if ($defaultStateId > 0) {
            $dStmt = $this->db->prepare("SELECT id, name FROM districts WHERE state_id = :sid ORDER BY name");
            $dStmt->execute(['sid' => $defaultStateId]);
            $defaultDistricts = $dStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        return [
            'alerts'              => $alertRows,
            'categories'          => (new Category())->getActive(),
            'states'              => $this->db->query("SELECT id, name FROM states ORDER BY name")->fetchAll(PDO::FETCH_ASSOC),
            'defaultDistricts'    => $defaultDistricts,
            'userPrefCats'        => $userPrefCats,
            'selectedCatIds'      => $selectedCatIds,
            'preferredWorkTypes'  => $preferredWorkTypes,
            'preferredJobTypes'   => $preferredJobTypes,
            'profile'             => $profile,
            'seekerTrack'         => $matchingData['track_summary'],
            'matchingPreviewJobs' => $matchingData['jobs'],
            'totalMatchingCount'  => (int)$matchingData['total_matches'],
        ];
    }

    /**
     * Sanitize and verify FK integrity of job alert inputs.
     *
     * @param array<string, mixed> $raw
     * @return array{has_criteria: bool, filters: array<string, mixed>}
     */
    public function normalizeAndValidateAlertFilters(array $raw): array {
        $keywords   = strip_tags(trim((string)($raw['keywords'] ?? '')));
        $stateId    = !empty($raw['state_id']) ? (int)$raw['state_id'] : null;
        $districtId = !empty($raw['district_id']) ? (int)$raw['district_id'] : null;
        $categoryId = !empty($raw['category_id']) ? (int)$raw['category_id'] : null;
        $jobType    = strip_tags(trim((string)($raw['job_type'] ?? '')));
        $workType   = strip_tags(trim((string)($raw['work_type'] ?? '')));
        $salaryMin  = max(0, (int)($raw['salary_min'] ?? 0));
        $frequency  = in_array($raw['frequency'] ?? null, ['daily', 'weekly'], true) ? (string)$raw['frequency'] : 'daily';

        if ($stateId !== null) {
            $stChk = $this->db->prepare("SELECT id FROM states WHERE id = ? LIMIT 1");
            $stChk->execute([$stateId]);
            if (!$stChk->fetch()) {
                $stateId = null;
            }
        }
        if ($districtId !== null) {
            $dstChk = $this->db->prepare("SELECT id FROM districts WHERE id = ?" . ($stateId ? " AND state_id = ?" : "") . " LIMIT 1");
            $dstChk->execute($stateId ? [$districtId, $stateId] : [$districtId]);
            if (!$dstChk->fetch()) {
                $districtId = null;
            }
        }
        if ($categoryId !== null) {
            $catChk = $this->db->prepare("SELECT id FROM job_categories WHERE id = ? LIMIT 1");
            $catChk->execute([$categoryId]);
            if (!$catChk->fetch()) {
                $categoryId = null;
            }
        }

        $hasCriteria = !(empty($keywords) && $stateId === null && $districtId === null && $categoryId === null && empty($jobType) && empty($workType) && $salaryMin <= 0);

        return [
            'has_criteria' => $hasCriteria,
            'filters'      => [
                'keywords'    => $keywords,
                'state_id'    => $stateId,
                'district_id' => $districtId,
                'category_id' => $categoryId,
                'job_type'    => $jobType,
                'work_type'   => $workType,
                'salary_min'  => $salaryMin,
                'frequency'   => $frequency,
            ],
        ];
    }

    /**
     * Create a new job alert if an active duplicate does not already exist.
     *
     * @param array<string, mixed> $filters Normalized output from normalizeAndValidateAlertFilters
     */
    public function createJobAlert(int $userId, array $filters): string {
        if ($this->hasDuplicateActiveAlert($userId, $filters)) {
            return 'duplicate';
        }

        $insStmt = $this->db->prepare(
            "INSERT INTO job_alerts
                (user_id, keywords, state_id, district_id, category_id, job_type, work_type, salary_min, frequency, is_active, created_at)
             VALUES
                (:uid, :kw, :sid, :did, :cat, :jt, :wt, :sal, :freq, 1, NOW())"
        );
        $insStmt->execute([
            'uid'  => $userId,
            'kw'   => $filters['keywords'],
            'sid'  => $filters['state_id'],
            'did'  => $filters['district_id'],
            'cat'  => $filters['category_id'],
            'jt'   => $filters['job_type'],
            'wt'   => $filters['work_type'],
            'sal'  => $filters['salary_min'],
            'freq' => $filters['frequency'],
        ]);

        return 'created';
    }

    /**
     * Toggle active state of a job alert owned by the user. Returns null if unauthorized/missing.
     */
    public function toggleJobAlert(int $userId, int $alertId): ?int {
        $stmt = $this->db->prepare("SELECT id, is_active FROM job_alerts WHERE id = :id AND user_id = :uid LIMIT 1");
        $stmt->execute(['id' => $alertId, 'uid' => $userId]);
        $alert = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$alert) {
            return null;
        }

        $newStatus = $alert['is_active'] ? 0 : 1;
        $this->db->prepare("UPDATE job_alerts SET is_active = :st WHERE id = :id AND user_id = :uid")
            ->execute(['st' => $newStatus, 'id' => $alertId, 'uid' => $userId]);

        return $newStatus;
    }

    /**
     * Check whether the given alert belongs to the authenticated user.
     */
    public function userOwnsAlert(int $userId, int $alertId): bool {
        $stmt = $this->db->prepare("SELECT id FROM job_alerts WHERE id = :id AND user_id = :uid LIMIT 1");
        $stmt->execute(['id' => $alertId, 'uid' => $userId]);
        return (bool)$stmt->fetch();
    }

    /**
     * Update an existing job alert owned by the user.
     *
     * @param array<string, mixed> $filters
     */
    public function updateJobAlert(int $userId, int $alertId, array $filters): void {
        $upd = $this->db->prepare(
            "UPDATE job_alerts
             SET keywords = :kw, state_id = :sid, district_id = :did, category_id = :cat,
                 job_type = :jt, work_type = :wt, salary_min = :sal, frequency = :freq
             WHERE id = :id AND user_id = :uid"
        );
        $upd->execute([
            'kw'   => $filters['keywords'],
            'sid'  => $filters['state_id'],
            'did'  => $filters['district_id'],
            'cat'  => $filters['category_id'],
            'jt'   => $filters['job_type'],
            'wt'   => $filters['work_type'],
            'sal'  => $filters['salary_min'],
            'freq' => $filters['frequency'],
            'id'   => $alertId,
            'uid'  => $userId,
        ]);
    }

    /**
     * Toggle global job-alert email delivery flag in seeker profile notification JSON.
     */
    public function toggleEmailJobAlerts(int $userId): int {
        $stmt = $this->db->prepare("SELECT id, notification_preferences FROM jobseeker_profiles WHERE user_id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $prefs  = SeekerPreferenceService::parseNotificationPreferences($row['notification_preferences'] ?? null);
        $newVal = ((int)$prefs['email_jobs'] === 1) ? 0 : 1;
        $prefs['email_jobs'] = $newVal;
        $prefsJson = json_encode($prefs, JSON_UNESCAPED_SLASHES);

        if ($row) {
            $this->db->prepare("UPDATE jobseeker_profiles SET notification_preferences = ?, updated_at = NOW() WHERE user_id = ?")
                ->execute([$prefsJson, $userId]);
        } else {
            $this->db->prepare("INSERT INTO jobseeker_profiles (user_id, notification_preferences, created_at, updated_at) VALUES (?, ?, NOW(), NOW())")
                ->execute([$userId, $prefsJson]);
        }

        return $newVal;
    }

    public function deleteJobAlert(int $userId, int $alertId): void {
        $this->db->prepare("DELETE FROM job_alerts WHERE id = :id AND user_id = :uid")
            ->execute(['id' => $alertId, 'uid' => $userId]);
    }

    /**
     * Block a company for a jobseeker. Returns 'not_found', 'already_blocked', or 'blocked'.
     */
    public function blockCompany(int $userId, int $companyId): string {
        $compStmt = $this->db->prepare("SELECT id FROM companies WHERE id = ? LIMIT 1");
        $compStmt->execute([$companyId]);
        if (!$compStmt->fetch()) {
            return 'not_found';
        }

        $already = $this->db->prepare("SELECT id FROM blocked_companies WHERE user_id = :uid AND company_id = :cid LIMIT 1");
        $already->execute(['uid' => $userId, 'cid' => $companyId]);
        if ($already->fetch()) {
            return 'already_blocked';
        }

        try {
            $this->db->prepare("INSERT INTO blocked_companies (user_id, company_id) VALUES (:uid, :cid)")
                ->execute(['uid' => $userId, 'cid' => $companyId]);
            return 'blocked';
        } catch (\Exception $e) {
            return 'already_blocked';
        }
    }

    public function unblockCompany(int $userId, int $companyId): bool {
        $del = $this->db->prepare("DELETE FROM blocked_companies WHERE user_id = :uid AND company_id = :cid");
        $del->execute(['uid' => $userId, 'cid' => $companyId]);
        return $del->rowCount() > 0;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getBlockedCompanies(int $userId): array {
        $stmt = $this->db->prepare(
            "SELECT bc.*, c.name as company_name, c.logo_path
             FROM blocked_companies bc
             JOIN companies c ON bc.company_id = c.id
             WHERE bc.user_id = :uid ORDER BY bc.created_at DESC"
        );
        $stmt->execute(['uid' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Load profile view history and summary metrics for UI or API JSON.
     *
     * @return array{views: array<int, array<string, mixed>>, totalViews: int, thisWeek: int, uniqueViewers: int}
     */
    public function getProfileViewsAnalytics(int $userId, bool $apiFieldsOnly = false): array {
        $selectCols = $apiFieldsOnly
            ? 'pv.id, pv.viewed_at, u.full_name as viewer_name, u.role as viewer_type, c.name as company_name'
            : 'pv.*, u.full_name as viewer_name, u.role as viewer_type, c.name as company_name';

        $viewsStmt = $this->db->prepare(
            "SELECT {$selectCols}
             FROM profile_views pv
             JOIN users u ON pv.viewer_id = u.id
             LEFT JOIN companies c ON (SELECT company_id FROM recruiter_profiles WHERE user_id = pv.viewer_id LIMIT 1) = c.id
             WHERE pv.profile_user_id = :uid
             ORDER BY pv.viewed_at DESC LIMIT 100"
        );
        $viewsStmt->execute(['uid' => $userId]);

        $stmtTotal = $this->db->prepare("SELECT COUNT(*) FROM profile_views WHERE profile_user_id = ?");
        $stmtTotal->execute([$userId]);
        $totalViews = (int)$stmtTotal->fetchColumn();

        $stmtWeek = $this->db->prepare("SELECT COUNT(*) FROM profile_views WHERE profile_user_id = ? AND viewed_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
        $stmtWeek->execute([$userId]);
        $thisWeek = (int)$stmtWeek->fetchColumn();

        $stmtUnique = $this->db->prepare("SELECT COUNT(DISTINCT viewer_id) FROM profile_views WHERE profile_user_id = ?");
        $stmtUnique->execute([$userId]);
        $uniqueViewers = (int)$stmtUnique->fetchColumn();

        return [
            'views'         => $viewsStmt->fetchAll(PDO::FETCH_ASSOC),
            'totalViews'    => $totalViews,
            'thisWeek'      => $thisWeek,
            'uniqueViewers' => $uniqueViewers,
        ];
    }

    /**
     * Compile decrypted GDPR personal data bundle for the jobseeker.
     *
     * @return array<string, mixed>
     */
    public function buildGdprExportBundle(int $userId, string $siteName): array {
        $stmt = $this->db->prepare(
            "SELECT id, full_name, email, mobile, role, status, email_verified, mobile_verified,
                    profile_photo, bio, job_title, linkedin_url, github_url, website_url, created_at, updated_at
             FROM users WHERE id = ? AND deleted_at IS NULL"
        );
        $stmt->execute([$userId]);
        $user = \App\Core\Crypto::decryptRow($stmt->fetch(PDO::FETCH_ASSOC) ?: null, ['mobile' => 'users.mobile'], false);

        $stmt = $this->db->prepare("SELECT * FROM jobseeker_profiles WHERE user_id = ?");
        $stmt->execute([$userId]);
        $profile = \App\Core\Crypto::decryptRow($stmt->fetch(PDO::FETCH_ASSOC) ?: null, [
            'date_of_birth' => 'jobseeker_profiles.date_of_birth',
            'address'       => 'jobseeker_profiles.address',
        ], false);
        $profileId = $profile['id'] ?? null;

        $education  = $profileId ? $this->fetchProfileSubRows('jobseeker_education', (int)$profileId) : [];
        $skills     = $profileId ? $this->fetchProfileSubRows('jobseeker_skills', (int)$profileId) : [];
        $experience = $profileId ? $this->fetchProfileSubRows('jobseeker_experience', (int)$profileId) : [];

        $stmt = $this->db->prepare(
            "SELECT ja.*, j.title as job_title, c.name as company_name
             FROM job_applications ja
             LEFT JOIN jobs j ON ja.job_id = j.id
             LEFT JOIN companies c ON j.company_id = c.id
             WHERE ja.jobseeker_id = ? AND ja.deleted_at IS NULL"
        );
        $stmt->execute([$userId]);
        $applications = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $interviews = [];
        try {
            $stmt = $this->db->prepare(
                "SELECT isch.*
                 FROM interview_schedules isch
                 INNER JOIN job_applications ja ON isch.application_id = ja.id
                 WHERE ja.jobseeker_id = ?"
            );
            $stmt->execute([$userId]);
            $interviews = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            error_log("SeekerSettingsTrait: interview_schedules export query error: " . $e->getMessage());
        }

        $stmt = $this->db->prepare("SELECT id, user_id, title, message, type, icon, link, is_read, read_at, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 200");
        $stmt->execute([$userId]);
        $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $savedJobs = [];
        try {
            $stmt = $this->db->prepare(
                "SELECT sj.*, j.title as job_title, c.name as company_name
                 FROM saved_jobs sj
                 LEFT JOIN jobs j ON sj.job_id = j.id
                 LEFT JOIN companies c ON j.company_id = c.id
                 WHERE sj.jobseeker_id = ?"
            );
            $stmt->execute([$userId]);
            $savedJobs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            error_log("SeekerSettingsTrait: saved_jobs export query error: " . $e->getMessage());
        }

        return \App\Core\Crypto::stripSensitiveExportFields([
            'export_date'   => date('Y-m-d H:i:s'),
            'platform'      => $siteName,
            'user'          => $user,
            'profile'       => $profile,
            'education'     => $education,
            'skills'        => $skills,
            'experience'    => $experience,
            'applications'  => $applications,
            'interviews'    => $interviews,
            'notifications' => $notifications,
            'saved_jobs'    => $savedJobs,
        ]);
    }

    /**
     * Load career preferences view data for the seeker preferences page.
     *
     * @return array<string, mixed>
     */
    public function getPreferencesPageData(int $userId): array {
        $categories = $this->db->query(
            "SELECT id, name, slug, icon FROM job_categories WHERE is_active = 1 ORDER BY sort_order ASC, name ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $selectedCatIds = [];
        $stmt = $this->db->prepare("SELECT category_id FROM jobseeker_preferred_categories WHERE user_id = :uid");
        $stmt->execute(['uid' => $userId]);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $selectedCatIds[] = (int)$row['category_id'];
        }

        $profile = (new Profile())->findByUserId($userId);
        if (empty($selectedCatIds) && !empty($profile['preferred_categories'])) {
            $parsed = json_decode($profile['preferred_categories'], true);
            if (is_array($parsed)) {
                $selectedCatIds = array_map('intval', $parsed);
            }
        }

        [$preferredWorkTypes, $preferredJobTypes] = $this->decodeProfileTypeLists($profile, true);

        return [
            'categories'         => $categories,
            'selectedCatIds'     => $selectedCatIds,
            'preferredWorkTypes' => $preferredWorkTypes,
            'preferredJobTypes'  => $preferredJobTypes,
            'profile'            => $profile,
            'isOnboarded'        => !empty($profile['is_onboarded']),
        ];
    }

    /**
     * Persist seeker career preferences, preferred categories table, alert sync, and profile score.
     *
     * @param int[]    $categoryIds
     * @param string[] $workTypes
     * @param string[] $jobTypes
     */
    public function savePreferences(int $userId, array $categoryIds, array $workTypes, array $jobTypes): void {
        $workModeEnum = 'any';
        if (count($workTypes) === 1) {
            $singleWt     = strtolower($workTypes[0]);
            $workModeEnum = ($singleWt === 'onsite') ? 'on_site' : (in_array($singleWt, ['remote', 'hybrid'], true) ? $singleWt : 'any');
        }

        $profBeforeStmt = $this->db->prepare("SELECT state_id, district_id, notification_preferences FROM jobseeker_profiles WHERE user_id = ? LIMIT 1");
        $profBeforeStmt->execute([$userId]);
        $profBefore           = $profBeforeStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $nPrefs               = SeekerPreferenceService::parseNotificationPreferences($profBefore['notification_preferences'] ?? null);
        $nPrefs['email_jobs'] = 1;

        $this->db->prepare(
            "UPDATE jobseeker_profiles
             SET preferred_categories = :cats,
                 preferred_work_type = :wt,
                 preferred_job_type = :jt,
                 work_mode_preference = :wmp,
                 notification_preferences = :nprefs,
                 is_onboarded = 1,
                 updated_at = NOW()
             WHERE user_id = :uid"
        )->execute([
            'cats'   => json_encode($categoryIds),
            'wt'     => json_encode($workTypes),
            'jt'     => json_encode($jobTypes),
            'wmp'    => $workModeEnum,
            'nprefs' => json_encode($nPrefs, JSON_UNESCAPED_SLASHES),
            'uid'    => $userId,
        ]);

        $this->db->prepare("DELETE FROM jobseeker_preferred_categories WHERE user_id = :uid")->execute(['uid' => $userId]);
        if (!empty($categoryIds)) {
            $uniqueCids = array_values(array_unique(array_filter(array_map('intval', $categoryIds), static fn (int $v): bool => $v > 0)));
            if (!empty($uniqueCids)) {
                $phCat = implode(', ', array_fill(0, count($uniqueCids), '(?, ?, NOW())'));
                $catParams = [];
                foreach ($uniqueCids as $cid) {
                    $catParams[] = $userId;
                    $catParams[] = $cid;
                }
                try {
                    $this->db->prepare("INSERT IGNORE INTO jobseeker_preferred_categories (user_id, category_id, created_at) VALUES {$phCat}")
                             ->execute($catParams);
                } catch (\Exception $e) {
                    error_log("SeekerSettingsTrait: Failed batch insert preferred categories for user {$userId}: " . $e->getMessage());
                }

                $pStateId    = !empty($profBefore['state_id']) ? (int)$profBefore['state_id'] : null;
                $pDistId     = !empty($profBefore['district_id']) ? (int)$profBefore['district_id'] : null;
                $alertWt     = (count($workTypes) === 1 && in_array($workTypes[0], ['remote', 'hybrid', 'onsite'], true)) ? $workTypes[0] : '';
                $existingAlertStmt = $this->db->prepare("SELECT category_id FROM job_alerts WHERE user_id = :uid AND category_id IS NOT NULL");
                $existingAlertStmt->execute(['uid' => $userId]);
                $existingAlertCats = array_flip(array_map('intval', $existingAlertStmt->fetchAll(PDO::FETCH_COLUMN) ?: []));

                $missingCids = array_values(array_filter($uniqueCids, static fn (int $cid): bool => !isset($existingAlertCats[$cid])));
                if (!empty($missingCids)) {
                    $phAlert = implode(', ', array_fill(0, count($missingCids), "(?, ?, ?, ?, ?, 'daily', 1, NOW())"));
                    $alertParams = [];
                    foreach ($missingCids as $cidInt) {
                        array_push($alertParams, $userId, $cidInt, $pStateId, $pDistId, $alertWt);
                    }
                    $this->db->prepare("INSERT INTO job_alerts (user_id, category_id, state_id, district_id, work_type, frequency, is_active, created_at) VALUES {$phAlert}")
                             ->execute($alertParams);
                }
            }
        }

        (new Profile())->calculateCompletion($userId);
    }

    public function skipPreferencesOnboarding(int $userId): void {
        $this->db->prepare("UPDATE jobseeker_profiles SET is_onboarded = 1, updated_at = NOW() WHERE user_id = :uid")
            ->execute(['uid' => $userId]);
        (new Profile())->calculateCompletion($userId);
    }

    public function enableTwoFactor(int $userId, string $encryptedSecret, string $hashedRecoveryCodesJson): void {
        $stmt = $this->db->prepare(
            "UPDATE users SET two_factor_enabled = 1, two_factor_secret = :sec, two_factor_recovery_codes = :rc WHERE id = :uid"
        );
        $stmt->execute([
            'sec' => $encryptedSecret,
            'rc'  => $hashedRecoveryCodesJson,
            'uid' => $userId,
        ]);
    }

    public function disableTwoFactor(int $userId): void {
        $stmt = $this->db->prepare(
            "UPDATE users SET two_factor_enabled = 0, two_factor_secret = NULL, two_factor_recovery_codes = NULL, last_2fa_slice = NULL WHERE id = :uid"
        );
        $stmt->execute(['uid' => $userId]);
    }

    /**
     * Check whether an identical active job alert already exists for this user.
     *
     * @param array<string, mixed> $filters
     */
    private function hasDuplicateActiveAlert(int $userId, array $filters): bool {
        $dupSql    = "SELECT id FROM job_alerts WHERE user_id = :uid AND is_active = 1 AND frequency = :freq AND salary_min = :sal";
        $dupParams = [
            'uid'  => $userId,
            'freq' => $filters['frequency'],
            'sal'  => $filters['salary_min'],
        ];

        $nullableBindings = [
            ['col' => 'keywords', 'val' => $filters['keywords'], 'param' => 'kw', 'emptyString' => true],
            ['col' => 'state_id', 'val' => $filters['state_id'], 'param' => 'sid', 'emptyString' => false],
            ['col' => 'district_id', 'val' => $filters['district_id'], 'param' => 'did', 'emptyString' => false],
            ['col' => 'category_id', 'val' => $filters['category_id'], 'param' => 'cat', 'emptyString' => false],
            ['col' => 'job_type', 'val' => $filters['job_type'], 'param' => 'jt', 'emptyString' => true],
            ['col' => 'work_type', 'val' => $filters['work_type'], 'param' => 'wt', 'emptyString' => true],
        ];

        foreach ($nullableBindings as $b) {
            if ($b['emptyString'] ? $b['val'] === '' : $b['val'] === null) {
                $dupSql .= $b['emptyString']
                    ? " AND ({$b['col']} IS NULL OR {$b['col']} = '')"
                    : " AND {$b['col']} IS NULL";
            } else {
                $dupSql .= " AND {$b['col']} = :{$b['param']}";
                $dupParams[$b['param']] = $b['val'];
            }
        }

        $dupSql .= " LIMIT 1";
        $dupStmt = $this->db->prepare($dupSql);
        $dupStmt->execute($dupParams);
        return (bool)$dupStmt->fetch();
    }

    /**
     * Decode profile work/job type preference lists with optional legacy fallback.
     *
     * @param array<string, mixed>|null $profile
     * @return array{0: array<int, string>, 1: array<int, string>}
     */
    private function decodeProfileTypeLists(?array $profile, bool $withWorkModeFallback = false): array {
        $preferredWorkTypes = [];
        if (!empty($profile['preferred_work_type'])) {
            $pwt                = json_decode($profile['preferred_work_type'], true);
            $preferredWorkTypes = is_array($pwt) ? $pwt : explode(',', $profile['preferred_work_type']);
        } elseif ($withWorkModeFallback && !empty($profile['work_mode_preference']) && $profile['work_mode_preference'] !== 'any') {
            $preferredWorkTypes = [$profile['work_mode_preference'] === 'on_site' ? 'onsite' : $profile['work_mode_preference']];
        }

        $preferredJobTypes = [];
        if (!empty($profile['preferred_job_type'])) {
            $pjt               = json_decode($profile['preferred_job_type'], true);
            $preferredJobTypes = is_array($pjt) ? $pjt : explode(',', $profile['preferred_job_type']);
        }

        return [$preferredWorkTypes, $preferredJobTypes];
    }

    /**
     * Load dashboard KPI widgets (preferred categories, profile views, upcoming interviews) for a jobseeker.
     *
     * @return array{userPrefCats: array<int, array<string, mixed>>, prefCatIds: array<int, int>, totalViews: int, nextInterview: ?array<string, mixed>, upcomingInterviewsCount: int}
     */
    public function getDashboardInsights(int $userId, int $catLimit = 5): array {
        $userPrefCats = [];
        $prefCatIds = [];
        try {
            $prefStmt = $this->db->prepare("
                SELECT cat.id AS category_id, cat.name, cat.icon
                FROM jobseeker_preferred_categories jpc
                JOIN job_categories cat ON jpc.category_id = cat.id
                WHERE jpc.user_id = :uid
                ORDER BY cat.name ASC
            ");
            $prefStmt->execute(['uid' => $userId]);
            $allPrefCats = $prefStmt->fetchAll(PDO::FETCH_ASSOC);
            $prefCatIds = array_map(static fn($r): int => (int)$r['category_id'], $allPrefCats);
            $userPrefCats = array_slice($allPrefCats, 0, max(1, $catLimit));
        } catch (\Throwable $e) {
            error_log("SeekerAccountService::getDashboardInsights: Failed to load preferred categories: " . $e->getMessage());
        }

        $totalViews = 0;
        try {
            $vStmt = $this->db->prepare("SELECT COUNT(*) AS c FROM profile_views WHERE profile_user_id = :uid");
            $vStmt->execute(['uid' => $userId]);
            $totalViews = (int)($vStmt->fetch(PDO::FETCH_ASSOC)['c'] ?? 0);
        } catch (\Throwable $e) {
            error_log("[SeekerAccountService::getDashboardInsights]: Failed to load profile views: " . $e->getMessage());
        }

        $upcomingInterviewsCount = 0;
        $nextInterview = null;
        try {
            $ivStmt = $this->db->prepare("
                SELECT i.*, j.title AS job_title, c.name AS company_name, c.logo_path AS company_logo
                FROM interview_schedules i
                JOIN job_applications ja ON i.application_id = ja.id
                JOIN jobs j ON ja.job_id = j.id
                LEFT JOIN companies c ON j.company_id = c.id
                WHERE ja.jobseeker_id = :uid AND i.status IN ('scheduled', 'rescheduled') AND i.interview_date >= CURRENT_DATE()
                ORDER BY i.interview_date ASC, i.interview_time ASC
                LIMIT 1
            ");
            $ivStmt->execute(['uid' => $userId]);
            $nextInterview = $ivStmt->fetch(PDO::FETCH_ASSOC) ?: null;

            $ivCountStmt = $this->db->prepare("
                SELECT COUNT(*) AS c
                FROM interview_schedules i
                JOIN job_applications ja ON i.application_id = ja.id
                WHERE ja.jobseeker_id = :uid AND i.status IN ('scheduled', 'rescheduled') AND i.interview_date >= CURRENT_DATE()
            ");
            $ivCountStmt->execute(['uid' => $userId]);
            $upcomingInterviewsCount = (int)($ivCountStmt->fetch(PDO::FETCH_ASSOC)['c'] ?? 0);
        } catch (\Throwable $e) {
            error_log("[SeekerAccountService::getDashboardInsights]: Failed to load upcoming interviews: " . $e->getMessage());
        }

        return [
            'userPrefCats'            => $userPrefCats,
            'prefCatIds'              => $prefCatIds,
            'totalViews'              => $totalViews,
            'nextInterview'           => $nextInterview,
            'upcomingInterviewsCount' => $upcomingInterviewsCount,
        ];
    }

    /**
     * Fetch rows from a profile-scoped child table.
     *
     * @return array<int, array<string, mixed>>
     */
    private function fetchProfileSubRows(string $table, int $profileId): array {
        $stmt = $this->db->prepare("SELECT * FROM {$table} WHERE profile_id = ?");
        $stmt->execute([$profileId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
