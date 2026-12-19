<?php
/**
 * NexHire - Job Alert & Notification Dispatch Service
 * Handles matching job notifications to jobseekers based on their preferred categories & alert criteria.
 */
class JobAlertService {

    /**
     * Dispatch real-time in-app notifications and email alerts to all matching jobseekers for a published job.
     */
    public static function dispatchJobAlerts(int $jobId): array {
        $notifiedCount = 0;
        try {
            if (!class_exists('SeekerPreferenceService')) {
                $prefServicePath = dirname(__DIR__) . '/Services/SeekerPreferenceService.php';
                if (file_exists($prefServicePath)) {
                    require_once $prefServicePath;
                }
            }

            $db = getDB();

            // 1. Fetch the published active job (not expired)
            $stmt = $db->prepare("
                SELECT j.*, c.name as company_name,
                       st.name as loc_state, dst.name as loc_district,
                       COALESCE(NULLIF(j.city,''), NULLIF(vl.name,''), NULLIF(tk.name,''), NULLIF(dst.name,''), j.location_text) as loc_city,
                       cat.name as category_name
                FROM jobs j
                LEFT JOIN companies c ON j.company_id = c.id
                LEFT JOIN states st ON j.state_id = st.id
                LEFT JOIN districts dst ON j.district_id = dst.id
                LEFT JOIN talukas tk ON j.taluka_id = tk.id
                LEFT JOIN villages vl ON j.village_id = vl.id
                LEFT JOIN job_categories cat ON j.category_id = cat.id
                WHERE j.id = :id AND j.status = 'active' AND (j.deadline IS NULL OR j.deadline >= CURDATE())
                LIMIT 1
            ");
            $stmt->execute(['id' => $jobId]);
            $job = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$job) {
                return ['success' => false, 'notified_count' => 0, 'reason' => 'Job not found, inactive, or expired'];
            }

            $catId = (int)($job['category_id'] ?? 0);
            $recruiterId = (int)($job['recruiter_id'] ?? 0);
            $companyName = !empty($job['company_name']) ? $job['company_name'] : 'Top Company';
            $categoryName = !empty($job['category_name']) ? $job['category_name'] : 'Career';
            $locationText = !empty($job['loc_city']) ? $job['loc_city'] : (!empty($job['location_text']) ? $job['location_text'] : 'India');
            $jobTitle = $job['title'];
            $jobUrl = url('/jobs/' . $job['slug']);

            $subscriberIds = [];
            $seekerCtxCache = [];
            $getCtx = static function (int $uid, ?array $joinedRow = null) use (&$seekerCtxCache): ?array {
                if (isset($seekerCtxCache[$uid])) {
                    return $seekerCtxCache[$uid];
                }
                if (class_exists('SeekerPreferenceService')) {
                    if ($joinedRow !== null) {
                        $ctx = SeekerPreferenceService::buildContextFromJoinedRow($joinedRow, $uid);
                        if ($ctx !== null) {
                            $ctx['category_ids'] = $ctx['category_ids'] ?? [];
                            return $seekerCtxCache[$uid] = $ctx;
                        }
                    }
                    return $seekerCtxCache[$uid] = SeekerPreferenceService::getSeekerContext($uid);
                }
                return null;
            };

            // Track paused category alerts so explicitly deactivated alerts suppress auto-category notifications
            $pausedCategoryUsers = [];
            $activeAlertUsers = [];
            if ($catId > 0) {
                $pauseStmt = $db->prepare("
                    SELECT user_id, MAX(is_active) as has_active
                    FROM job_alerts
                    WHERE category_id = :cat_id
                    GROUP BY user_id
                ");
                $pauseStmt->execute(['cat_id' => $catId]);
                while ($pRow = $pauseStmt->fetch(PDO::FETCH_ASSOC)) {
                    $pUid = (int)$pRow['user_id'];
                    if ((int)$pRow['has_active'] === 0) {
                        $pausedCategoryUsers[$pUid] = true;
                    } else {
                        $activeAlertUsers[$pUid] = true;
                    }
                }
            }

            // 2a. Match explicit & registration-seeded job_alerts (location, city aliases, experience, work mode, keywords, salary)
            $stmtAlerts = $db->prepare("
                SELECT ja.*, u.id as matched_user_id,
                       cat.name as cat_name, st.name as state_name, dst.name as district_name,
                       jp.city as jp_city, jp.district as jp_district, jp.district_id as jp_district_id,
                       jp.state as jp_state, jp.state_id as jp_state_id, jp.country as jp_country,
                       jp.total_experience_years, jp.preferred_work_type, jp.work_mode_preference,
                       jp.preferred_job_type, jp.notification_preferences,
                       (SELECT COUNT(*) FROM jobseeker_experience je WHERE je.profile_id = jp.id) as exp_records
                FROM job_alerts ja
                JOIN users u ON ja.user_id = u.id
                LEFT JOIN jobseeker_profiles jp ON u.id = jp.user_id
                LEFT JOIN job_categories cat ON ja.category_id = cat.id
                LEFT JOIN states st ON ja.state_id = st.id
                LEFT JOIN districts dst ON ja.district_id = dst.id
                WHERE ja.is_active = 1
                  AND u.status = 'active'
                  AND u.role = 'jobseeker'
                  AND u.id != :recruiter_id
                  AND (ja.category_id = :cat_id OR ja.category_id IS NULL OR ja.category_id = 0)
            ");
            $stmtAlerts->execute([
                'recruiter_id' => $recruiterId,
                'cat_id'       => $catId,
            ]);

            while ($alertRow = $stmtAlerts->fetch(PDO::FETCH_ASSOC)) {
                $uid = (int)$alertRow['matched_user_id'];
                $ctx = $getCtx($uid, $alertRow);
                if (class_exists('SeekerPreferenceService')) {
                    if (SeekerPreferenceService::doesJobMatchAlertOrProfile($job, $alertRow, $ctx)) {
                        $subscriberIds[$uid] = true;
                    }
                } else {
                    $subscriberIds[$uid] = true;
                }
            }

            // 2b. Match preferred categories (enforcing experience, location/city alias, work mode, & opt-in status)
            if ($catId > 0) {
                $prefUsers = [];

                $stmt1 = $db->prepare("
                    SELECT u.id as matched_user_id,
                           jp.city as jp_city, jp.district as jp_district, jp.district_id as jp_district_id,
                           jp.state as jp_state, jp.state_id as jp_state_id, jp.country as jp_country,
                           jp.total_experience_years, jp.preferred_work_type, jp.work_mode_preference,
                           jp.preferred_job_type, jp.notification_preferences,
                           (SELECT COUNT(*) FROM jobseeker_experience je WHERE je.profile_id = jp.id) as exp_records
                    FROM jobseeker_preferred_categories jpc
                    JOIN users u ON jpc.user_id = u.id
                    LEFT JOIN jobseeker_profiles jp ON u.id = jp.user_id
                    WHERE jpc.category_id = :cat_id
                      AND u.status = 'active'
                      AND u.role = 'jobseeker'
                      AND u.id != :recruiter_id
                ");
                $stmt1->execute(['cat_id' => $catId, 'recruiter_id' => $recruiterId]);
                while ($row = $stmt1->fetch(PDO::FETCH_ASSOC)) {
                    $prefUsers[(int)$row['matched_user_id']] = $row;
                }

                $stmt2 = $db->prepare("
                    SELECT jp.user_id as matched_user_id, jp.preferred_categories,
                           jp.city as jp_city, jp.district as jp_district, jp.district_id as jp_district_id,
                           jp.state as jp_state, jp.state_id as jp_state_id, jp.country as jp_country,
                           jp.total_experience_years, jp.preferred_work_type, jp.work_mode_preference,
                           jp.preferred_job_type, jp.notification_preferences,
                           (SELECT COUNT(*) FROM jobseeker_experience je WHERE je.profile_id = jp.id) as exp_records
                    FROM jobseeker_profiles jp
                    JOIN users u ON jp.user_id = u.id
                    WHERE jp.preferred_categories IS NOT NULL
                      AND u.status = 'active'
                      AND u.role = 'jobseeker'
                      AND u.id != :recruiter_id
                ");
                $stmt2->execute(['recruiter_id' => $recruiterId]);
                while ($row = $stmt2->fetch(PDO::FETCH_ASSOC)) {
                    $cats = json_decode((string)($row['preferred_categories'] ?? '[]'), true);
                    if (is_array($cats) && (in_array($catId, $cats) || in_array((string)$catId, $cats))) {
                        $prefUsers[(int)$row['matched_user_id']] = $row;
                    }
                }

                foreach ($prefUsers as $uid => $uRow) {
                    if (isset($subscriberIds[$uid]) || isset($pausedCategoryUsers[$uid])) {
                        continue;
                    }
                    $ctx = $getCtx($uid, $uRow);
                    $emailJobsOptIn = (int)($ctx['notification_prefs']['email_jobs'] ?? 1);
                    if ($emailJobsOptIn === 0 && !isset($activeAlertUsers[$uid])) {
                        continue;
                    }
                    if (class_exists('SeekerPreferenceService')) {
                        if (SeekerPreferenceService::doesJobMatchAlertOrProfile($job, ['category_id' => $catId], $ctx)) {
                            $subscriberIds[$uid] = true;
                        }
                    } else {
                        $subscriberIds[$uid] = true;
                    }
                }
            }

            // 3. Dispatch In-App Notifications
            $expTag = ($job['experience_min'] === null || (float)$job['experience_min'] <= 1.0)
                ? 'Fresher Friendly'
                : (rtrim(rtrim(number_format((float)$job['experience_min'], 1), '0'), '.') . '+ yrs exp');
            $notifTitle = "🔔 New {$categoryName} Job: " . truncate($jobTitle, 45);
            $notifMsg = "{$companyName} just posted \"{$jobTitle}\" in {$locationText} ({$expTag}). Apply now!";
            $notifModel = new Notification();

            $subscriberIdList = array_values(array_unique(array_map('intval', array_keys($subscriberIds))));
            $alreadyNotifiedUsers = [];
            foreach (array_chunk($subscriberIdList, 500) as $idChunk) {
                $phUids = implode(',', array_fill(0, count($idChunk), '?'));
                $chkStmt = $db->prepare("SELECT user_id FROM notifications WHERE link = ? AND type = 'job_alert' AND user_id IN ({$phUids})");
                $chkStmt->execute(array_merge([$jobUrl], $idChunk));
                foreach ($chkStmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $notifiedUid) {
                    $alreadyNotifiedUsers[(int)$notifiedUid] = true;
                }
            }

            foreach ($subscriberIdList as $userId) {
                if (!isset($alreadyNotifiedUsers[$userId])) {
                    $notifModel->send(
                        $userId,
                        $notifTitle,
                        $notifMsg,
                        'job_alert',
                        $jobUrl,
                        'fa-briefcase'
                    );
                    $alreadyNotifiedUsers[$userId] = true;
                    $notifiedCount++;
                }
            }

            // 4. Trigger Email Alerts via Mailer
            if (class_exists('Mailer')) {
                Mailer::sendImmediateJobAlerts($jobId);
            }

            return ['success' => true, 'notified_count' => $notifiedCount];
        } catch (Exception $e) {
            error_log("JobAlertService error: " . $e->getMessage());
            return ['success' => false, 'notified_count' => $notifiedCount, 'error' => $e->getMessage()];
        }
    }

    /**
     * Fetch recent job alerts and total active alert count for the admin dashboard.
     *
     * @return array{alerts: array<int, array<string, mixed>>, totalActive: int}
     */
    public static function getAdminAlertsOverview(): array {
        $db = getDB();
        $alertsStmt = $db->query("SELECT ja.*, u.full_name, u.email, cat.name as category_name, st.name as location_name FROM job_alerts ja JOIN users u ON ja.user_id = u.id LEFT JOIN job_categories cat ON ja.category_id = cat.id LEFT JOIN states st ON ja.state_id = st.id ORDER BY ja.created_at DESC LIMIT 200");
        $alerts = $alertsStmt ? $alertsStmt->fetchAll(\PDO::FETCH_ASSOC) : [];
        $cntStmt = $db->query("SELECT COUNT(*) as c FROM job_alerts WHERE is_active = 1");
        $cntRow = $cntStmt ? $cntStmt->fetch(\PDO::FETCH_ASSOC) : false;
        return [
            'alerts' => $alerts,
            'totalActive' => (int)($cntRow['c'] ?? 0),
        ];
    }

    /**
     * Delete a job alert by ID.
     */
    public static function deleteAlertById(int $id): void {
        $db = getDB();
        $db->prepare("DELETE FROM job_alerts WHERE id = :id")->execute(['id' => $id]);
    }
}
