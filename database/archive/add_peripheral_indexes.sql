-- NexHire High-Scale Migration: Peripheral Foreign Key Indexing
-- Optimizes query throughput and eliminates table lock contention for 1 Lakh Recruiters & 50 Lakh Job Seekers

ALTER TABLE `activity_log` ADD INDEX `idx_act_user_created` (`user_id`, `created_at`);
ALTER TABLE `company_reviews` ADD INDEX `idx_rev_company_status` (`company_id`, `status`), ADD INDEX `idx_rev_user` (`user_id`);
ALTER TABLE `community_posts` ADD INDEX `idx_comm_posts_user_created` (`user_id`, `created_at`);
ALTER TABLE `community_replies` ADD INDEX `idx_comm_replies_post_user` (`post_id`, `user_id`);
ALTER TABLE `job_alerts` ADD INDEX `idx_alerts_user_active` (`user_id`, `is_active`), ADD INDEX `idx_alerts_loc` (`location_id`);
ALTER TABLE `interviews` ADD INDEX `idx_interviews_app_status` (`application_id`, `status`), ADD INDEX `idx_interviews_sched` (`scheduled_at`);
ALTER TABLE `application_answers` ADD INDEX `idx_app_answers_app_q` (`application_id`, `question_id`);
ALTER TABLE `companies` ADD INDEX `idx_comp_state_dist` (`state_id`, `district_id`);
ALTER TABLE `chatbot_feedback` ADD INDEX `idx_chatbot_fb_user` (`user_id`);
ALTER TABLE `blogs` ADD INDEX `idx_blogs_author` (`author_id`);
ALTER TABLE `hiring_records` ADD INDEX `idx_hiring_recruiter` (`recruiter_id`);

-- Permanent activation of core menus
UPDATE `menus` SET `is_active` = 1 WHERE `id` IN (54, 56);
