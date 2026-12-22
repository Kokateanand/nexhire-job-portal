<?php
/**
 * Migration: 2026_09_14_001_flow_hardening_and_fraud_protection
 * 
 * End-to-End Flow Hardening & Verification Spec Database Schema Updates:
 * - Expand users.status enum to include 'unverified' and 'pending_verification'
 * - Add email_verified_at and mobile_verified_at timestamps to users
 * - Expand jobs.status enum to include 'pending_review' and 'removed'
 * - Add client attribution columns (client_company_name, client_verified) to jobs
 * - Add report_reference, target_type, target_id, and enforcement columns to fraud_reports
 * - Expand recruiter_profiles.account_type to include 'consultancy'
 * - Add kyc_document_hash and kyc_status to companies
 * - Expand job_applications.status to include 'interview_missed' and 'offer_rescinded'
 */

return [
    'up' => function(PDO $db) {
        // 1. Users table updates
        $db->exec("ALTER TABLE `users` MODIFY COLUMN `status` ENUM('unverified', 'pending_verification', 'active', 'suspended', 'banned', 'deleted', 'pending') NOT NULL DEFAULT 'unverified'");

        $userCols = $db->query("SHOW COLUMNS FROM `users` LIKE 'email_verified_at'")->fetchAll();
        if (empty($userCols)) {
            $db->exec("ALTER TABLE `users` ADD COLUMN `email_verified_at` DATETIME NULL AFTER `email_verified`");
        }

        $userMobCols = $db->query("SHOW COLUMNS FROM `users` LIKE 'mobile_verified_at'")->fetchAll();
        if (empty($userMobCols)) {
            $db->exec("ALTER TABLE `users` ADD COLUMN `mobile_verified_at` DATETIME NULL AFTER `mobile_verified`");
        }

        // Backfill verified timestamps for existing active users
        $db->exec("UPDATE `users` SET `email_verified_at` = COALESCE(`created_at`, NOW()) WHERE `email_verified` = 1 AND `email_verified_at` IS NULL");
        $db->exec("UPDATE `users` SET `mobile_verified_at` = COALESCE(`created_at`, NOW()) WHERE `mobile_verified` = 1 AND `mobile_verified_at` IS NULL");

        // 2. Jobs table updates
        $db->exec("ALTER TABLE `jobs` MODIFY COLUMN `status` ENUM('draft', 'pending_review', 'active', 'paused', 'expired', 'closed', 'rejected', 'removed') NOT NULL DEFAULT 'draft'");

        $jobClientCols = $db->query("SHOW COLUMNS FROM `jobs` LIKE 'client_company_name'")->fetchAll();
        if (empty($jobClientCols)) {
            $db->exec("ALTER TABLE `jobs` ADD COLUMN `client_company_name` VARCHAR(200) NULL AFTER `company_id`");
            $db->exec("ALTER TABLE `jobs` ADD COLUMN `client_verified` TINYINT(1) NOT NULL DEFAULT 0 AFTER `client_company_name`");
        }

        // 3. Recruiter profiles updates
        $db->exec("ALTER TABLE `recruiter_profiles` MODIFY COLUMN `account_type` ENUM('company', 'individual', 'consultancy') NOT NULL DEFAULT 'company'");

        // 4. Companies KYC updates
        $compCols = $db->query("SHOW COLUMNS FROM `companies` LIKE 'kyc_document_hash'")->fetchAll();
        if (empty($compCols)) {
            $db->exec("ALTER TABLE `companies` ADD COLUMN `kyc_document_hash` VARCHAR(64) NULL AFTER `company_document_path`");
        }

        $compKycCols = $db->query("SHOW COLUMNS FROM `companies` LIKE 'kyc_status'")->fetchAll();
        if (empty($compKycCols)) {
            $db->exec("ALTER TABLE `companies` ADD COLUMN `kyc_status` ENUM('not_submitted', 'pending_review', 'verified', 'rejected') NOT NULL DEFAULT 'not_submitted' AFTER `company_document_status`");
            $db->exec("UPDATE `companies` SET `kyc_status` = 'verified' WHERE `is_verified` = 1");
            $db->exec("UPDATE `companies` SET `kyc_status` = 'pending_review' WHERE `is_verified` = 0 AND `company_document_path` IS NOT NULL AND `company_document_path` != ''");
        }

        // 5. Fraud reports updates
        $frCols = $db->query("SHOW COLUMNS FROM `fraud_reports` LIKE 'report_reference'")->fetchAll();
        if (empty($frCols)) {
            $db->exec("ALTER TABLE `fraud_reports` ADD COLUMN `report_reference` VARCHAR(50) NULL AFTER `id`");
            $db->exec("ALTER TABLE `fraud_reports` ADD COLUMN `target_type` ENUM('job', 'company', 'message', 'user') NOT NULL DEFAULT 'job' AFTER `reporter_id`");
            $db->exec("ALTER TABLE `fraud_reports` ADD COLUMN `target_id` INT UNSIGNED NULL AFTER `target_type`");
            $db->exec("ALTER TABLE `fraud_reports` ADD COLUMN `action_taken` VARCHAR(50) NULL AFTER `status`");
            $db->exec("ALTER TABLE `fraud_reports` ADD COLUMN `enforcement_scope` ENUM('user', 'company', 'job') NULL AFTER `action_taken`");
            $db->exec("ALTER TABLE `fraud_reports` ADD COLUMN `appeal_notes` TEXT NULL AFTER `admin_notes`");
            $db->exec("ALTER TABLE `fraud_reports` ADD COLUMN `is_appealed` TINYINT(1) NOT NULL DEFAULT 0 AFTER `appeal_notes`");
        }

        $db->exec("ALTER TABLE `fraud_reports` MODIFY COLUMN `category` VARCHAR(100) NOT NULL");

        // Backfill report references for existing records
        $existingFr = $db->query("SELECT id FROM `fraud_reports` WHERE `report_reference` IS NULL OR `report_reference` = ''")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($existingFr as $r) {
            $ref = 'FR-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
            $db->prepare("UPDATE `fraud_reports` SET `report_reference` = ? WHERE `id` = ?")->execute([$ref, $r['id']]);
        }

        // Add index on report_reference if not exists
        try {
            $db->exec("ALTER TABLE `fraud_reports` ADD UNIQUE KEY `uk_fraud_reference` (`report_reference`)");
        } catch (Exception $e) {
            error_log('[migration 2026_09_14_001] uk_fraud_reference note: ' . $e->getMessage());
        }

        // 6. Job applications status updates
        $db->exec("ALTER TABLE `job_applications` MODIFY COLUMN `status` ENUM('applied', 'under_review', 'shortlisted', 'interview', 'interview_missed', 'offered', 'hired', 'joined', 'rejected', 'withdrawn', 'offer_rescinded', 'selected') NOT NULL DEFAULT 'applied'");

        $appSnapCols = $db->query("SHOW COLUMNS FROM `job_applications` LIKE 'hiring_for_client_snapshot'")->fetchAll();
        if (empty($appSnapCols)) {
            $db->exec("ALTER TABLE `job_applications` ADD COLUMN `hiring_for_client_snapshot` VARCHAR(200) NULL AFTER `job_id`");
        }
    },

    'down' => function(PDO $db) {
        // Safe rollback
        $db->exec("ALTER TABLE `users` MODIFY COLUMN `status` ENUM('pending', 'active', 'suspended', 'banned', 'deleted') NOT NULL DEFAULT 'pending'");
        $db->exec("ALTER TABLE `jobs` MODIFY COLUMN `status` ENUM('draft', 'active', 'paused', 'expired', 'closed', 'rejected') NOT NULL DEFAULT 'draft'");
    }
];
