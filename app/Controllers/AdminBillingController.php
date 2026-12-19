<?php
/**
 * NexHire - Admin Billing & Subscriptions Controller
 * Handles subscription packages, payment history, invoices, and refunds.
 */
require_once __DIR__ . '/Admin/AdminBillingTrait.php';
require_once dirname(__DIR__) . '/Services/AdminScopeService.php';

class AdminBillingController extends Controller {
    use AdminBillingTrait;

    public function __construct() {
        $this->requireRole(ROLE_ADMIN);
    }
}
