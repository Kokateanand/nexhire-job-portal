<?php
/**
 * NexHire — Job Expiration Service
 * Handles automatic expiration of jobs past their deadlines,
 * exact boundary and timezone handling, idempotency, and recruiter notifications.
 */
class JobExpirationService {

    /**
     * Expire all active jobs with deadline strictly before the reference date/time.
     * 
     * @param string|null $referenceDate Y-m-d format. If null, defaults to today in timezone.
     * @param DateTimeZone|null $tz Timezone. If null, defaults to system timezone.
     * @return array Summary of expired jobs and notifications sent.
     */
    public static function expirePastDeadlineJobs(?string $referenceDate = null, ?DateTimeZone $tz = null): array {
        $db = getDB();
        
        if ($tz === null) {
            $tz = new DateTimeZone(date_default_timezone_get() ?: 'Asia/Kolkata');
        }
        
        if ($referenceDate === null) {
            $now = new DateTime('now', $tz);
            $referenceDate = $now->format('Y-m-d');
        }

        // Select active jobs past deadline
        // Boundary rule: deadline is DATE (e.g. 2026-09-13). It remains active through 23:59:59 of that date.
        // It expires when referenceDate > deadline (i.e. starting 00:00:00 on 2026-09-14).
        $stmt = $db->prepare("
            SELECT id, recruiter_id, title, deadline, status 
            FROM jobs 
            WHERE status = 'active' 
              AND deadline IS NOT NULL 
              AND deadline != '' 
              AND deadline != '0000-00-00' 
              AND deadline < :refDate
            ORDER BY id ASC
        ");
        $stmt->execute(['refDate' => $referenceDate]);
        $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $expiredJobs = [];
        $notificationsSent = 0;

        if (!empty($jobs)) {
            $jobIds = array_column($jobs, 'id');
            $placeholders = implode(',', array_fill(0, count($jobIds), '?'));
            
            // Single batch update query to expire all overdue jobs simultaneously
            $batchUpdateStmt = $db->prepare("UPDATE jobs SET status = 'expired', updated_at = NOW() WHERE id IN ({$placeholders}) AND status = 'active'");
            $batchUpdateStmt->execute($jobIds);
            $expiredJobs = array_map('intval', $jobIds);

            // Cascade expiration to featured ad bookings and SEO index status
            $adSvcPath = __DIR__ . '/AdMarketplaceService.php';
            if (class_exists('AdMarketplaceService') || file_exists($adSvcPath)) {
                require_once $adSvcPath;
                foreach ($expiredJobs as $expiredId) {
                    AdMarketplaceService::cascadeJobStateChange($expiredId, 'expired');
                }
            }
            if (class_exists('SeoService')) {
                foreach ($expiredJobs as $expiredId) {
                    try {
                        \SeoService::onJobChanged($expiredId, 'delete');
                    } catch (\Throwable $e) {
                        error_log('[JobExpirationService] SeoService::onJobChanged failed for job #' . $expiredId . ': ' . $e->getMessage());
                    }
                }
            }

            // Invalidate cached job statistics and categories
            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onJobMutated();
                foreach ($jobIds as $expiredId) {
                    CacheInvalidator::onJobMutated((int)$expiredId);
                }
            } elseif (class_exists('Cache')) {
                Cache::forget('active_categories_with_counts');
                Cache::forget('homepage_stats_summary');
            }

            // Pre-fetch existing job_expired notifications in one batch query instead of N per-job checks
            $candidateLinks = [];
            foreach ($jobs as $j) {
                $candidateLinks[] = '/recruiter/jobs/edit/' . $j['id'];
                $candidateLinks[] = '/recruiter/jobs/' . $j['id'];
            }
            $candidateLinks = array_values(array_unique($candidateLinks));
            $alreadyNotified = [];
            $phLinks = implode(',', array_fill(0, count($candidateLinks), '?'));
            $chkStmt = $db->prepare("SELECT user_id, link FROM notifications WHERE type = 'job_expired' AND link IN ({$phLinks})");
            $chkStmt->execute($candidateLinks);
            foreach ($chkStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $nrow) {
                $jobRefId = preg_replace('/^.*\/(\d+)$/', '$1', (string)$nrow['link']);
                $alreadyNotified[((int)$nrow['user_id']) . '|' . (string)$jobRefId] = true;
            }

            $insNotif = $db->prepare("
                INSERT INTO notifications (user_id, title, message, type, icon, link, is_read, created_at)
                VALUES (:uid, :title, :message, 'job_expired', 'clock', :link, 0, NOW())
            ");

            foreach ($jobs as $job) {
                // Send in-app notification to recruiter if recruiter_id exists
                if (!empty($job['recruiter_id'])) {
                    $link = '/recruiter/jobs/edit/' . $job['id'];
                    $key = ((int)$job['recruiter_id']) . '|' . ((string)$job['id']);

                    if (!isset($alreadyNotified[$key])) {
                        $insNotif->execute([
                            'uid' => $job['recruiter_id'],
                            'title' => 'Job Posting Expired: ' . $job['title'],
                            'message' => 'Your job listing "' . $job['title'] . '" expired on ' . $job['deadline'] . '. You can renew or update the deadline in your dashboard.',
                            'link' => $link
                        ]);
                        $alreadyNotified[$key] = true;
                        $notificationsSent++;
                    }
                }
            }
        }

        return [
            'reference_date' => $referenceDate,
            'expired_count' => count($expiredJobs),
            'expired_job_ids' => $expiredJobs,
            'notifications_sent' => $notificationsSent
        ];
    }
}
