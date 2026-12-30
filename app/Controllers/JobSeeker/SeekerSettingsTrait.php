<?php
/**
 * NexHire - Job Seeker Settings, Alerts & Privacy Trait
 * Handles account settings, password changes, notifications, visibility toggling,
 * job alerts, company blocking, profile views, preferences, and data export.
 * Delegates all SQL and data persistence to SeekerAccountService.
 */

require_once dirname(__DIR__) . '/Shared/SharedTwoFactorTrait.php';
require_once dirname(__DIR__) . '/Shared/SharedPasswordChangeTrait.php';
require_once dirname(__DIR__) . '/Shared/SharedAccountNotificationsTrait.php';
require_once dirname(__DIR__, 2) . '/Services/SeekerAccountService.php';

trait SeekerSettingsTrait {
    use SharedTwoFactorTrait, SharedPasswordChangeTrait, SharedAccountNotificationsTrait;

    protected function seekerAccountService(): SeekerAccountService {
        return new SeekerAccountService();
    }

    protected function getTwoFactorPolicy(): array {
        return [
            'role'               => ROLE_JOBSEEKER,
            'redirect'           => '/seeker/settings',
            'track_slice'        => true,
            'allow_disable'      => true,
            'enable_log_action'  => 'seeker_2fa_enabled',
            'enable_log_desc'    => 'Jobseeker enabled Two-Factor Authentication',
            'enable_success_msg' => 'Two-Factor Authentication (2FA/TOTP) has been successfully activated on your account.',
            'disable_log_action' => 'seeker_2fa_disabled',
            'disable_log_desc'   => 'Jobseeker disabled Two-Factor Authentication',
        ];
    }

    protected function getPasswordChangePolicy(): array {
        return [
            'role'               => ROLE_JOBSEEKER,
            'redirect'           => '/seeker/settings',
            'otp_rate_prefix'    => 'seeker_pwd_otp_',
            'change_rate_prefix' => 'pwd_change_',
            'admin_flow'         => false,
        ];
    }

    protected function getNotificationsRole(): string {
        return ROLE_JOBSEEKER;
    }

    protected function persistNotificationPreferences(): array {
        $userId              = (int) Session::userId();
        $notifEmailJobs      = (!empty($this->input('notif_email_jobs')) || !empty($this->input('email_jobs'))) ? 1 : 0;
        $notifEmailApps      = (!empty($this->input('notif_email_apps')) || !empty($this->input('email_apps'))) ? 1 : 0;
        $notifEmailMarketing = (!empty($this->input('notif_email_marketing')) || !empty($this->input('email_marketing'))) ? 1 : 0;

        $result = $this->seekerAccountService()->updateNotificationPreferences(
            $userId,
            $notifEmailJobs,
            $notifEmailApps,
            $notifEmailMarketing
        );
        $result['redirect']   = '/seeker/settings';
        $result['log_action'] = 'notification_preferences_updated';
        return $result;
    }

    public function settings(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        $user       = $this->currentUser();
        $notifPrefs = $this->seekerAccountService()->getNotificationPreferences((int)$user['id']);
        $siteName   = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;
        $tfaData    = AccountSecurityService::prepareTwoFactorSetup($user, $siteName);
        $this->view('jobseeker.settings', [
            'pageTitle'  => 'Settings',
            'user'       => $user,
            'secret'     => $tfaData['secret'],
            'qrUri'      => $tfaData['qrUri'],
            'notifPrefs' => $notifPrefs,
        ], 'dashboard');
    }

    public function deleteAccount(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        $userId = (int) Session::userId();
        $user = $this->currentUser();
        $currentPassword = (string) ($this->input('current_password') ?? $this->input('password') ?? '');
        if ($currentPassword === '' || empty($user['password_hash']) || !password_verify($currentPassword, (string) $user['password_hash'])) {
            $this->flash('error', 'Please enter your current password to confirm account deletion.');
            $this->redirect(url('/seeker/settings'));
            return;
        }

        $this->seekerAccountService()->deactivateAccount($userId);

        logActivity('account_deleted', 'Account deleted', 'user', $userId);
        Session::logout();
        Session::start();
        $this->flash('success', 'Your account has been deleted.');
        $this->redirect(url('/'));
    }


    public function toggleVisibility(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;
        $userId = (int) Session::userId();

        $newVis = $this->seekerAccountService()->toggleProfileVisibility($userId);

        logActivity('profile_visibility_changed', 'Visibility set to ' . ($newVis ? 'public' : 'private'), 'user', $userId);

        $msg = $newVis ? 'Profile is now visible to recruiters.' : 'Profile is now hidden from recruiters.';
        if ($this->isAjax()) {
            $this->json(['success' => true, 'is_visible' => $newVis, 'message' => $msg]);
            return;
        }
        $this->flash('success', $msg);
        $this->back();
    }


    public function jobAlerts(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        $userId   = (int) Session::userId();
        $pageData = $this->seekerAccountService()->getJobAlertsPageData($userId);

        $this->view('jobseeker.job-alerts', array_merge(
            ['pageTitle' => 'Job Alerts & Preferences'],
            $pageData
        ), 'dashboard');
    }


    /**
     * Normalize and validate job alert filter criteria from the current HTTP request.
     *
     * @return array<string, mixed>|null
     */
    private function parseJobAlertFiltersFromRequest(): ?array {
        $validated = $this->seekerAccountService()->normalizeAndValidateAlertFilters([
            'keywords'    => $this->input('keywords', ''),
            'state_id'    => $this->input('state_id'),
            'district_id' => $this->input('district_id'),
            'category_id' => $this->input('category_id'),
            'job_type'    => $this->input('job_type', ''),
            'work_type'   => $this->input('work_type', ''),
            'salary_min'  => $this->input('salary_min', 0),
            'frequency'   => $this->input('frequency'),
        ]);
        if (!$validated['has_criteria']) {
            $this->flash('error', 'Please specify at least one criterion (keywords, category, state, district, or salary) for your job alert.');
            $this->redirect(url('/seeker/job-alerts'));
            return null;
        }
        return $validated['filters'];
    }

    public function createAlert(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        $filters = $this->parseJobAlertFiltersFromRequest();
        if ($filters === null) return;

        $outcome = $this->seekerAccountService()->createJobAlert((int) Session::userId(), $filters);
        if ($outcome === 'duplicate') {
            $this->flash('warning', 'An active alert with identical criteria already exists.');
        } else {
            $this->flash('success', 'Job alert created! You will receive matching jobs by email.');
        }
        $this->redirect(url('/seeker/job-alerts'));
    }


    public function toggleAlert(string $id): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;
        $userId  = (int) Session::userId();
        $alertId = (int) $id;

        $newStatus = $this->seekerAccountService()->toggleJobAlert($userId, $alertId);
        if ($newStatus === null) {
            $this->flash('error', 'Alert not found or unauthorized.');
            $this->redirect(url('/seeker/job-alerts'));
            return;
        }

        $msg = $newStatus ? 'Job alert activated.' : 'Job alert deactivated.';
        if ($this->isAjax()) {
            $this->json(['success' => true, 'is_active' => $newStatus, 'message' => $msg]);
            return;
        }
        $this->flash('success', $msg);
        $this->redirect(url('/seeker/job-alerts'));
    }


    public function updateAlert(string $id): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;
        $userId  = (int) Session::userId();
        $alertId = (int) $id;

        $service = $this->seekerAccountService();
        if (!$service->userOwnsAlert($userId, $alertId)) {
            $this->flash('error', 'Alert not found or unauthorized.');
            $this->redirect(url('/seeker/job-alerts'));
            return;
        }

        $filters = $this->parseJobAlertFiltersFromRequest();
        if ($filters === null) return;

        $service->updateJobAlert($userId, $alertId, $filters);

        $this->flash('success', 'Job alert updated successfully!');
        $this->redirect(url('/seeker/job-alerts'));
    }


    public function toggleEmailAlerts(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;
        $userId = (int) Session::userId();

        $newVal = $this->seekerAccountService()->toggleEmailJobAlerts($userId);

        $this->flash('success', $newVal === 1 ? 'Email job alerts resumed.' : 'Email job alerts paused. You can still view matches on-site anytime.');
        $this->redirect(url('/seeker/job-alerts'));
    }


    public function deleteAlert(string $id): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;
        $this->seekerAccountService()->deleteJobAlert((int) Session::userId(), (int) $id);
        $this->flash('success', 'Alert deleted.');
        $this->redirect(url('/seeker/job-alerts'));
    }


    public function blockCompany(string $id): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        $cid = (int) $id;
        if ($cid <= 0 || !is_numeric($id)) {
            $this->flash('error', 'Invalid company selected.');
            $this->back();
            return;
        }

        $status = $this->seekerAccountService()->blockCompany((int) Session::userId(), $cid);
        if ($status === 'not_found') {
            $this->flash('error', 'Company not found.');
        } elseif ($status === 'already_blocked') {
            $this->flash('info', 'This company is already blocked.');
        } else {
            $this->flash('success', 'Company blocked. Their jobs will not appear in your searches, and their recruiters cannot view your profile or download your resume.');
        }
        $this->back();
    }


    public function unblockCompany(string $id): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        $cid = (int) $id;
        if ($cid <= 0 || !is_numeric($id)) {
            $this->flash('error', 'Invalid company selected.');
            $this->back();
            return;
        }

        $unblocked = $this->seekerAccountService()->unblockCompany((int) Session::userId(), $cid);
        if ($unblocked) {
            $this->flash('success', 'Company unblocked.');
        } else {
            $this->flash('info', 'Company was not blocked.');
        }
        $this->back();
    }


    public function blockedCompanies(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        $blocked = $this->seekerAccountService()->getBlockedCompanies((int) Session::userId());
        $this->view('jobseeker.blocked-companies', [
            'pageTitle' => 'Blocked Companies',
            'blocked'   => $blocked,
        ], 'dashboard');
    }


    public function profileViews(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        $userId = (int) Session::userId();

        // IDOR Defense: Detect manipulated seeker ID in GET parameters
        $requestedId = $this->input('seeker_id') ?? $this->input('user_id');
        if ($requestedId !== null && (int)$requestedId !== $userId) {
            $this->flash('error', 'Access denied. You cannot view another candidate\'s analytics.');
            $this->redirect(url('/seeker/profile-views'));
            return;
        }

        $analytics = $this->seekerAccountService()->getProfileViewsAnalytics($userId, false);

        $this->view('jobseeker.profile-views', [
            'pageTitle'     => 'Who Viewed My Profile',
            'views'         => $analytics['views'],
            'totalViews'    => $analytics['totalViews'],
            'thisWeek'      => $analytics['thisWeek'],
            'uniqueViewers' => $analytics['uniqueViewers'],
        ], 'dashboard');
    }


    public function apiProfileViews(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        $userId = (int) Session::userId();

        // IDOR Defense: Detect manipulated seeker ID in query parameters
        $requestedId = $this->input('seeker_id') ?? $this->input('user_id');
        if ($requestedId !== null && (int)$requestedId !== $userId) {
            $this->json(['success' => false, 'error' => 'Access denied. You cannot view another candidate\'s analytics.'], 403);
            return;
        }

        $analytics = $this->seekerAccountService()->getProfileViewsAnalytics($userId, true);

        $this->json([
            'success'   => true,
            'analytics' => [
                'total_views'    => $analytics['totalViews'],
                'this_week'      => $analytics['thisWeek'],
                'unique_viewers' => $analytics['uniqueViewers'],
                'views'          => $analytics['views'],
            ],
        ]);
    }


    public function exportMyData(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        $userId    = (int) Session::userId();
        $siteName  = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;
        $slugBrand = preg_replace('/[^a-z0-9]+/i', '_', strtolower($siteName));
        $slugBrand = trim($slugBrand, '_') ?: 'portal';

        $data = $this->seekerAccountService()->buildGdprExportBundle($userId, $siteName);
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="my_' . $slugBrand . '_data.json"');
        header('Content-Length: ' . strlen($json));
        echo $json;
        exit;
    }


    public function preferences(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        $userId   = (int) Session::userId();
        $pageData = $this->seekerAccountService()->getPreferencesPageData($userId);

        $isOnboarded = $pageData['isOnboarded'];
        // If user already completed onboarding, never auto-show the onboarding popup
        if ($isOnboarded && isset($_GET['onboarding']) && $_GET['onboarding'] == '1') {
            $this->redirect(url('/seeker/preferences'));
            return;
        }

        $isOnboarding = (isset($_GET['onboarding']) && $_GET['onboarding'] == '1') && !$isOnboarded;

        $this->view('jobseeker.preferences', array_merge(
            [
                'pageTitle'    => 'Job Preferences & Instant Alerts',
                'isOnboarding' => $isOnboarding,
            ],
            $pageData
        ), 'dashboard');
    }


    public function savePreferences(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        $userId      = (int) Session::userId();
        $categoryIds = isset($_POST['category_ids']) && is_array($_POST['category_ids'])
            ? array_filter(array_map('intval', $_POST['category_ids']))
            : [];
        $workTypes = isset($_POST['work_types']) && is_array($_POST['work_types'])
            ? array_values(array_filter(array_map(fn($v) => trim(strip_tags((string)$v)), $_POST['work_types'])))
            : [];
        $jobTypes = isset($_POST['job_types']) && is_array($_POST['job_types'])
            ? array_values(array_filter(array_map(fn($v) => trim(strip_tags((string)$v)), $_POST['job_types'])))
            : [];

        $this->seekerAccountService()->savePreferences($userId, $categoryIds, $workTypes, $jobTypes);

        $this->flash('success', 'Career preferences saved! You will now receive instant notifications when matching jobs are posted.');

        $redirectTo = $this->input('redirect_to', 'preferences');
        if ($redirectTo === 'dashboard') {
            $this->redirect(url('/dashboard'));
        } elseif ($redirectTo === 'alerts') {
            $this->redirect(url('/seeker/job-alerts'));
        } else {
            $this->redirect(url('/seeker/preferences'));
        }
    }


    public function skipPreferences(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        $this->seekerAccountService()->skipPreferencesOnboarding((int) Session::userId());

        $this->flash('info', 'Welcome to your dashboard! You can set your Job Preferences anytime from the Job Alerts menu.');
        $this->redirect(url('/dashboard'));
    }
}
