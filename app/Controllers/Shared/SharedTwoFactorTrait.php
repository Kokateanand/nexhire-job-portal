<?php
/**
 * Shared Two-Factor Authentication Controller Actions Trait.
 * Eliminates repeated enable2FA / disable2FA logic across Admin, Recruiter, and Job Seeker controllers.
 */

require_once dirname(__DIR__, 2) . '/Services/AccountSecurityService.php';

trait SharedTwoFactorTrait {

    /**
     * Role-specific policy for 2FA actions.
     *
     * @return array<string, mixed>
     */
    abstract protected function getTwoFactorPolicy(): array;

    public function enable2FA(): void {
        $policy = $this->getTwoFactorPolicy();
        $this->requireRole((string)$policy['role']);
        if (!$this->validateCsrf()) return;

        $secret = trim($_POST['secret'] ?? '');
        $code   = trim($_POST['code'] ?? '');
        $redirectUrl = url((string)$policy['redirect']);

        $res = AccountSecurityService::enableTwoFactor((int) Session::userId(), $secret, $code, [
            'rotate_session_key' => $policy['rotate_session_key'] ?? null,
            'track_slice'        => !empty($policy['track_slice']),
            'log_action'         => (string)($policy['enable_log_action'] ?? '2fa_enabled'),
            'log_desc'           => (string)($policy['enable_log_desc'] ?? 'Enabled Two-Factor Authentication'),
            'success_message'    => (string)($policy['enable_success_msg'] ?? 'Two-Factor Authentication (2FA/TOTP) has been successfully activated on your account.'),
        ]);

        if (!$res['success']) {
            $this->flash('error', $res['error']);
            $this->redirect($redirectUrl);
            return;
        }

        $this->flash('success', $res['message']);
        $this->redirect($redirectUrl);
    }

    public function disable2FA(): void {
        $policy = $this->getTwoFactorPolicy();
        $this->requireRole((string)$policy['role']);
        if (!$this->validateCsrf()) return;

        $redirectUrl = url((string)$policy['redirect']);

        if (empty($policy['allow_disable'])) {
            logActivity('admin_2fa_disable_blocked', 'Blocked attempt to disable mandatory administrator Two-Factor Authentication', 'security', Session::userId());
            if ($this->isAjax()) {
                $this->json([
                    'success' => false,
                    'error'   => 'Two-Factor Authentication is mandatory for administrator accounts and cannot be disabled.',
                ], 403);
                return;
            }
            $this->flash('error', 'Two-Factor Authentication is mandatory for administrator accounts and cannot be disabled. Use Authenticator key rotation in My Profile if changing devices.');
            $this->redirect($redirectUrl);
            return;
        }

        $password = (string) $this->input('password', '');
        $res = AccountSecurityService::disableTwoFactor(
            (int) Session::userId(),
            $this->currentUser(),
            $password,
            (string)($policy['disable_log_action'] ?? '2fa_disabled'),
            (string)($policy['disable_log_desc'] ?? 'Disabled Two-Factor Authentication')
        );

        $this->flash($res['success'] ? 'success' : 'error', $res['success'] ? $res['message'] : $res['error']);
        $this->redirect($redirectUrl);
    }
}
