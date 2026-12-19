<?php
/**
 * Migration: Core Schema Alignment & Performance Indexes
 * 
 * 1. Adds location hierarchy columns to `jobs` (state_id, district_id, taluka_id, village_id)
 * 2. Creates location compound index `idx_jobs_location` (state_id, district_id, taluka_id)
 * 3. Creates recruiter status compound index `idx_jobs_recruiter_status` (recruiter_id, status)
 * 4. Creates FULLTEXT search index `ft_jobs_search` (title, description, location_text)
 * 5. Creates candidate application status compound index `idx_job_applications_candidate_status` (jobseeker_id, status)
 * 6. Creates conversation message timeline index `idx_conv_created` (conversation_id, created_at)
 * 7. Adds pincode to `villages` if table exists
 */

return [
    'up' => [
        // 1. Add location hierarchy columns to jobs
        "ALTER TABLE `jobs`
            ADD COLUMN IF NOT EXISTS `state_id` SMALLINT UNSIGNED NULL AFTER `location_text`,
            ADD COLUMN IF NOT EXISTS `district_id` SMALLINT UNSIGNED NULL AFTER `state_id`,
            ADD COLUMN IF NOT EXISTS `taluka_id` SMALLINT UNSIGNED NULL AFTER `district_id`,
            ADD COLUMN IF NOT EXISTS `village_id` INT UNSIGNED NULL AFTER `taluka_id`",

        // 2. Location hierarchy compound index
        "ALTER TABLE `jobs` ADD INDEX IF NOT EXISTS `idx_jobs_location` (`state_id`, `district_id`, `taluka_id`)",

        // 3. Recruiter jobs status compound index
        "ALTER TABLE `jobs` ADD INDEX IF NOT EXISTS `idx_jobs_recruiter_status` (`recruiter_id`, `status`)",

        // 4. Jobs Fulltext search index matching Job model query
        "ALTER TABLE `jobs` ADD FULLTEXT INDEX IF NOT EXISTS `ft_jobs_search` (`title`, `description`, `location_text`)",

        // 5. Candidate applications index
        "ALTER TABLE `job_applications` ADD INDEX IF NOT EXISTS `idx_job_applications_candidate_status` (`jobseeker_id`, `status`)",

        // 6. Messages timeline index
        "ALTER TABLE `messages` ADD INDEX IF NOT EXISTS `idx_conv_created` (`conversation_id`, `created_at`)"
    ],
    'down' => [
        "ALTER TABLE `jobs` DROP INDEX IF EXISTS `idx_jobs_location`",
        "ALTER TABLE `jobs` DROP INDEX IF EXISTS `idx_jobs_recruiter_status`",
        "ALTER TABLE `jobs` DROP INDEX IF EXISTS `ft_jobs_search`",
        "ALTER TABLE `job_applications` DROP INDEX IF EXISTS `idx_job_applications_candidate_status`",
        "ALTER TABLE `messages` DROP INDEX IF EXISTS `idx_conv_created`"
    ]
];
