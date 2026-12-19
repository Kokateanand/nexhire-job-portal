<?php
/**
 * NexHire - Admin CMS & Content Controller
 * Handles blog posts, CMS pages, testimonials, FAQs, and media library assets.
 */
require_once __DIR__ . '/Admin/AdminCmsTrait.php';
require_once dirname(__DIR__) . '/Services/AdminScopeService.php';

class AdminCmsController extends Controller {
    use AdminCmsTrait;

    public function __construct() {
        $this->requireRole(ROLE_ADMIN);
    }
}
