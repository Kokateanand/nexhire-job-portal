<?php
/**
 * Trait AdminUsersManagementTrait
 * Admin user search, detail inspection, sidebar governance, creation, and edits.
 */
trait AdminUsersManagementTrait {

    /**
     * Send JSON or flash/redirect uniformly for user management endpoints.
     */
    private function respondUserAction(bool $success, string $message, array $extra = [], int $httpCode = 200, ?string $redirectUrl = null): void {
        if ($this->isAjax()) {
            $payload = array_merge(['success' => $success, 'message' => $message], $extra);
            $this->json($payload, $httpCode);
            return;
        }
        $this->flash($success ? 'success' : 'error', $message);
        if ($redirectUrl !== null) {
            $this->redirect($redirectUrl);
            return;
        }
        $this->back();
    }

    /**
     * Enforce admin hierarchy, self-lockout prevention, and last-active-admin invariants.
     * Returns an array ['message' => string, 'code' => int] if blocked, or null when permitted.
     */
    private function guardAdminUserMutation(array $targetUser, ?string $newRole = null, ?string $newStatus = null, string $actionType = 'modify'): ?array {
        $targetId = (int)($targetUser['id'] ?? 0);
        $currentAdminId = (int)Session::userId();
        $isSelf = ($targetId > 0 && $targetId === $currentAdminId);
        $adminCtx = class_exists('AdminScopeService') ? AdminScopeService::getAdminContext() : ['is_super_admin' => true];
        $isSuperAdmin = !empty($adminCtx['is_super_admin']);

        if ($isSelf) {
            if ($actionType === 'delete') {
                return ['message' => 'Action prohibited: You cannot delete or archive your own administrator account.', 'code' => 400];
            }
            if ($actionType === 'reset_password') {
                return ['message' => 'Please change your own password from Admin → My Profile for security verification.', 'code' => 400];
            }
            if ($actionType === 'disable_2fa') {
                return ['message' => 'Please manage your own two-factor authentication from Admin → My Profile for security verification.', 'code' => 400];
            }
            if ($newRole !== null && $newRole !== ROLE_ADMIN) {
                return ['message' => 'Action prohibited: You cannot demote your own administrator account.', 'code' => 400];
            }
            if ($newStatus !== null && $newStatus !== 'active') {
                return ['message' => 'Action prohibited: You cannot deactivate or suspend your own administrator account.', 'code' => 400];
            }
        }

        // Only super_admin can create, promote into, alter, reset, or delete administrator accounts
        if ((($targetUser['role'] ?? '') === ROLE_ADMIN || $newRole === ROLE_ADMIN) && !$isSuperAdmin) {
            return ['message' => 'Action prohibited: Only Super Administrators can alter or suspend administrator accounts.', 'code' => 403];
        }

        // Prevent demoting, deleting, or deactivating the last active administrator
        if (($targetUser['role'] ?? '') === ROLE_ADMIN && ($targetUser['status'] ?? '') === 'active') {
            $isDemoting = ($newRole !== null && $newRole !== ROLE_ADMIN);
            $isDeactivating = ($actionType === 'delete') || ($newStatus !== null && $newStatus !== 'active');
            if ($isDemoting || $isDeactivating) {
                $db = getDB();
                $activeAdminCount = (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'")->fetchColumn();
                if ($activeAdminCount <= 1) {
                    return ['message' => 'Action prohibited: You cannot demote or deactivate the last active administrator.', 'code' => 400];
                }
            }
        }

        return null;
    }

    /**
     * Cascade job/ad suspension when a recruiter account is suspended, banned, or deleted.
     */
    private function cascadeAccountSuspension(int $userId, string $role): void {
        if ($role !== ROLE_RECRUITER) {
            return;
        }
        $db = getDB();
        $db->prepare("UPDATE jobs SET status = 'paused' WHERE recruiter_id = ? AND status = 'active'")->execute([$userId]);
        $comp = (new Company())->getByRecruiterId($userId);
        if ($comp && class_exists('AdMarketplaceService')) {
            AdMarketplaceService::cascadeCompanySuspension((int)$comp['id']);
        }
    }

    /**
     * Ensure role-specific workspace records exist when creating or switching roles.
     */
    private function syncRoleWorkspace(int $userId, string $role, array $options = []): void {
        if ($role === ROLE_RECRUITER) {
            $compModel = new Company();
            $existingComp = $compModel->getByRecruiterId($userId);
            $customCompanyName = trim((string)($options['company_name'] ?? ''));

            if (!$existingComp) {
                if ($customCompanyName !== '') {
                    $markVerified = !empty($options['verified']);
                    $companyId = $compModel->create([
                        'name'                    => $customCompanyName,
                        'slug'                    => slugify($customCompanyName) . '-' . uniqid(),
                        'official_email'          => $options['email'] ?? null,
                        'phone'                   => $options['mobile'] ?? null,
                        'employee_count'          => '1-10',
                        'industry'                => 'Others',
                        'status'                  => $markVerified ? 'active' : 'pending',
                        'is_verified'             => $markVerified ? 1 : 0,
                        'verified_at'             => $markVerified ? date('Y-m-d H:i:s') : null,
                        'company_document_status' => $markVerified ? 'verified' : 'not_submitted',
                        'kyc_status'              => $markVerified ? 'verified' : 'not_submitted',
                    ]);
                    getDB()->prepare("
                        INSERT INTO recruiter_profiles (user_id, company_id, designation, phone, account_type, hiring_for, created_at, updated_at)
                        VALUES (:uid, :cid, :desig, :phone, 'company', 'own_company', NOW(), NOW())
                        ON DUPLICATE KEY UPDATE
                            company_id = VALUES(company_id),
                            updated_at = NOW()
                    ")->execute([
                        'uid'   => $userId,
                        'cid'   => $companyId,
                        'desig' => trim((string)($options['job_title'] ?? '')) ?: 'Hiring Manager',
                        'phone' => \App\Core\Crypto::encryptField((string)($options['mobile'] ?? ''), 'recruiter_profiles.phone', false),
                    ]);
                } else {
                    $compModel->createDefaultCompanyForRecruiter($userId);
                }
            } elseif ($customCompanyName !== '' && ($existingComp['name'] ?? '') !== $customCompanyName) {
                $compModel->update((int)$existingComp['id'], ['name' => $customCompanyName]);
            }
        } elseif ($role === ROLE_JOBSEEKER) {
            if (class_exists('Profile')) {
                $profileModel = new Profile();
                if (!$profileModel->getByUserId($userId)) {
                    $profileModel->create(['user_id' => $userId]);
                }
            }
        }
    }

    /**
     * Generate a cryptographically strong password meeting Validator::password() policy.
     */
    private function generateCompliantPassword(int $length = 14): string {
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghijkmnopqrstuvwxyz';
        $digits = '23456789';
        $special = '!@#$%^&*_-';
        $all = $upper . $lower . $digits . $special;

        $chars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $special[random_int(0, strlen($special) - 1)],
        ];
        while (count($chars) < $length) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }
        return implode('', $chars);
    }

    public function users(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('users')) {
            return;
        }
        $userModel = new User();
        $page = max(1, (int) ($this->input('page') ?? 1));
        $perPage = max(10, min(100, (int) ($this->input('per_page') ?? 25)));
        $role = trim((string)$this->input('role', ''));
        $status = trim((string)$this->input('status', ''));
        $verified = trim((string)$this->input('verified', ''));
        $search = trim((string)$this->input('search', ''));
        $dateFrom = trim((string)$this->input('date_from', ''));
        $dateTo = trim((string)$this->input('date_to', ''));

        if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
            $tmp = $dateFrom; $dateFrom = $dateTo; $dateTo = $tmp;
        }

        $users = $userModel->search($search, $role, $page, $status, $dateFrom, $dateTo, $perPage, $verified);
        $summaryStats = $userModel->getAdminSummaryStats();
        $adminCtx = AdminScopeService::getAdminContext();
        $queryParams = [
            'search'    => $search,
            'role'      => $role,
            'status'    => $status,
            'verified'  => $verified,
            'date_from' => $dateFrom,
            'date_to'   => $dateTo,
            'per_page'  => $perPage
        ];

        $this->view('admin.users', [
            'pageTitle'       => 'User Management',
            'users'           => $users,
            'summaryStats'    => $summaryStats,
            'isSuperAdmin'    => !empty($adminCtx['is_super_admin']),
            'currentRole'     => $role,
            'currentStatus'   => $status,
            'currentVerified' => $verified,
            'searchQuery'     => $search,
            'dateFrom'        => $dateFrom,
            'dateTo'          => $dateTo,
            'perPage'         => $perPage,
            'queryParams'     => $queryParams,
        ], 'dashboard');
    }

    public function viewUser(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('users')) return;
        $db = getDB();
        $user = (new User())->withTrashed()->findById((int) $id);
        if (!$user) { $this->flash('error', 'User not found.'); $this->redirect(url('/admin/users')); return; }
        
        $recruiterData = [];
        if ($user['role'] === ROLE_RECRUITER) {
            $rpStmt = $db->prepare("SELECT * FROM recruiter_profiles WHERE user_id = ?");
            $rpStmt->execute([$user['id']]);
            $profile = \App\Core\Crypto::decryptRow($rpStmt->fetch() ?: null, [
                'phone'           => 'recruiter_profiles.phone',
                'alternate_phone' => 'recruiter_profiles.alternate_phone',
            ], false) ?: [];
            
            $company = [];
            if (!empty($profile['company_id'])) {
                $compStmt = $db->prepare("SELECT * FROM companies WHERE id = ?");
                $compStmt->execute([$profile['company_id']]);
                $rawComp = $compStmt->fetch();
                $company = $rawComp ? (Company::decryptRecord($rawComp) ?: []) : [];
            }
            
            $subStmt = $db->prepare("SELECT s.*, p.name, p.job_post_limit FROM user_subscriptions s JOIN subscription_plans p ON s.plan_id = p.id WHERE s.user_id = :uid AND s.status = 'active' AND s.ends_at > NOW() LIMIT 1");
            $subStmt->execute(['uid' => $user['id']]);
            $sub = $subStmt->fetch();
            
            $limit = !$sub ? 3 : ($sub['job_post_limit'] === null ? 999999 : (int)$sub['job_post_limit']);
            $planName = !$sub ? 'Free' : $sub['name'];
            
            $countStmt = $db->prepare("SELECT COUNT(*) as c FROM jobs WHERE recruiter_id = ? AND deleted_at IS NULL");
            $countStmt->execute([$user['id']]);
            $postedCount = (int) $countStmt->fetch()['c'];
            
            $remaining = $limit === 999999 ? 'Unlimited' : max(0, $limit - $postedCount);
            
            $recruiterData = [
                'profile' => $profile,
                'company' => $company,
                'subscription' => $sub,
                'limit' => $limit,
                'planName' => $planName,
                'postedCount' => $postedCount,
                'remaining' => $remaining
            ];
        }

        $seekerSummary = [];
        if ($user['role'] === ROLE_JOBSEEKER) {
            $appCountStmt = $db->prepare("SELECT COUNT(*) FROM job_applications WHERE jobseeker_id = ? AND deleted_at IS NULL");
            $appCountStmt->execute([$user['id']]);
            $profileRow = class_exists('Profile') ? ((new Profile())->getByUserId((int)$user['id']) ?: []) : [];
            $seekerSummary = [
                'applications_count' => (int)$appCountStmt->fetchColumn(),
                'profile_completion' => (int)($profileRow['profile_completion'] ?? 0),
                'city'               => $profileRow['city'] ?? '',
            ];
        }

        $logStmt = $db->prepare("SELECT * FROM activity_log WHERE user_id = ? OR (entity_type = 'user' AND entity_id = ?) ORDER BY created_at DESC LIMIT 25");
        $logStmt->execute([$user['id'], $user['id']]);
        $userLogs = $logStmt->fetchAll();

        $adminCtx = AdminScopeService::getAdminContext();
        $oneTimeCreds = null;
        $pendingCreds = Session::get('_one_time_user_credentials');
        if (is_array($pendingCreds) && (int)($pendingCreds['user_id'] ?? 0) === (int)$user['id']) {
            $oneTimeCreds = $pendingCreds;
            Session::remove('_one_time_user_credentials');
        }

        // Governance & per-user sidebar visibility context
        $adminTiers = AdminScopeService::getSupportedTiers();
        $companiesList = $db->query("SELECT id, name FROM companies WHERE deleted_at IS NULL ORDER BY name ASC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
        $userScopeData = !empty($user['admin_scope_json']) ? (json_decode((string)$user['admin_scope_json'], true) ?: []) : [];
        $userHiddenLinks = !empty($user['sidebar_hidden_links']) ? (json_decode((string)$user['sidebar_hidden_links'], true) ?: []) : [];
        $roleSidebarOptions = $this->getRoleSidebarMenuOptions((string)$user['role']);
        
        $this->view('admin.user-detail', [
            'pageTitle'          => $user['full_name'], 
            'user'               => $user, 
            'recruiterData'      => $recruiterData,
            'seekerSummary'      => $seekerSummary,
            'userLogs'           => $userLogs,
            'isSuperAdmin'       => !empty($adminCtx['is_super_admin']),
            'oneTimeCredentials' => $oneTimeCreds,
            'adminTiers'         => $adminTiers,
            'companiesList'      => $companiesList,
            'userScopeData'      => $userScopeData,
            'userHiddenLinks'    => is_array($userHiddenLinks) ? $userHiddenLinks : [],
            'roleSidebarOptions' => $roleSidebarOptions,
        ], 'dashboard');
    }

    /**
     * Resolve selectable sidebar paths for per-user visibility governance.
     */
    private function getRoleSidebarMenuOptions(string $role): array {
        if ($role === ROLE_ADMIN) {
            return [
                '/admin/users' => 'Users',
                '/admin/jobs' => 'Jobs',
                '/admin/jobs/create' => 'Post Job',
                '/admin/scrapers' => 'Job Scrapers',
                '/admin/companies' => 'Companies & KYC',
                '/admin/teams' => 'Company Teams',
                '/admin/categories' => 'Categories',
                '/admin/locations' => 'Locations',
                '/admin/reviews' => 'Company Reviews',
                '/admin/fraud-reports' => 'Fraud Reports',
                '/admin/ads' => 'Ads & Promotions',
                '/admin/cms/blogs' => 'Blogs & Posts',
                '/admin/cms/faqs' => 'FAQs Help Desk',
                '/admin/menus' => 'Navigation Menus',
                '/admin/cms/pages' => 'Pages & Legal CMS',
                '/admin/seo/dashboard' => 'SEO Management',
                '/admin/media' => 'Media Library',
                '/admin/communities' => 'Communities',
                '/admin/interview-questions' => 'Interview Q&A',
                '/admin/chatbot-feedback' => 'Chatbot Feedback',
                '/admin/email-queue' => 'Email Queue',
                '/admin/job-alerts' => 'Job Alerts',
                '/admin/messages-monitor' => 'Messages Monitor',
                '/admin/reports' => 'Reports & Financial',
                '/admin/hiring-reports' => 'Hiring Statistics',
                '/admin/subscriptions' => 'Subscriptions & Plans',
                '/admin/activity-log' => 'Activity Log',
                '/admin/llm' => 'LLM & AI Engine',
                '/admin/data-exchange' => 'Data Import & Export',
                '/admin/customization' => 'Site Customizer & Settings',
                '/admin/maintenance' => 'System Maintenance',
                '/admin/security' => 'Security Shield',
                '/admin/contact-messages' => 'Support Inbox',
            ];
        }

        $group = ($role === ROLE_RECRUITER) ? 'recruiter_dashboard' : 'seeker_dashboard';
        $items = [];
        try {
            $stmt = getDB()->prepare("SELECT label, link_path FROM menus WHERE menu_group = ? AND is_active = 1 ORDER BY sort_order ASC");
            $stmt->execute([$group]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $lp = strtolower(trim((string)$r['link_path']));
                if ($lp === '' || str_starts_with($lp, '#section:') || in_array($lp, ['/seeker/dashboard', '/recruiter/dashboard'], true)) {
                    continue;
                }
                $items[$lp] = (string)$r['label'];
            }
        } catch (\Throwable $e) {
            error_log('[AdminUsersManagementTrait] Menus lookup failed for group "' . $group . '": ' . $e->getMessage());
        }

        if (empty($items)) {
            $defaults = ($role === ROLE_RECRUITER)
                ? [
                    '/recruiter/profile' => 'My Profile', '/recruiter/company' => 'Company Profile',
                    '/recruiter/team' => 'Team & Roles', '/recruiter/approval' => 'KYC Verification',
                    '/recruiter/jobs/create' => 'Post a Job', '/recruiter/jobs' => 'Manage Jobs',
                    '/recruiter/talent-search' => 'Talent Search', '/recruiter/interviews' => 'Interviews Hub',
                    '/recruiter/analytics' => 'Analytics', '/recruiter/reports' => 'Performance Reports',
                    '/messages' => 'Messages', '/recruiter/plans' => 'Upgrade Pricing Plans',
                    '/recruiter/ads' => 'Promote / Ads', '/recruiter/billing' => 'Billing & Invoices',
                    '/notifications' => 'Notifications',
                    '/recruiter/settings' => 'Settings',
                ]
                : [
                    '/seeker/profile' => 'My Profile', '/jobs' => 'Find Jobs', '/companies' => 'Companies',
                    '/seeker/boost-profile' => 'Boost My Profile', '/seeker/ai-tools' => 'AI Tools Suite',
                    '/seeker/ai-tailor-wizard' => 'AI Resume Tailor', '/seeker/resume-builder' => 'ATS Resume Builder',
                    '/seeker/assessments' => 'Skill Assessments', '/seeker/applications' => 'My Applications',
                    '/seeker/interviews' => 'My Interviews', '/seeker/saved-jobs' => 'Saved Jobs',
                    '/seeker/job-alerts' => 'Job Alerts', '/seeker/profile-views' => 'Profile Insights',
                    '/seeker/preferences' => 'Job Preferences', '/messages' => 'Messages',
                    '/notifications' => 'Notifications',
                    '/seeker/settings' => 'Settings', '/seeker/blocked-companies' => 'Blocked Companies',
                    '/seeker/fraud-reports' => 'My Fraud Reports',
                ];
            return $defaults;
        }
        return $items;
    }

    /**
     * Save per-user Admin Access Tier, Scope & Sidebar Link Visibility Overrides
     */
    public function updateUserGovernance(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('users')) return;
        if (!$this->validateCsrf()) return;

        $userId = (int)$id;
        $userModel = new User();
        $user = $userModel->findById($userId);
        if (!$user) {
            $this->respondUserAction(false, 'User not found.', [], 404, url('/admin/users'));
            return;
        }

        $adminCtx = AdminScopeService::getAdminContext();
        $isSuperAdmin = !empty($adminCtx['is_super_admin']);
        $isSelf = ($userId === (int)Session::userId());

        if (($user['role'] ?? '') === ROLE_ADMIN && !$isSuperAdmin) {
            $this->respondUserAction(false, 'Action prohibited: Only Super Administrators can modify administrator governance.', [], 403, url('/admin/users/' . $userId));
            return;
        }

        $updates = [];
        $validTiers = array_keys(AdminScopeService::getSupportedTiers());

        if (($user['role'] ?? '') === ROLE_ADMIN && isset($_POST['admin_tier'])) {
            $newTier = strtolower(trim((string)$this->input('admin_tier', 'super_admin')));
            if (!in_array($newTier, $validTiers, true)) {
                $newTier = 'super_admin';
            }
            if ($isSelf && $newTier !== 'super_admin') {
                $this->respondUserAction(false, 'Action prohibited: You cannot downgrade your own Super Administrator tier.', [], 400, url('/admin/users/' . $userId));
                return;
            }
            $updates['admin_tier'] = $newTier;

            if ($newTier === 'tenant_admin') {
                $compId = max(0, (int)$this->input('scope_company_id', 0));
                $scopeArr = $compId > 0 ? ['company_id' => $compId] : [];
                $updates['admin_scope_json'] = !empty($scopeArr) ? json_encode($scopeArr) : null;
            } else {
                $updates['admin_scope_json'] = null;
            }
        }

        if (isset($_POST['sidebar_visibility_submitted'])) {
            $protectedPaths = ['/seeker/dashboard', '/recruiter/dashboard', '/admin/dashboard', '/admin/profile'];
            if ($isSelf && ($user['role'] ?? '') === ROLE_ADMIN) {
                $protectedPaths[] = '/admin/users';
                $protectedPaths[] = '/admin/customization';
            }
            $rawHidden = $_POST['sidebar_hidden_links'] ?? [];
            $cleanHidden = [];
            if (is_array($rawHidden)) {
                foreach ($rawHidden as $hp) {
                    $norm = strtolower(trim((string)$hp));
                    if ($norm !== '' && str_starts_with($norm, '/') && !in_array($norm, $protectedPaths, true)) {
                        $cleanHidden[] = $norm;
                    }
                }
            }
            $updates['sidebar_hidden_links'] = json_encode(array_values(array_unique($cleanHidden)));
        }

        if (!empty($updates)) {
            $userModel->update($userId, $updates);
            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onUserMutated($userId);
            }
            \App\Services\AuditService::logAdminAction(
                'user_governance_updated',
                "Updated access governance & sidebar visibility for user #{$userId} ({$user['email']}).",
                'user',
                $userId,
                ['admin_tier' => $user['admin_tier'] ?? null, 'sidebar_hidden_links' => $user['sidebar_hidden_links'] ?? null],
                $updates
            );
        }

        $this->respondUserAction(true, 'User access tier & sidebar visibility updated successfully!', ['user_id' => $userId], 200, url('/admin/users/' . $userId));
    }

    /**
     * Create a new JobSeeker, Recruiter, or Admin user from Admin Panel
     */
    public function createUser(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('users')) return;
        if (!$this->validateCsrf()) return;

        $fullName = trim((string)$this->input('full_name', ''));
        $email = strtolower(trim((string)$this->input('email', '')));
        $rawMobile = trim((string)$this->input('mobile', ''));
        $mobile = User::normalizeMobile($rawMobile);
        $role = strtolower(trim((string)$this->input('role', ROLE_JOBSEEKER)));
        $status = strtolower(trim((string)$this->input('status', 'active')));
        $lang = strtolower(trim((string)$this->input('preferred_language', 'en')));
        $jobTitle = trim((string)$this->input('job_title', ''));
        $bio = trim((string)$this->input('bio', ''));
        $companyName = trim((string)$this->input('company_name', ''));
        $autoGenPass = !empty($_POST['auto_generate_password']);
        $markVerified = !empty($_POST['mark_verified']);
        $sendWelcome = !empty($_POST['send_welcome']);
        $password = (string)($_POST['password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');

        $allowedRoles = [ROLE_JOBSEEKER, ROLE_RECRUITER, ROLE_ADMIN];
        $allowedStatuses = ['active', 'pending', 'unverified', 'pending_verification', 'suspended'];
        $allowedLangs = ['en', 'hi', 'mr'];

        $payload = [
            'full_name'          => $fullName,
            'email'              => $email,
            'mobile'             => $mobile,
            'role'               => $role,
            'status'             => $status,
            'preferred_language' => $lang,
            'job_title'          => $jobTitle,
            'bio'                => $bio,
            'password'           => $password,
            'confirm_password'   => $confirmPassword,
        ];

        $validator = Validator::make($payload)
            ->required('full_name', 'Full Name')
            ->minLength('full_name', 2, 'Full Name')
            ->maxLength('full_name', 100, 'Full Name')
            ->required('email', 'Email Address')
            ->email('email', 'Email Address')
            ->maxLength('email', 150, 'Email Address')
            ->required('mobile', 'Mobile Number')
            ->mobile('mobile', 'Mobile Number')
            ->in('role', $allowedRoles, 'Account Role')
            ->in('status', $allowedStatuses, 'Account Status')
            ->in('preferred_language', $allowedLangs, 'Preferred Language');

        if ($jobTitle !== '') {
            $validator->maxLength('job_title', 150, 'Job Title / Designation');
        }
        if ($bio !== '') {
            $validator->maxLength('bio', 2000, 'Bio');
        }

        if (!$autoGenPass) {
            $validator->required('password', 'Password')
                ->password('password', 'Password')
                ->required('confirm_password', 'Confirm Password')
                ->matches('password', 'confirm_password', 'Confirm Password');
        }

        if ($validator->fails()) {
            $validator->flashErrors();
            $this->respondUserAction(false, $validator->allErrors()[0], ['errors' => $validator->errors()], 422, url('/admin/users'));
            return;
        }

        if ($role === ROLE_ADMIN) {
            $adminCtx = class_exists('AdminScopeService') ? AdminScopeService::getAdminContext() : ['is_super_admin' => true];
            if (empty($adminCtx['is_super_admin'])) {
                $this->respondUserAction(false, 'Action prohibited: Only Super Administrators can create Administrator accounts.', [], 403, url('/admin/users'));
                return;
            }
        }

        if ($autoGenPass) {
            $password = $this->generateCompliantPassword(14);
        } else {
            $lowerPass = strtolower($password);
            if (str_contains($lowerPass, $email) || str_contains($lowerPass, $mobile) || ($fullName !== '' && str_contains($lowerPass, strtolower($fullName)))) {
                $this->respondUserAction(false, 'Password cannot contain the user\'s name, email address, or mobile number.', [], 422, url('/admin/users'));
                return;
            }
        }

        $userModel = new User();
        if ($userModel->findByEmail($email)) {
            $this->respondUserAction(false, "An account with email {$email} already exists.", [], 409, url('/admin/users'));
            return;
        }
        if ($userModel->findByMobile($mobile)) {
            $this->respondUserAction(false, "An account with mobile {$mobile} already exists.", [], 409, url('/admin/users'));
            return;
        }

        $db = getDB();
        $now = date('Y-m-d H:i:s');
        $db->beginTransaction();
        try {
            $newUserId = $userModel->create([
                'full_name'          => $fullName,
                'email'              => $email,
                'mobile'             => $mobile,
                'password_hash'      => User::hashPassword($password),
                'role'               => $role,
                'status'             => $status,
                'email_verified'     => $markVerified ? 1 : 0,
                'email_verified_at'  => $markVerified ? $now : null,
                'mobile_verified'    => $markVerified ? 1 : 0,
                'mobile_verified_at' => $markVerified ? $now : null,
                'job_title'          => $jobTitle !== '' ? $jobTitle : null,
                'bio'                => $bio !== '' ? $bio : null,
                'preferred_language' => $lang,
                'session_version'    => 1,
            ]);

            if ($newUserId <= 0) {
                throw new \RuntimeException('Failed to insert user record.');
            }

            $this->syncRoleWorkspace($newUserId, $role, [
                'company_name' => $companyName,
                'email'        => $email,
                'mobile'       => $mobile,
                'job_title'    => $jobTitle,
                'verified'     => $markVerified,
            ]);

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("[AdminUserTrait::createUser Error] " . $e->getMessage());
            $this->respondUserAction(false, 'Unable to create user account due to a database error.', [], 500, url('/admin/users'));
            return;
        }

        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onUserMutated($newUserId);
        }

        \App\Services\AuditService::logAdminAction(
            'user_created',
            "Administrator created {$role} account #{$newUserId} ({$email}).",
            'user',
            $newUserId,
            null,
            ['role' => $role, 'status' => $status, 'email' => $email]
        );
        if ($role === ROLE_ADMIN) {
            \App\Services\AuditService::logAdminAction(
                'security_admin_promoted',
                "Administrator created new admin account #{$newUserId} ({$email}).",
                'user',
                $newUserId,
                ['role' => 'none'],
                ['role' => ROLE_ADMIN]
            );
        }

        $emailNote = '';
        if ($sendWelcome) {
            try {
                if (class_exists('EmailService')) {
                    (new EmailService())->sendWelcomeEmail($email, $fullName, $role);
                }
                if ($autoGenPass && class_exists('PasswordReset') && class_exists('Mailer')) {
                    $resetToken = (new PasswordReset())->createToken($newUserId, $email, 60);
                    $resetLink = url('/reset-password?token=' . $resetToken . '&email=' . urlencode($email));
                    Mailer::sendPasswordResetLink($email, $resetLink, $fullName, 60);
                }
                $emailNote = ' Welcome / onboarding email queued.';
            } catch (\Throwable $e) {
                error_log("[AdminUserTrait::createUser Mail Error] " . $e->getMessage());
            }
        }

        if ($autoGenPass && !$this->isAjax()) {
            Session::set('_one_time_user_credentials', [
                'user_id'  => $newUserId,
                'email'    => $email,
                'password' => $password,
                'role'     => $role,
            ]);
        }

        $msg = ucfirst($role) . " account for {$fullName} created successfully.{$emailNote}";
        $this->respondUserAction(true, $msg, ['user_id' => $newUserId], 201, url('/admin/users/' . $newUserId));
    }

    /**
     * Update full user details from Admin User Details page
     */
    public function updateUserDetails(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('users')) return;
        if (!$this->validateCsrf()) return;

        $userId = (int)$id;
        $userModel = new User();
        $user = $userModel->findById($userId);
        if (!$user) {
            $this->respondUserAction(false, 'User not found.', [], 404, url('/admin/users'));
            return;
        }

        $fullName = trim((string)$this->input('full_name', $user['full_name']));
        $email = strtolower(trim((string)$this->input('email', $user['email'])));
        $rawMobile = trim((string)$this->input('mobile', $user['mobile'] ?? ''));
        $allowBlankMobile = ($rawMobile === '' && empty($user['mobile']));
        $mobile = $allowBlankMobile ? null : User::normalizeMobile($rawMobile);
        $newRole = strtolower(trim((string)$this->input('role', $user['role'])));
        $newStatus = strtolower(trim((string)$this->input('status', $user['status'])));
        $lang = strtolower(trim((string)$this->input('preferred_language', $user['preferred_language'] ?? 'en')));
        $jobTitle = trim((string)$this->input('job_title', ''));
        $bio = trim((string)$this->input('bio', ''));
        $linkedinUrl = trim((string)$this->input('linkedin_url', ''));
        $githubUrl = trim((string)$this->input('github_url', ''));
        $websiteUrl = trim((string)$this->input('website_url', ''));
        $companyName = trim((string)$this->input('company_name', ''));
        $emailVerified = !empty($_POST['email_verified']) ? 1 : 0;
        $mobileVerified = !empty($_POST['mobile_verified']) ? 1 : 0;

        $allowedRoles = [ROLE_JOBSEEKER, ROLE_RECRUITER, ROLE_ADMIN];
        $allowedStatuses = ['active', 'pending', 'suspended', 'banned', 'unverified', 'pending_verification', 'deleted'];
        $allowedLangs = ['en', 'hi', 'mr'];

        $payload = [
            'full_name'          => $fullName,
            'email'              => $email,
            'mobile'             => $mobile ?? '',
            'role'               => $newRole,
            'status'             => $newStatus,
            'preferred_language' => $lang,
            'job_title'          => $jobTitle,
            'bio'                => $bio,
            'linkedin_url'       => $linkedinUrl,
            'github_url'         => $githubUrl,
            'website_url'        => $websiteUrl,
        ];

        $validator = Validator::make($payload)
            ->required('full_name', 'Full Name')
            ->minLength('full_name', 2, 'Full Name')
            ->maxLength('full_name', 100, 'Full Name')
            ->required('email', 'Email Address')
            ->email('email', 'Email Address')
            ->maxLength('email', 150, 'Email Address');

        if ($mobile !== null) {
            $validator->required('mobile', 'Mobile Number')
                ->mobile('mobile', 'Mobile Number');
        }

        $validator->in('role', $allowedRoles, 'Account Role')
            ->in('status', $allowedStatuses, 'Account Status')
            ->in('preferred_language', $allowedLangs, 'Preferred Language')
            ->maxLength('job_title', 150, 'Job Title')
            ->maxLength('bio', 2000, 'Bio');

        foreach (['linkedin_url' => 'LinkedIn URL', 'github_url' => 'GitHub URL', 'website_url' => 'Website URL'] as $urlField => $urlLabel) {
            if ($payload[$urlField] !== '') {
                $validator->url($urlField, $urlLabel);
            }
        }

        if ($validator->fails()) {
            $validator->flashErrors();
            $this->respondUserAction(false, $validator->allErrors()[0], ['errors' => $validator->errors()], 422);
            return;
        }

        if ($blocked = $this->guardAdminUserMutation($user, $newRole, $newStatus, 'update')) {
            $this->respondUserAction(false, $blocked['message'], [], $blocked['code']);
            return;
        }

        $db = getDB();
        if (!$this->assertOptimisticLock($db, 'users', $userId, '/admin/users/view/' . $userId, 'user account', true)) {
            return;
        }
        $dupEmail = $db->prepare("SELECT id FROM users WHERE LOWER(email) = ? AND id != ? LIMIT 1");
        $dupEmail->execute([$email, $userId]);
        if ($dupEmail->fetch()) {
            $this->respondUserAction(false, "Another user already owns email {$email}.", [], 409);
            return;
        }

        if ($mobile !== null) {
            $mobHash = \App\Core\Crypto::blindIndex($mobile, 'users.mobile', true);
            $dupMob = $db->prepare("SELECT id FROM users WHERE (mobile_hash = ? OR (mobile_hash IS NULL AND mobile = ?)) AND id != ? LIMIT 1");
            $dupMob->execute([$mobHash, $mobile, $userId]);
            if ($dupMob->fetch()) {
                $this->respondUserAction(false, "Another user already owns mobile {$mobile}.", [], 409);
                return;
            }
        }

        $now = date('Y-m-d H:i:s');
        $updates = [
            'full_name'          => $fullName,
            'email'              => $email,
            'mobile'             => $mobile,
            'role'               => $newRole,
            'status'             => $newStatus,
            'preferred_language' => $lang,
            'job_title'          => $jobTitle !== '' ? $jobTitle : null,
            'bio'                => $bio !== '' ? $bio : null,
            'linkedin_url'       => $linkedinUrl !== '' ? $linkedinUrl : null,
            'github_url'         => $githubUrl !== '' ? $githubUrl : null,
            'website_url'        => $websiteUrl !== '' ? $websiteUrl : null,
            'email_verified'     => $emailVerified,
            'email_verified_at'  => $emailVerified ? ($user['email_verified_at'] ?: $now) : null,
            'mobile_verified'    => $mobileVerified,
            'mobile_verified_at' => $mobileVerified ? ($user['mobile_verified_at'] ?: $now) : null,
        ];

        $isSuspendingOrBanning = in_array($newStatus, ['suspended', 'banned', 'deleted'], true);
        $roleChanged = ($newRole !== $user['role']);
        $emailChanged = ($email !== strtolower((string)$user['email']));
        if ($isSuspendingOrBanning || $roleChanged || $emailChanged) {
            $updates['remember_token'] = null;
            $userModel->invalidateSessions($userId);
        }

        $userModel->update($userId, $updates);
        $this->syncRoleWorkspace($userId, $newRole, [
            'company_name' => $companyName,
            'email'        => $email,
            'mobile'       => $mobile ?? '',
            'job_title'    => $jobTitle,
            'verified'     => ($emailVerified === 1 && $mobileVerified === 1),
        ]);

        if ($isSuspendingOrBanning) {
            $this->cascadeAccountSuspension($userId, $newRole);
        }
        if ($user['role'] === ROLE_RECRUITER && $newRole !== ROLE_RECRUITER) {
            $this->cascadeAccountSuspension($userId, ROLE_RECRUITER);
        }

        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onUserMutated($userId);
        }

        $trackedKeys = ['full_name', 'email', 'mobile', 'role', 'status', 'email_verified', 'mobile_verified', 'preferred_language'];
        $oldState = array_intersect_key($user, array_flip($trackedKeys));
        $newState = array_intersect_key($updates, array_flip($trackedKeys));

        if ($newRole === ROLE_ADMIN && $user['role'] !== ROLE_ADMIN) {
            \App\Services\AuditService::logAdminAction(
                'security_admin_promoted',
                "Administrator promoted user #{$userId} ({$email}) to administrator role.",
                'user',
                $userId,
                ['role' => $user['role']],
                ['role' => ROLE_ADMIN]
            );
        }
        if ($user['role'] === ROLE_ADMIN && $isSuspendingOrBanning) {
            \App\Services\AuditService::logAdminAction(
                'security_admin_suspended',
                "Admin #" . Session::userId() . " suspended/banned/archived administrator #{$userId} ({$email}).",
                'user',
                $userId,
                ['status' => $user['status']],
                ['status' => $newStatus]
            );
        }
        \App\Services\AuditService::logAdminAction(
            'user_updated',
            "Administrator updated profile/account for user #{$userId} ({$email}).",
            'user',
            $userId,
            $oldState,
            $newState
        );

        $this->respondUserAction(true, 'User account details saved successfully!', ['user_id' => $userId]);
    }

}
