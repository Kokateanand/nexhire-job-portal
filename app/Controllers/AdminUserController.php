<?php
/**
 * NexHire - Admin User & Recruiter Moderation Controller
 * Handles job seekers, recruiters, KYC company verification, and user access.
 */
require_once __DIR__ . '/Admin/AdminUserTrait.php';
require_once dirname(__DIR__) . '/Services/AdminScopeService.php';

class AdminUserController extends Controller {
    use AdminUserTrait;

    public function __construct() {
        $this->requireRole(ROLE_ADMIN);
    }
}
