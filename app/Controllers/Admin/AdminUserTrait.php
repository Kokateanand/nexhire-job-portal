<?php
/**
 * Trait AdminUserTrait
 * Composes modular user governance, lifecycle, company KYC, and profile/moderation traits.
 */
require_once __DIR__ . '/Users/AdminUsersManagementTrait.php';
require_once __DIR__ . '/Users/AdminUsersLifecycleTrait.php';
require_once __DIR__ . '/Users/AdminCompanyKycTrait.php';
require_once __DIR__ . '/Users/AdminProfileModerationTrait.php';

trait AdminUserTrait {
    use AdminUsersManagementTrait,
        AdminUsersLifecycleTrait,
        AdminCompanyKycTrait,
        AdminProfileModerationTrait;
}
