<?php
/**
 * Shared Notification Preferences Update Trait.
 * Unifies notification preference updates across Recruiter and Job Seeker controllers.
 */
trait SharedAccountNotificationsTrait {

    /**
     * Role-specific persistence handler for notification preferences.
     *
     * @return array{persisted: bool, preferences?: array<string, mixed>, prefsJson?: string, success_msg?: string, error_msg?: string, redirect: string, log_action?: string}
     */
    abstract protected function persistNotificationPreferences(): array;

    abstract protected function getNotificationsRole(): string;

    public function updateNotifications(): void {
        $this->requireRole($this->getNotificationsRole());
        if (!$this->validateCsrf()) return;

        $result = $this->persistNotificationPreferences();
        $redirectUrl = url((string)($result['redirect'] ?? '/dashboard'));

        if (!empty($result['persisted'])) {
            if (!empty($result['log_action'])) {
                logActivity(
                    (string)$result['log_action'],
                    'Updated notification preferences: ' . (string)($result['prefsJson'] ?? ''),
                    'user',
                    (int) Session::userId()
                );
            }
            $msg = (string)($result['success_msg'] ?? 'Notification preferences saved successfully!');
            if ($this->isAjax() && isset($result['preferences'])) {
                $this->json(['success' => true, 'message' => $msg, 'preferences' => $result['preferences']]);
                return;
            }
            $this->flash('success', $msg);
        } else {
            $err = (string)($result['error_msg'] ?? 'Unable to save notification preferences. Please try again.');
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $err], 500);
                return;
            }
            $this->flash('error', $err);
        }

        $this->redirect($redirectUrl);
    }
}
