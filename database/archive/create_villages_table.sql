-- ============================================================
-- Migration: Create Villages Table and Alter Columns
-- ============================================================

CREATE TABLE IF NOT EXISTS `villages` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `taluka_id` SMALLINT UNSIGNED NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    PRIMARY KEY (`id`),
    INDEX `idx_taluka` (`taluka_id`),
    INDEX `idx_village_name` (`name`),
    FOREIGN KEY (`taluka_id`) REFERENCES `talukas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Alter existing tables to add village_id alongside taluka_id
ALTER TABLE `companies`
    ADD COLUMN IF NOT EXISTS `village_id` INT UNSIGNED NULL AFTER `taluka_id`;

ALTER TABLE `jobs`
    ADD COLUMN IF NOT EXISTS `village_id` INT UNSIGNED NULL AFTER `taluka_id`;

ALTER TABLE `jobseeker_profiles`
    ADD COLUMN IF NOT EXISTS `village_id` INT UNSIGNED NULL AFTER `taluka_id`;
