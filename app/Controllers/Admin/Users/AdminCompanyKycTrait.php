<?php
/**
 * Trait AdminCompanyKycTrait
 * Company directory, KYC document review, recruiter approval, and company edits/deletion.
 */
trait AdminCompanyKycTrait {

    public function companies(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('companies')) {
            return;
        }
        $status = (string)$this->input('status', 'all');
        $type = (string)$this->input('type', 'all');
        $page = max(1, (int) ($this->input('page') ?? 1));
        $adminDefaultPerPage = function_exists('getAdminItemsPerPage') ? getAdminItemsPerPage() : ADMIN_ITEMS_PER_PAGE;
        $perPage = min(100, max(1, (int) ($this->input('per_page', $adminDefaultPerPage))));

        $dir = (new KycService())->listVerificationDirectory($status, $type, $page, $perPage);

        $this->view('admin.companies', [
            'pageTitle' => 'Company & Recruiter Verification',
            'companies' => $dir['companies'],
            'currentStatus' => $status,
            'currentType' => $type,
            'typeCounts' => $dir['typeCounts'],
            'verificationLogs' => $dir['verificationLogs']
        ], 'dashboard');
    }

    public function verifyCompany(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('verification') && !AdminScopeService::assertModuleAccess('companies')) return;
        if (!$this->validateCsrf()) return;
        $companyId = (int) $id;
        if (!AdminScopeService::assertEntityAccess('companies', $companyId)) return;

        $res = (new KycService())->toggleCompanyVerifiedWithAudit($companyId);
        $this->flash($res['success'] ? 'success' : 'error', $res['message'] ?? $res['error'] ?? '');
        $this->back();
    }

    public function approveRecruiter(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['verification', 'companies', 'users'])) return;
        if (!$this->validateCsrf()) return;
        $userId = (int) $id;
        $service = new KycService();
        $res = $service->approveRecruiter($userId, (int)Session::userId());

        if ($this->isAjax()) {
            $this->json(['success' => $res['success'], 'message' => $res['message'] ?? $res['error'] ?? ''], $res['success'] ? 200 : 400);
            return;
        }
        $this->flash($res['success'] ? 'success' : 'error', $res['message'] ?? $res['error'] ?? '');
        $this->back();
    }

    public function rejectRecruiter(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['verification', 'companies', 'users'])) return;
        if (!$this->validateCsrf()) return;
        $userId = (int) $id;
        $notes = (string)$this->input('notes', '');
        $service = new KycService();
        $res = $service->rejectRecruiter($userId, $notes, (int)Session::userId());

        if ($this->isAjax()) {
            $this->json(['success' => $res['success'], 'message' => $res['message'] ?? $res['error'] ?? ''], $res['success'] ? 200 : 400);
            return;
        }
        $this->flash($res['success'] ? 'success' : 'error', $res['message'] ?? $res['error'] ?? '');
        $this->back();
    }

    public function verifyCompanyDoc(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::canAccessModule('verification') && !AdminScopeService::canAccessModule('companies')) {
            AdminScopeService::assertModuleAccess('companies');
            return;
        }
        if (!$this->validateCsrf()) return;
        $companyId = (int) $id;
        if (!AdminScopeService::assertEntityAccess('companies', $companyId)) return;
        $service = new KycService();
        $res = $service->verifyCompanyDocument($companyId, 'company_document', (int)Session::userId());

        if ($this->isAjax()) {
            $this->json(['success' => $res['success'], 'message' => $res['message'] ?? $res['error'] ?? ''], $res['success'] ? 200 : 400);
            return;
        }
        $this->flash($res['success'] ? 'success' : 'error', $res['message'] ?? $res['error'] ?? '');
        $this->back();
    }

    public function rejectCompanyDoc(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::canAccessModule('verification') && !AdminScopeService::canAccessModule('companies')) {
            AdminScopeService::assertModuleAccess('companies');
            return;
        }
        if (!$this->validateCsrf()) return;
        $companyId = (int) $id;
        if (!AdminScopeService::assertEntityAccess('companies', $companyId)) return;
        $notes = (string)$this->input('notes', '');
        $service = new KycService();
        $res = $service->rejectCompanyDocument($companyId, 'company_document', $notes, (int)Session::userId());

        if ($this->isAjax()) {
            $this->json(['success' => $res['success'], 'message' => $res['message'] ?? $res['error'] ?? ''], $res['success'] ? 200 : 400);
            return;
        }
        $this->flash($res['success'] ? 'success' : 'error', $res['message'] ?? $res['error'] ?? '');
        $this->back();
    }

    public function requestChanges(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::canAccessModule('verification') && !AdminScopeService::canAccessModule('companies')) {
            AdminScopeService::assertModuleAccess('companies');
            return;
        }
        if (!$this->validateCsrf()) return;
        $targetType = (string)$this->input('target_type');
        $targetId = (int) $this->input('target_id');
        $notes = (string)$this->input('notes', '');

        $service = new KycService();
        if ($targetType === 'recruiter') {
            $res = $service->requestRecruiterChanges($targetId, $notes, (int)Session::userId());
        } elseif ($targetType === 'company') {
            if (!AdminScopeService::assertEntityAccess('companies', $targetId)) return;
            $res = $service->requestChanges($targetId, $notes, (int)Session::userId());
        } else {
            $res = ['success' => false, 'error' => 'Invalid target type.'];
        }

        if ($this->isAjax()) {
            $this->json(['success' => $res['success'], 'message' => $res['message'] ?? $res['error'] ?? ''], $res['success'] ? 200 : 400);
            return;
        }
        $this->flash($res['success'] ? 'success' : 'error', $res['message'] ?? $res['error'] ?? '');
        $this->back();
    }

    public function updateCompanyDirectly(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('companies')) return;
        if (!$this->validateCsrf()) return;
        $companyId = (int) $id;
        if (!AdminScopeService::assertEntityAccess('companies', $companyId)) return;
        $companyModel = new Company();
        $company = $companyModel->findById($companyId);
        if (!$company) { $this->flash('error', 'Company not found.'); $this->back(); return; }
        if (!$this->assertOptimisticLock(getDB(), 'companies', $companyId, '', 'company record', false)) return;

        $name = trim((string)$this->input('name', ''));
        if ($name === '' || mb_strlen($name) < 2) {
            $this->flash('error', 'Company name must be at least 2 characters.');
            $this->back();
            return;
        }
        $website = trim((string)$this->input('website', ''));
        if ($website !== '' && (!filter_var($website, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $website))) {
            $this->flash('error', 'Website URL must be a valid http:// or https:// address.');
            $this->back();
            return;
        }
        $rawStatus = strtolower(trim((string)$this->input('status', (string)($company['status'] ?? 'active'))));
        $status = in_array($rawStatus, ['active', 'inactive', 'pending'], true) ? $rawStatus : (string)($company['status'] ?? 'active');

        $isVerified = $this->input('is_verified', 0) ? 1 : 0;
        $companyModel->update((int) $id, [
            'name'           => $name,
            'industry'       => trim((string)$this->input('industry', '')) ?: null,
            'employee_count' => trim((string)$this->input('employee_count', '')) ?: null,
            'website'        => $website !== '' ? $website : null,
            'city'           => trim((string)$this->input('city', '')) ?: null,
            'state'          => trim((string)$this->input('state', '')) ?: null,
            'district'       => trim((string)$this->input('district', '')) ?: null,
            'country'        => trim((string)$this->input('country', '')) ?: 'India',
            'status'         => $status,
            'is_verified'    => $isVerified,
            'verified_at'    => $isVerified ? (!empty($company['verified_at']) ? $company['verified_at'] : date('Y-m-d H:i:s')) : null,
        ]);

        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onCompanyMutated($companyId);
        }
        logActivity('company_edited_by_admin', "Company #{$id} edited by admin", 'company', (int) $id);
        $this->flash('success', 'Company details updated successfully!'); $this->back();
    }

    public function deleteCompany(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('companies')) return;
        if (!$this->validateCsrf()) return;
        $companyId = (int) $id;
        if (!AdminScopeService::assertEntityAccess('companies', $companyId)) return;

        $actorId = Session::isLoggedIn() ? (int)Session::userId() : null;
        $res = (new KycService())->archiveCompanyWithDependents($companyId, $actorId);
        $this->flash($res['success'] ? 'success' : 'error', $res['message'] ?? $res['error'] ?? '');
        $this->back();
    }

}
