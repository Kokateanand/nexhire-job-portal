<?php
/**
 * NexHire - Admin System & Maintenance Controller
 * Handles database migrations, backups, cache management, security fixes, and activity logs.
 */
require_once __DIR__ . '/Admin/AdminSystemTrait.php';
require_once dirname(__DIR__) . '/Services/AdminScopeService.php';

class AdminSystemController extends Controller {
    use AdminSystemTrait;

    public function __construct() {
        $this->requireRole(ROLE_ADMIN);
    }
}
