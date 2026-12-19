<?php
/**
 * Shared Profile Photo Removal Action Trait.
 * Eliminates repeated removeProfilePhoto implementations across Admin and Recruiter traits.
 */

require_once dirname(__DIR__, 2) . '/Services/AccountSecurityService.php';

trait SharedProfilePhotoTrait {

    /**
     * Role & redirect policy for avatar photo removal.
     *
     * @return array{role: string, redirect: string, require_existing?: bool}
     */
    abstract protected function getProfilePhotoPolicy(): array;

    public function removeProfilePhoto(): void {
        $policy = $this->getProfilePhotoPolicy();
        $this->requireRole((string)$policy['role']);
        if (!$this->validateCsrf()) return;

        $res = AccountSecurityService::removeAvatarPhoto((int) Session::userId());
        $redirectUrl = url((string)$policy['redirect']);

        if (!empty($policy['require_existing']) && !$res['removed']) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'No profile photo to remove.']);
                return;
            }
            $this->flash('error', 'No profile photo to remove.');
            $this->redirect($redirectUrl);
            return;
        }

        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => 'Profile photo removed.', 'initials' => $res['initials']]);
            return;
        }
        $this->flash('success', !empty($policy['require_existing']) ? 'Profile photo removed successfully.' : 'Profile photo removed.');
        $this->redirect($redirectUrl);
    }
}
