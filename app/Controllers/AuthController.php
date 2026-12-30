<?php
/**
 * NexHire - Authentication Controller
 * Orchestrates core user login, 2FA, registration, admin auth, and captcha validation,
 * while composing recruiter onboarding and password recovery traits.
 */
require_once __DIR__ . '/Auth/RecruiterOnboardingTrait.php';
require_once __DIR__ . '/Auth/PasswordRecoveryTrait.php';

class AuthController extends Controller {
    use RecruiterOnboardingTrait, PasswordRecoveryTrait;

    /**
     * Flash an auth error notification plus field-level validation state and preserved non-secret form input.
     */
    protected function flashAuthValidationError(string $field, string $message, ?array $input = null): void {
        $this->flash('error', $message);
        Validator::make($input ?? $_POST)->addError($field, $message)->flashErrors();
    }

    /**
     * Surface an honest warning banner if outbound OTP email dispatch could not be sent via SMTP.
     */
    protected function flashSmtpDeliveryWarningIfFailed(bool $sent): void {
        if ($sent) {
            return;
        }
        $err = trim((string)Mailer::getLastError());
        if (!Mailer::isSmtpConfigured()) {
            if (!isProduction()) {
                $this->flash('warning', 'Email OTP could not be sent to Gmail because SMTP is disabled or unconfigured. Use the verification code shown below or configure Gmail SMTP in Admin Settings -> Gateways.');
            }
            return;
        }
        $detail = $err !== '' ? ' (' . mb_substr($err, 0, 140) . ')' : '';
        $this->flash('warning', 'We could not deliver the verification email right now' . $detail . '. Please check your email settings or try Resend OTP.');
    }

    public function showLogin(): void {
        if (Session::isLoggedIn()) { $this->redirect(url('/dashboard')); return; }
        // Clean up pending 2FA state on fresh login navigation
        Session::remove('2fa_pending_user_id');
        Session::remove('2fa_remember');
        Session::remove('2fa_fail_count');
        $rawIntended = trim((string)($_GET['intended'] ?? $_GET['redirect'] ?? ''));
        if ($rawIntended !== '') {
            $safeIntended = $this->normalizeIntendedUrl($rawIntended);
            if ($safeIntended !== '') {
                Session::set('intended_url', $safeIntended);
            }
        }
        Session::set('login_page_loaded_at', time());
        $siteName = getSetting('site_name', APP_NAME);
        $this->view('auth.login', [
            'pageTitle'       => __('auth.login_title'),
            'pageDescription' => 'Sign in to your ' . $siteName . ' account to browse jobs, track applications, and manage your career profile.',
        ], 'auth');
    }


    public function login(): void {
        if (!$this->validateCsrf()) return;
        if (!RateLimiter::acquireConcurrencySlot('auth', 8)) {
            RateLimiter::respond503(3, 'Login service is temporarily busy. Please wait a few seconds and retry.');
            return;
        }

        // 1. Honeypot & Minimum Form-Fill Time Check
        $botCheck = CaptchaService::checkBotTraps('login', 2);
        if (!$botCheck['success']) {
            \App\Services\AuditService::logFailedLogin((string)($this->input('identifier') ?? ''), $botCheck['reason'] ?? 'bot_trap', null, ['ip' => RateLimiter::getClientIp()]);
            $this->flashAuthValidationError('form', $botCheck['error']);
            $this->redirect(url('/login'));
            return;
        }

        // 2. Anti-bot CAPTCHA verification BEFORE any DB lookup or password verification (fail-closed when active, or in production / emergency mode)
        $captchaToken = CaptchaService::extractTokenFromRequest();
        $verifyResult = CaptchaService::verify($captchaToken);
        if (!$verifyResult['success']) {
            \App\Services\AuditService::logFailedLogin((string)($this->input('identifier') ?? ''), 'captcha_failed', null, ['ip' => RateLimiter::getClientIp()]);
            $this->flashAuthValidationError('captcha', $verifyResult['error'] ?? 'Anti-bot security verification failed.');
            $this->redirect(url('/login'));
            return;
        }
        
        $rawIdentifier = (string)($this->input('identifier') ?? '');
        $identifier = trim($rawIdentifier);
        if (str_contains($identifier, '@')) {
            $identifier = strtolower($identifier);
        } else {
            $digits = preg_replace('/\D/', '', $identifier);
            if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
                $digits = substr($digits, 2);
            }
            if (strlen($digits) === 10) {
                $identifier = $digits;
            }
        }
        $password = (string)($_POST['password'] ?? '');
        
        $validator = Validator::make($_POST)
            ->required('identifier', __('auth.email_or_mobile'))
            ->required('password', __('auth.password'));
        
        if ($validator->fails()) {
            $validator->flashErrors();
            $this->flash('error', $validator->allErrors()[0]);
            $this->redirect(url('/login'));
            return;
        }

        // 3. Enforce DB lockout & rate limits (stricter limits if CAPTCHA keys are not configured yet)
        $loginAttempt = new LoginAttempt();
        $lockoutMins = $loginAttempt->getLockoutMinutes();
        $lockoutSecs = $lockoutMins * 60;
        $strictIpLimit = CaptchaService::isActive() ? 30 : 15;
        $strictUserLimit = CaptchaService::isActive() ? 10 : ($loginAttempt->getMaxAttempts() + 1);

        if ($loginAttempt->isLocked($identifier)) {
            \App\Services\AuditService::logFailedLogin($identifier, 'account_locked', null, ['ip' => RateLimiter::getClientIp()]);
            $this->flashAuthValidationError('identifier', 'Invalid email or password, or account temporarily locked due to too many failed attempts. Please try again after ' . $lockoutMins . ' minutes.');
            $this->redirect(url('/login'));
            return;
        }

        if (!RateLimiter::checkLogin($identifier, $strictUserLimit, $lockoutSecs, $strictIpLimit, $lockoutSecs)) {
            \App\Services\AuditService::logFailedLogin($identifier, 'rate_limited', null, ['ip' => RateLimiter::getClientIp()]);
            $this->render429(__('auth.too_many_attempts', ['minutes' => $lockoutMins]), ['retry_in' => $lockoutSecs, 'limit' => $strictUserLimit]);
            return;
        }
        
        $userModel = new User();
        $user = $userModel->findByEmailOrMobile($identifier);

        if (!$user) {
            User::verifyDummyPassword($password);
            $loginAttempt->recordAttempt($identifier);
            \App\Services\AuditService::logFailedLogin($identifier, 'user_not_found', null);
            $this->flashAuthValidationError('identifier', 'Invalid email or password, or account temporarily locked. Please check your credentials or try again later.');
            $this->redirect(url('/login'));
            return;
        }
        if (!$userModel->verifyPassword($password, $user['password_hash'])) {
            $loginAttempt->recordAttempt($identifier);
            \App\Services\AuditService::logFailedLogin($identifier, 'invalid_password', (int)$user['id']);
            $this->flashAuthValidationError('password', 'Invalid email or password, or account temporarily locked. Please check your credentials or try again later.');
            $this->redirect(url('/login'));
            return;
        }

        // Automatic password rehash on login if algorithm/cost has been upgraded
        if (User::needsRehash($user['password_hash'])) {
            $newHash = User::hashPassword($password);
            $userModel->update($user['id'], ['password_hash' => $newHash]);
            $user['password_hash'] = $newHash;
            logActivity('password_rehash', "Password hash upgraded to latest algorithm for user #{$user['id']}");
        }
        
        // Enforce secure portal requirement for Administrators
        if ($user['role'] === ROLE_ADMIN) {
            \App\Services\AuditService::logFailedLogin($identifier, 'admin_portal_required', (int)$user['id']);
            $this->flashAuthValidationError('identifier', 'Access Denied: Admin accounts must log in via the secure admin login path.');
            $this->redirect(url('/login'));
            return;
        }
        
        // Check account status
        if (in_array($user['status'], ['unverified', 'pending'])) {
            Session::remove('user_id');
            Session::remove('logged_in');
            Session::remove('user_role');
            Session::remove('role');
            Session::remove('user_status');

            Session::set('verify_email',   $user['email']);
            Session::set('verify_mobile',  $user['mobile']);
            Session::set('verify_user_id', $user['id']);
            Session::set('otp_type',       'registration');

            $otpModel = new OTP();
            $otpMins = function_exists('getOtpExpiryMinutes') ? getOtpExpiryMinutes() : OTP_EXPIRY_MINUTES;
            if ($otpModel->canResend($user['email'], 'registration')) {
                $otp = $otpModel->generateOTP($user['email'], 'registration', $user['id']);
                $mailSent = Mailer::sendOTP($user['email'], $otp, $user['full_name'], $otpMins);
                if (defined('APP_DEBUG') && APP_DEBUG === true) {
                    Session::set('dev_email_otp', $otp);
                    Session::set('dev_otp', $otp);
                }
                $this->flashSmtpDeliveryWarningIfFailed($mailSent);
            }
            if (!empty($user['mobile']) && $otpModel->canResend($user['mobile'], 'verify_mobile')) {
                $mobOtp = $otpModel->generateOTP($user['mobile'], 'verify_mobile', $user['id']);
                if (defined('APP_DEBUG') && APP_DEBUG === true) {
                    Session::set('dev_mobile_otp', $mobOtp);
                }
            }

            $this->flash('warning', 'Please complete your email verification to activate your account.');
            $this->redirect(url('/verify-otp'));
            return;
        }
        
        if ($user['status'] === 'suspended') {
            \App\Services\AuditService::logFailedLogin($identifier, 'account_suspended', (int)$user['id']);
            $this->flashAuthValidationError('identifier', 'Your account has been suspended for policy violations. If you believe this is an error, you may submit an appeal via our Help Center.');
            $this->redirect(url('/login'));
            return;
        }

        if ($user['status'] === 'banned') {
            \App\Services\AuditService::logFailedLogin($identifier, 'account_banned', (int)$user['id']);
            $siteName = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;
            $this->flashAuthValidationError('identifier', 'This account has been permanently banned from ' . $siteName . ' for severe or repeated trust and safety violations.');
            $this->redirect(url('/login'));
            return;
        }
        
        if ($user['status'] === 'deleted') {
            \App\Services\AuditService::logFailedLogin($identifier, 'account_deleted', (int)$user['id']);
            $this->flashAuthValidationError('identifier', 'This account has been deleted and can no longer be accessed.');
            $this->redirect(url('/login'));
            return;
        }
        
        // Success — login
        $loginAttempt->clearAttempts($identifier);

        // Check if Two-Factor Authentication (2FA/TOTP) is enabled for this account
        if (!empty($user['two_factor_enabled']) && !empty($user['two_factor_secret'])) {
            Session::set('2fa_pending_user_id', $user['id']);
            if (!empty($_POST['remember'])) {
                Session::set('2fa_remember', true);
            }
            $this->redirect(url('/login/2fa'));
            return;
        }

        // Dynamic Login OTP Requirement (Configurable via Site Customizer)
        $loginOtpRequired = getSetting('login_otp_required', '0');
        if (in_array($loginOtpRequired, ['1', 'all', 'all_users', 'yes'], true)) {
            $this->initiateLoginOtp($user, !empty($_POST['remember']), false);
            return;
        }

        // Functional Dynamic Remember-Me Engine with Explicit Timestamp Expiry
        if (!empty($_POST['remember'])) {
            $rawToken = bin2hex(random_bytes(32));
            $hashedToken = hash('sha256', $rawToken);
            $remDays = function_exists('getRememberMeDays') ? getRememberMeDays() : (defined('REMEMBER_ME_DAYS') ? (int)REMEMBER_ME_DAYS : 30);
            $expiresAt = time() + (86400 * $remDays);
            $userModel->update($user['id'], ['remember_token' => $hashedToken]);
            if (!headers_sent()) {
                setcookie('nexhire_remember', $user['id'] . ':' . $rawToken . ':' . $expiresAt, [
                    'expires'  => $expiresAt,
                    'path'     => '/',
                    'domain'   => '',
                    'secure'   => (function_exists('isHttps') ? isHttps() : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')),
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]);
            }
        }

        Session::login($user);
        $userModel->updateLastLogin($user['id']);
        RateLimiter::clearLogin($identifier);
        $loginAttempt->clearAttempts($identifier);
        logActivity('login', "User logged in", 'user', $user['id']);
        
        $this->flash('success', __('auth.login_success', ['name' => $user['full_name']]));
        if ($this->acceptPendingTeamInviteIfApplicable($user)) {
            $this->redirect(url('/recruiter/team'));
            return;
        }
        
        $this->redirect($this->resolvePostLoginRedirect($user));
    }

    /**
     * Normalize and validate an internal redirect target (prevents open redirects & login loops).
     */
    private function normalizeIntendedUrl(string $raw): string {
        $intended = trim($raw);
        if ($intended === '' || preg_match('/[\r\n\0]/', $intended)) {
            return '';
        }
        $baseUrl = rtrim(url('/'), '/');
        if ($baseUrl !== '' && ($intended === $baseUrl || $intended === $baseUrl . '/')) {
            return '';
        }
        if ($baseUrl !== '' && str_starts_with($intended, $baseUrl . '/')) {
            $intended = substr($intended, strlen($baseUrl));
        } elseif (!str_starts_with($intended, '/')) {
            return '';
        }
        $lower = strtolower($intended);
        if ($intended === '/' || str_starts_with($intended, '//') || str_starts_with($intended, '/\\') || str_contains($lower, '/login')) {
            return '';
        }
        return $intended;
    }

    /**
     * Resolve role-safe destination after login / 2FA / Login-OTP authentication.
     */
    private function resolvePostLoginRedirect(array $user): string {
        $role = (string)($user['role'] ?? '');
        $defaultDashboard = match($role) {
            ROLE_ADMIN     => url('/admin/dashboard'),
            ROLE_RECRUITER => url('/recruiter/dashboard'),
            default        => url('/seeker/dashboard'),
        };
        $rawIntended = (string)Session::get('intended_url', '');
        Session::remove('intended_url');
        $safePath = $this->normalizeIntendedUrl($rawIntended);
        if ($safePath === '') {
            return $defaultDashboard;
        }
        $lower = strtolower($safePath);
        if ($role !== ROLE_ADMIN && (str_starts_with($lower, '/admin/') || $lower === '/admin')) {
            return $defaultDashboard;
        }
        if ($role === ROLE_ADMIN && (str_starts_with($lower, '/seeker/') || str_starts_with($lower, '/jobseeker/') || str_starts_with($lower, '/recruiter/'))) {
            return $defaultDashboard;
        }
        // A01-BUG-02: Block cross-role ?intended= redirects between jobseeker and recruiter portals
        if ($role === ROLE_JOBSEEKER && (str_starts_with($lower, '/recruiter/') || $lower === '/recruiter')) {
            return $defaultDashboard;
        }
        if ($role === ROLE_RECRUITER && (str_starts_with($lower, '/seeker/') || $lower === '/seeker' || str_starts_with($lower, '/jobseeker/') || $lower === '/jobseeker')) {
            return $defaultDashboard;
        }
        return url($safePath);
    }


    /**
     * Redirect an un-enrolled administrator cleanly into mandatory TOTP 2FA setup before granting a session.
     */
    protected function beginMandatoryAdmin2FASetup(array $user): void {
        Session::remove('2fa_pending_user_id');
        Session::remove('2fa_remember');
        Session::remove('2fa_fail_count');
        Session::remove('2fa_setup_fail_count');

        $plainSecret = TwoFactorService::generateSecret(16);
        Session::set('2fa_setup_pending_user_id', (int) $user['id']);
        Session::set('2fa_setup_secret', TwoFactorService::encryptSecret($plainSecret));

        logActivity('admin_2fa_setup_required', "Mandatory 2FA setup initiated on login for admin #{$user['id']}", 'user', (int) $user['id']);
        $this->flash('info', 'Two-Factor Authentication is mandatory for administrator accounts. Set up your Authenticator app to continue.');
        $this->redirect(url('/login/2fa/setup'));
    }

    /**
     * Enforce 2FA verification or mandatory 2FA onboarding for administrator logins.
     */
    protected function enforceAdmin2FAGate(array $user): bool {
        if (($user['role'] ?? '') !== ROLE_ADMIN) {
            return false;
        }
        if (!empty($user['two_factor_enabled']) && !empty($user['two_factor_secret'])) {
            Session::set('2fa_pending_user_id', $user['id']);
            $this->redirect(url('/login/2fa'));
            return true;
        }
        $this->beginMandatoryAdmin2FASetup($user);
        return true;
    }

    public function show2FA(): void {
        $pendingUserId = Session::get('2fa_pending_user_id');
        if (empty($pendingUserId)) {
            $this->redirect(url('/login'));
            return;
        }
        $this->view('auth.two-factor', ['pageTitle' => 'Two-Factor Authentication'], 'auth');
    }


    public function verify2FA(): void {
        if (!$this->validateCsrf()) return;

        $pendingUserId = Session::get('2fa_pending_user_id');
        if (empty($pendingUserId)) {
            $this->redirect(url('/login'));
            return;
        }

        $ip = RateLimiter::getClientIp();
        $userRateKey = '2fa_attempts_user_' . $pendingUserId;
        $ipRateKey = '2fa_attempts_ip_' . $ip;
        
        // Strict account-level and IP-level rate limiting (5 attempts per 15 minutes)
        if (!RateLimiter::check($userRateKey, 5, 900) || !RateLimiter::check($ipRateKey, 15, 900)) {
            Session::remove('2fa_pending_user_id');
            Session::remove('2fa_remember');
            Session::remove('2fa_fail_count');
            logActivity('2fa_lockout', "Too many 2FA attempts for user ID {$pendingUserId} from IP {$ip}", 'user', (int) $pendingUserId);
            $this->flash('error', 'Too many invalid 2FA attempts. Session terminated for security. Please log in again.');
            $this->redirect(url('/login'));
            return;
        }

        $userModel = new User();
        $user = $userModel->findById((int) $pendingUserId);
        if (!$user || empty($user['two_factor_secret'])) {
            Session::remove('2fa_pending_user_id');
            Session::remove('2fa_fail_count');
            $this->flash('error', 'Invalid 2FA session.');
            $this->redirect(url('/login'));
            return;
        }

        $code = trim($_POST['totp_code'] ?? '');
        $matchedSlice = TwoFactorService::verifyCodeWithSlice($user['two_factor_secret'], $code);
        $usedBackupCode = false;
        $remainingBackupCodes = null;

        if ($matchedSlice === null && !empty($user['two_factor_recovery_codes'])) {
            $remainingBackupCodes = TwoFactorService::verifyBackupCode($code, $user['two_factor_recovery_codes']);
            if ($remainingBackupCodes !== null) {
                $usedBackupCode = true;
            }
        }

        if ($matchedSlice === null && !$usedBackupCode) {
            $failCount = (int) Session::get('2fa_fail_count', 0) + 1;
            Session::set('2fa_fail_count', $failCount);
            logActivity('2fa_failed', "Failed 2FA attempt ({$failCount}/5) for user ID {$pendingUserId}", 'user', (int) $pendingUserId);
            
            if ($failCount >= 5) {
                Session::remove('2fa_pending_user_id');
                Session::remove('2fa_remember');
                Session::remove('2fa_fail_count');
                $this->flash('error', 'Maximum 2FA verification attempts exceeded. Please log in again.');
                $this->redirect(url('/login'));
                return;
            }
            
            $remaining = 5 - $failCount;
            $this->flash('error', "Invalid security or recovery code. {$remaining} attempts remaining. Please try again.");
            $this->redirect(url('/login/2fa'));
            return;
        }
        Session::remove('2fa_fail_count');

        if (!$usedBackupCode) {
            // 2FA Replay Prevention: ensure matched time slice is strictly newer than last used slice
            if (!empty($user['last_2fa_slice']) && $matchedSlice <= (int)$user['last_2fa_slice']) {
                logActivity('2fa_replay_blocked', "Replayed 2FA token blocked for user ID {$pendingUserId}", 'user', (int) $pendingUserId);
                $this->flash('error', 'Security code has already been used. Please wait for a new code.');
                $this->redirect(url('/login/2fa'));
                return;
            }
        }

        // 2FA Verified successfully!
        Session::remove('2fa_pending_user_id');
        Session::remove('2fa_fail_count');
        RateLimiter::clear($userRateKey);
        RateLimiter::clear($ipRateKey);
        Session::login($user);

        $updateData = [
            'last_login_at'  => date('Y-m-d H:i:s'),
            'last_login_ip'  => RateLimiter::getClientIp(),
        ];
        if (!$usedBackupCode) {
            $updateData['last_2fa_slice'] = $matchedSlice;
            logActivity('login_2fa', "User logged in with 2FA", 'user', $user['id']);
        } else {
            $updateData['two_factor_recovery_codes'] = json_encode($remainingBackupCodes);
            logActivity('login_2fa_backup_code', "User logged in with one-time backup recovery code", 'user', $user['id']);
        }
        $userModel->update($user['id'], $updateData);

        // Check if Remember-Me was requested during initial login step
        if (Session::get('2fa_remember')) {
            Session::remove('2fa_remember');
            $rawToken = bin2hex(random_bytes(32));
            $hashedToken = hash('sha256', $rawToken);
            $remDays = function_exists('getRememberMeDays') ? getRememberMeDays() : (defined('REMEMBER_ME_DAYS') ? (int)REMEMBER_ME_DAYS : 30);
            $expiresAt = time() + (86400 * $remDays);
            $userModel->update($user['id'], ['remember_token' => $hashedToken]);
            if (!headers_sent()) {
                setcookie('nexhire_remember', $user['id'] . ':' . $rawToken . ':' . $expiresAt, [
                    'expires'  => $expiresAt,
                    'path'     => '/',
                    'domain'   => '',
                    'secure'   => (function_exists('isHttps') ? isHttps() : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')),
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]);
            }
        }

        $this->flash('success', __('auth.login_success', ['name' => $user['full_name']]));
        if ($this->acceptPendingTeamInviteIfApplicable($user)) {
            $this->redirect(url('/recruiter/team'));
            return;
        }

        $this->redirect($this->resolvePostLoginRedirect($user));
    }


    public function showMandatory2FASetup(): void {
        $pendingUserId = Session::get('2fa_setup_pending_user_id');
        $adminLoginPath = getSetting('admin_login_path', 'admin-login');
        if (empty($pendingUserId)) {
            $this->redirect(url('/' . $adminLoginPath));
            return;
        }

        $userModel = new User();
        $user = $userModel->findById((int) $pendingUserId);
        if (!$user || ($user['role'] ?? '') !== ROLE_ADMIN || ($user['status'] ?? '') !== 'active') {
            Session::remove('2fa_setup_pending_user_id');
            Session::remove('2fa_setup_secret');
            $this->redirect(url('/' . $adminLoginPath));
            return;
        }

        if (!empty($user['two_factor_enabled']) && !empty($user['two_factor_secret'])) {
            Session::remove('2fa_setup_pending_user_id');
            Session::remove('2fa_setup_secret');
            Session::set('2fa_pending_user_id', (int) $user['id']);
            $this->redirect(url('/login/2fa'));
            return;
        }

        $encSecret = (string) Session::get('2fa_setup_secret', '');
        $plainSecret = $encSecret !== '' ? TwoFactorService::decryptSecret($encSecret, false) : '';
        if ($plainSecret === '') {
            $plainSecret = TwoFactorService::generateSecret(16);
            Session::set('2fa_setup_secret', TwoFactorService::encryptSecret($plainSecret));
        }

        $siteName = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;
        $issuerLabel = $siteName . ' Admin';
        $qrUri = TwoFactorService::getOtpAuthUri($issuerLabel, $user['email'], $plainSecret);

        $this->view('auth.two-factor-setup', [
            'pageTitle'    => 'Mandatory 2FA Setup',
            'secret'       => $plainSecret,
            'qrUri'        => $qrUri,
            'issuerLabel'  => $issuerLabel,
            'accountEmail' => $user['email'],
        ], 'auth');
    }


    public function completeMandatory2FASetup(): void {
        if (!$this->validateCsrf()) return;

        $adminLoginPath = getSetting('admin_login_path', 'admin-login');
        $pendingUserId = Session::get('2fa_setup_pending_user_id');
        $encSecret = (string) Session::get('2fa_setup_secret', '');
        if (empty($pendingUserId) || $encSecret === '') {
            $this->flash('error', 'Two-Factor setup session expired. Please sign in again.');
            $this->redirect(url('/' . $adminLoginPath));
            return;
        }

        $ip = RateLimiter::getClientIp();
        $userRateKey = '2fa_setup_attempts_user_' . $pendingUserId;
        $ipRateKey = '2fa_setup_attempts_ip_' . $ip;

        if (!RateLimiter::check($userRateKey, 5, 900) || !RateLimiter::check($ipRateKey, 15, 900)) {
            Session::remove('2fa_setup_pending_user_id');
            Session::remove('2fa_setup_secret');
            Session::remove('2fa_setup_fail_count');
            logActivity('2fa_setup_lockout', "Too many failed mandatory 2FA setup attempts for user ID {$pendingUserId} from IP {$ip}", 'security', (int) $pendingUserId);
            $this->flash('error', 'Too many failed 2FA setup attempts. Please log in again.');
            $this->redirect(url('/' . $adminLoginPath));
            return;
        }

        $userModel = new User();
        $user = $userModel->findById((int) $pendingUserId);
        if (!$user || ($user['role'] ?? '') !== ROLE_ADMIN || ($user['status'] ?? '') !== 'active') {
            Session::remove('2fa_setup_pending_user_id');
            Session::remove('2fa_setup_secret');
            $this->flash('error', 'Invalid administrator 2FA setup session.');
            $this->redirect(url('/' . $adminLoginPath));
            return;
        }

        $plainSecret = TwoFactorService::decryptSecret($encSecret, false);
        if ($plainSecret === '') {
            Session::remove('2fa_setup_pending_user_id');
            Session::remove('2fa_setup_secret');
            $this->flash('error', 'Unable to verify setup key. Please log in again.');
            $this->redirect(url('/' . $adminLoginPath));
            return;
        }

        $code = trim((string) ($_POST['totp_code'] ?? $_POST['code'] ?? ''));
        $matchedSlice = TwoFactorService::verifyCodeWithSlice($plainSecret, $code);
        if ($matchedSlice === null) {
            $failCount = (int) Session::get('2fa_setup_fail_count', 0) + 1;
            Session::set('2fa_setup_fail_count', $failCount);
            logActivity('2fa_setup_failed', "Invalid mandatory 2FA verification code ({$failCount}/5) for admin #{$pendingUserId}", 'security', (int) $pendingUserId);

            if ($failCount >= 5) {
                Session::remove('2fa_setup_pending_user_id');
                Session::remove('2fa_setup_secret');
                Session::remove('2fa_setup_fail_count');
                $this->flash('error', 'Maximum 2FA setup verification attempts exceeded. Please sign in again.');
                $this->redirect(url('/' . $adminLoginPath));
                return;
            }

            $remaining = 5 - $failCount;
            $this->flash('error', "Invalid 6-digit Authenticator code. {$remaining} attempts remaining.");
            $this->redirect(url('/login/2fa/setup'));
            return;
        }

        $backupCodes = TwoFactorService::generateBackupCodes(8);
        $userModel->update((int) $user['id'], [
            'two_factor_enabled'        => 1,
            'two_factor_secret'         => TwoFactorService::encryptSecret($plainSecret),
            'two_factor_recovery_codes' => json_encode($backupCodes['hashed']),
            'last_2fa_slice'            => $matchedSlice,
            'last_login_at'             => date('Y-m-d H:i:s'),
            'last_login_ip'             => $ip,
        ]);

        Session::remove('2fa_setup_pending_user_id');
        Session::remove('2fa_setup_secret');
        Session::remove('2fa_setup_fail_count');
        RateLimiter::clear($userRateKey);
        RateLimiter::clear($ipRateKey);

        $freshUser = $userModel->findById((int) $user['id']) ?: $user;
        Session::login($freshUser);
        Session::set('new_2fa_backup_codes', $backupCodes['plain']);
        logActivity('admin_mandatory_2fa_enrolled', "Administrator completed mandatory 2FA setup on login", 'user', (int) $user['id']);
        logActivity('admin_login_success', "Admin logged in after completing mandatory 2FA setup", 'user', (int) $user['id']);

        $this->flash('success', 'Mandatory Two-Factor Authentication is now active. Please save your one-time recovery backup codes below.');
        $this->redirect(url('/admin/profile'));
    }


    public function showRegister(): void {
        if (Session::isLoggedIn()) { $this->redirect(url('/dashboard')); return; }
        if (getSetting('allow_candidate_registration', '1') === '0') {
            $this->flash('warning', 'Candidate registration is currently disabled by administrator.');
            $this->redirect(url('/login'));
            return;
        }
        $siteName = getSetting('site_name', APP_NAME);
        $portalStats = getPortalStats();
        $registerCategories = [];
        try {
            $registerCategories = (new Category())->getActive();
        } catch (\Throwable $e) {
            error_log('showRegister categories load failed: ' . $e->getMessage());
        }
        $suggestedCities = SeekerPreferenceService::getRegistrationSuggestedCities();
        $this->view('auth.register', [
            'pageTitle'          => __('auth.register_title'),
            'pageDescription'    => 'Create a free ' . $siteName . ' account. Find jobs, submit applications, set up job alerts, and build your professional profile.',
            'activeJobs'         => $portalStats['active_jobs'],
            'totalCompanies'     => $portalStats['total_companies'],
            'portalStats'        => $portalStats,
            'registerCategories' => $registerCategories,
            'suggestedCities'    => $suggestedCities,
        ], 'auth');
    }


    public function register(): void {
        if (!$this->validateCsrf()) return;
        if (RateLimiter::isEmergencyMode() || getSetting('allow_candidate_registration', '1') === '0') {
            $msg = RateLimiter::isEmergencyMode()
                ? 'New registrations are temporarily paused due to Security Emergency Mode. Existing accounts can still sign in.'
                : 'Candidate registration is currently disabled by administrator.';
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

        // Honeypot & Minimum Form-Fill Time Check
        $botCheck = CaptchaService::checkBotTraps('candidate_register', 2);
        if (!$botCheck['success']) {
            $this->flashAuthValidationError('form', $botCheck['error']);
            $this->redirect(url('/register'));
            return;
        }

        // Anti-bot CAPTCHA verification BEFORE validation/DB checks (fail-closed when active, or in production / emergency mode)
        $captchaToken = CaptchaService::extractTokenFromRequest();
        $verifyResult = CaptchaService::verify($captchaToken);
        if (!$verifyResult['success']) {
            $this->flashAuthValidationError('captcha', $verifyResult['error'] ?? 'Security verification failed. Please complete the CAPTCHA.');
            $this->redirect(url('/register'));
            return;
        }
        
        $validator = Validator::make($_POST)
            ->required('full_name', __('auth.full_name'))
            ->minLength('full_name', 2, __('auth.full_name'))
            ->maxLength('full_name', 100, __('auth.full_name'))
            ->required('email', __('auth.email'))
            ->email('email', __('auth.email'))
            ->required('mobile', __('auth.mobile'))
            ->mobile('mobile', __('auth.mobile'))
            ->required('password', __('auth.password'))
            ->password('password', __('auth.password'))
            ->required('confirm_password', __('auth.confirm_password'))
            ->matches('password', 'confirm_password', __('auth.confirm_password'));
        
        if ($validator->fails()) {
            $validator->flashErrors();
            $this->flash('error', $validator->allErrors()[0]);
            $this->redirect(url('/register'));
            return;
        }
        
        $fullName = trim((string)$this->input('full_name'));
        $email = strtolower(trim((string)$this->input('email')));
        $password = (string)($_POST['password'] ?? '');

        // Validate onboarding metadata & terms (preserves compatibility with API/unit tests that omit UI-only flags)
        $isUiForm = ((string)$this->input('_reg_form_ui', '') === '1');
        $workStatus = strtolower(trim((string)$this->input('work_status', '')));
        if ($isUiForm && $workStatus === '') {
            $this->flashAuthValidationError('work_status', "Please choose whether you're experienced or a fresher.");
            $this->redirect(url('/register'));
            return;
        }
        if ($workStatus !== '' && !in_array($workStatus, ['experienced', 'fresher'], true)) {
            $this->flashAuthValidationError('work_status', 'Invalid work status selected.');
            $this->redirect(url('/register'));
            return;
        }
        $currentCity = trim(strip_tags((string)$this->input('current_city', '')));
        if ($workStatus === 'fresher' && $currentCity === '') {
            $this->flashAuthValidationError('current_city', 'Please enter or select your current city.');
            $this->redirect(url('/register'));
            return;
        }
        if (mb_strlen($currentCity) > 100) {
            $this->flashAuthValidationError('current_city', 'Current city name must be 100 characters or fewer.');
            $this->redirect(url('/register'));
            return;
        }
        if ($isUiForm && empty($_POST['terms_agreed'])) {
            $this->flashAuthValidationError('terms_agreed', 'Please agree to the Terms and Conditions & Privacy Policy.');
            $this->redirect(url('/register'));
            return;
        }

        // Normalize Indian 10-digit mobile number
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
            $this->redirect(url('/register'));
            return;
        }
        $mobile = $mobileDigits;

        // Password entropy check against user identifiers (email, mobile, full name, or name parts >= 4 chars)
        $lowerPass = strtolower($password);
        $containsNameToken = !empty($fullName) && str_contains($lowerPass, strtolower($fullName));
        if (!$containsNameToken && !empty($fullName)) {
            foreach (preg_split('/\s+/', strtolower($fullName)) ?: [] as $nameWord) {
                if (mb_strlen($nameWord) >= 4 && str_contains($lowerPass, $nameWord)) {
                    $containsNameToken = true;
                    break;
                }
            }
        }
        if (str_contains($lowerPass, strtolower($email)) || str_contains($lowerPass, $mobile) || $containsNameToken) {
            $this->flashAuthValidationError('password', 'Password cannot contain your name, email address, or mobile number.');
            $this->redirect(url('/register'));
            return;
        }

        // Daily limit per mobile number (3 accounts/mobile/day) and per email address (5 attempts/day)
        if (!RateLimiter::checkSignup($email, $mobile, 15, 3600)) {
            $this->render429('Too many registration attempts from this network or account details. Please wait before trying again.', ['retry_in' => 3600, 'limit' => 15]);
            return;
        }

        $userModel = new User();
        
        $existingEmailUser = $userModel->findByEmail($email);
        $existingMobileUser = $userModel->findByMobile($mobile);

        if ($existingEmailUser) {
            $isPending = in_array($existingEmailUser['status'], ['unverified', 'pending'], true);
            $msg = $isPending
                ? (__('auth.email_exists') . ' This account is awaiting verification. Please log in to complete verification or reset your password.')
                : (__('auth.email_exists') . ' Please log in or reset your password.');
            $this->flashAuthValidationError('email', $msg);
            $this->redirect(url('/register'));
            return;
        }
        if ($existingMobileUser) {
            $isPending = in_array($existingMobileUser['status'], ['unverified', 'pending'], true);
            $msg = $isPending
                ? (__('auth.mobile_exists') . ' An account with this mobile number is awaiting verification. Please log in to complete verification or use a different mobile number.')
                : (__('auth.mobile_exists') . ' Please log in or use a different mobile number.');
            $this->flashAuthValidationError('mobile', $msg);
            $this->redirect(url('/register'));
            return;
        }
        
        // Handle optional candidate resume upload cleanly before DB commit
        $uploadedResume = null;
        $resumeFile = $this->file('resume');
        if ($resumeFile && isset($resumeFile['error']) && (int)$resumeFile['error'] !== UPLOAD_ERR_NO_FILE) {
            $maxResume = function_exists('getMaxResumeBytes') ? getMaxResumeBytes() : MAX_RESUME_SIZE;
            $uploadRes = uploadFile($resumeFile, 'resumes', ALLOWED_RESUME_TYPES, $maxResume);
            if (empty($uploadRes['success'])) {
                $this->flashAuthValidationError('resume', $uploadRes['error'] ?? 'Invalid resume upload. Please upload a PDF, DOC, or DOCX file.');
                $this->redirect(url('/register'));
                return;
            }
            $uploadedResume = $uploadRes;
        }

        if (!class_exists('AccountSecurityService', false)) {
            require_once dirname(__DIR__) . '/Services/AccountSecurityService.php';
        }
        try {
            $regRes = AccountSecurityService::registerJobseekerAccount([
                'full_name'       => $fullName,
                'email'           => $email,
                'mobile'          => $mobile,
                'password'        => $password,
                'role'            => 'jobseeker',
                'status'          => 'pending',
                'email_verified'  => 0,
                'mobile_verified' => 0,
            ], $_POST, $uploadedResume, '', $clientIp);
            $userId = $regRes['user_id'];
            $emailOtp = $regRes['email_otp'];
            $mobileOtp = $regRes['mobile_otp'];
        } catch (\Throwable $e) {
            if (!empty($uploadedResume['path'])) {
                deleteFile($uploadedResume['path']);
            }
            error_log('Jobseeker registration failed: ' . $e->getMessage());
            if (str_contains($e->getMessage(), 'Duplicate entry') || $e->getCode() == 23000) {
                if (str_contains(strtolower($e->getMessage()), 'mobile')) {
                    $this->flashAuthValidationError('mobile', __('auth.mobile_exists') . ' Please log in or use a different mobile number.');
                } else {
                    $this->flashAuthValidationError('email', __('auth.email_exists') . ' Please log in or reset your password.');
                }
            } else {
                $this->flashAuthValidationError('form', 'Registration failed due to a database error. Please try again.');
            }
            $this->redirect(url('/register'));
            return;
        }
        
        // Dispatch email OTP
        $otpMins = function_exists('getOtpExpiryMinutes') ? getOtpExpiryMinutes() : OTP_EXPIRY_MINUTES;
        $mailSent = Mailer::sendOTP($email, $emailOtp, $fullName, $otpMins);
        logActivity('otp_mobile_issued', "Mobile verification OTP generated for {$mobile}", 'user', $userId);
        
        if (defined('APP_DEBUG') && APP_DEBUG === true) {
            Session::set('dev_email_otp', $emailOtp);
            Session::set('dev_mobile_otp', $mobileOtp);
            Session::set('dev_otp', $emailOtp);
        }
        
        Session::remove('user_id');
        Session::remove('logged_in');
        Session::remove('user_role');
        Session::remove('role');
        Session::remove('user_status');

        Session::set('verify_email',   $email);
        Session::set('verify_mobile',  $mobile);
        Session::set('verify_user_id', $userId);
        Session::set('otp_type',       'registration');
        
        logActivity('register', "New Jobseeker registered (pending verification): " . $email, 'user', $userId);
        try {
            if (class_exists('Notification')) {
                (new Notification())->sendToAdmins(
                    'New Candidate Account Created',
                    $fullName . ' (' . $email . ') registered and is awaiting OTP verification.',
                    'new_registration',
                    url('/admin/users'),
                    'fa-user-plus'
                );
            }
            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onUserMutated((int)$userId);
            }
        } catch (\Throwable $e) {
            error_log('Admin notify register failed: ' . $e->getMessage());
        }
        $this->flashSmtpDeliveryWarningIfFailed($mailSent);
        $this->flash('success', __('auth.register_success'));
        $this->redirect(url('/verify-otp'));
    }

    public function showVerifyAccount(): void {
        $userId = Session::userId() ?: (int)Session::get('verify_user_id');
        if (!$userId) {
            $this->redirect(url('/login'));
            return;
        }

        $userModel = new User();
        $user = $userModel->findById($userId);
        if (!$user) {
            Session::logout();
            $this->redirect(url('/login'));
            return;
        }

        // If already active and fully verified, route directly to dashboard
        $emailVerified = !empty($user['email_verified']) && !empty($user['email_verified_at']);
        $mobileVerified = !empty($user['mobile_verified']) && !empty($user['mobile_verified_at']);
        if ($emailVerified && $mobileVerified && $user['status'] === 'active') {
            $dash = ($user['role'] === ROLE_RECRUITER) ? url('/recruiter/dashboard') : url('/seeker/dashboard');
            $this->redirect($dash);
            return;
        }

        $siteName = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;
        $this->view('auth.verify-account', [
            'pageTitle'      => 'Verify Your ' . $siteName . ' Account',
            'user'           => $user,
            'emailVerified'  => $emailVerified,
            'mobileVerified' => $mobileVerified,
        ], 'auth');
    }

    public function verifyAccountSubmit(): void {
        if (!$this->validateCsrf()) return;

        $userId = Session::userId() ?: (int)Session::get('verify_user_id');
        if (!$userId) {
            $this->redirect(url('/login'));
            return;
        }

        $channel = trim((string)$this->input('channel', ''));
        if (!in_array($channel, ['email', 'mobile'], true)) {
            $this->flash('error', 'Invalid verification channel specified.');
            $this->redirect(url('/verify-account'));
            return;
        }

        $ip = RateLimiter::getClientIp();
        if (!RateLimiter::checkOtp('verify_account', (string)$userId, 10, 60, 20, 60)) {
            $this->render429('Too many verification attempts. Please wait a minute.', ['retry_in' => 60, 'limit' => 10]);
            return;
        }
        $verifyCaptcha = CaptchaService::verify(CaptchaService::extractTokenFromRequest());
        if (!$verifyCaptcha['success']) {
            $this->flash('error', $verifyCaptcha['error'] ?? 'Security verification failed. Please complete the CAPTCHA.');
            $this->redirect(url('/verify-account'));
            return;
        }

        $userModel = new User();
        $user = $userModel->findById($userId);
        if (!$user) {
            Session::logout();
            $this->redirect(url('/login'));
            return;
        }

        // Get OTP code from input
        $otp = trim((string)$this->input('otp', ''));
        if (empty($otp)) {
            $otp = '';
            for ($i = 1; $i <= OTP_LENGTH; $i++) {
                $otp .= $this->input("otp_{$channel}_{$i}", $this->input("otp_{$i}", ''));
            }
        }

        if (empty($otp)) {
            $this->flash('error', 'Please enter the 6-digit verification code.');
            $this->redirect(url('/verify-account'));
            return;
        }

        $otpModel = new OTP();
        $identifier = ($channel === 'email') ? $user['email'] : $user['mobile'];
        $type = ($channel === 'email') ? 'verify_email' : 'verify_mobile';

        if (!$otpModel->verifyOTP($identifier, $otp, $type)) {
            $reason = $otpModel->getLastFailureReason();
            if ($reason === 'expired') {
                $this->flash('error', "Your {$channel} verification code has expired. Please request a new code.");
            } elseif ($reason === 'max_attempts') {
                $this->flash('error', "Too many invalid attempts. For your security, this {$channel} code has been burned. Please request a fresh code.");
            } elseif ($reason === 'already_used') {
                $this->flash('error', "This {$channel} verification code has already been used. Please request a new code.");
            } else {
                $this->flash('error', "Invalid {$channel} verification code. Please check and try again.");
            }
            $this->redirect(url('/verify-account'));
            return;
        }

        // Mark channel verified
        if ($channel === 'email') {
            $res = $userModel->verifyEmail($userId);
        } else {
            $res = $userModel->verifyMobile($userId);
        }

        logActivity('account_channel_verified', "Verified {$channel} for user #{$userId} ({$identifier})", 'user', $userId);

        if ($res['fully_verified']) {
            $updatedUser = $res['user'];
            Session::login($updatedUser);
            Session::remove('dev_email_otp');
            Session::remove('dev_mobile_otp');
            Session::remove('dev_otp');

            try {
                if (class_exists('CacheInvalidator')) {
                    CacheInvalidator::onUserMutated((int)$userId);
                }
                if (class_exists('Notification')) {
                    $notifModel = new Notification();
                    $targetDash = ($updatedUser['role'] === 'recruiter') ? url('/recruiter/dashboard') : url('/seeker/dashboard');
                    $siteName = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;
                    $notifModel->send(
                        (int)$userId,
                        'Account Verified & Activated',
                        'Welcome to ' . $siteName . '! Your account is verified and ready.',
                        'system',
                        $targetDash,
                        'fa-check-circle'
                    );
                    $notifModel->sendToAdmins(
                        'User Account Verified',
                        ($updatedUser['full_name'] ?? 'A user') . ' (' . ($updatedUser['role'] ?? 'user') . ') verified their email and mobile.',
                        'new_registration',
                        ($updatedUser['role'] === 'recruiter') ? url('/admin/companies') : url('/admin/users'),
                        'fa-user-check'
                    );
                    if (($updatedUser['role'] ?? '') === 'jobseeker' && class_exists('SeekerPreferenceService')) {
                        SeekerPreferenceService::sendInitialActivationMatchNotification(null, (int)$userId);
                    }
                }
            } catch (\Throwable $e) {
                error_log('Notification failed on account verification: ' . $e->getMessage());
            }

            // Post-verification company team hook
            $teamInviteAccepted = false;
            try {
                $teamInviteAccepted = $this->acceptPendingTeamInviteIfApplicable($updatedUser);
            } catch (\Throwable $refEx) {
                error_log('Post-verification team hook error: ' . $refEx->getMessage());
            }

            // Send welcome email if not previously sent
            try {
                Mailer::sendTemplate('welcome', $updatedUser['email'], $updatedUser['full_name'], [
                    'user_name' => $updatedUser['full_name'],
                ]);
            } catch (\Throwable $e) {
                error_log("Failed to send welcome email to {$updatedUser['email']}: " . $e->getMessage());
            }

            if ($teamInviteAccepted) {
                $this->redirect(url('/recruiter/team'));
            } elseif ($updatedUser['role'] === 'recruiter') {
                $this->flash('success', 'Both email and mobile verified successfully! Welcome to your Employer Portal.');
                $this->redirect(url('/recruiter/dashboard'));
            } else {
                $this->flash('success', 'Account activated successfully! Both your email and mobile are verified.');
                $this->redirect(url('/seeker/dashboard'));
            }
            return;
        }

        $otherChannel = ($channel === 'email') ? 'mobile' : 'email';
        $this->flash('success', ucfirst($channel) . " verified successfully! Please now enter the code sent to your {$otherChannel}.");
        $this->redirect(url('/verify-account'));
    }

    public function resendAccountOtp(): void {
        if (!$this->validateCsrf()) return;

        $userId = Session::userId() ?: (int)Session::get('verify_user_id');
        if (!$userId) {
            $this->redirect(url('/login'));
            return;
        }

        $channel = trim((string)$this->input('channel', ''));
        if (!in_array($channel, ['email', 'mobile'], true)) {
            $this->flash('error', 'Invalid verification channel specified.');
            $this->redirect(url('/verify-account'));
            return;
        }

        $userModel = new User();
        $user = $userModel->findById($userId);
        if (!$user) {
            Session::logout();
            $this->redirect(url('/login'));
            return;
        }

        $identifier = ($channel === 'email') ? $user['email'] : $user['mobile'];
        $type = ($channel === 'email') ? 'verify_email' : 'verify_mobile';

        if (!RateLimiter::checkOtp('resend_' . $channel, (string)$identifier, 5, 3600, 15, 3600)) {
            $this->render429('Too many OTP resend requests. Please wait before trying again.', ['retry_in' => 3600, 'limit' => 5]);
            return;
        }
        $verifyCaptcha = CaptchaService::verify(CaptchaService::extractTokenFromRequest());
        if (!$verifyCaptcha['success']) {
            $this->flash('error', $verifyCaptcha['error'] ?? 'Security verification failed. Please complete the CAPTCHA.');
            $this->redirect(url('/verify-account'));
            return;
        }

        // 60-second cooldown check
        $otpModel = new OTP();
        if (!$otpModel->canResend($identifier, $type)) {
            $this->flash('warning', "Please wait 60 seconds before requesting another {$channel} verification code.");
            $this->redirect(url('/verify-account'));
            return;
        }

        // Max 5 resends per hour check
        $rateKey = "resend_otp_{$channel}_{$userId}";
        if (!RateLimiter::check($rateKey, 5, 3600)) {
            $this->flash('error', "Maximum {$channel} verification code requests reached for this hour. Please try again later.");
            $this->redirect(url('/verify-account'));
            return;
        }

        $newOtp = $otpModel->generateOTP($identifier, $type, $userId);

        if ($channel === 'email') {
            $otpMins = function_exists('getOtpExpiryMinutes') ? getOtpExpiryMinutes() : OTP_EXPIRY_MINUTES;
            $mailSent = Mailer::sendOTP($user['email'], $newOtp, $user['full_name'], $otpMins);
            if (defined('APP_DEBUG') && APP_DEBUG === true) {
                Session::set('dev_email_otp', $newOtp);
                Session::set('dev_otp', $newOtp);
            }
            $this->flashSmtpDeliveryWarningIfFailed($mailSent);
            logActivity('otp_email_resend', "Resent email OTP for user #{$userId}", 'user', $userId);
        } else {
            if (defined('APP_DEBUG') && APP_DEBUG === true) {
                Session::set('dev_mobile_otp', $newOtp);
            }
            logActivity('otp_mobile_resend', "Resent mobile OTP for user #{$userId} to {$user['mobile']}", 'user', $userId);
        }

        $this->flash('success', "A new {$channel} verification code has been sent.");
        $this->redirect(url('/verify-account'));
    }

    public function updatePendingMobile(): void {
        if (!$this->validateCsrf()) return;

        $userId = Session::userId() ?: (int)Session::get('verify_user_id');
        if (!$userId) {
            $this->redirect(url('/login'));
            return;
        }

        $ip = RateLimiter::getClientIp();
        if (!RateLimiter::check('update_pending_mob_' . $userId, 5, 3600) || !RateLimiter::check('update_pending_mob_ip_' . $ip, 10, 3600)) {
            $this->flash('error', 'Too many mobile update requests. Please wait an hour before trying again.');
            $this->redirect(url('/verify-account'));
            return;
        }

        $userModel = new User();
        $user = $userModel->findById($userId);
        if (!$user || !in_array($user['status'], ['unverified', 'pending'])) {
            $this->redirect(url('/dashboard'));
            return;
        }

        $rawMobile = (string)$this->input('new_mobile', '');
        $mobileDigits = preg_replace('/\D/', '', $rawMobile);
        if (strlen($mobileDigits) === 12 && str_starts_with($mobileDigits, '91')) {
            $mobileDigits = substr($mobileDigits, 2);
        }
        if (strlen($mobileDigits) === 11 && str_starts_with($mobileDigits, '0')) {
            $mobileDigits = substr($mobileDigits, 1);
        }
        if (!preg_match('/^[6-9]\d{9}$/', $mobileDigits)) {
            $this->flash('error', 'Please enter a valid 10-digit Indian mobile number starting with 6, 7, 8, or 9.');
            $this->redirect(url('/verify-account'));
            return;
        }

        // Check uniqueness against other users
        $existing = $userModel->findByMobile($mobileDigits);
        if ($existing && (int)$existing['id'] !== $userId) {
            $this->flash('error', 'This mobile number is already registered to another account.');
            $this->redirect(url('/verify-account'));
            return;
        }

        $userModel->update($userId, [
            'mobile'             => $mobileDigits,
            'mobile_verified'    => 0,
            'mobile_verified_at' => null,
        ]);

        // A01-BUG-05: Invalidate previous unused verify_mobile OTPs for this user before issuing a new one
        getDB()->prepare("UPDATE otp_codes SET is_used = 1 WHERE user_id = ? AND type = 'verify_mobile' AND is_used = 0")->execute([$userId]);

        // Generate fresh mobile OTP for the new number
        $otpModel = new OTP();
        $newOtp = $otpModel->generateOTP($mobileDigits, 'verify_mobile', $userId);
        if (defined('APP_DEBUG') && APP_DEBUG === true) {
            Session::set('dev_mobile_otp', $newOtp);
        }

        Session::set('verify_mobile', $mobileDigits);
        logActivity('mobile_number_corrected', "Unverified user #{$userId} updated mobile to {$mobileDigits}", 'user', $userId);

        $this->flash('success', 'Mobile number updated. A new verification code has been issued.');
        $this->redirect(url('/verify-account'));
    }


    /**
     * Expire remember-me / API auth cookies and revoke any active JWT, opaque, or refresh tokens stored in them.
     */
    private function revokeAndClearAuthCookies(): void {
        $isSec = (function_exists('isHttps') ? isHttps() : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'));

        if (!empty($_COOKIE['nexhire_jwt']) && is_string($_COOKIE['nexhire_jwt'])) {
            $jwtCookie = trim($_COOKIE['nexhire_jwt']);
            if (is_file(APP_PATH . '/Core/JWTService.php')) {
                require_once APP_PATH . '/Core/JWTService.php';
                \App\Core\JWTService::revoke($jwtCookie);
            }
        }
        $opaqueCookie = !empty($_COOKIE['nexhire_token']) && is_string($_COOKIE['nexhire_token']) ? trim($_COOKIE['nexhire_token']) : '';
        $refreshCookie = !empty($_COOKIE['nexhire_refresh_token']) && is_string($_COOKIE['nexhire_refresh_token']) ? trim($_COOKIE['nexhire_refresh_token']) : '';
        if (($opaqueCookie !== '' || $refreshCookie !== '') && is_file(APP_PATH . '/Models/ApiToken.php')) {
            require_once APP_PATH . '/Models/ApiToken.php';
            try {
                $tokModel = new ApiToken();
                if ($opaqueCookie !== '') {
                    $tokModel->revokeToken($opaqueCookie);
                }
                if ($refreshCookie !== '') {
                    $tokModel->revokeRefreshToken($refreshCookie);
                }
            } catch (Throwable $e) {
                error_log('AuthController: Failed to revoke API cookie tokens on logout: ' . $e->getMessage());
            }
        }

        $cookieSpecs = [
            'nexhire_remember'      => '/',
            'nexhire_jwt'           => '/api/',
            'nexhire_token'         => '/api/',
            'nexhire_refresh_token' => '/api/v1/auth/',
        ];
        foreach ($cookieSpecs as $name => $path) {
            if (isset($_COOKIE[$name])) {
                if (!headers_sent()) {
                    setcookie($name, '', [
                        'expires'  => time() - 3600,
                        'path'     => $path,
                        'domain'   => '',
                        'secure'   => $isSec,
                        'httponly' => true,
                        'samesite' => 'Lax',
                    ]);
                }
                unset($_COOKIE[$name]);
            }
        }
    }

    public function logout(): void {
        // If already unauthenticated (e.g. double logout, expired session, or another tab logged out)
        if (!Session::isLoggedIn()) {
            Session::remove('2fa_pending_user_id');
            Session::remove('2fa_remember');
            Session::remove('2fa_fail_count');
            $this->revokeAndClearAuthCookies();
            if ($this->isAjax()) {
                $this->json(['success' => true, 'message' => __('auth.logout_success')]);
                return;
            }
            $this->redirect(url('/login'));
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$this->validateCsrf()) return;
        } else {
            // GET /logout displays secure confirmation to avoid forced logout attacks
            $this->view('auth.logout-confirm', ['pageTitle' => 'Sign Out Confirmation'], 'auth');
            return;
        }

        // Revoke Remember-Me database token and expire auth cookies
        $userId = Session::userId();
        if ($userId) {
            try {
                $userModel = new User();
                $userModel->update($userId, ['remember_token' => null]);
            } catch (Throwable $e) {
                error_log("AuthController: Failed to revoke remember token for user {$userId}: " . $e->getMessage());
            }
        }
        $this->revokeAndClearAuthCookies();

        logActivity('logout', "User logged out");
        Session::logout();
        // Re-start session for flash message
        Session::start();
        
        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => __('auth.logout_success')]);
            return;
        }

        $this->flash('success', __('auth.logout_success'));
        $this->redirect(url('/login'));
    }


    public function showAdminLogin(): void {
        if (Session::isLoggedIn()) { $this->redirect(url('/dashboard')); return; }
        Session::set('login_page_loaded_at', time());
        $adminLoginPath = getSetting('admin_login_path', 'admin-login');
        
        $this->view('auth.admin-login', [
            'pageTitle'       => 'Secure Admin Login',
            'pageDescription' => 'Secure administrator login portal. Authorized personnel only.',
            'adminLoginPath'  => $adminLoginPath
        ], 'auth');
    }


    public function adminLogin(): void {
        if (!$this->validateCsrf()) return;
        if (!RateLimiter::acquireConcurrencySlot('auth', 6)) {
            RateLimiter::respond503(3, 'Authentication service is temporarily busy. Please retry shortly.');
            return;
        }
        
        $adminLoginPath = getSetting('admin_login_path', 'admin-login');
        
        // 1. Honeypot & Minimum Form-Fill Time Check
        $botCheck = CaptchaService::checkBotTraps('admin_login', 2);
        if (!$botCheck['success']) {
            \App\Services\AuditService::logFailedLogin((string)($this->input('identifier') ?? ''), 'admin_' . ($botCheck['reason'] ?? 'bot_trap'), null, ['ip' => RateLimiter::getClientIp()]);
            $this->flashAuthValidationError('form', $botCheck['error']);
            $this->redirect(url('/' . $adminLoginPath));
            return;
        }
        
        // 2. Anti-bot CAPTCHA verification BEFORE any DB lookup or password verification (fail-closed when active, or in production / emergency mode)
        $captchaToken = CaptchaService::extractTokenFromRequest();
        $verifyResult = CaptchaService::verify($captchaToken);
        if (!$verifyResult['success']) {
            \App\Services\AuditService::logFailedLogin((string)($this->input('identifier') ?? ''), 'admin_captcha_failed', null, ['ip' => RateLimiter::getClientIp()]);
            $this->flashAuthValidationError('captcha', $verifyResult['error'] ?? 'Anti-bot security verification failed.');
            $this->redirect(url('/' . $adminLoginPath));
            return;
        }
        
        $rawIdentifier = (string)($this->input('identifier') ?? '');
        $identifier = trim($rawIdentifier);
        if (str_contains($identifier, '@')) {
            $identifier = strtolower($identifier);
        } else {
            $digits = preg_replace('/\D/', '', $identifier);
            if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
                $digits = substr($digits, 2);
            }
            if (strlen($digits) === 10) {
                $identifier = $digits;
            }
        }
        $password = (string)($_POST['password'] ?? '');
        
        $validator = Validator::make($_POST)
            ->required('identifier', 'Email or Mobile is required')
            ->required('password', 'Password is required');
        
        if ($validator->fails()) {
            $validator->flashErrors();
            $this->flash('error', $validator->allErrors()[0]);
            $this->redirect(url('/' . $adminLoginPath));
            return;
        }
        
        // 3. Enforce DB lockout & rate limits (Admin gets strict same checks)
        $ip = RateLimiter::getClientIp();
        $loginAttempt = new LoginAttempt();
        $lockoutMins = $loginAttempt->getLockoutMinutes();
        $lockoutSecs = $lockoutMins * 60;
        $userRateKey = "admin_login_user_" . md5($identifier);
        $ipRateKey = "admin_login_ip_" . md5($ip);
        $maxUserTries = CaptchaService::isActive() ? 10 : ($loginAttempt->getMaxAttempts() + 1);
        $maxIpTries = CaptchaService::isActive() ? 15 : 10;

        if ($loginAttempt->isLocked($identifier)) {
            \App\Services\AuditService::logFailedLogin($identifier, 'admin_account_locked', null, ['ip' => $ip]);
            $this->flashAuthValidationError('identifier', 'Invalid email or password, or account temporarily locked due to too many failed attempts. Please try again after ' . $lockoutMins . ' minutes.');
            $this->redirect(url('/' . $adminLoginPath));
            return;
        }

        if (!RateLimiter::check($userRateKey, $maxUserTries, $lockoutSecs) || !RateLimiter::check($ipRateKey, $maxIpTries, $lockoutSecs)) {
            \App\Services\AuditService::logFailedLogin($identifier, 'admin_rate_limited', null, ['ip' => $ip]);
            $this->render429("Too many failed admin login attempts. Please wait {$lockoutMins} minutes before trying again.", ['retry_in' => $lockoutSecs, 'limit' => $maxUserTries]);
            return;
        }
        
        $userModel = new User();
        $user = $userModel->findByEmailOrMobile($identifier);

        if (!$user) {
            User::verifyDummyPassword($password);
            $loginAttempt->recordAttempt($identifier);
            \App\Services\AuditService::logFailedLogin($identifier, 'admin_user_not_found', null);
            $this->flashAuthValidationError('identifier', 'Invalid email or password, or account temporarily locked. Please check your credentials or try again later.');
            $this->redirect(url('/' . $adminLoginPath));
            return;
        }
        if (!$userModel->verifyPassword($password, $user['password_hash'])) {
            $loginAttempt->recordAttempt($identifier);
            \App\Services\AuditService::logFailedLogin($identifier, 'admin_invalid_password', (int)$user['id']);
            $this->flashAuthValidationError('password', 'Invalid email or password, or account temporarily locked. Please check your credentials or try again later.');
            $this->redirect(url('/' . $adminLoginPath));
            return;
        }

        // Automatic password rehash on admin login
        if (User::needsRehash($user['password_hash'])) {
            $newHash = User::hashPassword($password);
            $userModel->update($user['id'], ['password_hash' => $newHash]);
            $user['password_hash'] = $newHash;
            logActivity('admin_password_rehash', "Admin password hash upgraded to latest algorithm for admin #{$user['id']}");
        }
        
        // Verify role is admin
        if ($user['role'] !== ROLE_ADMIN) {
            logActivity('non_admin_login_attempt', "Non-admin user tried to access secure portal: {$identifier}");
            $this->flash('error', 'Access Denied: This portal is reserved for administrators only.');
            $this->redirect(url('/login')); // Send them back to the general login page
            return;
        }
        
        // Enforce account status checks for administrators
        if (in_array($user['status'], ['suspended', 'banned'])) {
            $this->flash('error', 'This admin account has been suspended or banned.');
            $this->redirect(url('/' . $adminLoginPath));
            return;
        }
        if ($user['status'] === 'deleted') {
            $this->flash('error', 'This admin account has been deleted and can no longer be accessed.');
            $this->redirect(url('/' . $adminLoginPath));
            return;
        }
        if ($user['status'] === 'pending') {
            $this->flash('error', 'Admin account verification is pending.');
            $this->redirect(url('/' . $adminLoginPath));
            return;
        }

        // Mandatory 2FA gate for all Admin logins (never bypass on first login)
        if ($this->enforceAdmin2FAGate($user)) {
            return;
        }

        // Dynamic Login OTP Requirement for Admins
        $loginOtpRequired = getSetting('login_otp_required', '0');
        if (in_array($loginOtpRequired, ['1', 'admin_only', 'all', 'all_users', 'yes'], true)) {
            $this->initiateLoginOtp($user, false, true);
            return;
        }

        // Success — log in admin
        $loginAttempt->clearAttempts($identifier);
        RateLimiter::clear($userRateKey);
        RateLimiter::clear($ipRateKey);
        Session::login($user);
        $userModel->updateLastLogin($user['id']);
        logActivity('admin_login_success', "Admin logged in successfully", 'user', $user['id']);
        
        $this->flash('success', 'Welcome Back, Admin ' . $user['full_name'] . '!');
        $this->redirect(url('/admin/dashboard'));
    }


    public function getCaptchaChallenge(): void {
        $this->json([
            'success' => false,
            'error'   => 'Self-signed challenge endpoint is deprecated. Use real Google reCAPTCHA v2 or Cloudflare Turnstile.',
        ], 410);
    }


    public function verifyCaptcha(): void {
        $this->json([
            'success' => false,
            'error'   => 'Client verification endpoint is deprecated. Tokens are verified fail-closed on server submit.',
        ], 410);
    }

    /**
     * Initiate Dynamic Login OTP verification flow
     */
    protected function initiateLoginOtp(array $user, bool $remember = false, bool $isAdmin = false): void {
        $otpModel = new OTP();
        $code = $otpModel->generateOTP($user['email'], 'login', $user['id']);

        $otpMins = function_exists('getOtpExpiryMinutes') ? getOtpExpiryMinutes() : OTP_EXPIRY_MINUTES;

        // Dispatch via Mailer (Gmail/Hostinger SMTP)
        $mailSent = false;
        try {
            $mailSent = Mailer::sendOTP($user['email'], $code, $user['full_name'], $otpMins);
        } catch (\Throwable $e) {
            error_log("[Auth] Login OTP Email error: " . $e->getMessage());
        }

        // Dispatch via SMS Gateway (Fast2SMS / Twilio)
        if (!empty($user['mobile'])) {
            try {
                SmsService::sendOTP($user['mobile'], $code, 'login verification');
            } catch (\Throwable $e) {
                error_log("[Auth] Login OTP SMS error: " . $e->getMessage());
            }
        }

        if (defined('APP_DEBUG') && APP_DEBUG === true) {
            Session::set('dev_login_otp', $code);
        }

        Session::set('login_otp_pending_user_id', $user['id']);
        Session::set('login_otp_remember', $remember);
        Session::set('login_otp_is_admin', $isAdmin);

        $this->flashSmtpDeliveryWarningIfFailed($mailSent);
        $this->flash('info', 'A 6-digit login verification code has been dispatched to your registered Gmail and phone number.');
        $this->redirect(url('/login/otp'));
    }

    /**
     * Display Login OTP verification screen
     */
    public function showLoginOtp(): void {
        $userId = Session::get('login_otp_pending_user_id');
        if (empty($userId)) {
            $this->redirect(url('/login'));
            return;
        }

        $userModel = new User();
        $user = $userModel->find($userId);
        if (!$user) {
            Session::remove('login_otp_pending_user_id');
            $this->redirect(url('/login'));
            return;
        }

        // Mask email and mobile for security display
        $email = $user['email'];
        $parts = explode('@', $email);
        $namePart = $parts[0];
        $maskedEmail = (strlen($namePart) > 2) 
            ? substr($namePart, 0, 2) . str_repeat('*', strlen($namePart) - 2) . '@' . ($parts[1] ?? '')
            : $email;

        $maskedMobile = '';
        if (!empty($user['mobile'])) {
            $rawDigits = preg_replace('/\D/', '', $user['mobile']);
            $maskedMobile = (strlen($rawDigits) >= 10)
                ? '+91 ' . substr($rawDigits, -10, 2) . '******' . substr($rawDigits, -2)
                : $user['mobile'];
        }

        $this->view('auth.login-otp', [
            'pageTitle'    => 'Login Verification - Enter OTP',
            'maskedEmail'  => $maskedEmail,
            'maskedMobile' => $maskedMobile,
            'user'         => $user,
            'isAdmin'      => Session::get('login_otp_is_admin', false),
            'devOtp'       => (defined('APP_DEBUG') && APP_DEBUG === true) ? Session::get('dev_login_otp') : null
        ], 'auth');
    }

    /**
     * Verify Login OTP code and complete login
     */
    public function verifyLoginOtp(): void {
        if (!$this->validateCsrf()) return;

        $userId = Session::get('login_otp_pending_user_id');
        if (empty($userId)) {
            $this->flash('error', 'Login session expired. Please log in again.');
            $this->redirect(url('/login'));
            return;
        }

        $ip = RateLimiter::getClientIp();
        if (!RateLimiter::checkOtp('verify_login', (string)$userId, 5, 300, 15, 300)) {
            logActivity('login_otp_rate_limited', "Login OTP verification rate limit exceeded for user {$userId} from IP {$ip}", 'security', $userId);
            $this->render429('Too many invalid verification code attempts. Please wait 5 minutes before trying again.', ['retry_in' => 300, 'limit' => 5]);
            return;
        }
        $verifyCaptcha = CaptchaService::verify(CaptchaService::extractTokenFromRequest());
        if (!$verifyCaptcha['success']) {
            $this->flash('error', $verifyCaptcha['error'] ?? 'Security verification failed. Please complete the CAPTCHA.');
            $this->redirect(url('/login/otp'));
            return;
        }

        $code = trim((string)($this->input('otp') ?? $this->input('code') ?? ''));
        if (empty($code) || strlen($code) !== 6 || !ctype_digit($code)) {
            $this->flash('error', 'Please enter a valid 6-digit numeric verification code.');
            $this->redirect(url('/login/otp'));
            return;
        }

        $userModel = new User();
        $user = $userModel->find($userId);
        if (!$user) {
            Session::remove('login_otp_pending_user_id');
            $this->redirect(url('/login'));
            return;
        }

        $otpModel = new OTP();
        $isValid = $otpModel->verifyOTP($user['email'], $code, 'login');
        if (!$isValid && !empty($user['mobile'])) {
            $isValid = $otpModel->verifyOTP($user['mobile'], $code, 'login');
        }

        if (!$isValid) {
            $reason = $otpModel->getLastFailureReason();
            $msg = ($reason === 'expired') 
                ? 'Verification code has expired. Please click "Resend Code" below.' 
                : 'Invalid verification code. Please check your Gmail or SMS and try again.';
            $this->flash('error', $msg);
            $this->redirect(url('/login/otp'));
            return;
        }

        // Verification successful - clear verification rate limits
        RateLimiter::clearOtp('verify_login', (string)$userId);
        $remember = Session::get('login_otp_remember', false);
        $isAdmin = Session::get('login_otp_is_admin', false);
        Session::remove('login_otp_pending_user_id');
        Session::remove('login_otp_remember');
        Session::remove('login_otp_is_admin');
        Session::remove('dev_login_otp');

        if ($remember) {
            $rawToken = bin2hex(random_bytes(32));
            $hashedToken = hash('sha256', $rawToken);
            $remDays = function_exists('getRememberMeDays') ? getRememberMeDays() : (defined('REMEMBER_ME_DAYS') ? (int)REMEMBER_ME_DAYS : 30);
            $expiresAt = time() + (86400 * $remDays);
            $userModel->update($user['id'], ['remember_token' => $hashedToken]);
            if (!headers_sent()) {
                setcookie('nexhire_remember', $user['id'] . ':' . $rawToken . ':' . $expiresAt, [
                    'expires'  => $expiresAt,
                    'path'     => '/',
                    'domain'   => '',
                    'secure'   => (function_exists('isHttps') ? isHttps() : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')),
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]);
            }
        }

        if ($user['role'] === ROLE_ADMIN && (empty($user['two_factor_enabled']) || empty($user['two_factor_secret']))) {
            $this->beginMandatoryAdmin2FASetup($user);
            return;
        }

        Session::login($user);
        $userModel->updateLastLogin($user['id']);
        logActivity('login_otp_verified', "User authenticated via dynamic OTP verification", 'user', $user['id']);

        $this->flash('success', __('auth.login_success', ['name' => $user['full_name']]));
        if ($this->acceptPendingTeamInviteIfApplicable($user)) {
            $this->redirect(url('/recruiter/team'));
            return;
        }

        $this->redirect($this->resolvePostLoginRedirect($user));
    }

    /**
     * Resend fresh Login OTP to user's registered Gmail and Phone
     */
    public function resendLoginOtp(): void {
        if (!$this->validateCsrf()) return;

        $userId = Session::get('login_otp_pending_user_id');
        if (empty($userId)) {
            $this->flash('error', 'Login session expired. Please log in again.');
            $this->redirect(url('/login'));
            return;
        }

        $ip = RateLimiter::getClientIp();
        if (!RateLimiter::checkOtp('resend_login', (string)$userId, 5, 3600, 10, 3600)) {
            $this->render429('Maximum verification code resend attempts reached. Please wait before trying again.', ['retry_in' => 3600, 'limit' => 5]);
            return;
        }
        $verifyCaptcha = CaptchaService::verify(CaptchaService::extractTokenFromRequest());
        if (!$verifyCaptcha['success']) {
            $this->flash('error', $verifyCaptcha['error'] ?? 'Security verification failed. Please complete the CAPTCHA.');
            $this->redirect(url('/login/otp'));
            return;
        }

        $userModel = new User();
        $user = $userModel->find($userId);
        if (!$user) {
            Session::remove('login_otp_pending_user_id');
            $this->redirect(url('/login'));
            return;
        }

        $otpModel = new OTP();
        if (!$otpModel->canResend($user['email'], 'login')) {
            $this->flash('warning', 'Please wait 60 seconds before requesting a fresh code.');
            $this->redirect(url('/login/otp'));
            return;
        }

        $code = $otpModel->generateOTP($user['email'], 'login', $user['id']);
        $otpMins = function_exists('getOtpExpiryMinutes') ? getOtpExpiryMinutes() : OTP_EXPIRY_MINUTES;
        $mailSent = false;
        try {
            $mailSent = Mailer::sendOTP($user['email'], $code, $user['full_name'], $otpMins);
        } catch (\Throwable $e) {
            error_log("[Auth] Resend Login OTP Email error: " . $e->getMessage());
        }

        if (!empty($user['mobile'])) {
            try {
                SmsService::sendOTP($user['mobile'], $code, 'login verification');
            } catch (\Throwable $e) {
                error_log("[Auth] Resend Login OTP SMS error: " . $e->getMessage());
            }
        }

        if (defined('APP_DEBUG') && APP_DEBUG === true) {
            Session::set('dev_login_otp', $code);
        }

        $this->flashSmtpDeliveryWarningIfFailed($mailSent);
        $this->flash('success', 'A fresh 6-digit verification code has been dispatched to your Gmail and phone number.');
        $this->redirect(url('/login/otp'));
    }

    /**
     * Complete any queued Company Team Seat invitation stored before login/OTP/2FA.
     */
    private function acceptPendingTeamInviteIfApplicable(array $user): bool {
        $pendingTeamTok = trim((string)Session::get('pending_team_invite', ''));
        if ($pendingTeamTok === '') {
            return false;
        }
        Session::remove('pending_team_invite');

        if (($user['role'] ?? '') !== ROLE_RECRUITER) {
            $this->flash('warning', 'Team seat invitations can only be accepted by Recruiter accounts.');
            return false;
        }
        if (!class_exists('TeamAccessService')) {
            return false;
        }

        $res = TeamAccessService::acceptInviteByToken($pendingTeamTok, (int)($user['id'] ?? 0));
        if (!empty($res['success'])) {
            $companyName = $res['company_name'] ?? 'your company';
            $roleLabel = TeamAccessService::getRoleLabel((string)($res['team_role'] ?? 'member'));
            $this->flash('success', "Welcome to {$companyName}! Your team seat ({$roleLabel}) is now active.");
            return true;
        }

        if (!empty($res['error'])) {
            $this->flash('warning', (string)$res['error']);
        }
        return false;
    }

}
