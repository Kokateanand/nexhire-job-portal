<?php
/**
 * Trait AdminJobTrait
 * Composes modular job moderation, categories/scrapers, locations, and job alerts/questions traits.
 */
require_once __DIR__ . '/Jobs/AdminJobModerationTrait.php';
require_once __DIR__ . '/Jobs/AdminCategoryScraperTrait.php';
require_once __DIR__ . '/Jobs/AdminLocationManagementTrait.php';
require_once __DIR__ . '/Jobs/AdminJobExtrasImportTrait.php';

trait AdminJobTrait {
    use AdminJobModerationTrait,
        AdminCategoryScraperTrait,
        AdminLocationManagementTrait,
        AdminJobExtrasImportTrait;
}
