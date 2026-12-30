<?php
/**
 * NexHire - Fraud & Trust Safety Service
 * Manages fraud reports, unique tracking references, moderation enforcement, and victim protections.
 */
class FraudReportService {

    /**
     * Generate a globally unique, user-friendly fraud reference number.
     * Format: FR-XXXXXX-NNN (e.g., FR-9B2E4A-718)
     */
    public static function generateReference(?PDO $db = null): string {
        $db = $db ?: getDB();
        $stmt = $db->prepare("SELECT 1 FROM fraud_reports WHERE report_reference = ? LIMIT 1");

        for ($i = 0; $i < 10; $i++) {
            $candidate = 'FR-' . strtoupper(bin2hex(random_bytes(3))) . '-' . random_int(100, 999);
            $stmt->execute([$candidate]);
            if (!$stmt->fetch()) {
                return $candidate;
            }
        }
        return 'FR-' . strtoupper(bin2hex(random_bytes(4))) . '-' . random_int(1000, 9999);
    }

    /**
     * Submit a new fraud or scam report.
     */
    public static function fileReport(array $data): array {
        $db = getDB();
        $reference = self::generateReference($db);

        $targetType = in_array($data['target_type'] ?? '', ['job', 'company', 'message', 'user'], true)
            ? $data['target_type']
            : 'job';

        $targetId = !empty($data['target_id']) ? (int)$data['target_id'] : null;
        $reporterId = (int)($data['reporter_id'] ?? Session::userId());
        $reportedUserId = !empty($data['reported_user_id']) ? (int)$data['reported_user_id'] : null;
        $reportedCompanyId = !empty($data['reported_company_id']) ? (int)$data['reported_company_id'] : null;
        $reportedJobId = !empty($data['reported_job_id']) ? (int)$data['reported_job_id'] : null;
        $category = trim(strip_tags($data['category'] ?? 'other'));
        $description = trim(strip_tags($data['description'] ?? ''));
        $evidencePath = !empty($data['evidence_path']) ? trim($data['evidence_path']) : null;

        $stmt = $db->prepare("
            INSERT INTO fraud_reports (
                report_reference, reporter_id, target_type, target_id,
                reported_user_id, reported_company_id, reported_job_id,
                category, description, evidence_path, status, created_at
            ) VALUES (
                :ref, :rep_id, :target_type, :target_id,
                :r_uid, :r_cid, :r_jid,
                :cat, :desc, :evidence, 'open', NOW()
            )
        ");

        $stmt->execute([
            'ref' => $reference,
            'rep_id' => $reporterId,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'r_uid' => $reportedUserId,
            'r_cid' => $reportedCompanyId,
            'r_jid' => $reportedJobId,
            'cat' => $category,
            'desc' => $description,
            'evidence' => $evidencePath,
        ]);

        $reportId = (int)$db->lastInsertId();

        // Notify admins
        try {
            (new Notification())->sendToAdmins(
                'New Fraud Report (' . $reference . ')',
                "New {$category} report filed against {$targetType} #{$targetId}. Reference: {$reference}",
                'fraud_report',
                url('/admin/fraud-reports'),
                'fa-shield-alt'
            );
        } catch (\Throwable $e) {
            error_log("Failed sending admin fraud alert: " . $e->getMessage());
        }

        logActivity('fraud_report_filed', "User #{$reporterId} filed report {$reference} on {$targetType} #{$targetId}", 'fraud_report', $reportId);

        return [
            'id' => $reportId,
            'reference' => $reference
        ];
    }

    /**
     * Get reports filed by a specific user with target details.
     */
    public static function getReportsByUser(int $userId, int $page = 1, int $perPage = 15): array {
        $db = getDB();
        $page = max(1, $page);
        $offset = ($page - 1) * $perPage;

        $countStmt = $db->prepare("SELECT COUNT(*) FROM fraud_reports WHERE reporter_id = ?");
        $countStmt->execute([$userId]);
        $total = (int)$countStmt->fetchColumn();

        // Global status KPI counts across all pages for this user (BUG-A04-01)
        $statusCounts = ['open' => 0, 'investigating' => 0, 'action_taken' => 0, 'dismissed' => 0, 'resolved' => 0];
        $stStmt = $db->prepare("SELECT status, COUNT(*) as cnt FROM fraud_reports WHERE reporter_id = ? GROUP BY status");
        $stStmt->execute([$userId]);
        foreach ($stStmt->fetchAll(PDO::FETCH_ASSOC) as $sr) {
            $k = strtolower((string)($sr['status'] ?? ''));
            $statusCounts[$k] = (int)($sr['cnt'] ?? 0);
        }

        $stmt = $db->prepare("
            SELECT fr.*,
                   j.title AS job_title, j.slug AS job_slug,
                   c.name AS company_name, c.slug AS company_slug,
                   u.full_name AS reported_person_name
            FROM fraud_reports fr
            LEFT JOIN jobs j ON fr.reported_job_id = j.id
            LEFT JOIN companies c ON fr.reported_company_id = c.id
            LEFT JOIN users u ON fr.reported_user_id = u.id
            WHERE fr.reporter_id = ?
            ORDER BY fr.created_at DESC
            LIMIT ? OFFSET ?
        ");
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'data' => $items,
            'total' => $total,
            'status_counts' => $statusCounts,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => (int)ceil($total / $perPage)
        ];
    }

    /**
     * Execute admin enforcement on a fraud report.
     * Actions: warn, restrict, suspend, ban, dismiss
     * Scope: user (just recruiter), company (entire company + all recruiters + jobs)
     */
    public static function enforce(int $reportId, string $action, string $scope, string $notes, int $adminId): array {
        $db = getDB();
        $db->beginTransaction();
        try {
            $stmt = $db->prepare("SELECT * FROM fraud_reports WHERE id = ? FOR UPDATE");
            $stmt->execute([$reportId]);
            $report = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$report) {
                $db->rollBack();
                return ['success' => false, 'message' => 'Report not found.'];
            }

            $validActions = ['warn', 'restrict', 'suspend', 'ban', 'dismiss'];
            if (!in_array($action, $validActions, true)) {
                $db->rollBack();
                return ['success' => false, 'message' => 'Invalid enforcement action.'];
            }

            $validScopes = ['user', 'company', 'job'];
            if (!in_array($scope, $validScopes, true)) {
                $scope = 'user';
            }

            $reportedUserId = !empty($report['reported_user_id']) ? (int)$report['reported_user_id'] : null;
            $reportedCompanyId = !empty($report['reported_company_id']) ? (int)$report['reported_company_id'] : null;
            $reportedJobId = !empty($report['reported_job_id']) ? (int)$report['reported_job_id'] : null;

            if ($action === 'dismiss') {
                $upd = $db->prepare("
                    UPDATE fraud_reports 
                    SET status = 'dismissed', action_taken = 'dismissed', admin_notes = :notes,
                        resolved_by = :aid, resolved_at = NOW()
                    WHERE id = :id
                ");
                $upd->execute(['notes' => $notes, 'aid' => $adminId, 'id' => $reportId]);
                $db->commit();
                return ['success' => true, 'message' => 'Report dismissed.'];
            }

            // Execute penal actions
            if (in_array($action, ['suspend', 'ban'], true)) {
                $newStatus = ($action === 'ban') ? 'banned' : 'suspended';

                // 1. Sanction User & Kill Sessions
                if ($reportedUserId) {
                    $uStmt = $db->prepare("
                        UPDATE users 
                        SET status = :status, session_version = session_version + 1, remember_token = NULL 
                        WHERE id = :uid
                    ");
                    $uStmt->execute(['status' => $newStatus, 'uid' => $reportedUserId]);
                }

                // 2. If scope is company, suspend company and all company recruiters
                if ($scope === 'company' && $reportedCompanyId) {
                    $db->prepare("UPDATE companies SET is_active = 0, status = 'inactive' WHERE id = ?")->execute([$reportedCompanyId]);

                    // Terminate all recruiters under this company
                    $recStmt = $db->prepare("
                        UPDATE users u
                        INNER JOIN recruiter_profiles rp ON u.id = rp.user_id
                        SET u.status = :status, u.session_version = u.session_version + 1, u.remember_token = NULL
                        WHERE rp.company_id = :cid
                    ");
                    $recStmt->execute(['status' => $newStatus, 'cid' => $reportedCompanyId]);

                    // Remove all jobs of this company
                    $db->prepare("UPDATE jobs SET status = 'removed' WHERE company_id = ? AND status IN ('active', 'pending_review', 'paused')")->execute([$reportedCompanyId]);

                    // Cascade to cancel all active ad campaigns for this company immediately
                    if (class_exists('AdMarketplaceService') || file_exists(dirname(__DIR__) . '/Services/AdMarketplaceService.php')) {
                        require_once dirname(__DIR__) . '/Services/AdMarketplaceService.php';
                        AdMarketplaceService::cascadeCompanySuspension($reportedCompanyId);
                    }

                    // Notify all candidates with active applications at this company neutrally
                    $appsStmt = $db->prepare("
                        SELECT DISTINCT ja.jobseeker_id, j.title 
                        FROM job_applications ja
                        INNER JOIN jobs j ON ja.job_id = j.id
                        WHERE j.company_id = ?
                    ");
                    $appsStmt->execute([$reportedCompanyId]);
                    $apps = $appsStmt->fetchAll(PDO::FETCH_ASSOC);
                    $notif = new Notification();
                    foreach ($apps as $app) {
                        $notif->send(
                            (int)$app['jobseeker_id'],
                            'Job Listing Removed',
                            'The job opening "' . $app['title'] . '" is no longer available as the employer is undergoing trust & compliance review.',
                            'system',
                            url('/seeker/applications'),
                            'fa-info-circle'
                        );
                    }
                } elseif ($scope === 'user' && $reportedUserId) {
                    // User scope: remove all active/pending/paused listings and ads belonging to sanctioned user
                    $db->prepare("UPDATE jobs SET status = 'removed', is_featured = 0 WHERE recruiter_id = ? AND status IN ('active', 'pending_review', 'paused')")->execute([$reportedUserId]);
                    $db->prepare("
                        UPDATE ad_bookings
                        SET status = 'cancelled',
                            rejection_reason = 'Account suspended/banned for trust & safety violations',
                            updated_at = NOW()
                        WHERE user_id = ? AND status IN ('active', 'paid_pending_review', 'scheduled')
                    ")->execute([$reportedUserId]);
                    if ($reportedJobId) {
                        $db->prepare("UPDATE jobs SET status = 'removed' WHERE id = ?")->execute([$reportedJobId]);
                        if (class_exists('AdMarketplaceService') || file_exists(dirname(__DIR__) . '/Services/AdMarketplaceService.php')) {
                            require_once dirname(__DIR__) . '/Services/AdMarketplaceService.php';
                            AdMarketplaceService::cascadeJobStateChange($reportedJobId, 'removed');
                        }
                    }
                } elseif ($reportedJobId) {
                    // Job scope: remove only the specific reported job
                    $db->prepare("UPDATE jobs SET status = 'removed' WHERE id = ?")->execute([$reportedJobId]);
                    if (class_exists('AdMarketplaceService') || file_exists(dirname(__DIR__) . '/Services/AdMarketplaceService.php')) {
                        require_once dirname(__DIR__) . '/Services/AdMarketplaceService.php';
                        AdMarketplaceService::cascadeJobStateChange($reportedJobId, 'removed');
                    }
                }
            } elseif ($action === 'warn') {
                if ($reportedUserId) {
                    $brand = function_exists('siteBrandName') ? siteBrandName() : 'Platform';
                    (new Notification())->send(
                        $reportedUserId,
                        'Platform Policy Warning',
                        "A warning has been issued to your account regarding compliance with {$brand} recruiting rules: " . $notes,
                        'system',
                        url('/recruiter/dashboard'),
                        'fa-exclamation-triangle'
                    );
                }
            } elseif ($action === 'restrict') {
                if ($reportedUserId) {
                    // Restrict posting ability
                    $db->prepare("UPDATE users SET status = 'pending_verification', session_version = session_version + 1 WHERE id = ?")->execute([$reportedUserId]);
                }
            }

            // Update report record
            $updReport = $db->prepare("
                UPDATE fraud_reports 
                SET status = 'resolved', action_taken = :act, enforcement_scope = :scope,
                    admin_notes = :notes, resolved_by = :aid, resolved_at = NOW()
                WHERE id = :id
            ");
            $updReport->execute([
                'act' => $action,
                'scope' => $scope,
                'notes' => $notes,
                'aid' => $adminId,
                'id' => $reportId
            ]);

            // Notify reporter about resolution
            if (!empty($report['reporter_id'])) {
                $ref = $report['report_reference'] ?: 'FR-' . $report['id'];
                (new Notification())->send(
                    (int)$report['reporter_id'],
                    'Report Resolved (' . $ref . ')',
                    'Your safety report (' . $ref . ') has been investigated and our trust & moderation team has taken action. Thank you for protecting the community.',
                    'system',
                    url('/seeker/fraud-reports'),
                    'fa-check-circle'
                );
            }

            logActivity('fraud_enforced', "Admin #{$adminId} enforced {$action} ({$scope}) on report #{$reportId}", 'fraud_report', $reportId);

            $db->commit();
            if (class_exists('CacheInvalidator')) {
                if ($reportedUserId) {
                    CacheInvalidator::onUserMutated($reportedUserId);
                }
                if ($reportedCompanyId) {
                    CacheInvalidator::onCompanyMutated($reportedCompanyId);
                }
            }
            return ['success' => true, 'message' => "Enforcement action '{$action}' applied successfully."];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log("Failed enforcing fraud report #{$reportId}: " . $e->getMessage());
            return ['success' => false, 'message' => 'Enforcement failed: ' . $e->getMessage()];
        }
    }

    /**
     * Record a high-priority contact support ticket alongside a user job fraud report.
     */
    public static function createFraudSupportTicket(
        string $name,
        string $email,
        string $phone,
        string $subject,
        string $message,
        string $ipAddress
    ): void {
        $db = getDB();
        $encPhone = class_exists(\App\Core\Crypto::class)
            ? \App\Core\Crypto::encryptField($phone, 'contact_messages.phone', false)
            : $phone;
        $stmt = $db->prepare(
            "INSERT INTO contact_messages (name, email, phone, subject, message, ticket_type, priority, ip_address)
             VALUES (:name, :email, :phone, :subject, :message, 'ticket', 'high', :ip)"
        );
        $stmt->execute([
            'name'    => $name,
            'email'   => $email,
            'phone'   => $encPhone,
            'subject' => $subject,
            'message' => $message,
            'ip'      => $ipAddress,
        ]);
    }
}
