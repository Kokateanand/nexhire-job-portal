<?php
/**
 * NexHire - KycService
 * Domain service managing employer KYC verification, company document reviews,
 * recruiter profile moderation, change requests, and compliance audit logs.
 */
class KycService {

    protected PDO $db;
    protected Company $companyModel;

    public function __construct() {
        $this->db = getDB();
        $this->companyModel = new Company();
    }

    /**
     * Notify all active (non-deleted) recruiter users linked to a company.
     * Joining users prevents FK errors when legacy/orphaned recruiter_profiles rows exist.
     */
    private function notifyCompanyRecruiters(
        int $companyId,
        string $title,
        string $message,
        string $type,
        string $icon
    ): void {
        if ($companyId <= 0 || !class_exists('NotificationService')) {
            return;
        }
        $stmt = $this->db->prepare("
            SELECT DISTINCT rp.user_id
            FROM recruiter_profiles rp
            INNER JOIN users u ON u.id = rp.user_id
            WHERE rp.company_id = ? AND u.status != 'deleted'
        ");
        $stmt->execute([$companyId]);
        $userIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (empty($userIds)) {
            return;
        }
        $notifService = new NotificationService();
        $targetUrl = url('/recruiter/approval');
        foreach ($userIds as $uid) {
            $notifService->send((int)$uid, $title, $message, $type, $targetUrl, $icon);
            if (class_exists('Cache')) {
                Cache::forget('rec_kpi_' . (int)$uid);
                Cache::forget('notif_sync_fp_' . (int)$uid);
            }
        }
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onCompanyMutated($companyId);
        }
    }

    /**
     * Toggle company verified status
     */
    public function toggleCompanyVerification(int $companyId, int $adminUserId): array {
        $company = $this->companyModel->findById($companyId);
        if (!$company) {
            return ['success' => false, 'error' => 'Company not found.'];
        }

        $newStatus = $company['is_verified'] ? 0 : 1;
        $this->companyModel->update($companyId, [
            'is_verified' => $newStatus,
            'verified_at' => $newStatus ? date('Y-m-d H:i:s') : null,
            'status'      => 'active'
        ]);

        logActivity('company_verified', "Company #{$companyId} verification toggled to {$newStatus} by admin #{$adminUserId}", 'company', $companyId);
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onCompanyMutated($companyId);
        }

        // Notify company recruiter if available
        if (!empty($company['user_id']) && class_exists('NotificationService')) {
            $msg = $newStatus ? 'Your company profile has been officially verified!' : 'Your company verification badge has been removed.';
            (new NotificationService())->send(
                (int)$company['user_id'],
                $newStatus ? 'Company Verified' : 'Verification Update',
                $msg,
                'company_verified',
                url('/recruiter/profile'),
                $newStatus ? 'fa-check-circle' : 'fa-info-circle'
            );
        }

        return [
            'success'     => true,
            'is_verified' => $newStatus,
            'message'     => $newStatus ? 'Company verified successfully!' : 'Company verification removed.'
        ];
    }

    /**
     * Verify a specific company document
     */
    public function verifyCompanyDocument(int $companyId, string $docType = 'company_document', int $adminUserId = 0): array {
        if ($companyId <= 0) {
            return ['success' => false, 'error' => 'Invalid company identifier.'];
        }

        $this->db->beginTransaction();
        try {
            // Concurrency serialization with pessimistic row lock
            $stmt = $this->db->prepare("SELECT id, name, company_document_path, company_document_status, is_verified FROM companies WHERE id = ? FOR UPDATE");
            $stmt->execute([$companyId]);
            $company = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$company) {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Company not found.'];
            }

            // Missing document check: cannot verify non-existent document
            if (empty($company['company_document_path'])) {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Cannot verify: No document has been uploaded for this company.'];
            }

            // Duplicate click / already verified guard
            if ($company['company_document_status'] === 'verified' && (int)$company['is_verified'] === 1) {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Company document is already verified. Duplicate decision rejected.', 'already_verified' => true];
            }

            $updateStmt = $this->db->prepare("UPDATE companies SET company_document_status = 'verified', company_document_notes = NULL, is_verified = 1, status = 'active', verified_at = NOW() WHERE id = ?");
            $updateStmt->execute([$companyId]);
            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onCompanyMutated($companyId);
            }

            $this->notifyCompanyRecruiters(
                $companyId,
                'Company Verified',
                'Your company document verification was approved. Your company has received the Verified Employer badge.',
                'company_verified',
                'fa-certificate'
            );

            logActivity('company_verified', "Company #{$companyId} document approved by admin #{$adminUserId}", 'company', $companyId);
            $this->db->commit();

            return ['success' => true, 'message' => 'Company verification document approved!'];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return ['success' => false, 'error' => 'Failed to approve document: ' . $e->getMessage()];
        }
    }

    /**
     * Reject a company document with a required reason
     */
    public function rejectCompanyDocument(int $companyId, string $docType = 'company_document', string $reason = '', int $adminUserId = 0): array {
        if ($companyId <= 0) {
            return ['success' => false, 'error' => 'Invalid company identifier.'];
        }

        $cleanReason = trim($reason) ?: 'Document does not meet verification requirements.';

        $this->db->beginTransaction();
        try {
            // Concurrency serialization with pessimistic row lock
            $stmt = $this->db->prepare("SELECT id, name, company_document_path, company_document_status, is_verified FROM companies WHERE id = ? FOR UPDATE");
            $stmt->execute([$companyId]);
            $company = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$company) {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Company not found.'];
            }

            // Missing document check: cannot reject non-existent document
            if (empty($company['company_document_path'])) {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Cannot reject: No document has been uploaded for this company.'];
            }

            // Duplicate click / already rejected guard
            if ($company['company_document_status'] === 'rejected' && (int)$company['is_verified'] === 0) {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Company document is already rejected. Duplicate decision rejected.', 'already_rejected' => true];
            }

            $updateStmt = $this->db->prepare("UPDATE companies SET company_document_status = 'rejected', company_document_notes = ?, is_verified = 0 WHERE id = ?");
            $updateStmt->execute([$cleanReason, $companyId]);

            // Real-time moderation cascade: immediately pause all active jobs for rejected company
            $pauseJobsStmt = $this->db->prepare("UPDATE jobs SET status = 'paused' WHERE company_id = ? AND status = 'active'");
            $pauseJobsStmt->execute([$companyId]);

            // Real-time ad cascade: immediately cancel active/scheduled promotions for rejected company
            if (class_exists('AdMarketplaceService') || file_exists(__DIR__ . '/AdMarketplaceService.php')) {
                require_once __DIR__ . '/AdMarketplaceService.php';
                AdMarketplaceService::cascadeCompanySuspension($companyId);
            }

            $this->notifyCompanyRecruiters(
                $companyId,
                'Document Rejected',
                "Your company document was rejected: {$cleanReason}. Please upload a clear, valid document.",
                'doc_rejected',
                'fa-times-circle'
            );

            logActivity('company_rejected', "Company #{$companyId} document rejected by admin #{$adminUserId}: {$cleanReason}", 'company', $companyId);
            $this->db->commit();

            return ['success' => true, 'message' => 'Company verification document rejected.'];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return ['success' => false, 'error' => 'Failed to reject document: ' . $e->getMessage()];
        }
    }

    /**
     * Request changes on company verification submission
     */
    public function requestChanges(int $companyId, string $feedback, int $adminUserId): array {
        if ($companyId <= 0) {
            return ['success' => false, 'error' => 'Invalid company identifier.'];
        }

        $cleanFeedback = trim($feedback);
        if (empty($cleanFeedback)) {
            return ['success' => false, 'error' => 'Feedback notes are required.'];
        }

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("SELECT id, name, company_document_path, company_document_status FROM companies WHERE id = ? FOR UPDATE");
            $stmt->execute([$companyId]);
            $company = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$company) {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Company not found.'];
            }

            if (empty($company['company_document_path'])) {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Cannot request changes: No document has been submitted yet.'];
            }

            $updateStmt = $this->db->prepare("UPDATE companies SET company_document_status = 'changes_requested', company_document_notes = ?, is_verified = 0 WHERE id = ?");
            $updateStmt->execute([$cleanFeedback, $companyId]);

            logActivity('company_changes_requested', "Changes requested for company #{$companyId} by admin #{$adminUserId}: {$cleanFeedback}", 'company', $companyId);

            $this->notifyCompanyRecruiters(
                $companyId,
                'Verification Changes Requested',
                "The administrator requested updates to your company document: {$cleanFeedback}",
                'verification_changes',
                'fa-edit'
            );

            $this->db->commit();
            return ['success' => true, 'message' => 'Change request sent to company.'];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return ['success' => false, 'error' => 'Failed to request changes: ' . $e->getMessage()];
        }
    }

    /**
     * Approve recruiter account and owner documents
     */
    public function approveRecruiter(int $userId, int $adminUserId): array {
        if ($userId <= 0) {
            return ['success' => false, 'error' => 'Invalid user identifier.'];
        }

        $this->db->beginTransaction();
        try {
            // Concurrency serialization with pessimistic row lock
            $stmt = $this->db->prepare("SELECT user_id, company_id, owner_document_path, owner_document_status FROM recruiter_profiles WHERE user_id = ? FOR UPDATE");
            $stmt->execute([$userId]);
            $rp = $stmt->fetch(PDO::FETCH_ASSOC);

            $stmtUser = $this->db->prepare("SELECT id, status, role FROM users WHERE id = ? FOR UPDATE");
            $stmtUser->execute([$userId]);
            $user = $stmtUser->fetch(PDO::FETCH_ASSOC);

            if (!$user || !$rp) {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Recruiter account not found.'];
            }

            // Missing document check
            if (empty($rp['owner_document_path'])) {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Cannot approve: No owner identity document has been uploaded for this recruiter.'];
            }

            // Duplicate decision guard
            if ($rp['owner_document_status'] === 'approved' && $user['status'] === 'active') {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Recruiter account is already approved. Duplicate decision rejected.', 'already_approved' => true];
            }

            $updateRp = $this->db->prepare("UPDATE recruiter_profiles SET owner_document_status = 'approved', owner_document_notes = NULL WHERE user_id = ?");
            $updateRp->execute([$userId]);

            $updateUser = $this->db->prepare("UPDATE users SET status = 'active' WHERE id = ?");
            $updateUser->execute([$userId]);

            if (class_exists('NotificationService')) {
                (new NotificationService())->send(
                    $userId,
                    'Account Approved',
                    'Your recruiter account has been approved. You can now access your recruiter dashboard and post jobs.',
                    'system',
                    url('/recruiter/dashboard'),
                    'fa-check-circle'
                );
            }

            logActivity('recruiter_approved', "Recruiter #{$userId} approved by admin #{$adminUserId}", 'user', $userId);
            $this->db->commit();
            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onUserMutated($userId);
                CacheInvalidator::onCompanyMutated(null);
            }

            return ['success' => true, 'message' => 'Recruiter account approved successfully!'];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return ['success' => false, 'error' => 'Failed to approve recruiter: ' . $e->getMessage()];
        }
    }

    /**
     * Reject recruiter account and owner documents
     */
    public function rejectRecruiter(int $userId, string $reason, int $adminUserId): array {
        if ($userId <= 0) {
            return ['success' => false, 'error' => 'Invalid user identifier.'];
        }

        $cleanReason = trim($reason) ?: 'Recruiter identity document rejected.';

        $this->db->beginTransaction();
        try {
            // Concurrency serialization with pessimistic row lock
            $stmt = $this->db->prepare("SELECT user_id, company_id, owner_document_path, owner_document_status FROM recruiter_profiles WHERE user_id = ? FOR UPDATE");
            $stmt->execute([$userId]);
            $rp = $stmt->fetch(PDO::FETCH_ASSOC);

            $stmtUser = $this->db->prepare("SELECT id, status, role FROM users WHERE id = ? FOR UPDATE");
            $stmtUser->execute([$userId]);
            $user = $stmtUser->fetch(PDO::FETCH_ASSOC);

            if (!$user || !$rp) {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Recruiter account not found.'];
            }

            // Missing document check
            if (empty($rp['owner_document_path'])) {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Cannot reject: No owner identity document found for this recruiter.'];
            }

            // Duplicate decision guard
            if ($rp['owner_document_status'] === 'rejected') {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Recruiter account is already rejected. Duplicate decision rejected.', 'already_rejected' => true];
            }

            $updateRp = $this->db->prepare("UPDATE recruiter_profiles SET owner_document_status = 'rejected', owner_document_notes = ? WHERE user_id = ?");
            $updateRp->execute([$cleanReason, $userId]);

            // Moderation cascade: pause any active jobs for rejected recruiter
            $pauseJobsStmt = $this->db->prepare("UPDATE jobs SET status = 'paused' WHERE recruiter_id = ? AND status = 'active'");
            $pauseJobsStmt->execute([$userId]);

            // Ad moderation cascade: cancel active/scheduled promotions for rejected recruiter
            if (class_exists('AdMarketplaceService') || file_exists(__DIR__ . '/AdMarketplaceService.php')) {
                require_once __DIR__ . '/AdMarketplaceService.php';
                if (!empty($rp['company_id'])) {
                    AdMarketplaceService::cascadeCompanySuspension((int)$rp['company_id']);
                }
                $this->db->prepare("
                    UPDATE ad_bookings 
                    SET status = 'cancelled', 
                        rejection_reason = 'Recruiter account verification rejected',
                        updated_at = NOW() 
                    WHERE user_id = ? AND status IN ('active', 'paid_pending_review', 'scheduled')
                ")->execute([$userId]);
            }

            if (class_exists('NotificationService')) {
                (new NotificationService())->send(
                    $userId,
                    'Account Approval Rejected',
                    'Your recruiter account approval has been rejected. Reason: ' . $cleanReason,
                    'system',
                    url('/recruiter/approval'),
                    'fa-times-circle'
                );
            }

            logActivity('recruiter_rejected', "Recruiter #{$userId} rejected by admin #{$adminUserId}. Reason: {$cleanReason}", 'user', $userId);
            $this->db->commit();
            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onUserMutated($userId);
                CacheInvalidator::onCompanyMutated(null);
            }

            return ['success' => true, 'message' => 'Recruiter account rejected.'];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return ['success' => false, 'error' => 'Failed to reject recruiter: ' . $e->getMessage()];
        }
    }

    /**
     * Request changes on recruiter owner document
     */
    public function requestRecruiterChanges(int $userId, string $feedback, int $adminUserId): array {
        if ($userId <= 0) {
            return ['success' => false, 'error' => 'Invalid user identifier.'];
        }

        $cleanFeedback = trim($feedback);
        if (empty($cleanFeedback)) {
            return ['success' => false, 'error' => 'Feedback notes are required.'];
        }

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("SELECT user_id, company_id, owner_document_path, owner_document_status FROM recruiter_profiles WHERE user_id = ? FOR UPDATE");
            $stmt->execute([$userId]);
            $rp = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$rp) {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Recruiter profile not found.'];
            }

            if (empty($rp['owner_document_path'])) {
                $this->db->rollBack();
                return ['success' => false, 'error' => 'Cannot request changes: No document has been submitted yet.'];
            }

            $updateStmt = $this->db->prepare("UPDATE recruiter_profiles SET owner_document_status = 'changes_requested', owner_document_notes = ? WHERE user_id = ?");
            $updateStmt->execute([$cleanFeedback, $userId]);

            if (class_exists('NotificationService')) {
                (new NotificationService())->send(
                    $userId,
                    'Changes Requested for Account Approval',
                    'Action Required: ' . $cleanFeedback,
                    'system',
                    url('/recruiter/approval'),
                    'fa-exclamation-circle'
                );
            }

            logActivity('recruiter_changes_requested', "Changes requested for recruiter #{$userId} by admin #{$adminUserId}. Notes: {$cleanFeedback}", 'user', $userId);
            $this->db->commit();
            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onUserMutated($userId);
                CacheInvalidator::onCompanyMutated(null);
            }

            return ['success' => true, 'message' => 'Changes requested successfully.'];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return ['success' => false, 'error' => 'Failed to request changes: ' . $e->getMessage()];
        }
    }

    /**
     * List recruiter & company KYC directory entries with filters, type counts, and optional logs.
     */
    public function listVerificationDirectory(string $status, string $type, int $page, int $perPage): array {
        $offset = ($page - 1) * $perPage;
        $where = ["u.deleted_at IS NULL", "(c.id IS NULL OR c.deleted_at IS NULL)"];
        $params = [];

        if ($status === 'pending_approval') {
            $where[] = "rp.owner_document_status = 'pending'";
        } elseif ($status === 'pending_verification') {
            $where[] = "c.company_document_status = 'pending'";
        } elseif ($status === 'approved_accounts') {
            $where[] = "rp.owner_document_status = 'approved'";
        } elseif ($status === 'verified_companies') {
            $where[] = "(c.company_document_status = 'verified' OR c.is_verified = 1)";
        } elseif ($status === 'rejected') {
            $where[] = "(rp.owner_document_status = 'rejected' OR c.company_document_status = 'rejected')";
        } elseif ($status === 'changes_requested') {
            $where[] = "(rp.owner_document_status = 'changes_requested' OR c.company_document_status = 'changes_requested')";
        }

        AdminScopeService::applyScope('companies', $where, $params, 'c.');
        $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

        $countTypeSql = "SELECT 
            SUM(CASE WHEN rp.account_type = 'individual' THEN 1 ELSE 0 END) as count_individual,
            SUM(CASE WHEN rp.account_type = 'company' AND rp.hiring_for = 'consultancy' THEN 1 ELSE 0 END) as count_consultancy,
            SUM(CASE WHEN rp.account_type = 'company' AND (rp.hiring_for IS NULL OR rp.hiring_for = 'own_company') THEN 1 ELSE 0 END) as count_company,
            COUNT(*) as count_all
        FROM recruiter_profiles rp 
        JOIN users u ON rp.user_id = u.id 
        LEFT JOIN companies c ON rp.company_id = c.id 
        {$whereSql}";

        $stmt = $this->db->prepare($countTypeSql);
        $stmt->execute($params);
        $typeCounts = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [
            'count_individual' => 0,
            'count_consultancy' => 0,
            'count_company' => 0,
            'count_all' => 0
        ];

        if ($type === 'individual') {
            $where[] = "rp.account_type = 'individual'";
        } elseif ($type === 'consultancy') {
            $where[] = "rp.account_type = 'company' AND rp.hiring_for = 'consultancy'";
        } elseif ($type === 'company') {
            $where[] = "rp.account_type = 'company' AND (rp.hiring_for IS NULL OR rp.hiring_for = 'own_company')";
        }

        $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';
        $filteredTotal = (int)($typeCounts['count_all'] ?? 0);
        if ($type === 'individual') {
            $filteredTotal = (int)($typeCounts['count_individual'] ?? 0);
        } elseif ($type === 'consultancy') {
            $filteredTotal = (int)($typeCounts['count_consultancy'] ?? 0);
        } elseif ($type === 'company') {
            $filteredTotal = (int)($typeCounts['count_company'] ?? 0);
        }

        $totalPages = max(1, (int)ceil($filteredTotal / $perPage));

        $dataSql = "SELECT 
            rp.user_id as recruiter_user_id,
            rp.owner_document_path,
            rp.owner_document_status,
            rp.owner_document_notes,
            rp.company_id,
            rp.account_type,
            rp.hiring_for,
            u.full_name as recruiter_name,
            u.email as recruiter_email,
            u.status as recruiter_account_status,
            c.id as company_id,
            c.status as company_status,
            c.name as company_name,
            c.industry as company_industry,
            c.employee_count as company_employee_count,
            c.website as company_website,
            c.city as company_city,
            c.state as company_state,
            c.district as company_district,
            c.country as company_country,
            c.company_document_path,
            c.company_document_status,
            c.company_document_notes,
            c.is_verified as company_is_verified,
            c.updated_at as company_updated_at
        FROM recruiter_profiles rp 
        JOIN users u ON rp.user_id = u.id 
        LEFT JOIN companies c ON rp.company_id = c.id 
        {$whereSql} 
        ORDER BY rp.user_id DESC 
        LIMIT :lim OFFSET :off";

        $stmt = $this->db->prepare($dataSql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':lim', $perPage, \PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, \PDO::PARAM_INT);
        $stmt->execute();
        $records = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $companies = [
            'data'         => $records,
            'total'        => $filteredTotal,
            'per_page'     => $perPage,
            'current_page' => $page,
            'total_pages'  => $totalPages,
            'has_prev'     => $page > 1,
            'has_next'     => $page < $totalPages,
        ];

        $verificationLogs = [];
        if ($status === 'log') {
            $logStmt = $this->db->query("
                SELECT l.*, u.full_name as admin_name 
                FROM activity_log l
                LEFT JOIN users u ON l.user_id = u.id
                WHERE l.action IN ('recruiter_approved', 'recruiter_rejected', 'company_verified', 'company_rejected', 'company_verification_rejected', 'recruiter_changes_requested', 'company_changes_requested')
                ORDER BY l.created_at DESC
                LIMIT 50
            ");
            $verificationLogs = $logStmt ? $logStmt->fetchAll(\PDO::FETCH_ASSOC) : [];
        }

        return [
            'companies' => $companies,
            'typeCounts' => $typeCounts,
            'verificationLogs' => $verificationLogs,
        ];
    }

    /**
     * Toggle company verification flag atomically with audit logging.
     */
    public function toggleCompanyVerifiedWithAudit(int $companyId): array {
        $this->db->beginTransaction();
        try {
            $company = $this->companyModel->findById($companyId);
            if (!$company) {
                $this->db->rollBack();
                return ['success' => false, 'not_found' => true, 'error' => 'Company not found.'];
            }
            $newStatus = $company['is_verified'] ? 0 : 1;
            $this->companyModel->update($companyId, [
                'is_verified' => $newStatus,
                'verified_at' => $newStatus ? date('Y-m-d H:i:s') : null,
                'status'      => 'active'
            ]);
            \App\Services\AuditService::logAdminAction(
                'company_verified',
                "Company #{$companyId} verification toggled to {$newStatus} by admin",
                'company',
                $companyId,
                ['is_verified' => (int)$company['is_verified']],
                ['is_verified' => $newStatus]
            );
            $this->db->commit();
            return [
                'success' => true,
                'message' => $company['is_verified'] ? 'Verification removed.' : 'Company verified!'
            ];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log("verifyCompany error: " . $e->getMessage());
            return ['success' => false, 'error' => 'Failed to update company verification.'];
        }
    }

    /**
     * Soft-archive a company and archive dependent active jobs when jobs/applications exist.
     */
    public function archiveCompanyWithDependents(int $companyId, ?int $actorId): array {
        $comp = $this->companyModel->findById($companyId);
        if (!$comp) {
            return ['success' => false, 'not_found' => true, 'error' => 'Company not found.'];
        }

        $jobCountStmt = $this->db->prepare("SELECT COUNT(*) FROM jobs WHERE company_id = ?");
        $jobCountStmt->execute([$companyId]);
        $hasJobs = ((int)$jobCountStmt->fetchColumn()) > 0;

        $appCountStmt = $this->db->prepare("SELECT COUNT(*) FROM job_applications ja JOIN jobs j ON ja.job_id = j.id WHERE j.company_id = ?");
        $appCountStmt->execute([$companyId]);
        $hasApps = ((int)$appCountStmt->fetchColumn()) > 0;

        if (class_exists('AdMarketplaceService') || file_exists(dirname(__DIR__) . '/Services/AdMarketplaceService.php')) {
            require_once dirname(__DIR__) . '/Services/AdMarketplaceService.php';
            AdMarketplaceService::cascadeCompanySuspension($companyId);
        }

        $this->companyModel->update($companyId, ['status' => 'inactive', 'is_active' => 0, 'is_verified' => 0]);
        $this->companyModel->delete($companyId);

        if ($hasApps || $hasJobs) {
            $this->db->prepare("UPDATE jobs SET status = 'removed', deleted_at = COALESCE(deleted_at, NOW()), deleted_by = COALESCE(deleted_by, ?) WHERE company_id = ? AND status IN ('active', 'published', 'paused', 'pending_review')")->execute([$actorId, $companyId]);
            logActivity('company_archived_by_admin', "Company #{$companyId} soft-deleted and active jobs archived by admin (applicant data preserved)", 'company', $companyId);
            return ['success' => true, 'message' => 'Company archived and associated jobs removed from public view. Historical applicant records preserved.'];
        }

        logActivity('company_deleted', "Company #{$companyId} soft-deleted by admin", 'company', $companyId);
        return ['success' => true, 'message' => 'Company archived successfully!'];
    }
}

