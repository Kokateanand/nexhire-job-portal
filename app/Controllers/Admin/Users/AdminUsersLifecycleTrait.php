<?php
/**
 * Trait AdminUsersLifecycleTrait
 * User status updates, password resets, 2FA emergency disable, delete/restore, and bulk actions.
 */
trait AdminUsersLifecycleTrait {

    public function updateUserStatus(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('users')) return;
        if (!$this->validateCsrf()) return;
        $userId = (int) $this->input('user_id');
        $status = $this->input('status');
        $newRole = $this->input('role');

        $userModel = new User();
        $user = $userModel->findById($userId);
        if (!$user) {
            $this->respondUserAction(false, 'User not found.', [], 404);
            return;
        }

        $updates = [];
        if ($status && in_array($status, ['active', 'pending', 'suspended', 'banned', 'unverified', 'pending_verification', 'deleted'], true)) {
            $updates['status'] = $status;
        }
        if ($newRole && in_array($newRole, [ROLE_JOBSEEKER, ROLE_RECRUITER, ROLE_ADMIN], true)) {
            $updates['role'] = $newRole;
        }

        if ($blocked = $this->guardAdminUserMutation($user, $updates['role'] ?? null, $updates['status'] ?? null, 'status')) {
            $this->respondUserAction(false, $blocked['message'], [], $blocked['code']);
            return;
        }

        if (isset($updates['role']) && $updates['role'] === ROLE_ADMIN && $user['role'] !== ROLE_ADMIN) {
            \App\Services\AuditService::logAdminAction(
                'security_admin_promoted',
                "Administrator promoted user #{$userId} ({$user['email']}) to administrator role.",
                'user',
                $userId,
                ['role' => $user['role']],
                ['role' => ROLE_ADMIN]
            );
        }

        if (!empty($updates)) {
            $isSuspendingOrBanning = isset($updates['status']) && in_array($updates['status'], ['suspended', 'banned', 'deleted'], true);
            $roleChanged = isset($updates['role']) && $updates['role'] !== $user['role'];

            // Invalidate active session and remember tokens across all devices
            if ($isSuspendingOrBanning || $roleChanged) {
                $updates['remember_token'] = null;
                $userModel->invalidateSessions($userId);
            }

            $userModel->update($userId, $updates);

            // Cascade: If recruiter is suspended, banned, deleted, or switched away from recruiter, pause active jobs
            if ($isSuspendingOrBanning) {
                $effectiveRole = $updates['role'] ?? $user['role'];
                $this->cascadeAccountSuspension($userId, $effectiveRole);
            }
            if ($user['role'] === ROLE_RECRUITER && $roleChanged && ($updates['role'] ?? '') !== ROLE_RECRUITER) {
                $this->cascadeAccountSuspension($userId, ROLE_RECRUITER);
            }

            // Auto-heal role workspace if switched
            if (isset($updates['role'])) {
                $this->syncRoleWorkspace($userId, $updates['role']);
            }

            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onUserMutated($userId);
            }

            $logDesc = "Admin updated user #{$userId} ({$user['full_name']}): ";
            $changes = [];
            if (isset($updates['status']) && $updates['status'] !== $user['status']) {
                $changes[] = "Status: '{$user['status']}' -> '{$updates['status']}'";
            }
            if (isset($updates['role']) && $updates['role'] !== $user['role']) {
                $changes[] = "Role: '{$user['role']}' -> '{$updates['role']}'";
            }
            $logDesc .= !empty($changes) ? implode(', ', $changes) : 'No changes';

            $oldUserState = ['status' => $user['status'], 'role' => $user['role']];
            $newUserState = array_merge($oldUserState, array_intersect_key($updates, $oldUserState));

            if ($user['role'] === ROLE_ADMIN && $isSuspendingOrBanning) {
                \App\Services\AuditService::logAdminAction(
                    'security_admin_suspended',
                    "Admin #" . Session::userId() . " suspended/banned administrator #{$userId} ({$user['email']})",
                    'user',
                    $userId,
                    $oldUserState,
                    $newUserState
                );
            }

            \App\Services\AuditService::logAdminAction('user_status_changed', $logDesc, 'user', $userId, $oldUserState, $newUserState);

            $this->respondUserAction(true, 'User account updated successfully!', ['updates' => $updates]);
            return;
        }

        $this->back();
    }

    /**
     * Admin password reset: set new strong password directly OR send secure email reset link
     */
    public function resetUserPassword(string $id): void {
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

        if ($blocked = $this->guardAdminUserMutation($user, null, null, 'reset_password')) {
            $this->respondUserAction(false, $blocked['message'], [], $blocked['code']);
            return;
        }

        $mode = trim((string)$this->input('mode', 'set_password'));
        if ($mode === 'send_reset_link') {
            if (in_array($user['status'], ['deleted', 'banned'], true)) {
                $this->respondUserAction(false, 'Restore or unban this account before sending a password reset link.', [], 400);
                return;
            }
            if (!class_exists('PasswordReset') && file_exists(APP_PATH . '/Models/PasswordReset.php')) {
                require_once APP_PATH . '/Models/PasswordReset.php';
            }
            if (!class_exists('PasswordReset') || !class_exists('Mailer')) {
                $this->respondUserAction(false, 'Password reset email service is currently unavailable.', [], 500);
                return;
            }
            $rawToken = (new PasswordReset())->createToken($userId, $user['email'], 60);
            $resetLink = url('/reset-password?token=' . $rawToken . '&email=' . urlencode($user['email']));
            Mailer::sendPasswordResetLink($user['email'], $resetLink, $user['full_name'], 60);

            \App\Services\AuditService::logAdminAction(
                'admin_sent_password_reset',
                "Administrator sent password reset link to user #{$userId} ({$user['email']}).",
                'user',
                $userId
            );
            $this->respondUserAction(true, "Password reset link queued for {$user['email']} (valid for 60 minutes).");
            return;
        }

        $newPassword = (string)($_POST['new_password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');
        $validator = Validator::make(['new_password' => $newPassword, 'confirm_password' => $confirmPassword])
            ->required('new_password', 'New Password')
            ->password('new_password', 'New Password')
            ->required('confirm_password', 'Confirm Password')
            ->matches('new_password', 'confirm_password', 'Confirm Password');

        if ($validator->fails()) {
            $this->respondUserAction(false, $validator->allErrors()[0], ['errors' => $validator->errors()], 422);
            return;
        }

        $lowerPass = strtolower($newPassword);
        if (str_contains($lowerPass, strtolower($user['email'])) || (!empty($user['mobile']) && str_contains($lowerPass, $user['mobile'])) || (!empty($user['full_name']) && str_contains($lowerPass, strtolower($user['full_name'])))) {
            $this->respondUserAction(false, 'Password cannot contain the user\'s name, email address, or mobile number.', [], 422);
            return;
        }

        $userModel->changePassword($userId, $newPassword);
        \App\Services\AuditService::logAdminAction(
            'admin_user_password_reset',
            "Administrator reset password and revoked active sessions for user #{$userId} ({$user['email']}).",
            'user',
            $userId
        );

        $this->respondUserAction(true, 'User password updated and all active sessions on other devices invalidated.');
    }

    /**
     * Quick toggle / mark user email & mobile verification
     */
    public function toggleUserVerification(string $id): void {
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

        if ($blocked = $this->guardAdminUserMutation($user, null, null, 'verify')) {
            $this->respondUserAction(false, $blocked['message'], [], $blocked['code']);
            return;
        }

        $action = trim((string)$this->input('verify_action', 'verify_all'));
        $now = date('Y-m-d H:i:s');
        $updates = [];

        if ($action === 'verify_all') {
            $updates['email_verified'] = 1;
            $updates['email_verified_at'] = $user['email_verified_at'] ?: $now;
            $updates['mobile_verified'] = 1;
            $updates['mobile_verified_at'] = $user['mobile_verified_at'] ?: $now;
            if (in_array($user['status'], ['pending', 'unverified'], true)) {
                $updates['status'] = 'active';
            }
            $msg = 'User email & mobile marked verified.';
        } elseif ($action === 'unverify_all') {
            $updates['email_verified'] = 0;
            $updates['email_verified_at'] = null;
            $updates['mobile_verified'] = 0;
            $updates['mobile_verified_at'] = null;
            $msg = 'User verification flags cleared.';
        } else {
            $this->respondUserAction(false, 'Unsupported verification action.', [], 400);
            return;
        }

        $userModel->update($userId, $updates);
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onUserMutated($userId);
        }

        \App\Services\AuditService::logAdminAction(
            'user_verification_updated',
            "Administrator executed '{$action}' on user #{$userId} ({$user['email']}).",
            'user',
            $userId,
            ['email_verified' => $user['email_verified'], 'mobile_verified' => $user['mobile_verified']],
            ['email_verified' => $updates['email_verified'], 'mobile_verified' => $updates['mobile_verified']]
        );

        $this->respondUserAction(true, $msg);
    }

    /**
     * Emergency Two-Factor Authentication reset for a locked-out user/admin
     */
    public function adminDisableUser2FA(string $id): void {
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

        if ($blocked = $this->guardAdminUserMutation($user, null, null, 'disable_2fa')) {
            $this->respondUserAction(false, $blocked['message'], [], $blocked['code']);
            return;
        }

        $userModel->update($userId, [
            'two_factor_enabled'        => 0,
            'two_factor_secret'         => null,
            'two_factor_recovery_codes' => null,
            'last_2fa_slice'            => null,
        ]);
        $userModel->invalidateSessions($userId);

        \App\Services\AuditService::logAdminAction(
            'security_admin_2fa_reset',
            "Administrator reset Two-Factor Authentication for user #{$userId} ({$user['email']}).",
            'user',
            $userId
        );

        $this->respondUserAction(true, 'Two-Factor Authentication has been reset for this user.');
    }

    /**
     * Soft-delete (archive) or permanently delete a user account with safety guards
     */
    public function deleteUser(string $id): void {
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

        if ($blocked = $this->guardAdminUserMutation($user, null, 'deleted', 'delete')) {
            $this->respondUserAction(false, $blocked['message'], [], $blocked['code']);
            return;
        }

        $deleteType = strtolower(trim((string)$this->input('delete_type', 'soft')));
        if ($deleteType !== 'permanent') {
            $userModel->invalidateSessions($userId);
            $userModel->update($userId, ['status' => 'deleted', 'remember_token' => null]);
            $userModel->delete($userId);
            $this->cascadeAccountSuspension($userId, $user['role']);
            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onUserMutated($userId);
            }

            \App\Services\AuditService::logAdminAction(
                'user_soft_deleted',
                "Administrator archived (soft-deleted) user #{$userId} ({$user['email']}).",
                'user',
                $userId,
                ['status' => $user['status']],
                ['status' => 'deleted']
            );
            $this->respondUserAction(true, "User {$user['full_name']} archived cleanly. You can restore this account from the Deleted status filter.", [], 200, url('/admin/users'));
            return;
        }

        // Permanent deletion requires exact email confirmation
        $confirmEmail = strtolower(trim((string)$this->input('confirm_email', '')));
        if ($confirmEmail === '' || $confirmEmail !== strtolower($user['email'])) {
            $this->respondUserAction(false, 'To permanently delete an account, enter the user\'s exact email address for confirmation.', [], 422);
            return;
        }

        $delRes = $userModel->permanentlyDeleteWithDependencies($userId, $user);
        if (!$delRes['success']) {
            $this->respondUserAction(false, (string)($delRes['error'] ?? 'Permanent deletion failed.'), [], (int)($delRes['code'] ?? 409));
            return;
        }

        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onUserMutated($userId);
        }

        \App\Services\AuditService::logAdminAction(
            'user_permanently_deleted',
            "Administrator permanently deleted user #{$userId} ({$user['email']}, role: {$user['role']}).",
            'user',
            $userId,
            ['email' => $user['email'], 'role' => $user['role']],
            null
        );

        $this->respondUserAction(true, "User account ({$user['email']}) was permanently deleted.", [], 200, url('/admin/users'));
    }

    /**
     * Restore a soft-deleted user account
     */
    public function restoreUser(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('users')) return;
        if (!$this->validateCsrf()) return;

        $userId = (int)$id;
        $userModel = new User();
        $user = $userModel->withTrashed()->findById($userId);
        if (!$user) {
            $this->respondUserAction(false, 'User not found.', [], 404, url('/admin/users'));
            return;
        }

        if ($blocked = $this->guardAdminUserMutation($user, null, 'active', 'restore')) {
            $this->respondUserAction(false, $blocked['message'], [], $blocked['code']);
            return;
        }

        $restoredStatus = (!empty($user['email_verified']) && !empty($user['mobile_verified'])) ? 'active' : 'pending';
        $userModel->restore($userId);
        $userModel->update($userId, ['status' => $restoredStatus]);
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onUserMutated($userId);
        }

        \App\Services\AuditService::logAdminAction(
            'user_restored',
            "Administrator restored deleted user #{$userId} ({$user['email']}) to status '{$restoredStatus}'.",
            'user',
            $userId,
            ['status' => $user['status']],
            ['status' => $restoredStatus]
        );

        $this->respondUserAction(true, "User {$user['full_name']} restored ({$restoredStatus}).", [], 200, url('/admin/users/' . $userId));
    }

    /**
     * Execute bulk user management action across selected user IDs
     */
    public function bulkUserAction(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('users')) return;
        if (!$this->validateCsrf()) return;

        $rawIds = $_POST['user_ids'] ?? [];
        if (!is_array($rawIds) || empty($rawIds)) {
            $this->respondUserAction(false, 'Please select at least one user first.', [], 400);
            return;
        }

        $userIds = array_values(array_unique(array_filter(array_map('intval', $rawIds), fn($v) => $v > 0)));
        $userIds = array_slice($userIds, 0, 100);
        $action = trim((string)$this->input('bulk_action', ''));

        $allowedActions = ['activate', 'suspend', 'ban', 'verify', 'soft_delete', 'restore'];
        if (!in_array($action, $allowedActions, true)) {
            $this->respondUserAction(false, 'Invalid bulk action selected.', [], 400);
            return;
        }

        $userModel = new User();
        $processed = 0;
        $skipped = 0;
        $now = date('Y-m-d H:i:s');

        $usersById = [];
        if (!empty($userIds)) {
            $ph = implode(',', array_fill(0, count($userIds), '?'));
            $uBatchStmt = getDB()->prepare(
                "SELECT id, role, status, email, full_name, email_verified, email_verified_at, mobile_verified, mobile_verified_at
                 FROM users
                 WHERE deleted_at IS NULL AND id IN ({$ph})"
            );
            $uBatchStmt->execute($userIds);
            foreach ($uBatchStmt->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $uRow) {
                $dec = User::decryptRecord($uRow);
                if (is_array($dec)) {
                    $usersById[(int)$uRow['id']] = $dec;
                }
            }
        }

        foreach ($userIds as $uid) {
            $user = $usersById[$uid] ?? null;
            if (!$user) {
                $skipped++;
                continue;
            }

            $targetStatus = match ($action) {
                'activate', 'restore' => 'active',
                'suspend'             => 'suspended',
                'ban'                 => 'banned',
                'soft_delete'         => 'deleted',
                default               => null,
            };
            $opType = ($action === 'soft_delete') ? 'delete' : $action;

            if ($this->guardAdminUserMutation($user, null, $targetStatus, $opType)) {
                $skipped++;
                continue;
            }

            if ($action === 'verify') {
                $updates = [
                    'email_verified'     => 1,
                    'email_verified_at'  => $user['email_verified_at'] ?: $now,
                    'mobile_verified'    => 1,
                    'mobile_verified_at' => $user['mobile_verified_at'] ?: $now,
                ];
                if (in_array($user['status'], ['pending', 'unverified'], true)) {
                    $updates['status'] = 'active';
                }
                $userModel->update($uid, $updates);
            } elseif ($action === 'restore') {
                $restoredStatus = (!empty($user['email_verified']) && !empty($user['mobile_verified'])) ? 'active' : 'pending';
                $userModel->update($uid, ['status' => $restoredStatus]);
            } else {
                $updates = ['status' => $targetStatus];
                if (in_array($targetStatus, ['suspended', 'banned', 'deleted'], true)) {
                    $updates['remember_token'] = null;
                    $userModel->invalidateSessions($uid);
                    $this->cascadeAccountSuspension($uid, $user['role']);
                }
                $userModel->update($uid, $updates);
            }

            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onUserMutated($uid);
            }
            \App\Services\AuditService::logAdminAction(
                'user_bulk_' . $action,
                "Bulk action '{$action}' applied to user #{$uid} ({$user['email']}).",
                'user',
                $uid,
                ['status' => $user['status']],
                ['bulk_action' => $action]
            );
            $processed++;
        }

        \App\Services\AuditService::logAdminAction(
            'user_bulk_action',
            "Administrator ran bulk action '{$action}': {$processed} updated, {$skipped} skipped.",
            'user',
            null,
            null,
            ['action' => $action, 'processed' => $processed, 'skipped' => $skipped]
        );

        $msg = "Bulk action completed: {$processed} account(s) updated" . ($skipped > 0 ? ", {$skipped} protected/invalid account(s) skipped." : '.');
        $this->respondUserAction($processed > 0, $msg, ['processed' => $processed, 'skipped' => $skipped]);
    }

}
