<?php
/**
 * NexHire - Profile View Service
 * Authoritative, server-side tracking of candidate profile views with atomic deduplication.
 * Prevents self-views, guest views, blocked company views, hidden candidate leaks, and race conditions.
 */

class ProfileViewService {

    /**
     * Record a profile view if authorized and not within deduplication cooldown.
     * 
     * @param int $candidateUserId Target candidate's user ID
     * @param int $viewerUserId Viewing user's ID
     * @param string $viewerRole Viewer's role (e.g. 'recruiter', 'admin')
     * @param int $cooldownSeconds Deduplication window in seconds (default 3600 = 1 hour)
     * @return bool True if a new view was recorded, false if ignored/deduplicated/blocked
     */
    public static function recordView(int $candidateUserId, int $viewerUserId, string $viewerRole = 'recruiter', int $cooldownSeconds = 3600): bool {
        // 1. Self-view guard: Candidate viewing own profile MUST NEVER be counted
        if ($candidateUserId <= 0 || $viewerUserId <= 0 || $candidateUserId === $viewerUserId) {
            return false;
        }

        $db = getDB();

        // 2. Viewer status guard: Viewer must be active
        $viewerStmt = $db->prepare("SELECT id, status, role FROM users WHERE id = ? LIMIT 1");
        $viewerStmt->execute([$viewerUserId]);
        $viewer = $viewerStmt->fetch(PDO::FETCH_ASSOC);

        if (!$viewer || $viewer['status'] !== 'active') {
            return false;
        }

        // 3. Blocked company guard: If candidate blocked viewer's company, abort immediately
        $recStmt = $db->prepare("SELECT company_id FROM recruiter_profiles WHERE user_id = ? LIMIT 1");
        $recStmt->execute([$viewerUserId]);
        $compRow = $recStmt->fetch(PDO::FETCH_ASSOC);
        $companyId = $compRow ? (int)($compRow['company_id'] ?? 0) : 0;

        if ($companyId > 0) {
            $blockCheck = $db->prepare("
                SELECT id FROM blocked_companies 
                WHERE user_id = ? AND company_id = ? 
                LIMIT 1
            ");
            $blockCheck->execute([$candidateUserId, $companyId]);
            if ($blockCheck->fetch()) {
                return false; // Blocked recruiters cannot view candidate profile and cannot generate view logs
            }
        }

        // 4. Hidden candidate guard: If candidate profile is hidden from recruiters,
        // viewing is only permitted if candidate has an active application to viewer's job
        $candStmt = $db->prepare("
            SELECT jp.is_visible_to_recruiters, u.status 
            FROM jobseeker_profiles jp
            JOIN users u ON jp.user_id = u.id
            WHERE jp.user_id = ? LIMIT 1
        ");
        $candStmt->execute([$candidateUserId]);
        $candidate = $candStmt->fetch(PDO::FETCH_ASSOC);

        if (!$candidate || $candidate['status'] !== 'active') {
            return false;
        }

        $isVisible = ($candidate['is_visible_to_recruiters'] === null || (int)$candidate['is_visible_to_recruiters'] === 1);
        if (!$isVisible) {
            // Check if candidate applied to any job posted by this recruiter
            $appCheck = $db->prepare("
                SELECT a.id 
                FROM job_applications a
                JOIN jobs j ON a.job_id = j.id
                WHERE a.jobseeker_id = ? AND j.recruiter_id = ?
                LIMIT 1
            ");
            $appCheck->execute([$candidateUserId, $viewerUserId]);
            if (!$appCheck->fetch()) {
                return false; // Hidden candidate cannot be viewed by cold search
            }
        }

        // 5. Atomic Deduplication & Anti-Race Insert:
        // Enforce cooldown window (e.g. 1 hour) using a single atomic conditional insert
        $roleSafe = in_array($viewerRole, ['recruiter', 'admin']) ? $viewerRole : 'recruiter';
        $cooldownInt = max(1, (int)$cooldownSeconds);
        
        try {
            $insertStmt = $db->prepare("
                INSERT INTO profile_views (profile_user_id, viewer_id, viewer_role, viewed_at)
                SELECT :puid, :vid, :role, NOW()
                FROM (SELECT 1) AS dummy
                WHERE NOT EXISTS (
                    SELECT 1 FROM profile_views
                    WHERE profile_user_id = :puid_check
                      AND viewer_id = :vid_check
                      AND viewed_at >= DATE_SUB(NOW(), INTERVAL {$cooldownInt} SECOND)
                )
            ");
            $insertStmt->execute([
                'puid'       => $candidateUserId,
                'vid'        => $viewerUserId,
                'role'       => $roleSafe,
                'puid_check' => $candidateUserId,
                'vid_check'  => $viewerUserId
            ]);

            return $insertStmt->rowCount() > 0;
        } catch (\Throwable $e) {
            error_log("ProfileViewService: Failed to record view: " . $e->getMessage());
            return false;
        }
    }
}
