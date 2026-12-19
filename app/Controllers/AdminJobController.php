<?php
/**
 * NexHire - Admin Job & Scraper Management Controller
 * Handles job moderation, categories, scraper sources, and location hierarchies.
 * Entity imports/exports are handled centrally by DataTransferController (/admin/data-exchange).
 */
require_once __DIR__ . '/Admin/AdminJobTrait.php';
require_once dirname(__DIR__) . '/Services/AdminScopeService.php';

class AdminJobController extends Controller {
    use AdminJobTrait;

    public function __construct() {
        $this->requireRole(ROLE_ADMIN);
    }
}
