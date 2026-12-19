-- ============================================================================
-- NexHire Database Optimization Migration
-- Hostinger Shared Hosting (MariaDB 10.4+ / MySQL 8.0+)
-- Migration: 2026_11_24_hostinger_database_optimization.sql
--
-- Objective:
--   1. Add targeted composite indexes to eliminate filesort & reduce row scans
--   2. Drop exact duplicate indexes to conserve disk and buffer pool memory
--   3. Drop redundant left-prefix indexes on high-write tables to cut write I/O
--   4. Strictly preserve 100% of existing table structures and data
-- ============================================================================

-- ----------------------------------------------------------------------------
-- PART 1: ADD HIGH-PERFORMANCE COMPOSITE & COVERING INDEXES
-- ----------------------------------------------------------------------------

-- 1. Notifications: Dashboard unread badge and dropdown list
--    Query: WHERE user_id = ? AND is_read = 0 ORDER BY created_at DESC LIMIT 10
--    Eliminates table/index scan; cuts rows examined from 119+ to 1.
ALTER TABLE `notifications` 
  ADD INDEX IF NOT EXISTS `idx_notif_user_unread_created` (`user_id`, `is_read`, `created_at`);

-- 2. Jobs: Category search with featured jobs prioritized
--    Query: WHERE status = 'active' AND category_id = ? ORDER BY is_featured DESC, created_at DESC LIMIT 20
--    Eliminates 'Using filesort' and optimizes candidate job discovery.
ALTER TABLE `jobs` 
  ADD INDEX IF NOT EXISTS `idx_jobs_status_cat_feat_created` (`status`, `category_id`, `is_featured`, `created_at`);

-- 3. Jobs: Location-based state search with featured prioritization
--    Query: WHERE status = 'active' AND state_id = ? ORDER BY is_featured DESC, created_at DESC LIMIT 20
--    Eliminates 'Using filesort' for geographic job searches.
ALTER TABLE `jobs` 
  ADD INDEX IF NOT EXISTS `idx_jobs_status_state_feat_created` (`status`, `state_id`, `is_featured`, `created_at`);

-- 4. Jobs: Recruiter dashboard job management
--    Query: WHERE recruiter_id = ? AND status = ? ORDER BY created_at DESC
--    Accelerates recruiter portal listings and status tracking.
ALTER TABLE `jobs` 
  ADD INDEX IF NOT EXISTS `idx_jobs_recruiter_status_created` (`recruiter_id`, `status`, `created_at`);

-- 5. Saved Jobs: Candidate dashboard saved job listings
--    Query: WHERE jobseeker_id = ? ORDER BY saved_at DESC LIMIT 20
--    Eliminates 'Using filesort' caused by non-sorting uk_save index.
ALTER TABLE `saved_jobs` 
  ADD INDEX IF NOT EXISTS `idx_saved_jobs_user_saved` (`jobseeker_id`, `saved_at`);

-- 6. Jobseeker Profiles: Candidate directory search & ranking
--    Query: WHERE is_visible_to_recruiters = 1 AND profile_completion >= 50 ORDER BY profile_completion DESC, updated_at DESC
--    Optimizes recruiter talent discovery filtering.
ALTER TABLE `jobseeker_profiles` 
  ADD INDEX IF NOT EXISTS `idx_jsp_search_rank` (`is_visible_to_recruiters`, `profile_completion`, `updated_at`);

-- 7. Messages: Chat conversation history streaming
--    Query: WHERE conversation_id = ? ORDER BY created_at ASC, id ASC LIMIT 50
--    Covering index for live chat message fetch.
ALTER TABLE `messages` 
  ADD INDEX IF NOT EXISTS `idx_msg_conv_created_id` (`conversation_id`, `created_at`, `id`);

-- 8. Interviews: Schedule timeline and calendar lookups
--    Query: WHERE schedule_id = ? AND status = ? ORDER BY scheduled_at ASC
--    Optimizes interview calendar coordination.
ALTER TABLE `interviews` 
  ADD INDEX IF NOT EXISTS `idx_int_recruiter_sched` (`schedule_id`, `scheduled_at`, `status`);


-- ----------------------------------------------------------------------------
-- PART 2: DROP EXACT DUPLICATE INDEXES (CONSERVE BUFFER POOL & DISK)
-- ----------------------------------------------------------------------------

-- Drop duplicate index on blocked_companies (unique_block already enforces user_id, company_id)
ALTER TABLE `blocked_companies` DROP INDEX IF EXISTS `idx_blocked_user_company`;

-- Drop duplicate index on communities (slug UNIQUE already indexes slug)
ALTER TABLE `communities` DROP INDEX IF EXISTS `idx_comm_slug`;

-- Drop duplicate seeker index on conversations (retained: idx_conv_seeker)
ALTER TABLE `conversations` DROP INDEX IF EXISTS `idx_seeker`;

-- Drop duplicate recruiter index on conversations (retained: idx_conv_recruiter)
ALTER TABLE `conversations` DROP INDEX IF EXISTS `idx_recruiter`;

-- Drop duplicate date index on hiring_records (retained: idx_hr_hired_date)
ALTER TABLE `hiring_records` DROP INDEX IF EXISTS `idx_hired_date`;

-- Drop duplicate application index on hiring_records (retained: uk_hr_application UNIQUE)
ALTER TABLE `hiring_records` DROP INDEX IF EXISTS `fk_hr_application`;

-- Drop duplicate token indexes on interview_panelists (retained: invite_token UNIQUE)
ALTER TABLE `interview_panelists` DROP INDEX IF EXISTS `idx_invite_token`;
ALTER TABLE `interview_panelists` DROP INDEX IF EXISTS `idx_ip_invite_token`;

-- Drop duplicate schedule index on interview_schedules (retained: idx_isch_app_id)
ALTER TABLE `interview_schedules` DROP INDEX IF EXISTS `idx_is_app_id`;

-- Drop duplicate indexes on users (retained: email UNIQUE and mobile UNIQUE)
ALTER TABLE `users` DROP INDEX IF EXISTS `idx_email`;
ALTER TABLE `users` DROP INDEX IF EXISTS `idx_mobile`;
ALTER TABLE `users` DROP INDEX IF EXISTS `uq_users_mobile`;

-- Drop duplicate token index on video_interviews (retained: room_token UNIQUE)
ALTER TABLE `video_interviews` DROP INDEX IF EXISTS `idx_room_token`;


-- ----------------------------------------------------------------------------
-- PART 3: DROP REDUNDANT LEFT-PREFIX INDEXES ON HIGH-WRITE TABLES (CUT WRITE I/O)
-- ----------------------------------------------------------------------------

-- activity_log: user_id is left-prefix of idx_act_user_created (user_id, created_at)
-- Impact: Cuts write overhead on every user action log in table with 11,700+ rows
ALTER TABLE `activity_log` DROP INDEX IF EXISTS `idx_user`;

-- email_queue: status is left-prefix of idx_eq_status_pri_id (status, priority, id)
-- Impact: Cuts write overhead on every email queued, processed, or retried (4,000+ rows)
ALTER TABLE `email_queue` DROP INDEX IF EXISTS `idx_status`;

-- job_alerts: user_id is left-prefix of idx_alerts_user_active (user_id, is_active)
-- and is_active is left-prefix of idx_ja_active_cat (is_active, category_id)
ALTER TABLE `job_alerts` DROP INDEX IF EXISTS `idx_user`;
ALTER TABLE `job_alerts` DROP INDEX IF EXISTS `idx_active`;

-- job_applications: jobseeker_id is covered by idx_app_seeker_applied (jobseeker_id, applied_at)
-- and (job_id, status) is covered by idx_job_applications_job_status_applied (job_id, status, applied_at)
ALTER TABLE `job_applications` DROP INDEX IF EXISTS `idx_job_applications_jobseeker`;
ALTER TABLE `job_applications` DROP INDEX IF EXISTS `idx_job_applications_job_status`;

-- messages: conversation_id is covered by idx_conv_created (conversation_id, created_at)
-- and sender_id is covered by idx_msg_sender_created (sender_id, created_at)
ALTER TABLE `messages` DROP INDEX IF EXISTS `idx_conv`;
ALTER TABLE `messages` DROP INDEX IF EXISTS `idx_sender`;

-- user_subscriptions: (user_id, status) is covered by idx_subs_user_status_ends (user_id, status, ends_at)
ALTER TABLE `user_subscriptions` DROP INDEX IF EXISTS `idx_user_status`;

-- notifications: (user_id, is_read) is covered by idx_notif_user_unread_created (user_id, is_read, created_at)
ALTER TABLE `notifications` DROP INDEX IF EXISTS `idx_user_read`;

-- ----------------------------------------------------------------------------
-- OPTIMIZATION COMPLETED CLEANLY
-- ----------------------------------------------------------------------------
