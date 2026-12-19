<?php
/**
 * Migration: 2026_09_14_002_job_rejection_tracking
 * 
 * Add rejection_reason and rejected_at to jobs table for transparent moderation.
 */

return [
    'up' => function(PDO $db) {
        $cols = $db->query("SHOW COLUMNS FROM `jobs` LIKE 'rejection_reason'")->fetchAll();
        if (empty($cols)) {
            $db->exec("ALTER TABLE `jobs` ADD COLUMN `rejection_reason` TEXT NULL AFTER `status`");
        }
        $rCols = $db->query("SHOW COLUMNS FROM `jobs` LIKE 'rejected_at'")->fetchAll();
        if (empty($rCols)) {
            $db->exec("ALTER TABLE `jobs` ADD COLUMN `rejected_at` DATETIME NULL AFTER `rejection_reason`");
        }
    },

    'down' => function(PDO $db) {
        $cols = $db->query("SHOW COLUMNS FROM `jobs` LIKE 'rejection_reason'")->fetchAll();
        if (!empty($cols)) {
            $db->exec("ALTER TABLE `jobs` DROP COLUMN `rejection_reason`");
        }
        $rCols = $db->query("SHOW COLUMNS FROM `jobs` LIKE 'rejected_at'")->fetchAll();
        if (!empty($rCols)) {
            $db->exec("ALTER TABLE `jobs` DROP COLUMN `rejected_at`");
        }
    }
];
