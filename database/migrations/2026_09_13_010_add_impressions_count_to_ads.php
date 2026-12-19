<?php
/**
 * Migration: 2026_09_13_010_add_impressions_count_to_ads
 * 
 * Adds impressions_count column to ads table for tracking impressions.
 */

return [
    'up' => function(PDO $db) {
        $cols = $db->query("SHOW COLUMNS FROM `ads` LIKE 'impressions_count'")->fetchAll();
        if (empty($cols)) {
            $db->exec("ALTER TABLE `ads` ADD COLUMN `impressions_count` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `clicks_count`");
        }
    },
    'down' => function(PDO $db) {
        $cols = $db->query("SHOW COLUMNS FROM `ads` LIKE 'impressions_count'")->fetchAll();
        if (!empty($cols)) {
            $db->exec("ALTER TABLE `ads` DROP COLUMN `impressions_count`");
        }
    }
];
