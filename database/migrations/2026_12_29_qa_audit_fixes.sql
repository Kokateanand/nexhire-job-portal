-- NexHire QA Audit Fixes Migration (Idempotent, MySQL/MariaDB compatible)
-- Covers: A14-BUG-02 (internal_notes / candidate_instructions), A14-BUG-04 (calendar_sequence),
--         A10-BUG-05 (/recruiter/reports menu row), A10-BUG-10 (menus sort_order dedup),
--         A10-BUG-08 (Free Starter features JSON sync), A23-BUG-01 (jobs.applications_count reconcile).

-- 1. interview_schedules.calendar_sequence (A14-BUG-04)
SET @col_exists := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'interview_schedules' AND COLUMN_NAME = 'calendar_sequence'
);
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE interview_schedules ADD COLUMN calendar_sequence INT UNSIGNED NOT NULL DEFAULT 0 AFTER status',
    'DO 0'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. interview_schedules.internal_notes & candidate_instructions (A14-BUG-02)
SET @col_exists := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'interview_schedules' AND COLUMN_NAME = 'internal_notes'
);
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE interview_schedules ADD COLUMN internal_notes TEXT NULL AFTER notes',
    'DO 0'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'interview_schedules' AND COLUMN_NAME = 'candidate_instructions'
);
SET @sql := IF(@col_exists = 0,
    'ALTER TABLE interview_schedules ADD COLUMN candidate_instructions TEXT NULL AFTER internal_notes',
    'DO 0'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Backfill internal_notes from legacy notes where empty (keeps private notes out of candidate_instructions)
UPDATE interview_schedules
SET internal_notes = notes
WHERE internal_notes IS NULL AND notes IS NOT NULL AND notes <> '';

-- 3. Fix duplicate sort_order=11 and add missing /recruiter/reports row (A10-BUG-05, A10-BUG-10)
UPDATE menus SET sort_order = 12 WHERE menu_group = 'recruiter_dashboard' AND link_path = '/recruiter/interviews' AND sort_order = 11;
UPDATE menus SET sort_order = 13 WHERE menu_group = 'recruiter_dashboard' AND link_path = '/recruiter/analytics' AND sort_order = 12;
UPDATE menus SET sort_order = 15 WHERE menu_group = 'recruiter_dashboard' AND link_path = '/messages' AND sort_order = 13;
UPDATE menus SET sort_order = 16 WHERE menu_group = 'recruiter_dashboard' AND link_path = '#section:Monetization' AND sort_order = 14;
UPDATE menus SET sort_order = 17 WHERE menu_group = 'recruiter_dashboard' AND link_path = '/recruiter/plans' AND sort_order = 15;
UPDATE menus SET sort_order = 18 WHERE menu_group = 'recruiter_dashboard' AND link_path = '/recruiter/ads' AND sort_order = 16;
UPDATE menus SET sort_order = 19 WHERE menu_group = 'recruiter_dashboard' AND link_path = '/recruiter/billing' AND sort_order = 17;
UPDATE menus SET sort_order = 20 WHERE menu_group = 'recruiter_dashboard' AND link_path = '#section:Activity & Account' AND sort_order = 18;
UPDATE menus SET sort_order = 21 WHERE menu_group = 'recruiter_dashboard' AND link_path = '/notifications' AND sort_order = 19;
UPDATE menus SET sort_order = 22 WHERE menu_group = 'recruiter_dashboard' AND link_path = '/recruiter/settings' AND sort_order = 20;

INSERT INTO menus (menu_group, label, link_path, icon_class, sort_order, is_active)
SELECT 'recruiter_dashboard', 'Performance Reports', '/recruiter/reports', 'fas fa-chart-line', 14, 1
WHERE NOT EXISTS (
    SELECT 1 FROM menus WHERE menu_group = 'recruiter_dashboard' AND link_path = '/recruiter/reports'
);

-- 4. Sync Free Starter subscription plan features JSON with structured columns (A10-BUG-08)
UPDATE subscription_plans
SET features = '["Standard Support","Email Notifications"]'
WHERE id = 1 AND price = 0 AND resume_view_limit = 20 AND job_post_limit = 3;

-- 5. Reconcile denormalized jobs.applications_count with real non-deleted COUNT(job_applications) (A23-BUG-01)
UPDATE jobs j
SET j.applications_count = (
    SELECT COUNT(*) FROM job_applications a
    WHERE a.job_id = j.id AND a.deleted_at IS NULL
);
