<?php
/**
 * NexHire - Admin Controller
 * Composes domain traits for clean modular architecture
 */
require_once __DIR__ . '/Admin/AdminJobTrait.php';
require_once __DIR__ . '/Admin/AdminUserTrait.php';
require_once __DIR__ . '/Admin/AdminBillingTrait.php';
require_once __DIR__ . '/Admin/AdminSystemTrait.php';
require_once __DIR__ . '/Admin/AdminCmsTrait.php';
require_once __DIR__ . '/Admin/AdminSeoTrait.php';
require_once __DIR__ . '/Admin/AdminLlmTrait.php';
require_once dirname(__DIR__) . '/Services/AdminScopeService.php';

class AdminController extends Controller {
    use AdminJobTrait, AdminUserTrait, AdminBillingTrait, AdminSystemTrait, AdminCmsTrait, AdminSeoTrait, AdminLlmTrait;

    public function __construct() {
        $this->requireRole(ROLE_ADMIN);
    }

    public function dashboard(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('dashboard')) {
            return;
        }
        $scope = AdminScopeService::getAdminContext();
        $data = \App\Services\AdminDashboardService::getDashboardOverview($scope);
        $this->view('admin.dashboard', $data, 'dashboard');
    }

}
