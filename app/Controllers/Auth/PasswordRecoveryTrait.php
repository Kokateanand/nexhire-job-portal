<?php
/**
 * NexHire - Password Recovery & OTP Verification Trait
 * Handles forgot password, reset password, email OTP verification, and resend.
 */
trait PasswordRecoveryTrait {

    public function showVerifyOtp(): void {
        $email = Session::get('verify_email');
        $otpType = Session::get('otp_type', 'registration');
        if (!$email) {
            $fallback = ($otpType === 'password_reset') ? url('/forgot-password') : url('/login');
            $this->redirect($fallback);
            return;
        }
        $this->view('auth.otp-verify', [
            'pageTitle' => __('auth.otp_title'),
            'email'     => $email,
        ], 'auth');
    }


    public function verifyOtp(): void {
        if (!$this->validateCsrf()) return;
        if (!RateLimiter::acquireConcurrencySlot('auth', 8)) {
            RateLimiter::respond503(3, 'Verification service is temporarily busy. Please retry.');
            return;
        }

        $email = strtolower(trim((string)Session::get('verify_email')));
        $userId = (int)Session::get('verify_user_id');
        $otpType = Session::get('otp_type', 'registration');
        $ip = RateLimiter::getClientIp();

        if (!RateLimiter::checkOtp('verify_' . $otpType, $email ?: $ip, 10, 60, 25, 60)) {
            $this->render429('Too many verification attempts. Please wait a minute.', ['retry_in' => 60, 'limit' => 10]);
            return;
        }

        // Fail-closed CAPTCHA in production / Emergency Mode / when active
        $verifyCaptcha = CaptchaService::verify(CaptchaService::extractTokenFromRequest());
        if (!$verifyCaptcha['success']) {
            $this->flash('error', $verifyCaptcha['error'] ?? 'Security verification failed. Please complete the CAPTCHA.');
            $this->redirect(url('/verify-otp'));
            return;
        }
        
        if (!$email) {
            $fallback = ($otpType === 'password_reset') ? url('/forgot-password') : url('/login');
            $this->flash('error', 'Verification session has expired. Please log in to receive a new code.');
            $this->redirect($fallback);
            return;
        }

        $userModel = new User();
        $user = $userId ? $userModel->findById($userId) : $userModel->findByEmail($email);
        if ($user && empty($userId)) {
            $userId = (int)$user['id'];
        }

        // Repeated verification guard: if user is already activated, repeated verification is harmless
        if ($user && $user['status'] === 'active' && $otpType === 'registration') {
            Session::remove('verify_email');
            Session::remove('verify_user_id');
            Session::remove('otp_type');
            Session::remove('dev_otp');
            if (!Session::isLoggedIn()) {
                Session::login($user);
            }
            $this->flash('success', 'Your account is already activated.');
            $redirectUrl = ($user['role'] === 'jobseeker') ? url('/seeker/dashboard') : url('/recruiter/dashboard');
            $this->redirect($redirectUrl);
            return;
        }
        
        $otp = $this->input('otp');
        if (empty($otp)) {
            // Combine individual OTP inputs
            $otp = '';
            for ($i = 1; $i <= OTP_LENGTH; $i++) {
                $otp .= $this->input("otp_{$i}", '');
            }
        }
        
        $otpModel = new OTP();
        if (!$otpModel->verifyOTP($email, $otp, $otpType)) {
            $reason = $otpModel->getLastFailureReason();
            if ($reason === 'expired') {
                $this->flash('error', __('auth.otp_expired'));
            } elseif ($reason === 'max_attempts') {
                $this->flash('error', 'Too many invalid attempts. This OTP has expired. Please request a new code.');
            } elseif ($reason === 'already_used') {
                $this->flash('error', 'This verification code has already been used. Please request a new code.');
            } else {
                $this->flash('error', __('auth.otp_invalid'));
            }
            $this->redirect(url('/verify-otp'));
            return;
        }
        
        if ($otpType === 'registration') {
            // Mark ONLY email verified (never falsely mark mobile_verified=1 on email-only OTP)
            $eval = $userModel->verifyEmail($userId);
            $user = $eval['user'] ?? $userModel->findById($userId);

            if (empty($eval['fully_verified'])) {
                // Mobile OTP is still pending: keep verification session alive and route to dual-channel /verify-account
                Session::set('verify_email', $user['email'] ?? $email);
                if (!empty($user['mobile']) && empty(Session::get('verify_mobile'))) {
                    Session::set('verify_mobile', $user['mobile']);
                }
                Session::set('verify_user_id', $userId);
                Session::set('otp_type', 'registration');
                Session::remove('dev_otp');

                logActivity('email_verified', 'Email verified; awaiting mobile OTP verification', 'user', $userId);
                $this->flash('success', 'Email verified! Please complete mobile verification to finish activating your account.');
                $this->redirect(url('/verify-account'));
                return;
            }

            // Both email & mobile are verified: auto-login
            if ($user) {
                Session::login($user);

                // Send welcome email
                Mailer::sendTemplate('welcome', $user['email'], $user['full_name'], [
                    'user_name' => $user['full_name'],
                ]);
            }

            // Cleanup
            Session::remove('verify_email');
            Session::remove('verify_mobile');
            Session::remove('verify_user_id');
            Session::remove('dev_otp');
            Session::remove('dev_email_otp');
            Session::remove('dev_mobile_otp');
            Session::remove('otp_type');

            logActivity('account_activated', "Account verified (status: " . ($user['status'] ?? 'unknown') . ")", 'user', $userId);
            try {
                if (class_exists('CacheInvalidator')) {
                    CacheInvalidator::onUserMutated((int)$userId);
                }
                if ($user && class_exists('Notification')) {
                    $notifModel = new Notification();
                    $dashPath = ($user['role'] === 'recruiter') ? url('/recruiter/dashboard') : url('/seeker/dashboard');
                    $notifModel->send(
                        (int)$userId,
                        'Welcome to ' . APP_NAME . '!',
                        'Your email and mobile number have been verified successfully.',
                        'system',
                        $dashPath,
                        'fa-check-circle'
                    );
                    $notifModel->sendToAdmins(
                        'Account Activated',
                        ($user['full_name'] ?? 'New user') . ' (' . ($user['role'] ?? 'user') . ') verified their account.',
                        'new_registration',
                        ($user['role'] === 'recruiter') ? url('/admin/companies') : url('/admin/users'),
                        'fa-user-check'
                    );
                    if (($user['role'] ?? '') === 'jobseeker' && class_exists('SeekerPreferenceService')) {
                        SeekerPreferenceService::sendInitialActivationMatchNotification(null, (int)$userId);
                    }
                }
            } catch (\Throwable $e) {
                error_log('OTP activation notification error: ' . $e->getMessage());
            }
            if ($user && $user['role'] === 'jobseeker') {
                $siteName = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;
                $this->flash('success', 'Account activated! Welcome to ' . $siteName . '.');
                $this->redirect(url('/seeker/dashboard'));
            } elseif ($user && $user['role'] === 'recruiter') {
                // Pre-verify company profile association
                (new Company())->getByRecruiterId($userId);
                if (($user['status'] ?? '') === 'pending_verification') {
                    $this->flash('warning', 'Email and mobile verified! Complete employer KYC verification to unlock job publishing.');
                    $this->redirect(url('/recruiter/approval'));
                } else {
                    $this->flash('success', 'Account activated! Welcome to your employer portal. Your company profile is ready.');
                    $this->redirect(url('/recruiter/dashboard'));
                }
            } else {
                $this->flash('success', __('auth.account_activated'));
                $this->redirect(url('/dashboard'));
            }
        } elseif ($otpType === 'password_reset') {
            Session::set('reset_verified', true);
            $this->flash('success', 'Email verified successfully! You can now choose a new password.');
            $this->redirect(url('/reset-password'));
        }
    }


    public function resendOtp(): void {
        if (!$this->validateCsrf()) return;
        if (!RateLimiter::acquireConcurrencySlot('auth', 8)) {
            RateLimiter::respond503(3, 'Verification service is temporarily busy. Please retry.');
            return;
        }

        $email = strtolower(trim((string)Session::get('verify_email')));
        $userId = (int)Session::get('verify_user_id');
        $type = Session::get('otp_type', 'registration');
        $ip = RateLimiter::getClientIp();

        if (!RateLimiter::checkOtp('resend_' . $type, $email ?: $ip, 5, 300, 10, 300)) {
            $this->render429('Too many OTP requests. Please wait a few minutes.', ['retry_in' => 300, 'limit' => 5]);
            return;
        }

        // Fail-closed CAPTCHA in production / Emergency Mode / when active
        $verifyCaptcha = CaptchaService::verify(CaptchaService::extractTokenFromRequest());
        if (!$verifyCaptcha['success']) {
            $this->flash('error', $verifyCaptcha['error'] ?? 'Security verification failed. Please complete the CAPTCHA.');
            $this->redirect(url('/verify-otp'));
            return;
        }
        
        if (!$email) {
            $fallback = ($type === 'password_reset') ? url('/forgot-password') : url('/login');
            $this->redirect($fallback);
            return;
        }
        
        $otpModel = new OTP();
        if (!$otpModel->canResend($email, $type)) {
            $this->flash('warning', 'Please wait 60 seconds before requesting a new OTP.');
            $this->redirect(url('/verify-otp'));
            return;
        }

        // Unknown email defense for password_reset: do not create phantom OTP records or send emails
        if ($type === 'password_reset') {
            $userObj = $userId ? (new User())->findById($userId) : (new User())->findByEmail($email);
            if (!$userObj) {
                $this->flash('success', __('auth.otp_sent'));
                $this->redirect(url('/verify-otp'));
                return;
            }
            $userId = (int)$userObj['id'];
        }
        
        $otp = $otpModel->generateOTP($email, $type, $userId);
        
        // Find user name
        $userObj = (new User())->findById($userId);
        $name = $userObj ? $userObj['full_name'] : 'User';
        
        $otpMins = function_exists('getOtpExpiryMinutes') ? getOtpExpiryMinutes() : OTP_EXPIRY_MINUTES;
        if ($type === 'password_reset') {
            $mailSent = Mailer::sendPasswordReset($email, $otp, $name, $otpMins);
        } else {
            $mailSent = Mailer::sendOTP($email, $otp, $name, $otpMins);
        }
        
        if (defined('APP_DEBUG') && APP_DEBUG === true && (!defined('APP_ENV') || !in_array(strtolower(APP_ENV), ['production', 'prod', 'live'], true))) {
            Session::set('dev_otp', $otp);
        }
        
        $this->flashSmtpDeliveryWarningIfFailed($mailSent);
        $this->flash('success', __('auth.otp_sent'));
        $this->redirect(url('/verify-otp'));
    }


    public function showForgotPassword(): void {
        $siteName = getSetting('site_name', APP_NAME);
        $this->view('auth.forgot-password', [
            'pageTitle'       => __('auth.forgot_title'),
            'pageDescription' => 'Reset your ' . $siteName . ' password. Enter your registered email address to receive secure recovery instructions.',
        ], 'auth');
    }


    public function forgotPassword(): void {
        if (!$this->validateCsrf()) return;
        
        $rawEmail = (string)$this->input('email');
        $email = strtolower(trim($rawEmail));
        $_POST['email'] = $email;

        $ip = RateLimiter::getClientIp();
        $userKey = $email ? 'forgot_password_' . md5($email) : ('forgot_password_ip_' . $ip);
        if (!RateLimiter::check('forgot_password_ip_' . $ip, 10, 300) || !RateLimiter::check($userKey, 5, 300)) {
            \App\Services\AuditService::logPasswordReset('rate_limited', $email, null, ['ip' => $ip]);
            $this->render429('Too many password reset requests. Please wait a moment before trying again.', ['retry_in' => 300, 'limit' => 5]);
            return;
        }

        // Bot trap & CAPTCHA verification BEFORE DB lookup/token generation
        $botCheck = CaptchaService::checkBotTraps('forgot_password', 2);
        if (!$botCheck['success']) {
            $this->flash('error', $botCheck['error']);
            $this->redirect(url('/forgot-password'));
            return;
        }

        // Anti-Bot CAPTCHA verification
        $captchaToken = CaptchaService::extractTokenFromRequest();
        $verifyResult = CaptchaService::verify($captchaToken);
        if (!$verifyResult['success']) {
            $this->flash('error', $verifyResult['error'] ?? 'Security verification failed. Please complete the CAPTCHA.');
            $this->redirect(url('/forgot-password'));
            return;
        }
        
        $rawEmail = (string)$this->input('email');
        $email = strtolower(trim($rawEmail));
        $_POST['email'] = $email;
        $validator = Validator::make($_POST)->required('email')->email('email');
        
        if ($validator->fails()) {
            $this->flash('error', 'Please enter a valid email address.');
            $this->redirect(url('/forgot-password'));
            return;
        }
        
        $userModel = new User();
        $user = $userModel->findByEmail($email);
        
        if ($user) {
            \App\Services\AuditService::logPasswordReset('requested', $email, (int)$user['id'], ['ip' => $ip]);
            // 1. Generate 64-char (256-bit entropy) token, store SHA-256 hash in DB, 60m expiry, invalidate prior
            $resetModel = new PasswordReset();
            $rawToken = $resetModel->createToken((int)$user['id'], $email, 60);
            
            $resetLink = url('/reset-password?token=' . $rawToken . '&email=' . urlencode($email));
            
            // 2. Dispatch secure password reset link email
            Mailer::sendPasswordResetLink($email, $resetLink, $user['full_name'], 60);

            // 3. Also generate OTP fallback for unified recovery support
            $otpModel = new OTP();
            $otp = $otpModel->generateOTP($email, 'password_reset', (int)$user['id']);
            
            if (defined('APP_DEBUG') && APP_DEBUG === true && (!defined('APP_ENV') || !in_array(strtolower(APP_ENV), ['production', 'prod', 'live'], true))) {
                Session::set('dev_reset_token', $rawToken);
                Session::set('dev_reset_link', $resetLink);
                Session::set('dev_otp', $otp);
            }
            Session::set('verify_email', $email);
            Session::set('verify_user_id', $user['id']);
            Session::set('otp_type', 'password_reset');
        } else {
            // Timing-attack prevention: constant response time
            usleep(random_int(80000, 160000));
            Session::set('verify_email', $email);
            Session::set('verify_user_id', 0);
            Session::set('otp_type', 'password_reset');
        }
        
        // Anti-enumeration: Always show identical neutral message and redirect to /verify-otp
        $this->flash('success', 'If an account exists with that email address, a password reset link and OTP have been sent. The link expires in 60 minutes.');
        $this->redirect(url('/verify-otp'));
    }


    public function showResetPassword(): void {
        $token = (string)$this->input('token');
        $siteName = getSetting('site_name', APP_NAME);

        // Path A: Direct reset token URL (?token=...)
        if (!empty($token)) {
            $resetModel = new PasswordReset();
            $record = $resetModel->verifyToken($token);

            if (!$record) {
                $status = $resetModel->getTokenStatus($token);
                \App\Services\AuditService::logPasswordReset('token_invalid', (string)$this->input('email', ''), null, ['status' => $status]);
                if ($status === 'expired') {
                    $this->flash('error', 'This password reset link has expired. Please request a new one.');
                } elseif ($status === 'already_used') {
                    $this->flash('error', 'This password reset link has already been used. Please request a new one.');
                } else {
                    $this->flash('error', 'This password reset link is invalid or has expired. Please request a new one.');
                }
                $this->redirect(url('/forgot-password'));
                return;
            }

            \App\Services\AuditService::logPasswordReset('token_verified', $record['email'] ?? '', (int)$record['user_id']);

            $this->view('auth.reset-password', [
                'pageTitle'       => __('auth.reset_title'),
                'pageDescription' => 'Create a strong, secure new password for your ' . $siteName . ' account to restore access.',
                'token'           => $token,
                'email'           => $record['email'] ?? $this->input('email', ''),
            ], 'auth');
            return;
        }

        // Path B: Fallback for OTP-verified session
        if (!Session::get('reset_verified')) {
            $this->redirect(url('/forgot-password'));
            return;
        }

        $this->view('auth.reset-password', [
            'pageTitle'       => __('auth.reset_title'),
            'pageDescription' => 'Create a strong, secure new password for your ' . $siteName . ' account to restore access.',
            'token'           => '',
            'email'           => Session::get('verify_email', ''),
        ], 'auth');
    }


    public function resetPassword(): void {
        if (!$this->validateCsrf()) return;

        $ip = RateLimiter::getClientIp();
        if (!RateLimiter::check('reset_password_' . $ip, 10, 300)) {
            $this->render429('Too many password reset attempts. Please wait a few minutes.', ['retry_in' => 300, 'limit' => 10]);
            return;
        }

        $token = (string)$this->input('token');
        $userId = null;
        $resetRecord = null;
        $resetModel = new PasswordReset();

        // 1. Verify token or session authorization
        if (!empty($token)) {
            $resetRecord = $resetModel->verifyToken($token);
            if (!$resetRecord) {
                $status = $resetModel->getTokenStatus($token);
                \App\Services\AuditService::logPasswordReset('token_invalid', '', null, ['status' => $status]);
                if ($status === 'expired') {
                    $this->flash('error', 'This password reset link has expired. Please request a new one.');
                } elseif ($status === 'already_used') {
                    $this->flash('error', 'This password reset link has already been used. Please request a new one.');
                } else {
                    $this->flash('error', 'This password reset link is invalid or has expired. Please request a new one.');
                }
                $this->redirect(url('/forgot-password'));
                return;
            }
            $userId = (int)$resetRecord['user_id'];
        } else {
            if (!Session::get('reset_verified')) {
                $this->redirect(url('/forgot-password'));
                return;
            }
            $userId = (int)Session::get('verify_user_id');
        }

        if (empty($userId)) {
            $this->flash('error', 'Invalid password reset request. Please start the process again.');
            $this->redirect(url('/forgot-password'));
            return;
        }
        
        $validator = Validator::make($_POST)
            ->required('password', __('auth.new_password'))
            ->password('password')
            ->required('confirm_password')
            ->matches('password', 'confirm_password', __('auth.confirm_password'));
        
        if ($validator->fails()) {
            $validator->flashErrors();
            $this->flash('error', $validator->allErrors()[0]);
            $redirectTarget = !empty($token) ? url('/reset-password?token=' . urlencode($token)) : url('/reset-password');
            $this->redirect($redirectTarget);
            return;
        }
        
        $userModel = new User();
        $db = getDB();
        $startedTx = false;
        if (!$db->inTransaction()) {
            $db->beginTransaction();
            $startedTx = true;
        }
        try {
            // 1. Atomically claim reset token first so concurrent replays cannot double-reset
            if (!empty($token) && !$resetModel->consumeToken($token, $userId)) {
                if ($startedTx && nhInTransaction($db)) {
                    $db->rollBack();
                }
                $this->flash('error', 'This password reset link has already been used or expired. Please request a new one.');
                $this->redirect(url('/forgot-password'));
                return;
            }

            // 2. Update password with Argon2id/Bcrypt cost 12, nullify remember_token, increment session_version
            $rawNewPassword = (string)($_POST['password'] ?? '');
            $userModel->changePassword($userId, $rawNewPassword);
            $userModel->update($userId, ['remember_token' => null]);

            // A01-BUG-03: Invalidate all remaining unused password_resets tokens & reset OTPs for this user
            $db->prepare("UPDATE password_resets SET is_used = 1 WHERE user_id = ? AND is_used = 0")->execute([$userId]);
            $db->prepare("UPDATE otp_codes SET is_used = 1 WHERE user_id = ? AND type = 'password_reset' AND is_used = 0")->execute([$userId]);

            // Clear any active brute-force lockouts so the user can sign in right away with their new password
            $resetUserEmail = strtolower(trim((string)($resetRecord['email'] ?? Session::get('verify_email', ''))));
            $resetUserRow = $userModel->findById($userId);
            $loginAttemptModel = new LoginAttempt();
            if ($resetUserEmail !== '') {
                $loginAttemptModel->clearAttempts($resetUserEmail);
                RateLimiter::clearLogin($resetUserEmail);
            }
            if (!empty($resetUserRow['mobile'])) {
                $loginAttemptModel->clearAttempts((string)$resetUserRow['mobile']);
                RateLimiter::clearLogin((string)$resetUserRow['mobile']);
            }

            if ($startedTx && nhInTransaction($db)) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($startedTx && nhInTransaction($db)) {
                $db->rollBack();
            }
            error_log('[PasswordRecoveryTrait::resetPassword] failed: ' . $e->getMessage());
            $this->flash('error', 'Unable to update your password right now. Please try again.');
            $this->redirect(url('/forgot-password'));
            return;
        }
        
        // 4. Cleanup session reset tokens
        Session::remove('verify_email');
        Session::remove('verify_user_id');
        Session::remove('reset_verified');
        Session::remove('otp_type');
        Session::remove('dev_reset_token');
        Session::remove('dev_reset_link');
        Session::remove('dev_otp');
        
        // 5. Regenerate session ID and purge existing session state
        Session::regenerate(true);
        
        \App\Services\AuditService::logPasswordReset('completed', $resetRecord['email'] ?? (string)Session::get('verify_email', ''), $userId);
        $this->flash('success', __('auth.password_changed'));
        $this->redirect(url('/login'));
    }


}
