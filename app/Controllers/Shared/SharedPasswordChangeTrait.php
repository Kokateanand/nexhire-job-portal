<?php
/**
 * Shared Password Change & OTP Dispatch Actions Trait.
 * Eliminates repeated sendPasswordOtp / changePassword logic across Admin, Recruiter, and Job Seeker controllers.
 */

require_once dirname(__DIR__, 2) . '/Services/AccountSecurityService.php';

trait SharedPasswordChangeTrait {

    /**
     * Role-specific policy for password change & OTP dispatch.
     *
     * @return array<string, mixed>
     */
    abstract protected function getPasswordChangePolicy(): array;

    public function sendPasswordOtp(): void {
        $policy = $this->getPasswordChangePolicy();
        $this->requireRole((string)$policy['role']);
        if (!$this->validateCsrf()) return;

        $user = $this->currentUser();
        if (!$user) {
            $userId = (int) Session::userId();
            $user = $userId > 0 ? (new User())->findById($userId) : null;
        }
        $channel = (string)$this->input('channel', 'email');

        $res = AccountSecurityService::dispatchPasswordOtp($user ?: [], $channel, [
            'rate_prefix'             => (string)($policy['otp_rate_prefix'] ?? 'pwd_otp_rate_'),
            'sms_purpose'             => (string)($policy['sms_purpose'] ?? 'Password Change'),
            'mobile_fallback'         => $policy['mobile_fallback'] ?? null,
            'otp_identifier_fallback' => (string)($policy['otp_identifier_fallback'] ?? ''),
            'email_fail_msg'          => (string)($policy['email_fail_msg'] ?? 'Email delivery failed. Please check your internet connection.'),
        ]);

        $this->json($res['payload'], (int)$res['http']);
    }

    public function changePassword(): void {
        $policy = $this->getPasswordChangePolicy();
        $this->requireRole((string)$policy['role']);
        if (!$this->validateCsrf()) return;

        $isAdminFlow = !empty($policy['admin_flow']);
        $isAjax = $isAdminFlow && (
            (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || $this->input('_ajax') == '1'
        );
        $redirectUrl = url((string)$policy['redirect']);
        $user = $this->currentUser() ?: [];

        $res = AccountSecurityService::verifyAndChangePassword($user, $_POST, [
            'rate_prefix' => (string)($policy['change_rate_prefix'] ?? ''),
            'admin_flow'  => $isAdminFlow,
            'log_action'  => (string)($policy['log_action'] ?? 'password_changed'),
            'log_desc'    => (string)($policy['log_desc'] ?? 'Password changed with mandatory OTP verification'),
        ]);

        if (!empty($res['rate_limited'])) {
            $this->render429($res['error'], ['retry_in' => 300, 'limit' => 5]);
            return;
        }

        if (!$res['success']) {
            if ($isAjax) {
                $this->json(['success' => false, 'error' => $res['error']], $res['status']);
                return;
            }
            $this->flash('error', $res['error']);
            $this->redirect($redirectUrl);
            return;
        }

        $successMsg = (string)($policy['success_message'] ?? 'Password changed successfully!');
        if ($isAjax) {
            $this->json(['success' => true, 'message' => $successMsg, 'redirect' => $redirectUrl]);
            return;
        }
        $this->flash('success', $successMsg);
        $this->redirect($redirectUrl);
    }
}
