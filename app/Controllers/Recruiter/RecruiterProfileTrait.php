<?php
/**
 * NexHire - Recruiter Profile, KYC & Security Trait
 * Encapsulates company profile management, KYC verification documents, settings, and 2FA.
 */
require_once dirname(__DIR__) . '/Shared/SharedTwoFactorTrait.php';
require_once dirname(__DIR__) . '/Shared/SharedPasswordChangeTrait.php';
require_once dirname(__DIR__) . '/Shared/SharedAccountNotificationsTrait.php';
require_once dirname(__DIR__) . '/Shared/SharedProfilePhotoTrait.php';

trait RecruiterProfileTrait {
    use SharedTwoFactorTrait, SharedPasswordChangeTrait, SharedAccountNotificationsTrait, SharedProfilePhotoTrait;

    protected function getTwoFactorPolicy(): array {
        return [
            'role'               => ROLE_RECRUITER,
            'redirect'           => '/recruiter/settings',
            'track_slice'        => true,
            'allow_disable'      => true,
            'enable_log_action'  => '2fa_enabled',
            'enable_log_desc'    => 'Recruiter enabled Two-Factor Authentication',
            'enable_success_msg' => 'Two-Factor Authentication (2FA/TOTP) has been successfully activated on your account. Please save your recovery backup codes.',
            'disable_log_action' => '2fa_disabled',
            'disable_log_desc'   => 'Recruiter disabled Two-Factor Authentication',
        ];
    }

    protected function getPasswordChangePolicy(): array {
        return [
            'role'               => ROLE_RECRUITER,
            'redirect'           => '/recruiter/settings',
            'otp_rate_prefix'    => 'recruiter_pwd_otp_',
            'change_rate_prefix' => 'recruiter_pwd_change_',
            'admin_flow'         => false,
        ];
    }

    protected function getProfilePhotoPolicy(): array {
        return [
            'role'             => ROLE_RECRUITER,
            'redirect'         => '/recruiter/profile',
            'require_existing' => false,
        ];
    }

    protected function getNotificationsRole(): string {
        return ROLE_RECRUITER;
    }

    protected function persistNotificationPreferences(): array {
        $userId = (int) Session::userId();
        $preferences = [
            'email_new_application' => (!empty($this->input('notif_email_new_app')) || !empty($this->input('email_new_application'))) ? 1 : 0,
            'email_daily_digest'    => (!empty($this->input('notif_email_daily_digest')) || !empty($this->input('email_daily_digest'))) ? 1 : 0,
            'updated_at'            => date('Y-m-d H:i:s'),
        ];
        $jsonPrefs = json_encode($preferences);
        $db = getDB();
        $db->beginTransaction();
        try {
            $stmt = $db->prepare("
                INSERT INTO recruiter_profiles (user_id, notification_preferences, created_at, updated_at)
                VALUES (:uid, :prefs, NOW(), NOW())
                ON DUPLICATE KEY UPDATE
                    notification_preferences = VALUES(notification_preferences),
                    updated_at = NOW()
            ");
            $stmt->execute(['uid' => $userId, 'prefs' => $jsonPrefs]);
            $db->commit();
            return ['persisted' => true, 'preferences' => $preferences, 'prefsJson' => (string)$jsonPrefs, 'redirect' => '/recruiter/settings'];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log("Failed saving recruiter notification preferences: " . $e->getMessage());
            return ['persisted' => false, 'error_msg' => 'Failed to update notification preferences.', 'redirect' => '/recruiter/settings'];
        }
    }

    protected function getKycStatus(): string {
        $userId = Session::userId();
        if (!$userId) return 'not_submitted';
        $db = getDB();
        $stmt = $db->prepare("
            SELECT rp.owner_document_status, rp.account_type, rp.hiring_for,
                   c.company_document_status, c.is_verified
            FROM recruiter_profiles rp
            LEFT JOIN companies c ON rp.company_id = c.id
            WHERE rp.user_id = ?
        ");
        $stmt->execute([$userId]);
        $rp = $stmt->fetch();
        if (!$rp) return 'not_submitted';

        $normalizeKycDocStatus = static function (?string $status): string {
            $s = strtolower(trim((string)($status ?? '')));
            return match ($s) {
                'verified', 'approved'       => 'approved',
                'pending', 'pending_review',
                'under_review', 'in_review'  => 'pending',
                'changes_requested'          => 'changes_requested',
                'rejected'                   => 'rejected',
                default                      => 'not_submitted',
            };
        };

        $ownerStatus = $normalizeKycDocStatus($rp['owner_document_status'] ?? null);
        $accountType = $rp['account_type'] ?? 'company';

        // Individuals only need owner document
        if ($accountType === 'individual') {
            return $ownerStatus;
        }

        // Company/Consultancy need both owner + company document
        $compStatus = $normalizeKycDocStatus($rp['company_document_status'] ?? null);
        // If company is already verified via badge, treat company doc as approved
        if (!empty($rp['is_verified']) && (int)$rp['is_verified'] === 1) {
            $compStatus = 'approved';
        }

        // Both must be approved for overall approved status
        if ($ownerStatus === 'approved' && $compStatus === 'approved') {
            return 'approved';
        }

        // Priority: rejected > changes_requested > pending > not_submitted
        $priority = ['rejected' => 4, 'changes_requested' => 3, 'pending' => 2, 'not_submitted' => 1, 'approved' => 0];
        $ownerPri = $priority[$ownerStatus];
        $compPri  = $priority[$compStatus];

        return $ownerPri >= $compPri ? $ownerStatus : $compStatus;
    }


    public function showApproval(): void {
        $this->requireRole(ROLE_RECRUITER);
        $userId = Session::userId();
        $db = getDB();
        
        $userModel = new User();
        $user = $userModel->findById($userId);
        
        $stmt = $db->prepare("SELECT * FROM recruiter_profiles WHERE user_id = ?");
        $stmt->execute([$userId]);
        $profile = $stmt->fetch();
        
        // Load company data for business document section
        $company = (new Company())->getByRecruiterId($userId) ?: [];
        
        $this->view('recruiter.approval', [
            'pageTitle' => 'KYC Verification',
            'user' => $user,
            'profile' => $profile,
            'company' => $company
        ], 'dashboard');
    }


    public function submitApproval(): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;
        
        $userId = Session::userId();
        $db = getDB();
        $uploaded = false;
        
        // Fetch recruiter profile info (A09-BUG-09: include statuses to prevent overwriting pending/approved KYC docs)
        $rpStmt = $db->prepare("SELECT account_type, hiring_for, company_id, owner_document_status FROM recruiter_profiles WHERE user_id = ?");
        $rpStmt->execute([$userId]);
        $rp = $rpStmt->fetch() ?: [];
        $accountType = $rp['account_type'] ?? 'company';
        $hiringFor = $rp['hiring_for'] ?? 'own_company';
        $needsCompanyDoc = ($accountType !== 'individual');
        $ownerDocStatus = strtolower((string)($rp['owner_document_status'] ?? 'not_submitted'));
        // --- Handle Owner/Identity Document ---
        $ownerFile = $this->file('owner_document');
        $compFile = $needsCompanyDoc ? $this->file('company_document') : null;

        // A09-BUG-08: Pre-validate both uploaded documents' errors & status locks BEFORE committing any DB update
        if ($ownerFile && $ownerFile['error'] !== UPLOAD_ERR_OK && $ownerFile['error'] !== UPLOAD_ERR_NO_FILE) {
            $err = ($ownerFile['error'] === UPLOAD_ERR_PARTIAL) ? 'Identity document upload was interrupted. Please try again.' : 'Identity document upload failed due to file size or server limit.';
            $this->flash('error', $err);
            $this->redirect(url('/recruiter/approval'));
            return;
        }
        if ($needsCompanyDoc && $compFile && $compFile['error'] !== UPLOAD_ERR_OK && $compFile['error'] !== UPLOAD_ERR_NO_FILE) {
            $err = ($compFile['error'] === UPLOAD_ERR_PARTIAL) ? 'Business document upload was interrupted. Please try again.' : 'Business document upload failed due to file size or server limit.';
            $this->flash('error', $err);
            $this->redirect(url('/recruiter/approval'));
            return;
        }
        if ($ownerFile && $ownerFile['error'] === UPLOAD_ERR_OK && in_array($ownerDocStatus, ['pending', 'approved'], true)) {
            $this->flash('error', 'Your identity document is already ' . $ownerDocStatus . ' and cannot be overwritten.');
            $this->redirect(url('/recruiter/approval'));
            return;
        }
        if ($needsCompanyDoc && $compFile && $compFile['error'] === UPLOAD_ERR_OK) {
            if (class_exists('TeamAccessService') && !TeamAccessService::hasPermission((int)$userId, 'manage_company')) {
                $this->flash('error', 'Your team role does not have permission to modify company KYC documents.');
                $this->redirect(url('/recruiter/approval'));
                return;
            }
            $preComp = (new Company())->getByRecruiterId($userId);
            $preCompStatus = strtolower((string)($preComp['company_document_status'] ?? 'not_submitted'));
            if ($preComp && in_array($preCompStatus, ['pending', 'verified', 'approved'], true)) {
                $this->flash('error', 'Your company document is already ' . $preCompStatus . ' and cannot be overwritten.');
                $this->redirect(url('/recruiter/approval'));
                return;
            }
        }

        // --- Handle Owner/Identity Document ---
        if ($ownerFile && $ownerFile['error'] === UPLOAD_ERR_OK) {
            $result = (new FileUploadService())->uploadKycDocument($ownerFile, 'owner');
            if (!$result['success']) {
                $this->flash('error', 'Identity document upload failed: ' . $result['error']);
                $this->redirect(url('/recruiter/approval'));
                return;
            }
            $db->prepare("UPDATE recruiter_profiles SET owner_document_path = ?, owner_document_status = 'pending', owner_document_notes = NULL WHERE user_id = ?")
               ->execute([$result['path'], $userId]);
            logActivity('owner_document_submitted', 'Identity document uploaded for review', 'user', $userId);
            $uploaded = true;
        }
        
        // --- Handle Company/Business Document (only for Company & Consultancy) ---
        if ($needsCompanyDoc) {
            $compFile = $this->file('company_document');
            if ($compFile && $compFile['error'] !== UPLOAD_ERR_OK && $compFile['error'] !== UPLOAD_ERR_NO_FILE) {
                $err = ($compFile['error'] === UPLOAD_ERR_PARTIAL) ? 'Business document upload was interrupted. Please try again.' : 'Business document upload failed due to file size or server limit.';
                $this->flash('error', $err);
                $this->redirect(url('/recruiter/approval'));
                return;
            }

            if ($compFile && $compFile['error'] === UPLOAD_ERR_OK) {
                if (class_exists('TeamAccessService') && !TeamAccessService::hasPermission((int)$userId, 'manage_company')) {
                    $this->flash('error', 'Your team role does not have permission to modify company KYC documents.');
                    $this->redirect(url('/recruiter/approval'));
                    return;
                }
                $result = (new FileUploadService())->uploadKycDocument($compFile, 'company');
                if (!$result['success']) {
                    $this->flash('error', 'Business document upload failed: ' . $result['error']);
                    $this->redirect(url('/recruiter/approval'));
                    return;
                }
                // Ensure company record exists
                $companyModel = new Company();
                $company = $companyModel->getByRecruiterId($userId);
                if ($company) {
                    $compDocStatus = strtolower((string)($company['company_document_status'] ?? 'not_submitted'));
                    if (in_array($compDocStatus, ['pending', 'verified', 'approved'], true)) {
                        $this->flash('error', 'Your company document is already ' . $compDocStatus . ' and cannot be overwritten.');
                        $this->redirect(url('/recruiter/approval'));
                        return;
                    }
                    $companyModel->update($company['id'], [
                        'company_document_path' => $result['path'],
                        'company_document_status' => 'pending',
                        'company_document_notes' => null,
                        'is_verified' => 0
                    ]);
                }
                logActivity('company_document_submitted', 'Business document uploaded for review', 'user', $userId);
                $uploaded = true;
            }
        }
        
        if (!$uploaded) {
            $this->flash('error', 'Please select at least one document to upload.');
            $this->redirect(url('/recruiter/approval'));
            return;
        }
        
        // Notify all admins about the new KYC submission
        $userName = Session::get('user_name', 'A recruiter');
        (new Notification())->sendToAdmins(
            'New KYC Document Submitted',
            $userName . ' has submitted KYC documents for verification.',
            'kyc_submission',
            url('/admin/companies'),
            'fa-id-card'
        );
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onUserMutated((int)$userId);
            CacheInvalidator::onCompanyMutated(!empty($rp['company_id']) ? (int)$rp['company_id'] : null);
        }
        
        $this->flash('success', 'Documents submitted successfully! Our team will review them shortly.');
        $this->redirect(url('/recruiter/approval'));
    }


    public function profile(): void {
        $this->requireRole(ROLE_RECRUITER);
        $userId = Session::userId();
        $db = getDB();

        $userModel = new User();
        $user = $userModel->findById($userId);

        $stmt = $db->prepare("SELECT * FROM recruiter_profiles WHERE user_id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $profile = \App\Core\Crypto::decryptRow($stmt->fetch(PDO::FETCH_ASSOC) ?: null, [
            'phone'           => 'recruiter_profiles.phone',
            'alternate_phone' => 'recruiter_profiles.alternate_phone',
        ], false) ?: [];

        require_once dirname(__DIR__) . '/../Services/RecruiterProfileService.php';
        $completeness = RecruiterProfileService::calculateCompleteness($userId);
        $company = (new Company())->getByRecruiterId($userId) ?: [];

        $this->view('recruiter.profile', [
            'pageTitle'    => 'Recruiter Account & Professional Profile',
            'user'         => $user,
            'profile'      => $profile,
            'company'      => $company,
            'completeness' => $completeness,
        ], 'dashboard');
    }

    public function updateProfile(): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;

        $userId   = (int) Session::userId();
        $fullName = trim(strip_tags((string)$this->input('full_name', '')));
        $mobile   = trim((string)$this->input('mobile', ''));
        $altPhone = trim((string)$this->input('alternate_phone', ''));
        if ($altPhone !== '') {
            $altPhone = preg_replace('/[^0-9+]/', '', $altPhone);
        }

        $linkedin = trim((string)$this->input('linkedin_url', ''));
        if ($fullName !== '' && $linkedin !== '' && (!filter_var($linkedin, FILTER_VALIDATE_URL) || stripos($linkedin, 'linkedin.com') === false)) {
            $this->flash('error', 'Please enter a valid LinkedIn profile URL (e.g. https://www.linkedin.com/in/username).');
            $this->redirect(url('/recruiter/profile'));
            return;
        }

        $designation      = trim(strip_tags((string)$this->input('designation', '')));
        $department       = trim(strip_tags((string)$this->input('department', '')));
        $expYears         = max(0, min(50, (int)$this->input('experience_years', 0)));
        $responsibilities = trim(strip_tags((string)$this->input('hiring_responsibilities', '')));
        $specialties      = trim(strip_tags((string)$this->input('hiring_specialties', '')));
        $preferredRoles   = trim(strip_tags((string)$this->input('preferred_roles', '')));
        $industryFocus    = trim(strip_tags((string)$this->input('industry_focus', '')));
        $bio              = trim(strip_tags((string)$this->input('bio', '')));

        $result = AccountSecurityService::saveAccountProfile(
            $userId,
            [
                'full_name'    => $fullName,
                'mobile'       => $mobile,
                'bio'          => $bio ?: null,
                'linkedin_url' => $linkedin ?: null,
            ],
            [
                'required_error'   => 'Full Name is required.',
                'normalize_mobile' => true,
                'mobile_dup_msg'   => 'This mobile number is already associated with another account.',
                'photo_file'       => $this->file('profile_photo'),
                'photo_err_prefix' => 'Photo upload failed: ',
                'transactional'    => true,
                'db_error_msg'     => 'An error occurred while updating profile.',
                'log_action'       => 'recruiter_profile_updated',
                'log_desc'         => 'Recruiter personal profile updated',
                'after_base_save'  => static function (array $savedFields, ?string $photoPath, string $cleanMobile, \PDO $db) use (
                    $userId, $designation, $department, $altPhone, $expYears, $responsibilities, $specialties, $preferredRoles, $industryFocus, $bio, $linkedin
                ): void {
                    $encRpPhone  = $cleanMobile !== '' ? \App\Core\Crypto::encryptField($cleanMobile, 'recruiter_profiles.phone', false) : null;
                    $encAltPhone = $altPhone !== '' ? \App\Core\Crypto::encryptField($altPhone, 'recruiter_profiles.alternate_phone', false) : null;
                    $rpStmt = $db->prepare("
                        INSERT INTO recruiter_profiles (
                            user_id, designation, department, phone, alternate_phone,
                            experience_years, hiring_responsibilities, hiring_specialties,
                            preferred_roles, industry_focus, bio, linkedin_url, created_at, updated_at
                        ) VALUES (
                            :uid, :desig, :dept, :phone, :alt_phone,
                            :exp, :resp, :spec,
                            :roles, :ind, :bio, :li, NOW(), NOW()
                        ) ON DUPLICATE KEY UPDATE
                            designation = VALUES(designation),
                            department = VALUES(department),
                            phone = VALUES(phone),
                            alternate_phone = VALUES(alternate_phone),
                            experience_years = VALUES(experience_years),
                            hiring_responsibilities = VALUES(hiring_responsibilities),
                            hiring_specialties = VALUES(hiring_specialties),
                            preferred_roles = VALUES(preferred_roles),
                            industry_focus = VALUES(industry_focus),
                            bio = VALUES(bio),
                            linkedin_url = VALUES(linkedin_url),
                            updated_at = NOW()
                    ");
                    $rpStmt->execute([
                        'uid'       => $userId,
                        'desig'     => $designation ?: null,
                        'dept'      => $department ?: null,
                        'phone'     => $encRpPhone,
                        'alt_phone' => $encAltPhone,
                        'exp'       => $expYears,
                        'resp'      => $responsibilities ?: null,
                        'spec'      => $specialties ?: null,
                        'roles'     => $preferredRoles ?: null,
                        'ind'       => $industryFocus ?: null,
                        'bio'       => $bio ?: null,
                        'li'        => $linkedin ?: null,
                    ]);
                },
            ]
        );

        $this->flash($result['success'] ? 'success' : 'error', $result['success'] ? 'Personal and professional profile updated successfully!' : $result['error']);
        $this->redirect(url('/recruiter/profile'));
    }

    public function removeCompanyLogo(): void {
        $this->removeCompanyAsset('logo_path', 'Company logo removed.');
    }

    public function removeCompanyCover(): void {
        $this->removeCompanyAsset('cover_path', 'Company cover banner removed.');
    }

    private function removeCompanyAsset(string $column, string $successMessage): void {
        $this->requireRole(ROLE_RECRUITER);
        if (!$this->validateCsrf()) return;
        if (class_exists('TeamAccessService') && !TeamAccessService::hasPermission((int)Session::userId(), 'manage_company')) {
            $this->flash('error', 'Your team role does not have permission to modify the company profile.');
            $this->redirect(url('/recruiter/company'));
            return;
        }

        $companyModel = new Company();
        $company = $companyModel->getByRecruiterId(Session::userId());

        if ($company && !empty($company[$column])) {
            $fullPath = ROOT_PATH . '/public/uploads/' . $company[$column];
            nhSafeUnlink($fullPath);
            $companyModel->update((int)$company['id'], [$column => null]);
            $this->flash('success', $successMessage);
        }

        $this->redirect(url('/recruiter/company'));
    }

    public function companyProfile(): void {
        $this->requireRole(ROLE_RECRUITER);
        $userId = Session::userId();
        $company = (new Company())->getByRecruiterId($userId);
        $quota = $this->getSubscriptionQuota($userId);
        $canManageCompany = class_exists('TeamAccessService')
            ? TeamAccessService::hasPermission((int)$userId, 'manage_company')
            : true;

        require_once dirname(__DIR__) . '/../Services/RecruiterProfileService.php';
        $completeness = RecruiterProfileService::calculateCompleteness($userId);

        $this->view('recruiter.company-profile', [
            'pageTitle'        => 'Company Profile', 
            'company'          => $company,
            'quota'            => $quota,
            'completeness'     => $completeness,
            'companyTypes'     => RecruiterProfileService::COMPANY_TYPES,
            'canManageCompany' => $canManageCompany,
        ], 'dashboard');
    }


    public function updateCompany(): void {
        $this->requireRole(ROLE_RECRUITER); if (!$this->validateCsrf()) return;
        if (class_exists('TeamAccessService') && !TeamAccessService::hasPermission((int)Session::userId(), 'manage_company')) {
            $this->flash('error', 'Your team role does not have permission to update the company profile.');
            $this->redirect(url('/recruiter/company'));
            return;
        }
        $db = getDB();
        $companyModel = new Company();
        $existing = $companyModel->getByRecruiterId(Session::userId());
        require_once dirname(__DIR__) . '/../Services/RecruiterProfileService.php';
        
        $rawState    = $this->input('company_state_id');
        $rawDistrict = $this->input('company_district_id');
        $rawTaluka   = $this->input('company_taluka_id');
        $rawVillage  = $this->input('company_village_id');

        $stateId    = ($rawState && is_numeric($rawState) && (int)$rawState > 0) ? (int)$rawState : null;
        $districtId = ($rawDistrict && is_numeric($rawDistrict) && (int)$rawDistrict > 0) ? (int)$rawDistrict : null;
        $talukaId   = ($rawTaluka && is_numeric($rawTaluka) && (int)$rawTaluka > 0) ? (int)$rawTaluka : null;
        $villageId  = ($rawVillage && is_numeric($rawVillage) && (int)$rawVillage > 0) ? (int)$rawVillage : null;

        $customState    = trim($this->input('company_state_custom', ''));
        $customDistrict = trim($this->input('company_district_custom', ''));
        $customTaluka   = trim($this->input('company_taluka_custom', ''));
        $customVillage  = trim($this->input('company_village_custom', ''));
        $pincode        = $this->input('company_pincode');
        $villageText    = trim($this->input('company_village_text', '')) ?: $customVillage;
        
        // Validate pincode format and mapping (only if DB IDs are used)
        if ($pincode) {
            $pincodeClean = preg_replace('/[^0-9]/', '', $pincode);
            require_once dirname(__DIR__) . '/../Core/LocationService.php';
            if ($stateId && $districtId) {
                $err = LocationService::verifyLocationMapping((int)$stateId, (int)$districtId, (int)$talukaId, (int)$villageId, $pincodeClean);
                if ($err) {
                    $this->flash('error', $err);
                    $this->redirect(url('/recruiter/company'));
                    return;
                }
            }
        }

        // Resolve state and district names directly from database
        $stateName = $customState;
        if ($stateId) {
            $stStmt = $db->prepare("SELECT name FROM states WHERE id = ? LIMIT 1");
            $stStmt->execute([$stateId]);
            $foundState = $stStmt->fetchColumn();
            if ($foundState) {
                $stateName = $foundState;
            }
        }
        
        $districtName = $customDistrict;
        if ($districtId) {
            $dtStmt = $db->prepare("SELECT name FROM districts WHERE id = ? LIMIT 1");
            $dtStmt->execute([$districtId]);
            $foundDistrict = $dtStmt->fetchColumn();
            if ($foundDistrict) {
                $districtName = $foundDistrict;
            }
        }
        
        $compName = trim(strip_tags((string)$this->input('name', '')));
        if (empty($compName)) {
            $this->flash('error', 'Company / Business name is required.');
            $this->redirect(url('/recruiter/company'));
            return;
        }

        $legalName = trim(strip_tags((string)$this->input('legal_name', '')));
        $companyType = trim((string)$this->input('company_type', 'company'));
        if (!array_key_exists($companyType, RecruiterProfileService::COMPANY_TYPES)) {
            $companyType = 'company';
        }

        $website = trim((string)$this->input('website', ''));
        if (!empty($website)) {
            $webValidator = Validator::make(['website' => $website])->url('website', 'Website')->maxLength('website', 255, 'Website');
            if ($webValidator->fails()) {
                $this->flash('error', $webValidator->allErrors()[0]);
                $this->redirect(url('/recruiter/company'));
                return;
            }
        }

        $officialEmail = trim((string)$this->input('official_email', ''));
        if (!empty($officialEmail)) {
            if (!filter_var($officialEmail, FILTER_VALIDATE_EMAIL)) {
                $this->flash('error', 'Please enter a valid official email address.');
                $this->redirect(url('/recruiter/company'));
                return;
            }
        }

        $companyPhone = trim((string)$this->input('phone', ''));
        if (!empty($companyPhone)) {
            $companyPhone = preg_replace('/[^0-9+]/', '', $companyPhone);
        }

        // Legal identifiers validation
        $pan = strtoupper(trim((string)$this->input('pan', '')));
        if (!empty($pan)) {
            if (!RecruiterProfileService::validatePan($pan)) {
                $this->flash('error', 'Invalid PAN format. Expected format: 5 letters, 4 numbers, 1 letter (e.g. ABCDE1234F).');
                $this->redirect(url('/recruiter/company'));
                return;
            }
        }

        $gstin = strtoupper(trim((string)$this->input('gstin', '')));
        if (!empty($gstin)) {
            if (!RecruiterProfileService::validateGstin($gstin)) {
                $this->flash('error', 'Invalid GSTIN format. Expected 15 characters (e.g. 27ABCDE1234F1Z5).');
                $this->redirect(url('/recruiter/company'));
                return;
            }
        }

        $cin = strtoupper(trim((string)$this->input('cin', '')));
        if (!empty($cin)) {
            if (!RecruiterProfileService::validateCin($cin)) {
                $this->flash('error', 'Invalid CIN or Registration Number format.');
                $this->redirect(url('/recruiter/company'));
                return;
            }
        }

        $incDate = trim((string)$this->input('incorporation_date', ''));
        if (!empty($incDate)) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $incDate) || strtotime($incDate) === false || strtotime($incDate) > time()) {
                $this->flash('error', 'Please enter a valid incorporation date (YYYY-MM-DD) not in the future.');
                $this->redirect(url('/recruiter/company'));
                return;
            }
        } else {
            $incDate = null;
        }

        $foundedYear = (int)$this->input('founded_year', 0);
        if ($foundedYear < 1800 || $foundedYear > (int)date('Y')) {
            $foundedYear = null;
        }

        $cityName = $villageText ?: $customVillage;
        
        $data = [
            'name'               => $compName,
            'legal_name'         => $legalName ?: null,
            'company_type'       => $companyType,
            'website'            => $website ?: null,
            'official_email'     => $officialEmail ?: null,
            'phone'              => $companyPhone ?: null,
            'industry'           => trim(strip_tags((string)$this->input('industry', ''))),
            'description'        => RecruiterProfileService::sanitizeRichText($this->input('description')),
            'mission'            => RecruiterProfileService::sanitizeRichText($this->input('mission')),
            'culture'            => RecruiterProfileService::sanitizeRichText($this->input('culture')),
            'benefits'           => RecruiterProfileService::sanitizeRichText($this->input('benefits')),
            'headquarters'       => trim(strip_tags((string)$this->input('headquarters', ''))),
            'employee_count'     => trim(strip_tags((string)$this->input('employee_count', ''))),
            'founded_year'       => $foundedYear,
            'city'               => $cityName ?: ($existing['city'] ?? null),
            'state'              => $stateName ?: ($existing['state'] ?? null), 
            'address'            => trim(strip_tags((string)$this->input('address', ''))),
            'district'           => $districtName ?: ($existing['district'] ?? null),
            'country'            => 'India',
            'state_id'           => $stateId ?: null,
            'district_id'        => $districtId ?: null,
            'taluka_id'          => $talukaId ?: null,
            'village_id'         => $villageId ?: null,
            'pincode'            => $pincode ?: null,
            'gstin'              => $gstin ?: null,
            'pan'                => $pan ?: null,
            'cin'                => $cin ?: null,
            'incorporation_date' => $incDate,
        ];
        
        // Handle logo upload
        $logo = $this->file('logo');
        $maxImage = function_exists('getMaxImageBytes') ? getMaxImageBytes() : MAX_IMAGE_SIZE;
        if ($logo && $logo['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($logo['error'] === UPLOAD_ERR_INI_SIZE || $logo['error'] === UPLOAD_ERR_FORM_SIZE) {
                $this->flash('error', 'Logo upload failed: file exceeds the maximum allowed image size.');
                $this->redirect(url('/recruiter/company'));
                return;
            }
            if ($logo['error'] !== UPLOAD_ERR_OK) {
                $this->flash('error', 'Logo upload failed. Please try again.');
                $this->redirect(url('/recruiter/company'));
                return;
            }
            $result = uploadFile($logo, 'logos', ALLOWED_IMAGE_TYPES, $maxImage);
            if ($result['success']) {
                // Clean up previous logo file on disk when replacing (BUG-A09-03)
                if (!empty($existing['logo_path']) && $existing['logo_path'] !== $result['path']) {
                    $oldLogoAbs = PUBLIC_PATH . '/uploads/' . ltrim((string)$existing['logo_path'], '/');
                    if (is_file($oldLogoAbs)) {
                        @unlink($oldLogoAbs);
                    }
                }
                $data['logo_path'] = $result['path'];
            } else {
                $this->flash('error', 'Logo upload failed: ' . $result['error']);
                $this->redirect(url('/recruiter/company'));
                return;
            }
        }

        // Handle cover/banner upload
        $cover = $this->file('cover');
        if ($cover && $cover['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($cover['error'] === UPLOAD_ERR_INI_SIZE || $cover['error'] === UPLOAD_ERR_FORM_SIZE) {
                $this->flash('error', 'Cover banner upload failed: file exceeds the maximum allowed image size.');
                $this->redirect(url('/recruiter/company'));
                return;
            }
            if ($cover['error'] !== UPLOAD_ERR_OK) {
                $this->flash('error', 'Cover banner upload failed. Please try again.');
                $this->redirect(url('/recruiter/company'));
                return;
            }
            $coverResult = uploadFile($cover, 'covers', ALLOWED_IMAGE_TYPES, $maxImage);
            if ($coverResult['success']) {
                if (!empty($existing['cover_path']) && $existing['cover_path'] !== $coverResult['path']) {
                    $oldCoverAbs = PUBLIC_PATH . '/uploads/' . ltrim((string)$existing['cover_path'], '/');
                    if (is_file($oldCoverAbs)) {
                        @unlink($oldCoverAbs);
                    }
                }
                $data['cover_path'] = $coverResult['path'];
            } else {
                $this->flash('error', 'Cover banner upload failed: ' . $coverResult['error']);
                $this->redirect(url('/recruiter/company'));
                return;
            }
        }

        // Company document upload is handled on the authoritative KYC page (/recruiter/approval)
        if ($existing && !empty($existing['id'])) {
            $companyId = (int) $existing['id'];
            $companyModel->update($companyId, $data);
        } else {
            $companyId = $companyModel->createWithRecruiter($data, Session::userId());
        }

        // Guarantee recruiter_profiles links to this company WITHOUT overwriting account_type (A09-BUG-03: prevents KYC bypass)
        $db->prepare("
            INSERT INTO recruiter_profiles (user_id, company_id, account_type, created_at, updated_at)
            VALUES (:uid, :cid, :act, NOW(), NOW())
            ON DUPLICATE KEY UPDATE
                company_id = VALUES(company_id),
                updated_at = NOW()
        ")->execute([
            'uid' => Session::userId(),
            'cid' => $companyId,
            'act' => in_array($companyType, ['individual', 'consultancy'], true) ? $companyType : 'company',
        ]);
        
        $typeName = RecruiterProfileService::COMPANY_TYPES[$companyType];
        $this->flash('success', $typeName . ' profile updated successfully!'); 
        $this->redirect(url('/recruiter/company'));
    }


    public function settings(): void {
        $this->requireRole(ROLE_RECRUITER);
        $user = $this->currentUser();

        $siteName = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;
        $tfaData  = AccountSecurityService::prepareTwoFactorSetup($user, $siteName);

        $db = getDB();
        $stmt = $db->prepare("SELECT notification_preferences FROM recruiter_profiles WHERE user_id = ?");
        $stmt->execute([$user['id']]);
        $rpRow = $stmt->fetch();
        $notifPrefs = [];
        if (!empty($rpRow['notification_preferences'])) {
            $notifPrefs = json_decode($rpRow['notification_preferences'], true) ?: [];
        }

        $this->view('recruiter.settings', [
            'pageTitle'  => 'Recruiter Settings & 2FA Security',
            'user'       => $user,
            'secret'     => $tfaData['secret'],
            'qrUri'      => $tfaData['qrUri'],
            'notifPrefs' => $notifPrefs,
        ], 'dashboard');
    }
}
