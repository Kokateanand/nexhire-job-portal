<?php
/**
 * Trait AdminSystemTrait
 * Composes modular system, settings, media, maintenance, backup, and email ops traits.
 */
require_once __DIR__ . '/System/AdminSettingsTrait.php';
require_once __DIR__ . '/System/AdminEmailOpsTrait.php';
require_once __DIR__ . '/System/AdminMediaTrait.php';
require_once __DIR__ . '/System/AdminMaintenanceTrait.php';
require_once __DIR__ . '/System/AdminBackupGrowthTrait.php';

trait AdminSystemTrait {
    use AdminSettingsTrait,
        AdminEmailOpsTrait,
        AdminMediaTrait,
        AdminMaintenanceTrait,
        AdminBackupGrowthTrait;
}
