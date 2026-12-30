<?php
/**
 * NexHire - Recruiter Registration & Onboarding Wizard Trait
 * Handles Naukri-style 2-step onboarding wizard for recruiters and company creation.
 */
trait RecruiterOnboardingTrait {

    public function showRecruiterRegister(): void {
        if (Session::isLoggedIn()) { $this->redirect(url('/dashboard')); return; }
        if (getSetting('allow_recruiter_registration', '1') === '0') {
            $this->flash('warning', 'Employer registration is currently disabled by administrator.');
            $this->redirect(url('/login'));
            return;
        }
        // Clear any stale step1 data if starting fresh
        if (!isset($_GET['back'])) {
            Session::remove('reg_step1');
        }
        if (!empty($_GET['team_invite'])) {
            Session::set('pending_team_invite', trim((string)$_GET['team_invite']));
        }
        $this->view('auth.register-recruiter', [
            'pageTitle'   => 'Employer Registration — Step 1',
            'portalStats' => getPortalStats(),
        ], 'auth');
    }


    public function recruiterStep1Submit(): void {
        if (!$this->validateCsrf()) return;
        if (Session::isLoggedIn()) { $this->redirect(url('/dashboard')); return; }
        if (RateLimiter::isEmergencyMode() || getSetting('allow_recruiter_registration', '1') === '0') {
            $msg = RateLimiter::isEmergencyMode()
                ? 'New registrations are temporarily paused due to Security Emergency Mode.'
                : 'Employer registration is currently disabled by administrator.';
            $this->flash('warning', $msg);
            $this->redirect(url('/login'));
            return;
        }
        if (!RateLimiter::acquireConcurrencySlot('auth', 8)) {
            RateLimiter::respond503(3, 'Registration service is temporarily busy. Please retry in a few seconds.');
            return;
        }

        $clientIp = RateLimiter::getClientIp();
        if (!RateLimiter::check('reg_ip_' . $clientIp, 15, 3600)) {
            $this->render429('Too many registration requests from this network. Please wait an hour.', ['retry_in' => 3600, 'limit' => 15]);
            return;
        }

        // Enforce bot traps & server-verified CAPTCHA
        $botCheck = CaptchaService::checkBotTraps('recruiter_register', 2);
        if (!$botCheck['success']) {
            $this->flashAuthValidationError('form', $botCheck['error']);
            $this->redirect(url('/register/recruiter'));
            return;
        }

        // Verify Anti-Bot CAPTCHA
        $captchaToken = CaptchaService::extractTokenFromRequest();
        $verifyResult = CaptchaService::verify($captchaToken);
        if (!$verifyResult['success']) {
            $this->flashAuthValidationError('captcha', $verifyResult['error'] ?? 'Security verification failed. Please complete the CAPTCHA.');
            $this->redirect(url('/register/recruiter'));
            return;
        }

        $validator = Validator::make($_POST)
            ->required('mobile',       'Mobile Number')
            ->mobile('mobile',         'Mobile Number')
            ->required('account_type', 'Account Type')
            ->in('account_type', ['company','individual','consultancy'], 'Account Type')
            ->required('full_name',    'Full Name')
            ->minLength('full_name', 2, 'Full Name')
            ->maxLength('full_name', 100, 'Full Name')
            ->required('email',        'Official Email')
            ->email('email',           'Official Email')
            ->notDisposable('email',   'Official Email')
            ->required('password',     'Password')
            ->password('password',     'Password');

        $isUiForm = ((string)$this->input('_reg_form_ui', '') === '1');
        if ($isUiForm || isset($_POST['confirm_password'])) {
            $validator->required('confirm_password', __('auth.confirm_password'))
                      ->matches('password', 'confirm_password', __('auth.confirm_password'));
        }

        if ($validator->fails()) {
            $validator->flashErrors();
            $this->flash('error', $validator->allErrors()[0]);
            $this->redirect(url('/register/recruiter'));
            return;
        }

        $email = strtolower(trim((string)$this->input('email')));
        $fullName = trim((string)$this->input('full_name'));
        $rawPassword = (string)($_POST['password'] ?? '');
        
        // Normalize mobile number
        $rawMobile = (string)$this->input('mobile', '');
        $mobileDigits = preg_replace('/\D/', '', $rawMobile);
        if (strlen($mobileDigits) === 12 && str_starts_with($mobileDigits, '91')) {
            $mobileDigits = substr($mobileDigits, 2);
        }
        if (strlen($mobileDigits) === 11 && str_starts_with($mobileDigits, '0')) {
            $mobileDigits = substr($mobileDigits, 1);
        }
        if (!preg_match('/^[6-9]\d{9}$/', $mobileDigits)) {
            $this->flashAuthValidationError('mobile', 'Please enter a valid 10-digit Indian mobile number starting with 6, 7, 8, or 9.');
            $this->redirect(url('/register/recruiter'));
            return;
        }
        $mobile = $mobileDigits;

        // Password entropy check against user identifiers
        $lowerPass = strtolower($rawPassword);
        $containsNameToken = !empty($fullName) && str_contains($lowerPass, strtolower($fullName));
        if (!$containsNameToken && !empty($fullName)) {
            foreach (preg_split('/\s+/', strtolower($fullName)) ?: [] as $nameWord) {
                if (mb_strlen($nameWord) >= 4 && str_contains($lowerPass, $nameWord)) {
                    $containsNameToken = true;
                    break;
                }
            }
        }
        if (str_contains($lowerPass, $email) || str_contains($lowerPass, $mobile) || $containsNameToken) {
            $this->flashAuthValidationError('password', 'Password cannot contain your name, email address, or mobile number.');
            $this->redirect(url('/register/recruiter'));
            return;
        }

        if (!RateLimiter::checkSignup($email, $mobile, 15, 3600)) {
            $this->render429('Too many registration attempts from this network or account details. Please wait before trying again.', ['retry_in' => 3600, 'limit' => 15]);
            return;
        }

        $accountType = trim((string)$this->input('account_type'));
        $userModel = new User();

        $existingEmailUser = $userModel->findByEmail($email);
        $existingMobileUser = $userModel->findByMobile($mobile);

        if ($existingEmailUser) {
            $isPending = in_array($existingEmailUser['status'], ['unverified', 'pending'], true);
            $msg = $isPending
                ? (__('auth.email_exists') . ' This employer account is awaiting verification. Please log in to complete verification or reset your password.')
                : (__('auth.email_exists') . ' Please log in or reset your password.');
            $this->flashAuthValidationError('email', $msg);
            $this->redirect(url('/register/recruiter'));
            return;
        }
        if ($existingMobileUser) {
            $isPending = in_array($existingMobileUser['status'], ['unverified', 'pending'], true);
            $msg = $isPending
                ? (__('auth.mobile_exists') . ' An account with this mobile number is awaiting verification. Please log in to complete verification or use a different mobile number.')
                : (__('auth.mobile_exists') . ' Please log in or use a different mobile number.');
            $this->flashAuthValidationError('mobile', $msg);
            $this->redirect(url('/register/recruiter'));
            return;
        }

        // Save step 1 data in session (hash raw password using Argon2id/high-cost bcrypt so special chars/spaces are never stripped)
        Session::set('reg_step1', [
            'mobile'        => $mobile,
            'account_type'  => $accountType,
            'full_name'     => $fullName,
            'email'         => $email,
            'password_hash' => User::hashPassword($rawPassword),
            'referral_code' => '',
        ]);

        $this->flash('success', 'Step 1 saved! Please enter your company details to continue.');
        $this->redirect(url('/register/recruiter/step2'));
    }


    public function showRecruiterStep2(): void {
        if (Session::isLoggedIn()) { $this->redirect(url('/dashboard')); return; }

        $step1 = Session::get('reg_step1');
        if (!$step1) {
            $this->flash('error', 'Please complete Step 1 first.');
            $this->redirect(url('/register/recruiter'));
            return;
        }

        $this->view('auth.register-recruiter-step2', [
            'pageTitle'    => 'Employer Registration — Step 2',
            'account_type' => $step1['account_type'],
            'portalStats'  => getPortalStats(),
        ], 'auth');
    }


    public function recruiterStep2Submit(): void {
        if (!$this->validateCsrf()) return;

        $clientIp = RateLimiter::getClientIp();
        if (!RateLimiter::check('reg_ip_' . $clientIp, 15, 3600)) {
            $this->render429('Too many registration requests from this network. Please wait an hour.', ['retry_in' => 3600, 'limit' => 15]);
            return;
        }

        $step1 = Session::get('reg_step1');
        if (!$step1) {
            $this->flash('error', 'Session expired. Please start registration again.');
            $this->redirect(url('/register/recruiter'));
            return;
        }

        $isCompany = ($step1['account_type'] === 'company');

        // Synchronize custom location fields if submitted interchangeably or omitted by manual-mode disabled selects
        if (empty($_POST['company_village_text']) && !empty($_POST['company_village_custom'])) {
            $_POST['company_village_text'] = trim($_POST['company_village_custom']);
        }
        if (empty($_POST['company_village_custom']) && !empty($_POST['company_village_text'])) {
            $_POST['company_village_custom'] = trim($_POST['company_village_text']);
        }
        foreach (['state', 'district', 'taluka', 'village'] as $locKey) {
            if (empty($_POST['company_' . $locKey . '_id']) && !empty(trim((string)($_POST['company_' . $locKey . '_custom'] ?? '')))) {
                $_POST['company_' . $locKey . '_id'] = 'other';
            }
        }

        // Build validator based on account type
        $validator = Validator::make($_POST)
            ->required('designation', 'Designation')
            ->minLength('designation', 2, 'Designation')
            ->maxLength('designation', 150, 'Designation')
            ->required('company_pincode', 'Pincode')
            ->pincode('company_pincode', 'Pincode', 'company_')
            ->required('company_state_id', 'State')
            ->required('company_district_id', 'District')
            ->required('company_taluka_id', 'Taluka / Tehsil')
            ->required('company_village_id', 'Village / Town');

        if ($isCompany) {
            $validator
                ->required('hiring_for',   'Hiring For')
                ->in('hiring_for', ['own_company','consultancy'], 'Hiring For')
                ->required('company_name', 'Company Name')
                ->minLength('company_name', 2, 'Company Name')
                ->maxLength('company_name', 200, 'Company Name')
                ->required('company_size', 'Number of Employees')
                ->in('company_size', ['1-10','11-50','51-200','201-500','501-1000','1001-5000','5000+'], 'Number of Employees');
            
            if ($this->input('hiring_for') === 'own_company') {
                $validator->required('industry', 'Industry Type');
            }
        } else {
            if (!empty($this->input('company_name'))) {
                $validator->maxLength('company_name', 200, 'Business / Trade Name');
            }
        }

        if ($this->input('company_state_id') === 'other') {
            $validator->required('company_state_custom', 'State Name');
        }
        if ($this->input('company_district_id') === 'other') {
            $validator->required('company_district_custom', 'District Name');
        }
        if ($this->input('company_taluka_id') === 'other') {
            $validator->required('company_taluka_custom', 'Taluka Name');
        }
        if ($this->input('company_village_id') === 'other') {
            if (empty(trim((string)$this->input('company_village_custom', ''))) && empty(trim((string)$this->input('company_village_text', '')))) {
                $validator->required('company_village_custom', 'Village / Town Name');
            }
        }

        if ($validator->fails()) {
            $allErrs = $validator->allErrors();
            $errCount = count($allErrs);
            $this->flash('error', $errCount > 1 ? "Please correct the {$errCount} fields highlighted below." : $allErrs[0]);
            $validator->flashErrors();
            $this->redirect(url('/register/recruiter/step2'));
            return;
        }

        $companyModel = new Company();
        $companyName = trim(strip_tags($this->input('company_name', '')));
        $rawState    = $this->input('company_state_id');
        $rawDistrict = $this->input('company_district_id');
        $rawTaluka   = $this->input('company_taluka_id');
        $rawVillage  = $this->input('company_village_id');

        $stateId     = ($rawState && is_numeric($rawState) && (int)$rawState > 0) ? (int)$rawState : null;
        $districtId  = ($rawDistrict && is_numeric($rawDistrict) && (int)$rawDistrict > 0) ? (int)$rawDistrict : null;
        $talukaId    = ($rawTaluka && is_numeric($rawTaluka) && (int)$rawTaluka > 0) ? (int)$rawTaluka : null;
        $villageId   = ($rawVillage && is_numeric($rawVillage) && (int)$rawVillage > 0) ? (int)$rawVillage : null;

        $customState    = trim($this->input('company_state_custom', ''));
        $customDistrict = trim($this->input('company_district_custom', ''));
        $customVillage  = trim($this->input('company_village_custom', ''));
        $villageText    = trim($this->input('company_village_text', '')) ?: $customVillage;
        $pincode        = preg_replace('/[^0-9]/', '', $this->input('company_pincode', ''));
        $address        = $this->input('company_address', '');

        $resolvedLoc  = $companyModel->resolveOnboardingLocation($stateId, $districtId, $talukaId, $villageId, $customState, $customDistrict);
        $stateId      = $resolvedLoc['state_id'];
        $districtId   = $resolvedLoc['district_id'];
        $talukaId     = $resolvedLoc['taluka_id'];
        $villageId    = $resolvedLoc['village_id'];
        $stateName    = $resolvedLoc['state_name'];
        $districtName = $resolvedLoc['district_name'];

        if (!class_exists('AccountSecurityService', false)) {
            require_once dirname(__DIR__, 2) . '/Services/AccountSecurityService.php';
        }
        try {
            $regRes = AccountSecurityService::registerRecruiterAccount(
                [
                    'full_name'       => $step1['full_name'],
                    'email'           => $step1['email'],
                    'mobile'          => $step1['mobile'],
                    'password_hash'   => $step1['password_hash'],
                    'role'            => 'recruiter',
                    'status'          => 'pending',
                    'email_verified'  => 0,
                    'mobile_verified' => 0,
                ],
                $companyName,
                [
                    'city'        => $villageText ?: null,
                    'state'       => $stateName ?: null,
                    'district'    => $districtName ?: null,
                    'state_id'    => $stateId ?: null,
                    'district_id' => $districtId ?: null,
                    'taluka_id'   => $talukaId ?: null,
                    'village_id'  => $villageId ?: null,
                    'pincode'     => $pincode ?: null,
                    'address'     => $address ?: null,
                ],
                [
                    'employee_count' => $this->input('company_size', '1-10'),
                    'city'           => $villageText ?: null,
                    'state'          => $stateName,
                    'district'       => $districtName,
                    'state_id'       => $stateId ?: null,
                    'district_id'    => $districtId ?: null,
                    'taluka_id'      => $talukaId ?: null,
                    'village_id'     => $villageId ?: null,
                    'pincode'        => $pincode,
                    'address'        => $address,
                    'industry'       => $this->input('industry') ?: ($this->input('hiring_for') === 'consultancy' ? 'Recruitment / HR Services / Staffing' : ($isCompany ? 'Others' : 'Individual Recruiter')),
                    'status'         => 'pending',
                    'is_verified'    => 0,
                ],
                [
                    'designation'  => $this->input('designation') ?: 'Recruiter',
                    'account_type' => $step1['account_type'],
                    'hiring_for'   => $isCompany ? $this->input('hiring_for') : null,
                ],
                '',
                $clientIp
            );
            $userId = $regRes['user_id'];
            if (defined('APP_DEBUG') && APP_DEBUG === true) {
                Session::set('dev_email_otp', $regRes['email_otp']);
                Session::set('dev_mobile_otp', $regRes['mobile_otp']);
                Session::set('dev_otp', $regRes['email_otp']);
            }
        } catch (\DomainException $e) {
            $this->flashAuthValidationError('company_name', $e->getMessage());
            $this->redirect(url('/register/recruiter/step2'));
            return;
        } catch (\Throwable $e) {
            if ($e instanceof \PDOException && (str_contains($e->getMessage(), 'Duplicate entry') || ($e->errorInfo[1] ?? 0) === 1062)) {
                $this->flashAuthValidationError('company_name', 'An account with this email address or mobile number already exists.');
            } else {
                error_log('Recruiter Step 2 failed: ' . $e->getMessage());
                $this->flashAuthValidationError('company_name', 'Registration failed. Please review your details and try again.');
            }
            $this->redirect(url('/register/recruiter/step2'));
            return;
        }

        Session::remove('user_id');
        Session::remove('logged_in');
        Session::remove('user_role');
        Session::remove('role');
        Session::remove('user_status');

        Session::set('verify_email',   $step1['email']);
        Session::set('verify_mobile',  $step1['mobile']);
        Session::set('verify_user_id', $userId);
        Session::set('otp_type',       'registration');

        // Clear step1 session
        Session::remove('reg_step1');

        logActivity('register', "New Recruiter ({$step1['account_type']}) registered: {$step1['email']}", 'user', $userId);
        try {
            if (class_exists('Notification')) {
                (new Notification())->sendToAdmins(
                    'New Recruiter Account Registered',
                    ($step1['full_name'] ?? 'A recruiter') . ' (' . $step1['email'] . ') created a ' . ($step1['account_type'] ?? 'recruiter') . ' account.',
                    'new_registration',
                    url('/admin/companies'),
                    'fa-user-tie'
                );
            }
            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onUserMutated((int)$userId);
            }
        } catch (\Throwable $e) {
            error_log('Recruiter registration admin notify failed: ' . $e->getMessage());
        }
        $this->flashSmtpDeliveryWarningIfFailed((bool)$regRes['email_sent']);
        $this->flash('success', 'Registration submitted! Please verify your official email to activate your account.');
        $this->redirect(url('/verify-otp'));
    }


}
