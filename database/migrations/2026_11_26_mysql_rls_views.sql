-- =============================================================================
-- NexHire - Authoritative MySQL Session-Scoped Row-Level Security Views
-- Generated: 2026-11-26
-- Standards: OWASP Top 10 A01:2021-Broken Access Control / CWE-639 (IDOR)
-- Description: Provides database-level row isolation via MySQL Views using
--              session context variables: @current_user_id, @current_user_role,
--              and @current_company_id.
-- =============================================================================

SET NAMES utf8mb4;

-- 1. My Applications View (Job Seeker sees own; Recruiter sees applicants to own jobs; Admin sees all)
CREATE OR REPLACE VIEW `v_my_applications` AS
SELECT * FROM `job_applications`
WHERE `jobseeker_id` = @current_user_id
   OR @current_user_role IN ('admin', 'super_admin')
   OR `job_id` IN (SELECT `id` FROM `jobs` WHERE `recruiter_id` = @current_user_id);

-- 2. My Resumes View (Only resume owner or Admin)
CREATE OR REPLACE VIEW `v_my_resumes` AS
SELECT * FROM `user_resumes`
WHERE `user_id` = @current_user_id
   OR @current_user_role IN ('admin', 'super_admin');

-- 3. My Saved Jobs View (Only candidate who saved the job)
CREATE OR REPLACE VIEW `v_my_saved_jobs` AS
SELECT * FROM `saved_jobs`
WHERE `user_id` = @current_user_id
   OR @current_user_role IN ('admin', 'super_admin');

-- 4. My Job Alerts View (Only candidate who created the alert)
CREATE OR REPLACE VIEW `v_my_job_alerts` AS
SELECT * FROM `job_alerts`
WHERE `user_id` = @current_user_id
   OR @current_user_role IN ('admin', 'super_admin');

-- 5. My Notifications View (Only recipient)
CREATE OR REPLACE VIEW `v_my_notifications` AS
SELECT * FROM `notifications`
WHERE `user_id` = @current_user_id
   OR @current_user_role IN ('admin', 'super_admin');

-- 6. My Messages View (Sender or Recipient)
CREATE OR REPLACE VIEW `v_my_messages` AS
SELECT * FROM `messages`
WHERE `sender_id` = @current_user_id
   OR `recipient_id` = @current_user_id
   OR @current_user_role IN ('admin', 'super_admin');

-- 7. My Recruiter Jobs View (Only posting recruiter or company admin)
CREATE OR REPLACE VIEW `v_my_recruiter_jobs` AS
SELECT * FROM `jobs`
WHERE `recruiter_id` = @current_user_id
   OR `company_id` = @current_company_id
   OR @current_user_role IN ('admin', 'super_admin');

-- 8. My Company Invoices & Payments View (Only company billing owner)
CREATE OR REPLACE VIEW `v_my_payments` AS
SELECT * FROM `payments`
WHERE `user_id` = @current_user_id
   OR `company_id` = @current_company_id
   OR @current_user_role IN ('admin', 'super_admin');
