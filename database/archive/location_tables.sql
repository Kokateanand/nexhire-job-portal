-- ============================================================
-- Migration: Create India Location Hierarchy Tables
-- ============================================================

CREATE TABLE IF NOT EXISTS `countries` (
    `id`   SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `states` (
    `id`         SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `country_id` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `name`       VARCHAR(150) NOT NULL,
    PRIMARY KEY (`id`),
    INDEX `idx_country` (`country_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `districts` (
    `id`       SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `state_id` SMALLINT UNSIGNED NOT NULL,
    `name`     VARCHAR(150) NOT NULL,
    PRIMARY KEY (`id`),
    INDEX `idx_state` (`state_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `talukas` (
    `id`          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `district_id` SMALLINT UNSIGNED NOT NULL,
    `name`        VARCHAR(150) NOT NULL,
    PRIMARY KEY (`id`),
    INDEX `idx_district` (`district_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Alter existing tables to add structured location IDs
-- ============================================================

-- Companies
ALTER TABLE `companies`
    ADD COLUMN IF NOT EXISTS `state_id`    SMALLINT UNSIGNED NULL AFTER `state`,
    ADD COLUMN IF NOT EXISTS `district_id` SMALLINT UNSIGNED NULL AFTER `district`,
    ADD COLUMN IF NOT EXISTS `taluka_id`   SMALLINT UNSIGNED NULL AFTER `district_id`,
    ADD COLUMN IF NOT EXISTS `pincode`     VARCHAR(10) NULL AFTER `address`;

-- Jobs
ALTER TABLE `jobs`
    ADD COLUMN IF NOT EXISTS `state_id`    SMALLINT UNSIGNED NULL AFTER `location_text`,
    ADD COLUMN IF NOT EXISTS `district_id` SMALLINT UNSIGNED NULL AFTER `state_id`,
    ADD COLUMN IF NOT EXISTS `taluka_id`   SMALLINT UNSIGNED NULL AFTER `district_id`;

-- Jobseeker profiles
ALTER TABLE `jobseeker_profiles`
    ADD COLUMN IF NOT EXISTS `state_id`    SMALLINT UNSIGNED NULL AFTER `state`,
    ADD COLUMN IF NOT EXISTS `district_id` SMALLINT UNSIGNED NULL AFTER `district`,
    ADD COLUMN IF NOT EXISTS `taluka_id`   SMALLINT UNSIGNED NULL AFTER `district_id`;

-- Recruiter profiles
ALTER TABLE `recruiter_profiles`
    ADD COLUMN IF NOT EXISTS `account_type` ENUM('company','individual') NOT NULL DEFAULT 'company' AFTER `phone`,
    ADD COLUMN IF NOT EXISTS `hiring_for`   ENUM('own_company','consultancy') NULL AFTER `account_type`;
