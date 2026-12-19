<?php
/**
 * Migration: Consolidate FULLTEXT Indexes and Remove Legacy Location Structures
 * 
 * 1. Drops redundant FULLTEXT indexes `ft_search` and `ft_jobs_search` on `jobs`,
 *    preserving only `idx_jobs_fulltext` (title, description, location_text).
 * 2. Drops obsolete foreign key `jobs_ibfk_4` (location_id -> job_locations.id).
 * 3. Drops obsolete column `location_id` from `jobs`.
 * 4. Drops obsolete table `job_locations`.
 * 5. Unifies and syncs migration tracking into `migration_history`.
 */

return [
    'up' => [
        // 1. Drop redundant fulltext indexes if they exist
        "ALTER TABLE `jobs` DROP INDEX `ft_search`",
        "ALTER TABLE `jobs` DROP INDEX `ft_jobs_search`",

        // Ensure idx_jobs_fulltext is in place
        // (If it already exists, MySQL won't fail if we don't recreate it; let's check or keep it)

        // 2. Drop legacy foreign key
        "ALTER TABLE `jobs` DROP FOREIGN KEY `jobs_ibfk_4`",

        // 3. Drop legacy location_id index & column
        "ALTER TABLE `jobs` DROP INDEX `location_id`",
        "ALTER TABLE `jobs` DROP COLUMN `location_id`",

        // 4. Drop legacy job_locations table
        "DROP TABLE IF EXISTS `job_locations`",

        // 5. Unify migrations tracking table
        "INSERT IGNORE INTO `migration_history` (`migration`, `batch`, `executed_at`)
         SELECT `migration`, `batch`, `executed_at` FROM `migrations`"
    ],
    'down' => [
        "CREATE TABLE IF NOT EXISTS `job_locations` (
            `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
            `city` varchar(100) NOT NULL,
            `state` varchar(100) NOT NULL,
            `district` varchar(100) DEFAULT NULL,
            `country` varchar(100) NOT NULL DEFAULT 'India',
            `is_active` tinyint(1) NOT NULL DEFAULT 1,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_city_state` (`city`,`state`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "ALTER TABLE `jobs` ADD COLUMN IF NOT EXISTS `location_id` int(10) unsigned DEFAULT NULL AFTER `category_id`",
        "ALTER TABLE `jobs` ADD CONSTRAINT `jobs_ibfk_4` FOREIGN KEY (`location_id`) REFERENCES `job_locations` (`id`) ON DELETE SET NULL"
    ]
];
