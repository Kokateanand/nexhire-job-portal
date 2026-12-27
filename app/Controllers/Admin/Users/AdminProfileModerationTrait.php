<?php
/**
 * Trait AdminProfileModerationTrait
 * Admin profile/2FA management, company reviews moderation, and fraud reports.
 */
require_once dirname(__DIR__, 2) . '/Shared/SharedTwoFactorTrait.php';
require_once dirname(__DIR__, 2) . '/Shared/SharedProfilePhotoTrait.php';

trait AdminProfileModerationTrait {
    use SharedTwoFactorTrait, SharedProfilePhotoTrait;

    protected function getTwoFactorPolicy(): array {
        return [
            'role'               => ROLE_ADMIN,
            'redirect'           => '/admin/profile',
            'rotate_session_key' => 'admin_2fa_rotate_secret',
            'track_slice'        => true,
            'allow_disable'      => false,
            'enable_log_action'  => 'admin_2fa_enabled',
            'enable_log_desc'    => 'Administrator activated/rotated Two-Factor Authentication',
            'enable_success_msg' => 'Two-Factor Authentication (2FA/TOTP) has been saved and your encrypted secret is active. Save your new recovery codes below.',
        ];
    }

    protected function getProfilePhotoPolicy(): array {
        return [
            'role'             => ROLE_ADMIN,
            'redirect'         => '/admin/profile',
            'require_existing' => true,
        ];
    }

    public function profile(): void {
        $this->requireRole(ROLE_ADMIN);
        $user = $this->currentUser();
        $siteName = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;
        $tfaData  = AccountSecurityService::prepareTwoFactorSetup($user, $siteName . ' Admin', 'admin_2fa_rotate_secret');
        $this->view('admin.profile', [
            'pageTitle' => 'My Profile',
            'user'      => $user,
            'secret'    => $tfaData['secret'],
            'qrUri'     => $tfaData['qrUri'],
        ], 'dashboard');
    }

    public function updateProfile(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!$this->validateCsrf()) return;

        $userId = (int) Session::userId();
        $result = AccountSecurityService::saveAccountProfile(
            $userId,
            [
                'full_name'    => trim((string)$this->input('full_name', '')),
                'email'        => trim((string)$this->input('email', '')),
                'mobile'       => trim((string)$this->input('mobile', '')),
                'bio'          => trim((string)$this->input('bio', '')) ?: null,
                'job_title'    => trim((string)$this->input('job_title', '')) ?: null,
                'linkedin_url' => trim((string)$this->input('linkedin_url', '')) ?: null,
                'github_url'   => trim((string)$this->input('github_url', '')) ?: null,
                'website_url'  => trim((string)$this->input('website_url', '')) ?: null,
            ],
            [
                'require_email'         => true,
                'require_mobile'        => true,
                'check_email_unique'    => true,
                'mobile_plain_fallback' => true,
                'new_password'          => (string)$this->input('new_password', ''),
                'confirm_password'      => (string)$this->input('confirm_password', ''),
                'photo_file'            => $_FILES['photo'] ?? null,
                'photo_err_prefix'      => 'Avatar upload error: ',
                'session_mobile'        => null,
                'log_action'            => 'profile_updated',
                'log_desc'              => 'Admin updated their own profile details',
            ]
        );

        $this->flash($result['success'] ? 'success' : 'error', $result['success'] ? 'Profile updated successfully!' : $result['error']);
        $this->redirect(url('/admin/profile'));
    }

    public function uploadProfilePhoto(): void {
        $this->requireRole(ROLE_ADMIN); if (!$this->validateCsrf()) return;
        $file = $_FILES['photo'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Please select a photo.']); return; }
            $this->flash('error', 'Please select a photo.');
            $this->redirect(url('/admin/profile'));
            return;
        }

        $result = AccountSecurityService::replaceUserAvatar((int) Session::userId(), $file);
        if (!$result['success']) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Avatar upload error: ' . $result['error']]); return; }
            $this->flash('error', 'Avatar upload error: ' . $result['error']);
            $this->redirect(url('/admin/profile'));
            return;
        }

        if ($this->isAjax()) {
            $this->json(['success' => true, 'path' => asset('uploads/' . $result['path']), 'message' => 'Profile photo updated successfully.']);
            return;
        }
        $this->flash('success', 'Profile photo updated successfully.');
        $this->redirect(url('/admin/profile'));
    }

    /**
     * Company Reviews Moderation
     */
    public function reviews(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['reviews'])) return;
        $db = getDB();
        $allowedStatuses = ['pending', 'approved', 'rejected', 'changes_requested'];
        $rawStatus = $_GET['status'] ?? 'pending';
        $status = in_array($rawStatus, $allowedStatuses, true) ? $rawStatus : 'pending';
        
        $page = max(1, (int)($this->input('page') ?? 1));
        $perPage = max(10, min(100, (int)($this->input('per_page') ?? 25)));
        $offset = ($page - 1) * $perPage;

        // Optimized COUNT query
        $countStmt = $db->prepare("SELECT COUNT(*) as total FROM company_reviews WHERE status = :status");
        $countStmt->execute(['status' => $status]);
        $totalReviews = (int)($countStmt->fetch()['total'] ?? 0);
        $totalPages = max(1, (int) ceil($totalReviews / $perPage));

        $stmt = $db->prepare("SELECT cr.*, COALESCE(c.name, 'Deleted Company') as company_name, 
                                     COALESCE(u.full_name, 'Deleted User') as reviewer_name, u.email as reviewer_email
                               FROM company_reviews cr
                               LEFT JOIN companies c ON cr.company_id = c.id
                               LEFT JOIN users u ON cr.user_id = u.id
                               WHERE cr.status = :status
                               ORDER BY cr.created_at DESC
                               LIMIT :limit OFFSET :offset");
        $stmt->bindValue(':status', $status, PDO::PARAM_STR);
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $counts = $db->query("SELECT status, COUNT(*) as c FROM company_reviews GROUP BY status")->fetchAll();
        $countMap = [];
        foreach ($counts as $r) $countMap[$r['status']] = $r['c'];

        $this->view('admin.reviews', [
            'pageTitle'    => 'Company Reviews',
            'reviews'      => $reviews,
            'status'       => $status,
            'counts'       => $countMap,
            'currentPage'  => $page,
            'totalPages'   => $totalPages,
            'totalRecords' => $totalReviews,
            'perPage'      => $perPage,
            'queryParams'  => ['status' => $status, 'per_page' => $perPage]
        ], 'dashboard');
    }

    private function moderateCompanyReview(string $id, string $targetStatus, string $logAction, string $logVerb, string $successMsg, bool $verifyCompanyExists = false): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['reviews'])) return;
        if (!$this->validateCsrf()) return;

        $revId = (int)$id;
        if ($revId <= 0) {
            $this->flash('error', 'Invalid review ID.');
            $this->redirect(url('/admin/reviews'));
            return;
        }

        $db = getDB();
        $revStmt = $db->prepare("SELECT company_id FROM company_reviews WHERE id = ?");
        $revStmt->execute([$revId]);
        $review = $revStmt->fetch(PDO::FETCH_ASSOC);
        if (!$review) {
            $this->flash('error', 'Review not found.');
            $this->redirect(url('/admin/reviews'));
            return;
        }

        if ($verifyCompanyExists) {
            $compStmt = $db->prepare("SELECT id FROM companies WHERE id = ?");
            $compStmt->execute([(int)$review['company_id']]);
            if (!$compStmt->fetch()) {
                $this->flash('error', 'Cannot approve review: The associated company has been deleted.');
                $this->redirect(url('/admin/reviews'));
                return;
            }
        }

        $db->prepare("UPDATE company_reviews SET status = :status WHERE id = :id")->execute(['status' => $targetStatus, 'id' => $revId]);
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onCompanyMutated((int)$review['company_id']);
        } elseif (class_exists('PageCache', false) || file_exists(APP_PATH . '/Core/PageCache.php')) {
            require_once APP_PATH . '/Core/PageCache.php';
            PageCache::purgeAll();
        }
        logActivity($logAction, "Admin {$logVerb} review #{$revId}", 'company_review', $revId);
        $this->flash('success', $successMsg);
        $this->redirect(url('/admin/reviews'));
    }

    public function approveReview(string $id): void {
        $this->moderateCompanyReview($id, 'approved', 'company_review_approved', 'approved', 'Review approved and published.', true);
    }

    public function rejectReview(string $id): void {
        $this->moderateCompanyReview($id, 'rejected', 'company_review_rejected', 'rejected', 'Review rejected.');
    }

    public function requestChangesReview(string $id): void {
        $this->moderateCompanyReview($id, 'changes_requested', 'company_review_changes_requested', 'requested changes on', 'Review status updated to Changes Requested.');
    }

    /**
     * Admin Fraud Reports Management
     */
    public function fraudReports(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('fraud')) {
            return;
        }
        $db = getDB();
        
        $statusFilter = trim((string)$this->input('status', ''));
        $categoryFilter = trim((string)$this->input('category', ''));
        $dateFrom = trim((string)$this->input('date_from', ''));
        $dateTo = trim((string)$this->input('date_to', ''));
        $page = max(1, (int)($this->input('page') ?? 1));
        $adminDefaultPerPage = function_exists('getAdminItemsPerPage') ? getAdminItemsPerPage() : ADMIN_ITEMS_PER_PAGE;
        $perPage = min(100, max(1, (int)($this->input('per_page', $adminDefaultPerPage))));
        
        // Normalize inverted date range
        if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
            $tmp = $dateFrom; $dateFrom = $dateTo; $dateTo = $tmp;
        }

        $conditions = [];
        $params = [];
        if ($statusFilter !== '') {
            $conditions[] = "fr.status = :st";
            $params['st'] = $statusFilter;
        }
        if ($categoryFilter !== '') {
            $conditions[] = "fr.category = :cat";
            $params['cat'] = $categoryFilter;
        }
        if ($dateFrom !== '') {
            $conditions[] = "fr.created_at >= :dfrom";
            $params['dfrom'] = strlen($dateFrom) === 10 ? $dateFrom . ' 00:00:00' : $dateFrom;
        }
        if ($dateTo !== '') {
            $conditions[] = "fr.created_at <= :dto";
            $params['dto'] = strlen($dateTo) === 10 ? $dateTo . ' 23:59:59' : $dateTo;
        }

        // Apply admin scope (company tenant isolation)
        AdminScopeService::applyScope('fraud_reports', $conditions, $params, 'fr.');
        
        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        
        $countStmt = $db->prepare("SELECT COUNT(*) as total FROM fraud_reports fr {$where}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetch()['total'];
        $totalPages = max(1, (int)ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;
        
        // LEFT JOIN users reporter ensures fraud reports remain visible even if reporter is deleted
        $sql = "SELECT fr.*, 
                       reporter.full_name as reporter_name, reporter.email as reporter_email,
                       reported_user.full_name as reported_user_name,
                       rc.name as reported_company_name,
                       j.title as reported_job_title,
                       resolver.full_name as resolver_name
                FROM fraud_reports fr
                LEFT JOIN users reporter ON fr.reporter_id = reporter.id
                LEFT JOIN users reported_user ON fr.reported_user_id = reported_user.id
                LEFT JOIN companies rc ON fr.reported_company_id = rc.id
                LEFT JOIN jobs j ON fr.reported_job_id = j.id
                LEFT JOIN users resolver ON fr.resolved_by = resolver.id
                {$where}
                ORDER BY fr.created_at DESC
                LIMIT :lim OFFSET :off";
        $stmt = $db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $reports = $stmt->fetchAll();
        
        // Status counts (scoped if applicable)
        $scopeConditions = [];
        $scopeParams = [];
        AdminScopeService::applyScope('fraud_reports', $scopeConditions, $scopeParams, '');
        $statusWhere = !empty($scopeConditions) ? 'WHERE ' . implode(' AND ', $scopeConditions) : '';
        $scStmt = $db->prepare("SELECT status, COUNT(*) as cnt FROM fraud_reports {$statusWhere} GROUP BY status");
        $scStmt->execute($scopeParams);
        $statusCounts = $scStmt->fetchAll(PDO::FETCH_KEY_PAIR);
        
        $this->view('admin.fraud-reports', [
            'pageTitle' => 'Fraud Reports',
            'reports' => $reports,
            'statusCounts' => $statusCounts,
            'total' => $total,
            'page' => $page,
            'totalPages' => $totalPages,
            'statusFilter' => $statusFilter,
            'categoryFilter' => $categoryFilter,
            'filters' => [
                'status' => $statusFilter,
                'category' => $categoryFilter,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ]
        ], 'dashboard');
    }

    /**
     * Update fraud report status with concurrency row locking
     */
    public function updateFraudStatus(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('fraud')) {
            return;
        }
        if (!$this->validateCsrf()) return;
        
        $reportId = (int) $id;
        $newStatus = $this->input('status');
        $adminNotes = $this->input('admin_notes');
        
        $allowedStatuses = ['open', 'investigating', 'resolved', 'dismissed'];
        if (!in_array($newStatus, $allowedStatuses, true)) {
            $this->flash('error', 'Invalid status.');
            $this->back();
            return;
        }

        if (!AdminScopeService::canAccessEntity('fraud_reports', $reportId)) {
            $this->flash('error', 'Unauthorized: Fraud report is outside your administrative scope.');
            $this->redirect(url('/admin/fraud-reports'));
            return;
        }
        
        $db = getDB();
        $needCommit = false;
        if (!$db->inTransaction()) {
            $db->beginTransaction();
            $needCommit = true;
        }
        try {
            $lockStmt = $db->prepare("SELECT id, status FROM fraud_reports WHERE id = :id FOR UPDATE");
            $lockStmt->execute(['id' => $reportId]);
            $existing = $lockStmt->fetch(PDO::FETCH_ASSOC);

            if (!$existing) {
                if ($needCommit && nhInTransaction($db)) $db->rollBack();
                $this->flash('error', 'Fraud report not found.');
                $this->redirect(url('/admin/fraud-reports'));
                return;
            }

            $data = [
                'status' => $newStatus,
                'admin_notes' => $adminNotes,
                'id' => $reportId,
            ];
            
            $resolvedSql = '';
            if (in_array($newStatus, ['resolved', 'dismissed'])) {
                $resolvedSql = ', resolved_by = :resolver, resolved_at = NOW()';
                $data['resolver'] = Session::userId();
            }
            
            $stmt = $db->prepare("UPDATE fraud_reports SET status = :status, admin_notes = :admin_notes {$resolvedSql} WHERE id = :id");
            $stmt->execute($data);
            if ($needCommit && nhInTransaction($db)) {
                $db->commit();
            }
            
            logActivity('fraud_report_updated', "Fraud report #{$reportId} status changed to {$newStatus}");
            $this->flash('success', 'Fraud report status updated.');
            $this->redirect(url('/admin/fraud-reports'));
        } catch (\Throwable $e) {
            if ($needCommit && nhInTransaction($db)) $db->rollBack();
            error_log("Failed updating fraud status: " . $e->getMessage());
            $this->flash('error', 'Failed to update fraud report status.');
            $this->redirect(url('/admin/fraud-reports'));
        }
    }

    /**
     * Enforce penal actions on fraud report
     */
    public function enforceFraudReport(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('fraud')) {
            return;
        }
        if (!$this->validateCsrf()) return;

        $reportId = (int)$id;
        $action = trim((string)$this->input('action', ''));
        $scope = trim((string)$this->input('scope', 'user'));
        $notes = trim((string)$this->input('admin_notes', ''));

        if (!AdminScopeService::canAccessEntity('fraud_reports', $reportId)) {
            $this->flash('error', 'Unauthorized: Report is outside your administrative scope.');
            $this->redirect(url('/admin/fraud-reports'));
            return;
        }

        $res = FraudReportService::enforce($reportId, $action, $scope, $notes, Session::userId());
        if ($res['success']) {
            $this->flash('success', $res['message']);
        } else {
            $this->flash('error', $res['message']);
        }

        $this->redirect(url('/admin/fraud-reports'));
    }
}
