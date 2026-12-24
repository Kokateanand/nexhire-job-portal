-- NexHire Hostinger Production-Ready Database Install SQL (Schema + All Migrations + Seeds)
-- Built automatically from database/schema.sql + database/migrations/ via scripts/build_install_sql.php
-- Generated: 2026-12-20 16:48:51 UTC | Tables: 125 | Columns: 1465 | Recorded Migrations: 95
SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';
SET NAMES utf8mb4;

-- ---------------------------------------------------------
-- Table structure for table `activity_log`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `activity_log`;
CREATE TABLE `activity_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `actor_email` varchar(150) DEFAULT NULL,
  `actor_role` varchar(50) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `category` varchar(50) NOT NULL DEFAULT 'general',
  `description` text DEFAULT NULL,
  `old_values` longtext DEFAULT NULL,
  `new_values` longtext DEFAULT NULL,
  `entity_type` varchar(50) DEFAULT NULL COMMENT 'e.g. user, job, application',
  `entity_id` int(10) unsigned DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_action` (`action`),
  KEY `idx_created` (`created_at`),
  KEY `idx_act_user_created` (`user_id`,`created_at`),
  KEY `idx_act_entity_id` (`entity_id`),
  KEY `idx_act_category` (`category`),
  KEY `idx_act_entity_type` (`entity_type`),
  KEY `idx_act_action_created` (`action`,`created_at`),
  CONSTRAINT `activity_log_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `ad_analytics_daily`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `ad_analytics_daily`;
CREATE TABLE `ad_analytics_daily` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `booking_id` int(10) unsigned NOT NULL,
  `date` date NOT NULL,
  `impressions` int(10) unsigned NOT NULL DEFAULT 0,
  `clicks` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_booking_date` (`booking_id`,`date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `ad_blocked_dates`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `ad_blocked_dates`;
CREATE TABLE `ad_blocked_dates` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `placement_id` int(10) unsigned NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ad_blocked_dates` (`placement_id`,`start_date`,`end_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `ad_bookings`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `ad_bookings`;
CREATE TABLE `ad_bookings` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `booking_reference` varchar(50) NOT NULL,
  `placement_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `campaign_name` varchar(150) DEFAULT NULL,
  `campaign_objective` varchar(50) NOT NULL DEFAULT 'JOB_APPLICATIONS',
  `ad_type` varchar(50) NOT NULL DEFAULT 'sponsored_job',
  `headline` varchar(200) DEFAULT NULL,
  `description_text` text DEFAULT NULL,
  `creative_path` varchar(255) DEFAULT NULL,
  `destination_url` varchar(500) DEFAULT NULL,
  `target_locations` text DEFAULT NULL,
  `target_categories` text DEFAULT NULL,
  `target_devices` varchar(100) NOT NULL DEFAULT 'all',
  `promoted_type` varchar(50) NOT NULL DEFAULT 'job',
  `promoted_id` int(10) unsigned NOT NULL,
  `package_id` int(10) unsigned DEFAULT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `status` varchar(50) NOT NULL DEFAULT 'cart',
  `is_paused` tinyint(1) NOT NULL DEFAULT 0,
  `terms_accepted_at` datetime DEFAULT NULL,
  `price_paid` decimal(10,2) NOT NULL DEFAULT 0.00,
  `gst_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `payment_id` int(10) unsigned DEFAULT NULL,
  `hold_expires_at` datetime DEFAULT NULL,
  `impressions_count` int(10) unsigned NOT NULL DEFAULT 0,
  `unique_impressions_count` int(10) unsigned NOT NULL DEFAULT 0,
  `clicks_count` int(10) unsigned NOT NULL DEFAULT 0,
  `unique_clicks_count` int(10) unsigned NOT NULL DEFAULT 0,
  `rejection_reason` text DEFAULT NULL,
  `admin_notes` text DEFAULT NULL,
  `reviewed_by` int(10) unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `booking_reference` (`booking_reference`),
  KEY `idx_ad_bookings_lookup` (`placement_id`,`start_date`,`end_date`,`status`),
  KEY `idx_ad_bookings_user` (`user_id`,`status`),
  KEY `idx_ad_bookings_promoted` (`promoted_type`,`promoted_id`),
  KEY `fk_ad_bookings_payment` (`payment_id`),
  CONSTRAINT `fk_ad_bookings_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`),
  CONSTRAINT `fk_ad_bookings_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `ad_packages`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `ad_packages`;
CREATE TABLE `ad_packages` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `placement_id` int(10) unsigned DEFAULT NULL,
  `ad_type` varchar(50) DEFAULT 'all',
  `name` varchar(100) NOT NULL,
  `duration_days` int(10) unsigned NOT NULL,
  `included_impressions` int(10) unsigned NOT NULL DEFAULT 0,
  `included_clicks` int(10) unsigned NOT NULL DEFAULT 0,
  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `priority` int(10) unsigned NOT NULL DEFAULT 10,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ad_packages_placement` (`placement_id`,`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `ad_placements`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `ad_placements`;
CREATE TABLE `ad_placements` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(50) NOT NULL,
  `name` varchar(100) NOT NULL,
  `page_module` varchar(50) NOT NULL DEFAULT 'general',
  `position` varchar(50) NOT NULL DEFAULT 'top',
  `desktop_dimensions` varchar(50) NOT NULL DEFAULT '1200x300',
  `mobile_dimensions` varchar(50) NOT NULL DEFAULT '600x300',
  `description` text DEFAULT NULL,
  `max_concurrent` int(10) unsigned NOT NULL DEFAULT 4,
  `priority` int(10) unsigned NOT NULL DEFAULT 50,
  `allowed_ad_types` varchar(255) NOT NULL DEFAULT 'sponsored_job,banner_image,company_spotlight,candidate_profile',
  `fallback_type` varchar(50) NOT NULL DEFAULT 'house_ad',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `ad_status_history`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `ad_status_history`;
CREATE TABLE `ad_status_history` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `booking_id` int(10) unsigned NOT NULL,
  `from_status` varchar(50) DEFAULT NULL,
  `to_status` varchar(50) NOT NULL,
  `changed_by_user_id` int(10) unsigned DEFAULT NULL,
  `reason` text DEFAULT NULL,
  `metadata` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_booking_id` (`booking_id`),
  KEY `idx_to_status` (`to_status`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `addon_packages`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `addon_packages`;
CREATE TABLE `addon_packages` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(10,2) NOT NULL,
  `type` enum('featured_job','urgent_job','resume_access','banner_ad','custom') NOT NULL,
  `quantity` int(10) unsigned DEFAULT 1,
  `validity_days` int(10) unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `ads`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `ads`;
CREATE TABLE `ads` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(150) NOT NULL,
  `placement` enum('homepage','sidebar','banner') NOT NULL,
  `ad_type` varchar(20) DEFAULT 'image',
  `image_path` varchar(255) DEFAULT NULL,
  `link_url` varchar(500) DEFAULT NULL,
  `ad_code` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `clicks_count` int(10) unsigned NOT NULL DEFAULT 0,
  `impressions_count` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `application_answers`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `application_answers`;
CREATE TABLE `application_answers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `application_id` int(10) unsigned NOT NULL,
  `question_id` int(11) NOT NULL,
  `answer` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_app` (`application_id`),
  KEY `idx_app_answers_app_q` (`application_id`,`question_id`),
  KEY `fk_aa_q` (`question_id`),
  CONSTRAINT `fk_aa_app` FOREIGN KEY (`application_id`) REFERENCES `job_applications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_aa_q` FOREIGN KEY (`question_id`) REFERENCES `job_questions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `application_status_history`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `application_status_history`;
CREATE TABLE `application_status_history` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `application_id` int(10) unsigned NOT NULL,
  `from_status` varchar(30) DEFAULT NULL COMMENT 'Previous status (NULL for initial)',
  `to_status` varchar(30) NOT NULL COMMENT 'New status',
  `changed_by` int(10) unsigned DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `changed_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_app_id` (`application_id`),
  KEY `idx_changed_by` (`changed_by`),
  KEY `idx_changed_at` (`changed_at`),
  KEY `idx_ash_app_changed` (`application_id`,`changed_at`),
  CONSTRAINT `fk_ash_application` FOREIGN KEY (`application_id`) REFERENCES `job_applications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ash_changed_by` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `assessment_attempts`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `assessment_attempts`;
CREATE TABLE `assessment_attempts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `attempt_token` varchar(64) DEFAULT NULL,
  `started_at` datetime DEFAULT NULL,
  `assessment_id` int(11) NOT NULL,
  `score` int(11) NOT NULL,
  `status` enum('in_progress','completed','abandoned','expired') DEFAULT 'completed',
  `passed` tinyint(1) NOT NULL,
  `taken_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_aa_user` (`user_id`),
  KEY `idx_aa_assessment` (`assessment_id`),
  CONSTRAINT `fk_aa_assessment` FOREIGN KEY (`assessment_id`) REFERENCES `skill_assessments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_aa_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `assessment_questions`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `assessment_questions`;
CREATE TABLE `assessment_questions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `assessment_id` int(11) NOT NULL,
  `question_text` text NOT NULL,
  `option_a` varchar(255) NOT NULL,
  `option_b` varchar(255) NOT NULL,
  `option_c` varchar(255) NOT NULL,
  `option_d` varchar(255) NOT NULL,
  `correct_option` enum('A','B','C','D') NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_aq_assessment` (`assessment_id`),
  CONSTRAINT `fk_aq_assessment` FOREIGN KEY (`assessment_id`) REFERENCES `skill_assessments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `automation_funnels`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `automation_funnels`;
CREATE TABLE `automation_funnels` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `trigger_event` varchar(100) NOT NULL COMMENT 'e.g. List Applied, Contact Created',
  `status` enum('draft','published') NOT NULL DEFAULT 'draft',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `blocked_companies`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `blocked_companies`;
CREATE TABLE `blocked_companies` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `company_id` int(10) unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_block` (`user_id`,`company_id`),
  KEY `idx_user` (`user_id`),
  KEY `fk_bc_company` (`company_id`),
  CONSTRAINT `fk_bc_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bc_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `blog_categories`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `blog_categories`;
CREATE TABLE `blog_categories` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `blog_comments`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `blog_comments`;
CREATE TABLE `blog_comments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `blog_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `author_name` varchar(100) NOT NULL,
  `author_email` varchar(150) NOT NULL,
  `comment` text NOT NULL,
  `status` enum('approved','pending','spam') NOT NULL DEFAULT 'approved',
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_blog_comments_blog_id` (`blog_id`),
  KEY `idx_blog_comments_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `blogs`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `blogs`;
CREATE TABLE `blogs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL,
  `content` longtext NOT NULL,
  `excerpt` text DEFAULT NULL,
  `tags` varchar(255) DEFAULT NULL,
  `image_path` varchar(255) DEFAULT NULL,
  `author_id` int(10) unsigned NOT NULL,
  `status` enum('draft','published') NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `category_id` int(10) unsigned DEFAULT NULL,
  `meta_title` varchar(255) DEFAULT NULL,
  `meta_description` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `fk_blogs_category` (`category_id`),
  KEY `idx_blogs_author` (`author_id`),
  KEY `idx_blogs_status_updated` (`status`,`updated_at`),
  CONSTRAINT `fk_blogs_author` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_blogs_category` FOREIGN KEY (`category_id`) REFERENCES `blog_categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `bulk_import_batches`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `bulk_import_batches`;
CREATE TABLE `bulk_import_batches` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `batch_name` varchar(255) DEFAULT NULL COMMENT 'Optional name for this batch',
  `total_urls` int(10) unsigned NOT NULL DEFAULT 0,
  `processed` int(10) unsigned NOT NULL DEFAULT 0,
  `succeeded` int(10) unsigned NOT NULL DEFAULT 0,
  `failed` int(10) unsigned NOT NULL DEFAULT 0,
  `status` enum('pending','processing','completed','cancelled') NOT NULL DEFAULT 'pending',
  `created_by` int(10) unsigned DEFAULT NULL COMMENT 'Admin user ID who created the batch',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `completed_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_status` (`status`),
  KEY `idx_created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `bulk_import_urls`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `bulk_import_urls`;
CREATE TABLE `bulk_import_urls` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `batch_id` int(10) unsigned NOT NULL,
  `url` varchar(2048) NOT NULL,
  `status` enum('pending','processing','success','failed','duplicate') NOT NULL DEFAULT 'pending',
  `error_message` text DEFAULT NULL,
  `extracted_title` varchar(500) DEFAULT NULL,
  `extracted_company` varchar(255) DEFAULT NULL,
  `extracted_description` text DEFAULT NULL,
  `extracted_skills` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`extracted_skills`)),
  `extracted_experience_level` varchar(50) DEFAULT NULL,
  `extracted_salary_range` varchar(100) DEFAULT NULL,
  `is_ai_extracted` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Whether AI was used for extraction',
  `job_id` int(10) unsigned DEFAULT NULL,
  `apply_url` varchar(2048) DEFAULT NULL COMMENT 'External application URL',
  `processed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_batch_id` (`batch_id`),
  KEY `idx_status` (`status`),
  KEY `idx_job_id` (`job_id`),
  CONSTRAINT `fk_biu_job` FOREIGN KEY (`job_id`) REFERENCES `jobs` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_bulk_url_batch` FOREIGN KEY (`batch_id`) REFERENCES `bulk_import_batches` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `career_portals`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `career_portals`;
CREATE TABLE `career_portals` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_name` varchar(150) NOT NULL,
  `portal_url` varchar(500) NOT NULL,
  `parser_type` enum('rss','lever','greenhouse','generic_html') NOT NULL DEFAULT 'rss',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `consecutive_failures` int(10) unsigned NOT NULL DEFAULT 0,
  `last_error` varchar(500) DEFAULT NULL,
  `auto_paused_at` datetime DEFAULT NULL,
  `last_scraped_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `chatbot_feedback`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `chatbot_feedback`;
CREATE TABLE `chatbot_feedback` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `role` varchar(50) DEFAULT 'guest',
  `user_message` text NOT NULL,
  `bot_reply` text NOT NULL,
  `rating` enum('like','dislike') NOT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_chatbot_fb_user` (`user_id`),
  CONSTRAINT `fk_cf_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `communities`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `communities`;
CREATE TABLE `communities` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `icon` varchar(50) DEFAULT 'fa-users',
  `cover_color` varchar(50) DEFAULT '#6c63ff',
  `image_path` varchar(255) DEFAULT NULL,
  `category` enum('industry','skill','career','general') DEFAULT 'industry',
  `member_count` int(11) DEFAULT 0,
  `post_count` int(11) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `idx_comm_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `community_likes`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `community_likes`;
CREATE TABLE `community_likes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `post_id` int(11) DEFAULT NULL,
  `reply_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_post_like` (`user_id`,`post_id`),
  UNIQUE KEY `uk_reply_like` (`user_id`,`reply_id`),
  KEY `fk_cl_post` (`post_id`),
  KEY `fk_cl_reply` (`reply_id`),
  CONSTRAINT `fk_cl_post` FOREIGN KEY (`post_id`) REFERENCES `community_posts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cl_reply` FOREIGN KEY (`reply_id`) REFERENCES `community_replies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cl_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `community_members`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `community_members`;
CREATE TABLE `community_members` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `community_id` int(11) NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `role` enum('member','moderator') DEFAULT 'member',
  `joined_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_comm_member` (`community_id`,`user_id`),
  KEY `idx_cm_user` (`user_id`),
  CONSTRAINT `fk_cm_community` FOREIGN KEY (`community_id`) REFERENCES `communities` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cm_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `community_posts`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `community_posts`;
CREATE TABLE `community_posts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `community_id` int(11) NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `title` varchar(500) DEFAULT NULL,
  `content` text NOT NULL,
  `post_type` enum('discussion','question','tip','announcement') DEFAULT 'discussion',
  `likes_count` int(11) DEFAULT 0,
  `replies_count` int(11) DEFAULT 0,
  `is_pinned` tinyint(1) DEFAULT 0,
  `status` enum('active','reported','hidden') DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_cp_community` (`community_id`,`created_at`),
  KEY `idx_cp_pinned` (`community_id`,`is_pinned`),
  KEY `idx_comm_posts_user_created` (`user_id`,`created_at`),
  CONSTRAINT `fk_cp_community` FOREIGN KEY (`community_id`) REFERENCES `communities` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `community_replies`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `community_replies`;
CREATE TABLE `community_replies` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `post_id` int(11) NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `content` text NOT NULL,
  `likes_count` int(11) DEFAULT 0,
  `status` enum('active','reported','hidden') DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_cr_post` (`post_id`),
  KEY `idx_comm_replies_post_user` (`post_id`,`user_id`),
  KEY `fk_crp_user` (`user_id`),
  CONSTRAINT `fk_crp_post` FOREIGN KEY (`post_id`) REFERENCES `community_posts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_crp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `companies`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `companies`;
CREATE TABLE `companies` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `legal_name` varchar(255) DEFAULT NULL,
  `company_type` varchar(50) NOT NULL DEFAULT 'company',
  `slug` varchar(200) NOT NULL,
  `logo_path` varchar(255) DEFAULT NULL,
  `cover_path` varchar(255) DEFAULT NULL,
  `website` varchar(255) DEFAULT NULL,
  `official_email` varchar(150) DEFAULT NULL,
  `phone` varchar(255) DEFAULT NULL,
  `industry` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `mission` text DEFAULT NULL,
  `culture` text DEFAULT NULL,
  `benefits` text DEFAULT NULL,
  `headquarters` varchar(255) DEFAULT NULL,
  `employee_count` varchar(50) DEFAULT NULL COMMENT 'e.g. 1-50, 51-200',
  `founded_year` year(4) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `district` varchar(100) DEFAULT NULL,
  `district_id` smallint(5) unsigned DEFAULT NULL,
  `taluka_id` smallint(5) unsigned DEFAULT NULL,
  `village_id` int(10) unsigned DEFAULT NULL,
  `state` varchar(100) DEFAULT NULL,
  `state_id` smallint(5) unsigned DEFAULT NULL,
  `country` varchar(100) DEFAULT 'India',
  `address` text DEFAULT NULL,
  `gstin` varchar(255) DEFAULT NULL,
  `pan` varchar(255) DEFAULT NULL,
  `cin` varchar(255) DEFAULT NULL,
  `incorporation_date` date DEFAULT NULL,
  `pincode` varchar(10) DEFAULT NULL,
  `is_verified` tinyint(1) NOT NULL DEFAULT 0,
  `verified_at` datetime DEFAULT NULL,
  `status` enum('active','inactive','pending') NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  `deleted_by` int(10) unsigned DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `company_document_path` varchar(255) DEFAULT NULL,
  `kyc_document_hash` varchar(255) DEFAULT NULL,
  `company_document_status` varchar(50) DEFAULT 'not_submitted',
  `kyc_status` enum('not_submitted','pending_review','verified','rejected') NOT NULL DEFAULT 'not_submitted',
  `company_document_notes` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `idx_industry` (`industry`),
  KEY `idx_verified` (`is_verified`),
  KEY `idx_comp_state_dist` (`state_id`,`district_id`),
  KEY `idx_companies_name` (`name`),
  KEY `idx_comp_taluka_id` (`taluka_id`),
  KEY `idx_comp_village_id` (`village_id`),
  KEY `fk_comp_district` (`district_id`),
  KEY `idx_companies_active_status` (`is_active`,`status`),
  KEY `idx_companies_deleted_at` (`deleted_at`),
  KEY `idx_companies_status_deleted` (`is_active`,`status`,`deleted_at`),
  CONSTRAINT `fk_comp_district` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_comp_state` FOREIGN KEY (`state_id`) REFERENCES `states` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_comp_taluka` FOREIGN KEY (`taluka_id`) REFERENCES `talukas` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_comp_village` FOREIGN KEY (`village_id`) REFERENCES `villages` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `company_reviews`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `company_reviews`;
CREATE TABLE `company_reviews` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `overall_rating` tinyint(4) NOT NULL DEFAULT 3,
  `culture_rating` tinyint(4) DEFAULT NULL,
  `salary_rating` tinyint(4) DEFAULT NULL,
  `wlb_rating` tinyint(4) DEFAULT NULL,
  `title` varchar(255) DEFAULT '',
  `pros` text DEFAULT NULL,
  `cons` text DEFAULT NULL,
  `designation` varchar(100) DEFAULT '',
  `employment_type` enum('full_time','part_time','contract','intern','former') DEFAULT 'full_time',
  `is_anonymous` tinyint(1) DEFAULT 0,
  `status` enum('pending','approved','rejected','changes_requested') DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_company_reviews_company_user` (`company_id`,`user_id`),
  KEY `idx_company` (`company_id`),
  KEY `idx_status` (`status`),
  KEY `idx_rev_company_status` (`company_id`,`status`),
  KEY `idx_rev_user` (`user_id`),
  KEY `idx_company_reviews_cover` (`company_id`,`status`,`overall_rating`),
  CONSTRAINT `fk_cr_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `company_team_members`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `company_team_members`;
CREATE TABLE `company_team_members` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `invited_by` int(10) unsigned DEFAULT NULL,
  `email` varchar(150) NOT NULL,
  `full_name` varchar(120) DEFAULT NULL,
  `team_role` enum('owner','admin','hiring_manager','interviewer') NOT NULL DEFAULT 'hiring_manager',
  `permissions_json` text DEFAULT NULL,
  `invite_token` varchar(100) DEFAULT NULL,
  `status` enum('pending','active','revoked','declined') NOT NULL DEFAULT 'pending',
  `invited_at` datetime NOT NULL DEFAULT current_timestamp(),
  `accepted_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ctm_company_email` (`company_id`,`email`),
  UNIQUE KEY `uk_ctm_invite_token` (`invite_token`),
  KEY `idx_ctm_user_status` (`user_id`,`status`),
  KEY `idx_ctm_company_status` (`company_id`,`status`),
  CONSTRAINT `fk_ctm_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ctm_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `contact_messages`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `contact_messages`;
CREATE TABLE `contact_messages` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `phone` varchar(255) DEFAULT NULL,
  `subject` varchar(200) NOT NULL,
  `message` text NOT NULL,
  `status` enum('new','open','in-progress','resolved','closed') NOT NULL DEFAULT 'new',
  `admin_reply` text DEFAULT NULL,
  `replied_at` datetime DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `ticket_type` enum('ticket','inquiry','suggestion') NOT NULL DEFAULT 'inquiry',
  `priority` enum('low','medium','high') NOT NULL DEFAULT 'medium',
  `resolution_notes` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_contact_status` (`status`),
  KEY `idx_contact_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `conversations`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `conversations`;
CREATE TABLE `conversations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `seeker_id` int(10) unsigned NOT NULL,
  `recruiter_id` int(10) unsigned NOT NULL,
  `job_id` int(10) unsigned DEFAULT NULL,
  `last_message_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `seeker_deleted` tinyint(1) NOT NULL DEFAULT 0,
  `seeker_archived` tinyint(1) NOT NULL DEFAULT 0,
  `recruiter_deleted` tinyint(1) NOT NULL DEFAULT 0,
  `recruiter_archived` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_conv` (`seeker_id`,`recruiter_id`,`job_id`),
  KEY `fk_conv_job` (`job_id`),
  KEY `idx_conv_seeker` (`seeker_id`),
  KEY `idx_conv_recruiter` (`recruiter_id`),
  CONSTRAINT `fk_conv_job` FOREIGN KEY (`job_id`) REFERENCES `jobs` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_conv_recruiter` FOREIGN KEY (`recruiter_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_conv_seeker` FOREIGN KEY (`seeker_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `countries`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `countries`;
CREATE TABLE `countries` (
  `id` smallint(5) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `coupons`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `coupons`;
CREATE TABLE `coupons` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(50) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `discount_percent` decimal(5,2) NOT NULL DEFAULT 0.00,
  `starts_at` datetime DEFAULT NULL,
  `max_uses` int(10) unsigned DEFAULT NULL,
  `max_uses_per_user` int(11) DEFAULT 1,
  `used_count` int(10) unsigned NOT NULL DEFAULT 0,
  `expires_at` datetime DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `credit_transactions`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `credit_transactions`;
CREATE TABLE `credit_transactions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `type` enum('referral_bonus','signup_bonus','admin_adjustment','checkout_redemption','boost_redemption','ad_redemption','refund') NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `balance_after` decimal(10,2) NOT NULL DEFAULT 0.00,
  `reference_type` varchar(50) DEFAULT NULL,
  `reference_id` int(10) unsigned DEFAULT NULL,
  `description` varchar(255) NOT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ct_user_created` (`user_id`,`created_at`),
  CONSTRAINT `fk_ct_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `credit_wallets`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `credit_wallets`;
CREATE TABLE `credit_wallets` (
  `user_id` int(10) unsigned NOT NULL,
  `balance` decimal(10,2) NOT NULL DEFAULT 0.00,
  `lifetime_earned` decimal(10,2) NOT NULL DEFAULT 0.00,
  `lifetime_spent` decimal(10,2) NOT NULL DEFAULT 0.00,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_cw_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `data_import_batch_items`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `data_import_batch_items`;
CREATE TABLE `data_import_batch_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `batch_id` int(10) unsigned NOT NULL,
  `entity_type` varchar(32) NOT NULL,
  `record_id` int(10) unsigned DEFAULT NULL,
  `action` enum('created','updated','skipped','failed') NOT NULL,
  `identifier` varchar(255) NOT NULL,
  `row_number` int(10) unsigned NOT NULL,
  `row_data` longtext DEFAULT NULL,
  `imported_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`imported_data`)),
  `original_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`original_data`)),
  `error_message` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_batch` (`batch_id`),
  KEY `idx_action` (`action`),
  KEY `idx_identifier` (`identifier`),
  KEY `idx_batch_items_batch_row` (`batch_id`,`row_number`,`id`),
  CONSTRAINT `data_import_batch_items_ibfk_1` FOREIGN KEY (`batch_id`) REFERENCES `data_import_batches` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `data_import_batches`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `data_import_batches`;
CREATE TABLE `data_import_batches` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `batch_code` varchar(32) NOT NULL,
  `staging_key` varchar(64) DEFAULT NULL,
  `entity_type` varchar(50) NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `source_url` varchar(1000) DEFAULT NULL,
  `file_format` varchar(10) NOT NULL DEFAULT 'csv',
  `source_encoding` varchar(32) DEFAULT 'UTF-8',
  `duplicate_rule` enum('skip','update','reject') NOT NULL DEFAULT 'skip',
  `is_dry_run` tinyint(1) NOT NULL DEFAULT 0,
  `send_welcome_email` tinyint(1) NOT NULL DEFAULT 0,
  `allowed_update_fields` varchar(255) DEFAULT NULL,
  `column_mapping` longtext DEFAULT NULL,
  `total_rows` int(10) unsigned NOT NULL DEFAULT 0,
  `imported_count` int(10) unsigned NOT NULL DEFAULT 0,
  `updated_count` int(10) unsigned NOT NULL DEFAULT 0,
  `skipped_count` int(10) unsigned NOT NULL DEFAULT 0,
  `failed_count` int(10) unsigned NOT NULL DEFAULT 0,
  `status` enum('dry_run','processing','completed','reverted','failed') NOT NULL DEFAULT 'completed',
  `summary_report` longtext DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `schedule_id` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `completed_at` datetime DEFAULT NULL,
  `reverted_at` datetime DEFAULT NULL,
  `reverted_by` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `batch_code` (`batch_code`),
  KEY `idx_entity` (`entity_type`),
  KEY `idx_status` (`status`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_batches_status_entity` (`status`,`entity_type`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `data_import_schedules`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `data_import_schedules`;
CREATE TABLE `data_import_schedules` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `entity_type` varchar(50) NOT NULL,
  `source_type` enum('url','google_sheet') NOT NULL DEFAULT 'url',
  `source_url` varchar(1000) NOT NULL,
  `file_format` varchar(10) NOT NULL DEFAULT 'csv',
  `duplicate_rule` enum('skip','update','reject') NOT NULL DEFAULT 'skip',
  `frequency` enum('disabled','hourly','daily','weekly') NOT NULL DEFAULT 'daily',
  `column_mapping` longtext DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `last_run_at` timestamp NULL DEFAULT NULL,
  `last_status` varchar(32) DEFAULT NULL,
  `last_batch_id` int(10) unsigned DEFAULT NULL,
  `last_summary` text DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_import_schedules_active_freq` (`is_active`,`frequency`,`last_run_at`),
  KEY `idx_import_schedules_entity` (`entity_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `districts`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `districts`;
CREATE TABLE `districts` (
  `id` smallint(5) unsigned NOT NULL AUTO_INCREMENT,
  `state_id` smallint(5) unsigned NOT NULL,
  `name` varchar(150) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_state` (`state_id`),
  CONSTRAINT `fk_dist_state` FOREIGN KEY (`state_id`) REFERENCES `states` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `email_campaigns`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `email_campaigns`;
CREATE TABLE `email_campaigns` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `body` longtext NOT NULL,
  `status` enum('draft','scheduled','sending','sent') NOT NULL DEFAULT 'draft',
  `target_role` varchar(50) DEFAULT 'all' COMMENT 'all, jobseeker, recruiter, admin',
  `scheduled_at` datetime DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  `recipients_count` int(10) unsigned NOT NULL DEFAULT 0,
  `open_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ec_status_sched` (`status`,`scheduled_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `email_queue`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `email_queue`;
CREATE TABLE `email_queue` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `to_email` varchar(255) NOT NULL,
  `to_name` varchar(255) DEFAULT NULL,
  `subject` varchar(500) NOT NULL,
  `template_key` varchar(50) DEFAULT NULL,
  `body_html` text NOT NULL,
  `attachments_json` longtext DEFAULT NULL,
  `priority` tinyint(4) DEFAULT 5 COMMENT '1=highest, 10=lowest',
  `status` enum('pending','queued','reserved','sending','sent','failed') NOT NULL DEFAULT 'queued',
  `attempts` int(11) DEFAULT 0,
  `max_attempts` int(11) DEFAULT 3,
  `error_message` text DEFAULT NULL,
  `sent_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_priority` (`priority`,`created_at`),
  KEY `idx_eq_status_pri_id` (`status`,`priority`,`id`),
  KEY `idx_eq_status_pri_created` (`status`,`priority`,`created_at`,`id`),
  KEY `idx_eq_template_key` (`template_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `email_suppressions`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `email_suppressions`;
CREATE TABLE `email_suppressions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(191) NOT NULL,
  `reason` enum('bounce','spam_complaint','manual') NOT NULL DEFAULT 'bounce',
  `details` varchar(500) DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_suppression_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `email_templates`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `email_templates`;
CREATE TABLE `email_templates` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `template_key` varchar(100) DEFAULT NULL,
  `slug` varchar(100) NOT NULL,
  `name` varchar(150) NOT NULL,
  `subject` varchar(200) NOT NULL,
  `body` text NOT NULL,
  `variables` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Available placeholders' CHECK (json_valid(`variables`)),
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `faq_categories`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `faq_categories`;
CREATE TABLE `faq_categories` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `faqs`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `faqs`;
CREATE TABLE `faqs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `question` text NOT NULL,
  `answer` text NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `category_id` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_faqs_category` (`category_id`),
  CONSTRAINT `fk_faqs_category` FOREIGN KEY (`category_id`) REFERENCES `faq_categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `fraud_reports`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `fraud_reports`;
CREATE TABLE `fraud_reports` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `report_reference` varchar(50) DEFAULT NULL,
  `reporter_id` int(10) unsigned NOT NULL COMMENT 'User who filed the report',
  `target_type` enum('job','company','message','user') NOT NULL DEFAULT 'job',
  `target_id` int(10) unsigned DEFAULT NULL,
  `reported_user_id` int(10) unsigned DEFAULT NULL COMMENT 'Reported user (if applicable)',
  `reported_company_id` int(10) unsigned DEFAULT NULL COMMENT 'Reported company (if applicable)',
  `reported_job_id` int(10) unsigned DEFAULT NULL COMMENT 'Related job (if applicable)',
  `category` varchar(100) NOT NULL,
  `description` text NOT NULL,
  `evidence_path` varchar(500) DEFAULT NULL COMMENT 'Uploaded evidence file',
  `status` enum('open','investigating','resolved','dismissed') NOT NULL DEFAULT 'open',
  `action_taken` varchar(50) DEFAULT NULL,
  `enforcement_scope` enum('user','company','job') DEFAULT NULL,
  `admin_notes` text DEFAULT NULL,
  `appeal_notes` text DEFAULT NULL,
  `is_appealed` tinyint(1) NOT NULL DEFAULT 0,
  `resolved_by` int(10) unsigned DEFAULT NULL COMMENT 'Admin who resolved',
  `resolved_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_fraud_reference` (`report_reference`),
  KEY `idx_reporter` (`reporter_id`),
  KEY `idx_reported_user` (`reported_user_id`),
  KEY `idx_reported_company` (`reported_company_id`),
  KEY `idx_status` (`status`),
  KEY `idx_created` (`created_at`),
  KEY `fk_fr_reported_job` (`reported_job_id`),
  CONSTRAINT `fk_fr_reported_company` FOREIGN KEY (`reported_company_id`) REFERENCES `companies` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_fr_reported_job` FOREIGN KEY (`reported_job_id`) REFERENCES `jobs` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_fr_reported_user` FOREIGN KEY (`reported_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_fr_reporter` FOREIGN KEY (`reporter_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `hiring_records`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `hiring_records`;
CREATE TABLE `hiring_records` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `application_id` int(10) unsigned NOT NULL,
  `candidate_id` int(10) unsigned NOT NULL,
  `company_id` int(10) unsigned DEFAULT NULL,
  `job_id` int(10) unsigned NOT NULL,
  `recruiter_id` int(10) unsigned NOT NULL,
  `candidate_name` varchar(150) NOT NULL,
  `company_name` varchar(200) DEFAULT NULL,
  `job_title` varchar(255) NOT NULL,
  `applied_date` date DEFAULT NULL,
  `shortlisted_date` date DEFAULT NULL,
  `interview_date` date DEFAULT NULL,
  `interview_result` varchar(50) DEFAULT NULL,
  `selected_date` date DEFAULT NULL,
  `hired_date` date NOT NULL,
  `joined_date` date DEFAULT NULL,
  `offered_salary` decimal(12,2) DEFAULT NULL,
  `status` enum('hired','joined','terminated','resigned') NOT NULL DEFAULT 'hired',
  `notes` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_hr_application` (`application_id`),
  KEY `idx_candidate` (`candidate_id`),
  KEY `idx_company` (`company_id`),
  KEY `idx_job` (`job_id`),
  KEY `idx_status` (`status`),
  KEY `idx_hiring_recruiter` (`recruiter_id`),
  KEY `idx_hr_company_hired` (`company_id`,`hired_date`),
  KEY `idx_hr_hired_date` (`hired_date`),
  CONSTRAINT `fk_hr_application` FOREIGN KEY (`application_id`) REFERENCES `job_applications` (`id`),
  CONSTRAINT `fk_hr_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_hr_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_hr_job` FOREIGN KEY (`job_id`) REFERENCES `jobs` (`id`),
  CONSTRAINT `fk_hr_recruiter` FOREIGN KEY (`recruiter_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `idempotency_keys`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `idempotency_keys`;
CREATE TABLE `idempotency_keys` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `idempotency_key` varchar(255) NOT NULL,
  `status` enum('processing','success','failed') NOT NULL DEFAULT 'processing',
  `response_payload` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_idempotency_key` (`idempotency_key`),
  KEY `idx_idemp_status_updated` (`status`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `interview_feedback`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `interview_feedback`;
CREATE TABLE `interview_feedback` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `interview_id` int(10) unsigned NOT NULL,
  `author_id` int(10) unsigned DEFAULT NULL,
  `author_role` enum('recruiter','panelist','candidate') NOT NULL DEFAULT 'recruiter',
  `author_name` varchar(150) NOT NULL,
  `panelist_id` int(11) DEFAULT NULL,
  `technical_score` tinyint(3) unsigned DEFAULT NULL,
  `communication_score` tinyint(3) unsigned DEFAULT NULL,
  `problem_solving_score` tinyint(3) unsigned DEFAULT NULL,
  `overall_score` tinyint(3) unsigned DEFAULT NULL,
  `overall_recommendation` enum('strong_hire','hire','neutral','no_hire','strong_no_hire') NOT NULL DEFAULT 'neutral',
  `notes` text DEFAULT NULL,
  `is_confidential` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ifb_interview_author` (`interview_id`,`author_id`,`author_role`),
  KEY `idx_ifb_interview` (`interview_id`),
  KEY `idx_ifb_author` (`author_id`),
  KEY `idx_ifb_panelist` (`panelist_id`),
  CONSTRAINT `fk_ifb_interview` FOREIGN KEY (`interview_id`) REFERENCES `interview_schedules` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `interview_panelists`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `interview_panelists`;
CREATE TABLE `interview_panelists` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `interview_id` int(10) unsigned NOT NULL,
  `room_token` varchar(100) NOT NULL,
  `email` varchar(191) NOT NULL,
  `name` varchar(150) NOT NULL,
  `role_title` varchar(100) NOT NULL DEFAULT 'Panel Interviewer',
  `invite_token` varchar(64) NOT NULL,
  `invited_by` int(10) unsigned DEFAULT NULL,
  `status` enum('invited','joined','declined') NOT NULL DEFAULT 'invited',
  `invited_at` datetime NOT NULL DEFAULT current_timestamp(),
  `joined_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `invite_token` (`invite_token`),
  KEY `idx_interview_token` (`interview_id`,`room_token`),
  KEY `idx_email` (`email`),
  KEY `fk_ipanel_inviter` (`invited_by`),
  KEY `idx_ipanel_interview_email` (`interview_id`,`email`),
  KEY `idx_ipanel_room_token` (`room_token`),
  CONSTRAINT `fk_ipanel_inviter` FOREIGN KEY (`invited_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ipanel_schedule` FOREIGN KEY (`interview_id`) REFERENCES `interview_schedules` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `interview_question_upvotes`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `interview_question_upvotes`;
CREATE TABLE `interview_question_upvotes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `question_id` int(11) NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_question_user` (`question_id`,`user_id`),
  KEY `idx_user` (`user_id`),
  CONSTRAINT `fk_iqu_question` FOREIGN KEY (`question_id`) REFERENCES `interview_questions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_iqu_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `interview_questions`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `interview_questions`;
CREATE TABLE `interview_questions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned DEFAULT NULL,
  `company_name_text` varchar(255) DEFAULT NULL,
  `role_title` varchar(255) NOT NULL,
  `question` text NOT NULL,
  `answer_hint` text DEFAULT NULL,
  `difficulty` enum('easy','medium','hard') DEFAULT 'medium',
  `question_type` enum('technical','hr','behavioral','aptitude') DEFAULT 'technical',
  `submitted_by` int(11) DEFAULT NULL,
  `status` enum('pending','approved','rejected') DEFAULT 'pending',
  `upvotes` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_iq_status` (`status`),
  KEY `idx_iq_company` (`company_id`),
  KEY `idx_iq_role` (`role_title`),
  CONSTRAINT `fk_iq_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `interview_room_participants`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `interview_room_participants`;
CREATE TABLE `interview_room_participants` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `room_token` varchar(100) NOT NULL,
  `peer_id` varchar(100) NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `participant_name` varchar(150) NOT NULL,
  `participant_role` varchar(50) NOT NULL,
  `is_camera_on` tinyint(1) NOT NULL DEFAULT 0,
  `is_mic_on` tinyint(1) DEFAULT 1,
  `is_sharing_screen` tinyint(1) DEFAULT 0,
  `joined_at` datetime NOT NULL,
  `last_seen` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_room_peer` (`room_token`,`peer_id`),
  KEY `idx_room_seen` (`room_token`,`last_seen`),
  KEY `idx_irp_user_id` (`user_id`),
  CONSTRAINT `fk_irp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `interview_schedules`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `interview_schedules`;
CREATE TABLE `interview_schedules` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `application_id` int(10) unsigned NOT NULL,
  `scheduled_by` int(10) unsigned NOT NULL,
  `interview_date` date NOT NULL,
  `interview_time` time NOT NULL,
  `duration_minutes` int(10) unsigned DEFAULT 60,
  `type` enum('online','offline','phone','in_app') NOT NULL DEFAULT 'online',
  `location` varchar(255) DEFAULT NULL,
  `meeting_link` varchar(500) DEFAULT NULL,
  `room_token` varchar(100) DEFAULT NULL,
  `started_at` timestamp NULL DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `status` enum('scheduled','completed','cancelled','rescheduled','no_show') NOT NULL DEFAULT 'scheduled',
  `feedback` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_interview_app_date` (`application_id`,`interview_date`),
  KEY `idx_isch_app_id` (`application_id`,`id`),
  KEY `idx_isch_sched_date_time` (`scheduled_by`,`interview_date`,`interview_time`,`status`),
  KEY `idx_isch_room_token` (`room_token`),
  CONSTRAINT `interview_schedules_ibfk_1` FOREIGN KEY (`application_id`) REFERENCES `job_applications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `interview_schedules_ibfk_2` FOREIGN KEY (`scheduled_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `interviews`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `interviews`;
CREATE TABLE `interviews` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `application_id` int(10) unsigned NOT NULL,
  `schedule_id` int(10) unsigned DEFAULT NULL,
  `round` int(10) unsigned DEFAULT 1,
  `interview_type` enum('online','phone','in_person','in_app') DEFAULT 'online',
  `scheduled_at` datetime DEFAULT NULL,
  `duration_minutes` int(10) unsigned DEFAULT 30,
  `meeting_link` varchar(500) DEFAULT NULL,
  `location` varchar(255) DEFAULT NULL,
  `interviewer_name` varchar(100) DEFAULT NULL,
  `status` enum('scheduled','completed','cancelled','rescheduled','no_show') DEFAULT 'scheduled',
  `feedback` text DEFAULT NULL,
  `rating` tinyint(3) unsigned DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_application_id` (`application_id`),
  KEY `idx_status` (`status`),
  KEY `idx_interviews_app_status` (`application_id`,`status`),
  KEY `idx_interviews_sched` (`scheduled_at`),
  KEY `idx_int_schedule_id` (`schedule_id`),
  KEY `idx_int_recruiter_sched` (`schedule_id`,`scheduled_at`,`status`),
  CONSTRAINT `fk_interviews_app` FOREIGN KEY (`application_id`) REFERENCES `job_applications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_interviews_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `interview_schedules` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `job_alerts`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `job_alerts`;
CREATE TABLE `job_alerts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `keywords` varchar(255) DEFAULT '',
  `state_id` smallint(5) unsigned DEFAULT NULL,
  `district_id` smallint(5) unsigned DEFAULT NULL,
  `category_id` int(10) unsigned DEFAULT NULL,
  `job_type` varchar(50) DEFAULT '',
  `work_type` varchar(50) DEFAULT '',
  `salary_min` int(11) DEFAULT 0,
  `frequency` enum('daily','weekly') DEFAULT 'daily',
  `is_active` tinyint(1) DEFAULT 1,
  `last_sent_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `cooldown_minutes` int(11) DEFAULT 60,
  PRIMARY KEY (`id`),
  KEY `idx_alerts_user_active` (`user_id`,`is_active`),
  KEY `idx_ja_state_id` (`state_id`),
  KEY `idx_ja_district_id` (`district_id`),
  KEY `idx_ja_category_id` (`category_id`),
  KEY `idx_ja_active_cat` (`is_active`,`category_id`),
  CONSTRAINT `fk_ja_cat` FOREIGN KEY (`category_id`) REFERENCES `job_categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ja_district` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ja_state` FOREIGN KEY (`state_id`) REFERENCES `states` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ja_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `job_applications`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `job_applications`;
CREATE TABLE `job_applications` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `job_id` int(10) unsigned NOT NULL,
  `hiring_for_client_snapshot` varchar(200) DEFAULT NULL,
  `jobseeker_id` int(10) unsigned NOT NULL,
  `resume_path` varchar(255) DEFAULT NULL COMMENT 'snapshot of resume at application time',
  `cover_letter` text DEFAULT NULL,
  `submission_screenshot_path` varchar(255) DEFAULT NULL COMMENT 'Path to submission confirmation screenshot',
  `status` enum('applied','under_review','shortlisted','interview','interview_missed','offered','hired','joined','rejected','withdrawn','offer_rescinded','selected') NOT NULL DEFAULT 'applied',
  `recruiter_notes` text DEFAULT NULL,
  `rating` tinyint(3) unsigned DEFAULT NULL COMMENT '1-5 stars',
  `applied_at` datetime NOT NULL DEFAULT current_timestamp(),
  `shortlisted_at` datetime DEFAULT NULL,
  `interview_at` datetime DEFAULT NULL,
  `selected_at` datetime DEFAULT NULL,
  `hired_at` datetime DEFAULT NULL,
  `joined_at` datetime DEFAULT NULL,
  `offered_salary` decimal(12,2) DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `withdrawal_reason` varchar(255) DEFAULT NULL,
  `withdrawn_at` datetime DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  `deleted_by` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_job_seeker` (`job_id`,`jobseeker_id`),
  KEY `idx_status` (`status`),
  KEY `idx_applied_at` (`applied_at`),
  KEY `idx_job_applications_job_status_applied` (`job_id`,`status`,`applied_at`),
  KEY `idx_app_seeker_status` (`jobseeker_id`,`status`),
  KEY `idx_app_seeker_applied` (`jobseeker_id`,`applied_at`),
  KEY `idx_app_job_applied` (`job_id`,`applied_at`),
  KEY `idx_app_status_applied` (`status`,`applied_at`),
  KEY `idx_job_applications_deleted_at` (`deleted_at`),
  KEY `idx_job_applications_job_deleted` (`job_id`,`deleted_at`),
  CONSTRAINT `job_applications_ibfk_1` FOREIGN KEY (`job_id`) REFERENCES `jobs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `job_applications_ibfk_2` FOREIGN KEY (`jobseeker_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `job_categories`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `job_categories`;
CREATE TABLE `job_categories` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `icon` varchar(50) DEFAULT NULL COMMENT 'icon class name',
  `parent_id` int(10) unsigned DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `parent_id` (`parent_id`),
  KEY `idx_job_categories_active_sort` (`is_active`,`sort_order`,`id`),
  CONSTRAINT `job_categories_ibfk_1` FOREIGN KEY (`parent_id`) REFERENCES `job_categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `job_questions`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `job_questions`;
CREATE TABLE `job_questions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `job_id` int(10) unsigned NOT NULL,
  `question` text NOT NULL,
  `question_type` enum('text','yesno','mcq','choice','numeric') NOT NULL DEFAULT 'text',
  `options` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`options`)),
  `is_required` tinyint(1) DEFAULT 0,
  `sort_order` int(11) DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_job` (`job_id`),
  CONSTRAINT `fk_jq_job` FOREIGN KEY (`job_id`) REFERENCES `jobs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `jobs`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `jobs`;
CREATE TABLE `jobs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `client_company_name` varchar(200) DEFAULT NULL,
  `client_verified` tinyint(1) NOT NULL DEFAULT 0,
  `recruiter_id` int(10) unsigned NOT NULL,
  `title` varchar(200) NOT NULL,
  `slug` varchar(220) NOT NULL,
  `external_id` varchar(100) DEFAULT NULL,
  `description` longtext DEFAULT NULL,
  `source_url` varchar(2048) DEFAULT NULL COMMENT 'Original posting URL',
  `apply_url` varchar(2048) DEFAULT NULL COMMENT 'External application URL for scraped jobs',
  `source_type` enum('manual','scraped','bulk_import') NOT NULL DEFAULT 'manual' COMMENT 'How this job was created',
  `bulk_import_id` int(10) unsigned DEFAULT NULL,
  `requirements` text DEFAULT NULL,
  `responsibilities` text DEFAULT NULL,
  `category_id` int(10) unsigned DEFAULT NULL,
  `location_text` varchar(200) DEFAULT NULL COMMENT 'Freeform location if not in locations table',
  `city` varchar(100) DEFAULT NULL,
  `pincode` varchar(10) DEFAULT NULL,
  `state_id` smallint(5) unsigned DEFAULT NULL,
  `district_id` smallint(5) unsigned DEFAULT NULL,
  `taluka_id` smallint(5) unsigned DEFAULT NULL,
  `village_id` int(10) unsigned DEFAULT NULL,
  `salary_min` decimal(12,2) DEFAULT NULL,
  `salary_max` decimal(12,2) DEFAULT NULL,
  `salary_display` varchar(100) DEFAULT NULL COMMENT 'e.g. Not Disclosed',
  `experience_min` decimal(4,1) DEFAULT NULL,
  `experience_max` decimal(4,1) DEFAULT NULL,
  `work_type` enum('onsite','remote','hybrid') NOT NULL DEFAULT 'onsite',
  `job_type` enum('full_time','part_time','contract','internship','freelance') NOT NULL DEFAULT 'full_time',
  `skills_required` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`skills_required`)),
  `qualification` varchar(200) DEFAULT NULL,
  `vacancies` int(10) unsigned DEFAULT 1,
  `status` enum('draft','pending_review','active','paused','expired','closed','rejected','removed') NOT NULL DEFAULT 'draft',
  `rejection_reason` text DEFAULT NULL,
  `rejected_at` datetime DEFAULT NULL,
  `is_featured` tinyint(1) NOT NULL DEFAULT 0,
  `is_urgent` tinyint(1) NOT NULL DEFAULT 0,
  `deadline` date DEFAULT NULL,
  `views_count` int(10) unsigned NOT NULL DEFAULT 0,
  `applications_count` int(10) unsigned NOT NULL DEFAULT 0,
  `approved_by` int(10) unsigned DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  `deleted_by` int(10) unsigned DEFAULT NULL,
  `whatsapp_number` varchar(20) DEFAULT NULL COMMENT 'WhatsApp contact for this job',
  `is_walk_in` tinyint(1) DEFAULT 0 COMMENT 'Is this a walk-in interview job?',
  `has_screening` tinyint(1) DEFAULT 0,
  `benefits` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `category_id` (`category_id`),
  KEY `approved_by` (`approved_by`),
  KEY `idx_created` (`created_at`),
  KEY `idx_jobs_company` (`company_id`),
  KEY `idx_jobs_recruiter_created` (`recruiter_id`,`created_at`),
  KEY `idx_jobs_location` (`state_id`,`district_id`,`taluka_id`),
  KEY `idx_jobs_bulk_import_id` (`bulk_import_id`),
  KEY `idx_jobs_village_id` (`village_id`),
  KEY `fk_jobs_district` (`district_id`),
  KEY `fk_jobs_taluka` (`taluka_id`),
  KEY `idx_jobs_city_pincode` (`city`,`pincode`),
  KEY `idx_jobs_status_deadline` (`status`,`deadline`),
  KEY `idx_jobs_recruiter_status_created` (`recruiter_id`,`status`,`created_at`),
  KEY `idx_jobs_status_updated` (`status`,`updated_at`),
  KEY `idx_jobs_external_id` (`external_id`),
  KEY `idx_jobs_recruiter_cat_status` (`recruiter_id`,`category_id`,`status`),
  KEY `idx_jobs_city_status` (`city`,`status`),
  KEY `idx_jobs_deleted_at` (`deleted_at`),
  KEY `idx_jobs_active_feed` (`status`,`deleted_at`,`is_featured`,`created_at`,`id`),
  KEY `idx_jobs_active_cat_feat` (`status`,`deleted_at`,`category_id`,`is_featured`,`created_at`,`id`),
  KEY `idx_jobs_active_work_feat` (`status`,`deleted_at`,`work_type`,`is_featured`,`created_at`,`id`),
  KEY `idx_jobs_active_type_feat` (`status`,`deleted_at`,`job_type`,`is_featured`,`created_at`,`id`),
  KEY `idx_jobs_active_state_feat` (`status`,`deleted_at`,`state_id`,`district_id`,`is_featured`,`created_at`,`id`),
  KEY `idx_jobs_active_salary_max` (`status`,`deleted_at`,`salary_max`,`id`),
  KEY `idx_jobs_active_salary_min` (`status`,`deleted_at`,`salary_min`,`id`),
  FULLTEXT KEY `idx_jobs_fulltext` (`title`,`description`,`location_text`),
  CONSTRAINT `fk_jobs_bulk_import` FOREIGN KEY (`bulk_import_id`) REFERENCES `bulk_import_urls` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_jobs_district` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_jobs_state` FOREIGN KEY (`state_id`) REFERENCES `states` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_jobs_taluka` FOREIGN KEY (`taluka_id`) REFERENCES `talukas` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_jobs_village` FOREIGN KEY (`village_id`) REFERENCES `villages` (`id`) ON DELETE SET NULL,
  CONSTRAINT `jobs_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `jobs_ibfk_2` FOREIGN KEY (`recruiter_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `jobs_ibfk_3` FOREIGN KEY (`category_id`) REFERENCES `job_categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `jobs_ibfk_5` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `jobseeker_achievements`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `jobseeker_achievements`;
CREATE TABLE `jobseeker_achievements` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `profile_id` int(10) unsigned NOT NULL,
  `title` varchar(200) NOT NULL,
  `issuer` varchar(200) DEFAULT NULL,
  `date_received` date DEFAULT NULL,
  `description` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_jsa_profile` (`profile_id`),
  CONSTRAINT `fk_jsa_profile` FOREIGN KEY (`profile_id`) REFERENCES `jobseeker_profiles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `jobseeker_certifications`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `jobseeker_certifications`;
CREATE TABLE `jobseeker_certifications` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `profile_id` int(10) unsigned NOT NULL,
  `title` varchar(200) NOT NULL,
  `issuing_organization` varchar(200) NOT NULL,
  `issue_date` date DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `does_not_expire` tinyint(1) NOT NULL DEFAULT 1,
  `credential_id` varchar(150) DEFAULT NULL,
  `credential_url` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_jsc_profile` (`profile_id`),
  CONSTRAINT `fk_jsc_profile` FOREIGN KEY (`profile_id`) REFERENCES `jobseeker_profiles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `jobseeker_education`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `jobseeker_education`;
CREATE TABLE `jobseeker_education` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `profile_id` int(10) unsigned NOT NULL,
  `degree` varchar(150) NOT NULL,
  `field_of_study` varchar(150) DEFAULT NULL,
  `institution` varchar(200) NOT NULL,
  `year_of_passing` year(4) DEFAULT NULL,
  `percentage` decimal(5,2) DEFAULT NULL,
  `grade` varchar(10) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `profile_id` (`profile_id`),
  CONSTRAINT `jobseeker_education_ibfk_1` FOREIGN KEY (`profile_id`) REFERENCES `jobseeker_profiles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `jobseeker_experience`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `jobseeker_experience`;
CREATE TABLE `jobseeker_experience` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `profile_id` int(10) unsigned NOT NULL,
  `company_name` varchar(200) NOT NULL,
  `designation` varchar(150) NOT NULL,
  `from_date` date NOT NULL,
  `to_date` date DEFAULT NULL COMMENT 'NULL = currently working',
  `is_current` tinyint(1) NOT NULL DEFAULT 0,
  `description` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `profile_id` (`profile_id`),
  CONSTRAINT `jobseeker_experience_ibfk_1` FOREIGN KEY (`profile_id`) REFERENCES `jobseeker_profiles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `jobseeker_languages`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `jobseeker_languages`;
CREATE TABLE `jobseeker_languages` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `profile_id` int(10) unsigned NOT NULL,
  `language_name` varchar(100) NOT NULL,
  `can_read` tinyint(1) NOT NULL DEFAULT 1,
  `can_write` tinyint(1) NOT NULL DEFAULT 1,
  `can_speak` tinyint(1) NOT NULL DEFAULT 1,
  `proficiency` enum('basic','conversational','fluent','native') NOT NULL DEFAULT 'conversational',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_profile_lang` (`profile_id`,`language_name`),
  CONSTRAINT `fk_jsl_profile` FOREIGN KEY (`profile_id`) REFERENCES `jobseeker_profiles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `jobseeker_preferred_categories`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `jobseeker_preferred_categories`;
CREATE TABLE `jobseeker_preferred_categories` (
  `user_id` int(10) unsigned NOT NULL,
  `category_id` int(10) unsigned NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`,`category_id`),
  KEY `idx_cat` (`category_id`),
  KEY `idx_user` (`user_id`),
  CONSTRAINT `fk_jpc_category` FOREIGN KEY (`category_id`) REFERENCES `job_categories` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_jpc_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `jobseeker_profiles`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `jobseeker_profiles`;
CREATE TABLE `jobseeker_profiles` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `date_of_birth` varchar(255) DEFAULT NULL,
  `gender` enum('male','female','other') DEFAULT NULL,
  `address` text DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `district` varchar(100) DEFAULT NULL,
  `district_id` smallint(5) unsigned DEFAULT NULL,
  `taluka_id` smallint(5) unsigned DEFAULT NULL,
  `village_id` int(10) unsigned DEFAULT NULL,
  `state` varchar(100) DEFAULT NULL,
  `state_id` smallint(5) unsigned DEFAULT NULL,
  `country` varchar(100) DEFAULT 'India',
  `pincode` varchar(10) DEFAULT NULL,
  `current_company` varchar(150) DEFAULT NULL,
  `current_designation` varchar(150) DEFAULT NULL,
  `current_salary` decimal(12,2) DEFAULT NULL,
  `expected_salary` decimal(12,2) DEFAULT NULL,
  `total_experience_years` decimal(4,1) DEFAULT NULL,
  `resume_path` varchar(255) DEFAULT NULL,
  `resume_original_name` varchar(255) DEFAULT NULL,
  `portfolio_url` varchar(255) DEFAULT NULL,
  `linkedin_url` varchar(255) DEFAULT NULL,
  `github_url` varchar(255) DEFAULT NULL,
  `profile_headline` varchar(255) DEFAULT NULL,
  `profile_summary` text DEFAULT NULL,
  `profile_completion` tinyint(3) unsigned NOT NULL DEFAULT 0 COMMENT '0-100 percentage',
  `is_actively_looking` tinyint(1) NOT NULL DEFAULT 1,
  `is_onboarded` tinyint(1) NOT NULL DEFAULT 0,
  `preferred_locations` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`preferred_locations`)),
  `preferred_categories` longtext DEFAULT NULL,
  `preferred_work_type` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`preferred_work_type`)),
  `notice_period` varchar(50) DEFAULT NULL,
  `willing_to_relocate` tinyint(1) NOT NULL DEFAULT 0,
  `work_mode_preference` enum('on_site','hybrid','remote','any') NOT NULL DEFAULT 'any',
  `shift_preference` enum('day','night','flexible') NOT NULL DEFAULT 'flexible',
  `availability_status` enum('immediate','15_days','1_month','2_months','3_months','serving_notice') NOT NULL DEFAULT 'immediate',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_visible_to_recruiters` tinyint(1) DEFAULT 1 COMMENT 'Allow recruiters to find this profile',
  `hide_contact_info` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Hide contact info until candidate applies',
  `preferred_job_type` varchar(50) DEFAULT NULL,
  `notification_preferences` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`notification_preferences`)),
  `last_report_sent_at` timestamp NULL DEFAULT NULL COMMENT 'When the last weekly report was sent',
  `description` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  KEY `idx_city` (`city`),
  KEY `idx_actively_looking` (`is_actively_looking`),
  KEY `idx_jsp_state_id` (`state_id`),
  KEY `idx_jsp_district_id` (`district_id`),
  KEY `idx_jsp_taluka_id` (`taluka_id`),
  KEY `idx_jsp_village_id` (`village_id`),
  KEY `idx_jsp_vis_completion` (`is_visible_to_recruiters`,`profile_completion`),
  KEY `idx_jsp_search_rank` (`is_visible_to_recruiters`,`profile_completion`,`updated_at`),
  CONSTRAINT `fk_jsp_district` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_jsp_state` FOREIGN KEY (`state_id`) REFERENCES `states` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_jsp_taluka` FOREIGN KEY (`taluka_id`) REFERENCES `talukas` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_jsp_village` FOREIGN KEY (`village_id`) REFERENCES `villages` (`id`) ON DELETE SET NULL,
  CONSTRAINT `jobseeker_profiles_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `jobseeker_projects`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `jobseeker_projects`;
CREATE TABLE `jobseeker_projects` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `profile_id` int(10) unsigned NOT NULL,
  `title` varchar(200) NOT NULL,
  `role` varchar(150) DEFAULT NULL,
  `technologies` varchar(255) DEFAULT NULL,
  `project_url` varchar(255) DEFAULT NULL,
  `github_url` varchar(255) DEFAULT NULL,
  `demo_url` varchar(255) DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `is_ongoing` tinyint(1) NOT NULL DEFAULT 0,
  `description` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_jsp_profile` (`profile_id`),
  CONSTRAINT `fk_jsp_profile` FOREIGN KEY (`profile_id`) REFERENCES `jobseeker_profiles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `jobseeker_skills`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `jobseeker_skills`;
CREATE TABLE `jobseeker_skills` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `profile_id` int(10) unsigned NOT NULL,
  `skill_name` varchar(100) NOT NULL,
  `proficiency_level` enum('beginner','intermediate','advanced','expert') NOT NULL DEFAULT 'intermediate',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `is_verified` tinyint(1) DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `profile_id` (`profile_id`),
  KEY `idx_skill` (`skill_name`),
  KEY `idx_js_profile_skill_name` (`profile_id`,`skill_name`),
  CONSTRAINT `jobseeker_skills_ibfk_1` FOREIGN KEY (`profile_id`) REFERENCES `jobseeker_profiles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `llm_logs`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `llm_logs`;
CREATE TABLE `llm_logs` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `provider_key` varchar(50) NOT NULL,
  `model` varchar(100) NOT NULL,
  `feature` varchar(100) DEFAULT 'general',
  `prompt_preview` varchar(255) DEFAULT NULL,
  `response_preview` varchar(255) DEFAULT NULL,
  `prompt_tokens` int(11) DEFAULT 0,
  `completion_tokens` int(11) DEFAULT 0,
  `latency_ms` int(11) DEFAULT 0,
  `status` enum('success','failed','fallback') DEFAULT 'success',
  `error_message` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_llm_provider` (`provider_key`),
  KEY `idx_llm_status` (`status`),
  KEY `idx_llm_feature` (`feature`),
  KEY `idx_llm_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `llm_providers`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `llm_providers`;
CREATE TABLE `llm_providers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `provider_key` varchar(50) NOT NULL,
  `name` varchar(100) NOT NULL,
  `logo_icon` varchar(50) DEFAULT 'fas fa-brain',
  `model` varchar(100) NOT NULL,
  `default_model` varchar(100) NOT NULL,
  `available_models` text NOT NULL,
  `api_key` text DEFAULT NULL,
  `api_endpoint` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 0,
  `is_fallback` tinyint(1) DEFAULT 0,
  `is_connected` tinyint(1) DEFAULT 0,
  `latency_ms` int(11) DEFAULT 0,
  `total_requests` int(11) DEFAULT 0,
  `total_tokens` bigint(20) DEFAULT 0,
  `error_count` int(11) DEFAULT 0,
  `last_tested_at` datetime DEFAULT NULL,
  `last_error` text DEFAULT NULL,
  `settings_json` text DEFAULT NULL,
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `provider_key` (`provider_key`),
  KEY `idx_provider_active` (`is_active`),
  KEY `idx_provider_fallback` (`is_fallback`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `login_attempts`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `login_attempts`;
CREATE TABLE `login_attempts` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `identifier` varchar(150) NOT NULL COMMENT 'email or mobile',
  `ip_address` varchar(45) NOT NULL,
  `attempted_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_identifier_ip` (`identifier`,`ip_address`),
  KEY `idx_attempted` (`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `menus`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `menus`;
CREATE TABLE `menus` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `menu_group` varchar(50) NOT NULL,
  `label` varchar(255) NOT NULL,
  `link_path` varchar(255) NOT NULL,
  `icon_class` varchar(100) DEFAULT '',
  `sort_order` int(11) DEFAULT 0,
  `is_active` tinyint(4) DEFAULT 1,
  `visibility_scope` varchar(50) NOT NULL DEFAULT 'all',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_group_label_path` (`menu_group`,`label`,`link_path`),
  KEY `idx_group` (`menu_group`),
  KEY `idx_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `messages`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `messages`;
CREATE TABLE `messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `conversation_id` int(10) unsigned NOT NULL,
  `sender_id` int(10) unsigned NOT NULL,
  `body` text NOT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_conv_created` (`conversation_id`,`created_at`),
  KEY `idx_msg_conv_read_sender` (`conversation_id`,`is_read`,`sender_id`),
  KEY `idx_msg_conv_id` (`conversation_id`,`id`),
  KEY `idx_msg_sender_created` (`sender_id`,`created_at`),
  KEY `idx_msg_conv_sender_read` (`conversation_id`,`sender_id`,`is_read`),
  KEY `idx_msg_conv_created_id` (`conversation_id`,`created_at`,`id`),
  CONSTRAINT `fk_msg_conv` FOREIGN KEY (`conversation_id`) REFERENCES `conversations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_msg_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `migration_history`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `migration_history`;
CREATE TABLE `migration_history` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int(10) unsigned NOT NULL,
  `executed_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `migration` (`migration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `migrations`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `migrations`;
CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `executed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `batch` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `migration` (`migration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `moderation_logs`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `moderation_logs`;
CREATE TABLE `moderation_logs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `admin_user_id` int(10) unsigned DEFAULT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `uploader_user_id` int(10) unsigned DEFAULT NULL,
  `reason` text NOT NULL,
  `deleted_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_mod_admin_user_id` (`admin_user_id`),
  KEY `idx_mod_uploader_user_id` (`uploader_user_id`),
  CONSTRAINT `fk_ml_admin` FOREIGN KEY (`admin_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ml_uploader` FOREIGN KEY (`uploader_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `notifications`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `notifications`;
CREATE TABLE `notifications` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `title` varchar(200) NOT NULL,
  `message` text NOT NULL,
  `type` varchar(50) NOT NULL DEFAULT 'system',
  `icon` varchar(50) DEFAULT NULL,
  `link` varchar(500) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `read_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created_at`),
  KEY `idx_notif_user_id` (`user_id`,`id`),
  KEY `idx_notif_user_unread_created` (`user_id`,`is_read`,`created_at`),
  CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `optimized_images`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `optimized_images`;
CREATE TABLE `optimized_images` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `file_path` varchar(255) NOT NULL,
  `original_size` int(10) unsigned DEFAULT 0,
  `compressed_size` int(10) unsigned DEFAULT 0,
  `saved_bytes` int(10) unsigned DEFAULT 0,
  `saved_percent` decimal(5,2) DEFAULT 0.00,
  `format` varchar(20) DEFAULT 'webp',
  `is_compressed` tinyint(1) DEFAULT 1,
  `optimized_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `file_path` (`file_path`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `otp_codes`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `otp_codes`;
CREATE TABLE `otp_codes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `identifier` varchar(150) NOT NULL COMMENT 'email or mobile',
  `otp_code` varchar(255) NOT NULL,
  `type` varchar(50) NOT NULL,
  `expires_at` datetime NOT NULL,
  `is_used` tinyint(1) NOT NULL DEFAULT 0,
  `attempts` tinyint(4) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_identifier_type` (`identifier`,`type`),
  KEY `idx_expires` (`expires_at`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `otp_codes_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `pages`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `pages`;
CREATE TABLE `pages` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(200) NOT NULL,
  `slug` varchar(200) NOT NULL,
  `subtitle` varchar(300) DEFAULT NULL,
  `version_label` varchar(80) DEFAULT NULL,
  `content` longtext DEFAULT NULL,
  `meta_title` varchar(200) DEFAULT NULL,
  `meta_description` varchar(300) DEFAULT NULL,
  `status` enum('published','draft') NOT NULL DEFAULT 'draft',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `created_by` (`created_by`),
  CONSTRAINT `pages_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `password_resets`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `password_resets`;
CREATE TABLE `password_resets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `email` varchar(255) DEFAULT NULL,
  `token` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `is_used` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_token` (`token`),
  KEY `idx_user_id` (`user_id`),
  CONSTRAINT `fk_pr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `payments`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `payments`;
CREATE TABLE `payments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `subscription_id` int(10) unsigned DEFAULT NULL,
  `entity_type` varchar(32) DEFAULT NULL,
  `entity_id` int(10) unsigned DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `currency` varchar(3) NOT NULL DEFAULT 'INR',
  `payment_method` varchar(50) DEFAULT NULL,
  `gateway` varchar(32) DEFAULT NULL,
  `gateway_order_id` varchar(191) DEFAULT NULL,
  `transaction_id` varchar(200) DEFAULT NULL,
  `invoice_number` varchar(64) DEFAULT NULL,
  `gateway_response` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`gateway_response`)),
  `metadata_json` longtext DEFAULT NULL,
  `status` enum('created','pending','paid','failed','refund_pending','refund_failed','refunded') NOT NULL DEFAULT 'created',
  `needs_attention` tinyint(1) NOT NULL DEFAULT 0,
  `attention_reason` varchar(500) DEFAULT NULL,
  `reconciled_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `refunded_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `refund_id` varchar(191) DEFAULT NULL,
  `refund_error` text DEFAULT NULL,
  `coupon_code` varchar(50) DEFAULT NULL,
  `discount_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_payments_transaction_id` (`transaction_id`),
  UNIQUE KEY `uq_payments_invoice_number` (`invoice_number`),
  KEY `idx_payments_user_created` (`user_id`,`created_at`),
  KEY `idx_pay_subscription_id` (`subscription_id`),
  KEY `idx_payments_status_amount` (`status`,`amount`,`refunded_amount`),
  KEY `idx_payments_created_at` (`created_at`),
  KEY `idx_payments_gateway_order` (`gateway`,`gateway_order_id`),
  KEY `idx_payments_attention_status` (`needs_attention`,`status`,`created_at`),
  CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `personal_access_tokens`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `personal_access_tokens`;
CREATE TABLE `personal_access_tokens` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `tokenable_type` varchar(100) NOT NULL DEFAULT 'User',
  `tokenable_id` int(10) unsigned NOT NULL,
  `name` varchar(100) NOT NULL DEFAULT 'default',
  `token_hash` varchar(64) NOT NULL,
  `abilities` text DEFAULT NULL,
  `last_used_at` datetime DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_token_hash` (`token_hash`),
  KEY `idx_tokenable` (`tokenable_type`,`tokenable_id`),
  KEY `idx_expires_at` (`expires_at`),
  KEY `fk_pat_tokenable_id` (`tokenable_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `profile_views`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `profile_views`;
CREATE TABLE `profile_views` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `profile_user_id` int(10) unsigned NOT NULL,
  `viewer_id` int(10) unsigned NOT NULL,
  `viewer_role` enum('recruiter','admin') DEFAULT 'recruiter',
  `viewed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_profile_user` (`profile_user_id`),
  KEY `idx_viewer` (`viewer_id`),
  KEY `idx_pv_profile_viewer_time` (`profile_user_id`,`viewer_id`,`viewed_at`),
  KEY `idx_pv_profile_viewed` (`profile_user_id`,`viewed_at`),
  CONSTRAINT `fk_pv_profile_user` FOREIGN KEY (`profile_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pv_viewer` FOREIGN KEY (`viewer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `push_subscriptions`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `push_subscriptions`;
CREATE TABLE `push_subscriptions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `endpoint_hash` char(64) NOT NULL,
  `endpoint` text NOT NULL,
  `public_key` varchar(255) NOT NULL,
  `auth_token` varchar(255) NOT NULL,
  `content_encoding` varchar(32) NOT NULL DEFAULT 'aes128gcm',
  `user_agent` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `fail_count` int(10) unsigned NOT NULL DEFAULT 0,
  `last_pushed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ps_endpoint_hash` (`endpoint_hash`),
  KEY `idx_ps_user_active` (`user_id`,`is_active`),
  CONSTRAINT `fk_ps_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `recruiter_profiles`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `recruiter_profiles`;
CREATE TABLE `recruiter_profiles` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `company_id` int(10) unsigned DEFAULT NULL,
  `designation` varchar(150) DEFAULT NULL,
  `department` varchar(100) DEFAULT NULL,
  `experience_years` tinyint(3) unsigned DEFAULT 0,
  `hiring_responsibilities` text DEFAULT NULL,
  `hiring_specialties` text DEFAULT NULL,
  `preferred_roles` text DEFAULT NULL,
  `industry_focus` varchar(150) DEFAULT NULL,
  `bio` text DEFAULT NULL,
  `linkedin_url` varchar(255) DEFAULT NULL,
  `phone` varchar(255) DEFAULT NULL,
  `alternate_phone` varchar(255) DEFAULT NULL,
  `account_type` enum('company','individual','consultancy') NOT NULL DEFAULT 'company',
  `notification_preferences` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`notification_preferences`)),
  `hiring_for` enum('own_company','consultancy') DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `owner_document_path` varchar(255) DEFAULT NULL,
  `owner_document_status` varchar(50) DEFAULT 'not_submitted',
  `owner_document_notes` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  KEY `company_id` (`company_id`),
  KEY `idx_rp_created_at` (`created_at`),
  CONSTRAINT `recruiter_profiles_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `recruiter_profiles_ibfk_2` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `redirects`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `redirects`;
CREATE TABLE `redirects` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `source_url` varchar(500) NOT NULL,
  `target_url` varchar(500) NOT NULL,
  `status_code` int(11) NOT NULL DEFAULT 301,
  `hits_count` int(11) NOT NULL DEFAULT 0,
  `last_accessed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_source_url` (`source_url`(255))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `referrals`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `referrals`;
CREATE TABLE `referrals` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `referrer_id` int(10) unsigned NOT NULL,
  `referred_user_id` int(10) unsigned NOT NULL,
  `referral_code` varchar(32) NOT NULL,
  `status` enum('pending','qualified','rewarded','rejected') NOT NULL DEFAULT 'pending',
  `referrer_reward` decimal(10,2) NOT NULL DEFAULT 0.00,
  `referee_reward` decimal(10,2) NOT NULL DEFAULT 0.00,
  `rewarded_at` datetime DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ref_referred_user` (`referred_user_id`),
  KEY `idx_ref_referrer_status` (`referrer_id`,`status`),
  CONSTRAINT `fk_ref_referred` FOREIGN KEY (`referred_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ref_referrer` FOREIGN KEY (`referrer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `report_downloads`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `report_downloads`;
CREATE TABLE `report_downloads` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `role` enum('admin','recruiter') NOT NULL,
  `report_type` varchar(50) NOT NULL,
  `format` enum('csv','xlsx','pdf','print') NOT NULL,
  `filters_json` text DEFAULT NULL,
  `row_count` int(10) unsigned NOT NULL DEFAULT 0,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_rd_user_created` (`user_id`,`created_at`),
  KEY `idx_rd_type_created` (`report_type`,`created_at`),
  KEY `idx_rd_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `resume_parse_jobs`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `resume_parse_jobs`;
CREATE TABLE `resume_parse_jobs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `file_ext` varchar(10) NOT NULL,
  `file_hash` varchar(64) DEFAULT NULL,
  `status` enum('queued','processing','completed','failed') NOT NULL DEFAULT 'queued',
  `attempts` int(11) NOT NULL DEFAULT 0,
  `max_attempts` int(11) NOT NULL DEFAULT 3,
  `started_at` datetime DEFAULT NULL,
  `timeout_seconds` int(11) NOT NULL DEFAULT 60,
  `result_json` longtext DEFAULT NULL,
  `error_message` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_user_status` (`user_id`,`status`),
  KEY `idx_status` (`status`),
  KEY `idx_rpj_user_hash` (`user_id`,`file_hash`),
  KEY `idx_rpj_status_created` (`status`,`created_at`),
  CONSTRAINT `fk_rpj_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `rls_policies`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `rls_policies`;
CREATE TABLE `rls_policies` (
  `table_name` varchar(64) NOT NULL,
  `rls_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `read_policy` text NOT NULL,
  `write_policy` text NOT NULL,
  `owner_column` varchar(64) DEFAULT NULL,
  `tenant_column` varchar(64) DEFAULT NULL,
  `public_read` tinyint(1) NOT NULL DEFAULT 0,
  `access_roles` varchar(255) NOT NULL,
  `write_roles` varchar(255) NOT NULL,
  `enforcement_mode` enum('strict','audit') NOT NULL DEFAULT 'strict',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`table_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `saved_jobs`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `saved_jobs`;
CREATE TABLE `saved_jobs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `jobseeker_id` int(10) unsigned NOT NULL,
  `job_id` int(10) unsigned NOT NULL,
  `saved_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_save` (`jobseeker_id`,`job_id`),
  KEY `job_id` (`job_id`),
  KEY `idx_saved_jobs_user_saved` (`jobseeker_id`,`saved_at`),
  CONSTRAINT `saved_jobs_ibfk_1` FOREIGN KEY (`jobseeker_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `saved_jobs_ibfk_2` FOREIGN KEY (`job_id`) REFERENCES `jobs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `screening_answers`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `screening_answers`;
CREATE TABLE `screening_answers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `application_id` int(10) unsigned NOT NULL,
  `question_id` int(11) NOT NULL,
  `answer_text` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_screening_app` (`application_id`),
  KEY `idx_screening_q` (`question_id`),
  CONSTRAINT `fk_sa_app` FOREIGN KEY (`application_id`) REFERENCES `job_applications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sa_q` FOREIGN KEY (`question_id`) REFERENCES `screening_questions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `screening_questions`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `screening_questions`;
CREATE TABLE `screening_questions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `job_id` int(10) unsigned NOT NULL,
  `question_text` varchar(500) NOT NULL,
  `question_type` enum('text','yesno','choice','numeric') NOT NULL DEFAULT 'text',
  `options` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`options`)),
  `is_required` tinyint(1) DEFAULT 1,
  `sort_order` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_screening_job` (`job_id`),
  CONSTRAINT `fk_sq_job` FOREIGN KEY (`job_id`) REFERENCES `jobs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `seo_404_logs`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `seo_404_logs`;
CREATE TABLE `seo_404_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `url` varchar(500) NOT NULL,
  `referrer` varchar(500) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `hits_count` int(11) DEFAULT 1,
  `is_resolved` tinyint(1) DEFAULT 0,
  `redirect_to` varchar(500) DEFAULT NULL,
  `last_detected_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_url` (`url`(191)),
  KEY `idx_is_resolved` (`is_resolved`),
  KEY `idx_hits_count` (`hits_count`),
  KEY `idx_last_detected` (`last_detected_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `seo_audit_issues`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `seo_audit_issues`;
CREATE TABLE `seo_audit_issues` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `audit_run_id` int(11) NOT NULL,
  `url` varchar(500) NOT NULL,
  `issue_type` varchar(100) NOT NULL,
  `severity` enum('Critical','High','Medium','Low','Informational') DEFAULT 'Medium',
  `description` text NOT NULL,
  `recommendation` text NOT NULL,
  `is_resolved` tinyint(1) DEFAULT 0,
  `resolved_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_audit_run` (`audit_run_id`),
  KEY `idx_url` (`url`(191)),
  KEY `idx_severity` (`severity`),
  KEY `idx_is_resolved` (`is_resolved`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `seo_audit_runs`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `seo_audit_runs`;
CREATE TABLE `seo_audit_runs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `crawl_started_at` datetime NOT NULL,
  `crawl_ended_at` datetime DEFAULT NULL,
  `total_pages_scanned` int(11) DEFAULT 0,
  `critical_issues_count` int(11) DEFAULT 0,
  `high_issues_count` int(11) DEFAULT 0,
  `medium_issues_count` int(11) DEFAULT 0,
  `low_issues_count` int(11) DEFAULT 0,
  `info_issues_count` int(11) DEFAULT 0,
  `health_score` int(11) DEFAULT 100,
  `status` enum('running','completed','failed') DEFAULT 'completed',
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_health` (`health_score`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `seo_automation_jobs`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `seo_automation_jobs`;
CREATE TABLE `seo_automation_jobs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `job_key` varchar(100) NOT NULL,
  `job_name` varchar(255) NOT NULL,
  `frequency` varchar(50) DEFAULT 'daily',
  `last_run_at` datetime DEFAULT NULL,
  `status` enum('idle','running','success','failed') DEFAULT 'idle',
  `result_summary` text DEFAULT NULL,
  `next_due_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `job_key` (`job_key`),
  KEY `idx_status` (`status`),
  KEY `idx_next_due` (`next_due_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `seo_bot_visits`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `seo_bot_visits`;
CREATE TABLE `seo_bot_visits` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bot_name` varchar(50) NOT NULL,
  `bot_type` enum('search_engine','ai_crawler','other') NOT NULL DEFAULT 'search_engine',
  `url` varchar(500) NOT NULL,
  `user_agent` varchar(500) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `http_code` int(11) NOT NULL DEFAULT 200,
  `visited_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bot_name` (`bot_name`),
  KEY `idx_bot_type` (`bot_type`),
  KEY `idx_visited_at` (`visited_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `seo_competitors`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `seo_competitors`;
CREATE TABLE `seo_competitors` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `domain_name` varchar(255) NOT NULL,
  `competitor_name` varchar(255) DEFAULT NULL,
  `strengths` text DEFAULT NULL,
  `content_gaps` text DEFAULT NULL,
  `target_keywords` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_domain` (`domain_name`(191))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `seo_indexing_logs`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `seo_indexing_logs`;
CREATE TABLE `seo_indexing_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `url` varchar(500) NOT NULL,
  `page_type` varchar(50) DEFAULT 'blog',
  `title` varchar(255) DEFAULT NULL,
  `status` varchar(50) DEFAULT 'submitted',
  `engines_notified` varchar(255) DEFAULT 'Google, Bing, Yahoo, Yandex, DuckDuckGo, Baidu',
  `http_code` int(11) DEFAULT 200,
  `response_message` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_url` (`url`(191)),
  KEY `idx_status` (`status`),
  KEY `idx_page_type` (`page_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `seo_indexing_queue`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `seo_indexing_queue`;
CREATE TABLE `seo_indexing_queue` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `url` varchar(500) NOT NULL,
  `page_title` varchar(255) DEFAULT NULL,
  `page_type` varchar(50) DEFAULT 'job',
  `search_engine` varchar(50) NOT NULL DEFAULT 'all',
  `status` enum('pending','submitted','indexed','not_indexed','error','excluded','unknown') DEFAULT 'pending',
  `http_code` int(11) DEFAULT NULL,
  `error_details` text DEFAULT NULL,
  `retry_count` int(11) DEFAULT 0,
  `last_submission_date` datetime DEFAULT NULL,
  `last_checked_date` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_url` (`url`(191)),
  KEY `idx_status` (`status`),
  KEY `idx_engine` (`search_engine`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `seo_integrations`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `seo_integrations`;
CREATE TABLE `seo_integrations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `provider` varchar(50) NOT NULL,
  `is_connected` tinyint(1) DEFAULT 0,
  `credentials_json` longtext DEFAULT NULL,
  `auth_token` text DEFAULT NULL,
  `refresh_token` text DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `last_synced_at` datetime DEFAULT NULL,
  `last_error` text DEFAULT NULL,
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_provider` (`provider`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `seo_keywords`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `seo_keywords`;
CREATE TABLE `seo_keywords` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `keyword` varchar(255) NOT NULL,
  `group_name` varchar(100) DEFAULT 'General',
  `search_intent` enum('Informational','Navigational','Commercial','Transactional') DEFAULT 'Commercial',
  `target_page_url` varchar(500) DEFAULT NULL,
  `monthly_volume` int(11) DEFAULT 0,
  `difficulty` int(11) DEFAULT 0,
  `cpc` decimal(8,2) DEFAULT 0.00,
  `current_rank` varchar(50) DEFAULT 'Awaiting SERP Update',
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_keyword` (`keyword`(191)),
  KEY `idx_group` (`group_name`),
  KEY `idx_intent` (`search_intent`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `seo_local_business`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `seo_local_business`;
CREATE TABLE `seo_local_business` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_name` varchar(255) NOT NULL,
  `address_street` varchar(255) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `state` varchar(100) DEFAULT NULL,
  `postal_code` varchar(20) DEFAULT NULL,
  `country` varchar(50) DEFAULT 'IN',
  `phone` varchar(50) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `opening_hours` varchar(100) DEFAULT 'Mo-Fr 09:00-18:00',
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `seo_notifications`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `seo_notifications`;
CREATE TABLE `seo_notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `alert_type` varchar(100) NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `severity` enum('critical','warning','info') DEFAULT 'info',
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_alert_type` (`alert_type`),
  KEY `idx_severity` (`severity`),
  KEY `idx_is_read` (`is_read`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `seo_page_metadata`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `seo_page_metadata`;
CREATE TABLE `seo_page_metadata` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `page_url` varchar(255) NOT NULL,
  `page_title` varchar(255) DEFAULT NULL,
  `page_type` varchar(50) DEFAULT 'static',
  `seo_title` varchar(255) DEFAULT NULL,
  `meta_description` text DEFAULT NULL,
  `focus_keyword` varchar(150) DEFAULT NULL,
  `secondary_keywords` text DEFAULT NULL,
  `canonical_url` varchar(500) DEFAULT NULL,
  `meta_robots` varchar(50) DEFAULT 'index, follow',
  `og_title` varchar(255) DEFAULT NULL,
  `og_description` text DEFAULT NULL,
  `og_image` varchar(500) DEFAULT NULL,
  `twitter_card` varchar(50) DEFAULT 'summary_large_image',
  `twitter_title` varchar(255) DEFAULT NULL,
  `twitter_description` text DEFAULT NULL,
  `twitter_image` varchar(500) DEFAULT NULL,
  `custom_schema_json` longtext DEFAULT NULL,
  `seo_score` int(11) DEFAULT 0,
  `seo_checks_json` longtext DEFAULT NULL,
  `is_indexed` tinyint(1) DEFAULT 0,
  `last_crawled_at` datetime DEFAULT NULL,
  `last_analyzed_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_page_url` (`page_url`),
  KEY `idx_page_type` (`page_type`),
  KEY `idx_seo_score` (`seo_score`),
  KEY `idx_is_indexed` (`is_indexed`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `seo_performance_reports`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `seo_performance_reports`;
CREATE TABLE `seo_performance_reports` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `url` varchar(500) NOT NULL,
  `device` enum('mobile','desktop') DEFAULT 'mobile',
  `performance_score` int(11) NOT NULL,
  `lcp_ms` int(11) DEFAULT NULL,
  `inp_ms` int(11) DEFAULT NULL,
  `cls` decimal(5,3) DEFAULT NULL,
  `fcp_ms` int(11) DEFAULT NULL,
  `ttfb_ms` int(11) DEFAULT NULL,
  `speed_index_ms` int(11) DEFAULT NULL,
  `tbt_ms` int(11) DEFAULT NULL,
  `diagnostics_json` longtext DEFAULT NULL,
  `tested_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_url` (`url`(191)),
  KEY `idx_device` (`device`),
  KEY `idx_tested` (`tested_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `seo_schema_settings`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `seo_schema_settings`;
CREATE TABLE `seo_schema_settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `schema_type` varchar(50) NOT NULL,
  `is_enabled` tinyint(1) DEFAULT 1,
  `config_data` longtext DEFAULT NULL,
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_schema_type` (`schema_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `site_settings`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `site_settings`;
CREATE TABLE `site_settings` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `setting_group` varchar(50) NOT NULL DEFAULT 'general',
  `setting_type` enum('text','textarea','number','boolean','json','file') NOT NULL DEFAULT 'text',
  `description` varchar(255) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `skill_assessments`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `skill_assessments`;
CREATE TABLE `skill_assessments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `duration_minutes` int(11) DEFAULT 10,
  `passing_score` int(11) DEFAULT 80,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `cooldown_minutes` int(11) NOT NULL DEFAULT 60,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------
-- Table structure for table `states`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `states`;
CREATE TABLE `states` (
  `id` smallint(5) unsigned NOT NULL AUTO_INCREMENT,
  `country_id` smallint(5) unsigned NOT NULL,
  `name` varchar(150) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_country` (`country_id`),
  CONSTRAINT `fk_states_country` FOREIGN KEY (`country_id`) REFERENCES `countries` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `subscription_plans`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `subscription_plans`;
CREATE TABLE `subscription_plans` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `duration_days` int(10) unsigned NOT NULL DEFAULT 30,
  `job_post_limit` int(10) unsigned DEFAULT NULL COMMENT 'NULL = unlimited',
  `resume_view_limit` int(10) unsigned DEFAULT NULL,
  `featured_jobs` int(10) unsigned DEFAULT 0,
  `urgent_jobs` int(10) unsigned DEFAULT 0,
  `max_team_seats` int(10) unsigned NOT NULL DEFAULT 3,
  `features` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Additional features list' CHECK (json_valid(`features`)),
  `is_popular` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  `deleted_by` int(10) unsigned DEFAULT NULL,
  `plan_name` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `idx_plans_deleted_at` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `system_updates`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `system_updates`;
CREATE TABLE `system_updates` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `admin_user_id` int(10) unsigned DEFAULT NULL,
  `admin_email` varchar(255) DEFAULT NULL,
  `version` varchar(50) NOT NULL,
  `from_version` varchar(50) DEFAULT NULL,
  `to_version` varchar(50) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `package_filename` varchar(255) DEFAULT NULL,
  `package_sha256` char(64) DEFAULT NULL,
  `db_backup_file` varchar(255) DEFAULT NULL,
  `file_backup_zip` varchar(255) DEFAULT NULL,
  `files_count` int(10) unsigned NOT NULL DEFAULT 0,
  `migrations_run_json` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `status` enum('in_progress','success','failed','rolled_back','rollback_failed') NOT NULL DEFAULT 'success',
  `result` varchar(50) DEFAULT NULL,
  `error_log` text DEFAULT NULL,
  `rolled_back_at` datetime DEFAULT NULL,
  `rolled_back_by` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `talukas`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `talukas`;
CREATE TABLE `talukas` (
  `id` smallint(5) unsigned NOT NULL AUTO_INCREMENT,
  `district_id` smallint(5) unsigned NOT NULL,
  `name` varchar(150) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_district` (`district_id`),
  CONSTRAINT `fk_taluka_district` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `translations`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `translations`;
CREATE TABLE `translations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `locale` enum('en','hi','mr') NOT NULL,
  `group_name` varchar(50) NOT NULL COMMENT 'e.g. auth, jobs, dashboard',
  `key_name` varchar(200) NOT NULL,
  `value` text NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_locale_group_key` (`locale`,`group_name`,`key_name`),
  KEY `idx_locale` (`locale`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `user_resumes`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `user_resumes`;
CREATE TABLE `user_resumes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `title` varchar(255) NOT NULL,
  `template` varchar(50) DEFAULT '6',
  `profile_data` longtext NOT NULL,
  `education_data` longtext NOT NULL,
  `experience_data` longtext NOT NULL,
  `skills_data` longtext NOT NULL,
  `settings_data` longtext NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `user_resumes_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `user_subscriptions`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `user_subscriptions`;
CREATE TABLE `user_subscriptions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `plan_id` int(10) unsigned NOT NULL,
  `starts_at` datetime NOT NULL,
  `ends_at` datetime NOT NULL,
  `status` enum('active','expired','cancelled','paused','failed') NOT NULL DEFAULT 'active',
  `jobs_posted` int(10) unsigned NOT NULL DEFAULT 0,
  `resumes_viewed` int(10) unsigned NOT NULL DEFAULT 0,
  `payment_id` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `is_trial` tinyint(1) NOT NULL DEFAULT 0,
  `auto_renew` tinyint(1) NOT NULL DEFAULT 1,
  `cancel_reason` varchar(255) DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `refund_requested` tinyint(1) NOT NULL DEFAULT 0,
  `refund_status` enum('none','requested','refunded','rejected') NOT NULL DEFAULT 'none',
  `plan_name` varchar(100) DEFAULT NULL,
  `plan_price` decimal(10,2) DEFAULT NULL,
  `job_post_limit` int(10) unsigned DEFAULT NULL,
  `resume_view_limit` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `plan_id` (`plan_id`),
  KEY `idx_ends_at` (`ends_at`),
  KEY `idx_subs_user_status_ends` (`user_id`,`status`,`ends_at`),
  KEY `idx_us_payment_id` (`payment_id`),
  KEY `idx_subs_status_ends` (`status`,`ends_at`),
  KEY `idx_subs_starts_at` (`starts_at`),
  CONSTRAINT `fk_us_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `user_subscriptions_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `user_subscriptions_ibfk_2` FOREIGN KEY (`plan_id`) REFERENCES `subscription_plans` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `users`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `mobile` varchar(255) DEFAULT NULL,
  `mobile_hash` char(64) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `two_factor_secret` varchar(255) DEFAULT NULL,
  `two_factor_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `last_2fa_slice` int(10) unsigned DEFAULT NULL,
  `two_factor_recovery_codes` text DEFAULT NULL,
  `role` enum('jobseeker','recruiter','admin') NOT NULL DEFAULT 'jobseeker',
  `status` enum('unverified','pending_verification','active','suspended','banned','deleted','pending') NOT NULL DEFAULT 'unverified',
  `session_version` int(10) unsigned NOT NULL DEFAULT 1,
  `email_verified` tinyint(1) NOT NULL DEFAULT 0,
  `email_verified_at` datetime DEFAULT NULL,
  `mobile_verified` tinyint(1) NOT NULL DEFAULT 0,
  `mobile_verified_at` datetime DEFAULT NULL,
  `profile_photo` varchar(255) DEFAULT NULL,
  `bio` text DEFAULT NULL,
  `job_title` varchar(150) DEFAULT NULL,
  `linkedin_url` varchar(255) DEFAULT NULL,
  `github_url` varchar(255) DEFAULT NULL,
  `website_url` varchar(255) DEFAULT NULL,
  `remember_token` varchar(255) DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `last_login_ip` varchar(45) DEFAULT NULL,
  `referral_code` varchar(32) DEFAULT NULL,
  `referred_by_user_id` int(10) unsigned DEFAULT NULL,
  `preferred_language` enum('en','hi','mr') NOT NULL DEFAULT 'en',
  `admin_tier` varchar(40) DEFAULT NULL,
  `admin_scope_json` text DEFAULT NULL,
  `sidebar_hidden_links` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  `deleted_by` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `uq_users_mobile_hash` (`mobile_hash`),
  UNIQUE KEY `uk_users_referral_code` (`referral_code`),
  KEY `idx_role` (`role`),
  KEY `idx_status` (`status`),
  KEY `idx_users_role_status` (`role`,`status`),
  KEY `idx_users_role_status_created` (`role`,`status`,`created_at`),
  KEY `idx_users_referred_by` (`referred_by_user_id`),
  KEY `idx_users_deleted_at` (`deleted_at`),
  KEY `idx_users_status_deleted` (`status`,`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `utm_conversions`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `utm_conversions`;
CREATE TABLE `utm_conversions` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `session_id` varchar(128) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `event_type` varchar(64) NOT NULL,
  `reference_id` varchar(128) DEFAULT NULL,
  `utm_source` varchar(100) DEFAULT NULL,
  `utm_medium` varchar(100) DEFAULT NULL,
  `utm_campaign` varchar(150) DEFAULT NULL,
  `utm_term` varchar(150) DEFAULT NULL,
  `utm_content` varchar(150) DEFAULT NULL,
  `click_id` varchar(150) DEFAULT NULL,
  `landing_url` varchar(500) DEFAULT NULL,
  `referrer_url` varchar(500) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_utm_source` (`utm_source`),
  KEY `idx_utm_campaign` (`utm_campaign`),
  KEY `idx_event_type` (`event_type`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `video_interviews`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `video_interviews`;
CREATE TABLE `video_interviews` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `interview_schedule_id` int(10) unsigned DEFAULT NULL,
  `room_token` varchar(100) NOT NULL,
  `recruiter_id` int(10) unsigned NOT NULL,
  `applicant_id` int(10) unsigned NOT NULL,
  `job_id` int(10) unsigned NOT NULL,
  `application_id` int(10) unsigned NOT NULL,
  `status` enum('pending','active','ended','cancelled') DEFAULT 'pending',
  `started_at` datetime DEFAULT NULL,
  `ended_at` datetime DEFAULT NULL,
  `duration_seconds` int(11) DEFAULT NULL,
  `recruiter_feedback` text DEFAULT NULL,
  `recruiter_rating` tinyint(4) DEFAULT NULL,
  `recording_url` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `room_token` (`room_token`),
  KEY `idx_recruiter` (`recruiter_id`),
  KEY `idx_applicant` (`applicant_id`),
  KEY `idx_status` (`status`),
  KEY `idx_vi_interview_schedule_id` (`interview_schedule_id`),
  KEY `idx_vi_job_id` (`job_id`),
  KEY `idx_vi_application_id` (`application_id`),
  CONSTRAINT `fk_vi_app` FOREIGN KEY (`application_id`) REFERENCES `job_applications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_vi_applicant` FOREIGN KEY (`applicant_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_vi_job` FOREIGN KEY (`job_id`) REFERENCES `jobs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_vi_recruiter` FOREIGN KEY (`recruiter_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_vi_schedule` FOREIGN KEY (`interview_schedule_id`) REFERENCES `interview_schedules` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `villages`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `villages`;
CREATE TABLE `villages` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `taluka_id` smallint(5) unsigned NOT NULL,
  `name` varchar(150) NOT NULL,
  `pincode` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_taluka` (`taluka_id`),
  KEY `idx_village_name` (`name`),
  CONSTRAINT `villages_ibfk_1` FOREIGN KEY (`taluka_id`) REFERENCES `talukas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Table structure for table `webhook_events`
-- ---------------------------------------------------------
DROP TABLE IF EXISTS `webhook_events`;
CREATE TABLE `webhook_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` varchar(255) NOT NULL,
  `gateway` varchar(50) NOT NULL,
  `event_type` varchar(100) NOT NULL,
  `payload` longtext DEFAULT NULL,
  `status` enum('processing','processed','failed','ignored') NOT NULL DEFAULT 'processing',
  `attempts` int(10) unsigned NOT NULL DEFAULT 1,
  `error_message` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `processed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_webhook_gateway_event` (`gateway`,`event_id`),
  KEY `idx_wh_status` (`status`),
  KEY `idx_wh_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------
-- Seed data for table `ad_packages` (4 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `ad_packages` (`id`,`placement_id`,`ad_type`,`name`,`duration_days`,`included_impressions`,`included_clicks`,`price`,`priority`,`is_active`,`created_at`,`updated_at`) VALUES
('1',NULL,'all','3-Day Quick Boost','3','0','0','499.00','10','1','2026-12-20 22:18:46','2026-12-20 22:18:46'),
('2',NULL,'all','6-Day Momentum','6','0','0','899.00','10','1','2026-12-20 22:18:46','2026-12-20 22:18:46'),
('3',NULL,'all','15-Day Spotlight','15','0','0','1999.00','10','1','2026-12-20 22:18:46','2026-12-20 22:18:46'),
('4',NULL,'all','30-Day Dominance','30','0','0','3499.00','10','1','2026-12-20 22:18:46','2026-12-20 22:18:46');

-- ---------------------------------------------------------
-- Seed data for table `ad_placements` (6 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `ad_placements` (`id`,`slug`,`name`,`page_module`,`position`,`desktop_dimensions`,`mobile_dimensions`,`description`,`max_concurrent`,`priority`,`allowed_ad_types`,`fallback_type`,`is_active`,`created_at`,`updated_at`) VALUES
('1','homepage_featured','Homepage Featured Strip','general','top','1200x300','600x300','Premium carousel spotlight on the homepage above normal listings','4','50','sponsored_job,banner_image,company_spotlight,candidate_profile','house_ad','1','2026-12-20 22:18:46','2026-12-20 22:18:46'),
('2','search_top_pin','Top of Search Pinned Position','general','top','1200x300','600x300','Pinned above all general search results on job search pages','3','50','sponsored_job,banner_image,company_spotlight,candidate_profile','house_ad','1','2026-12-20 22:18:46','2026-12-20 22:18:46'),
('3','sidebar_banner','Sidebar Banner Showcase','general','top','1200x300','600x300','High-visibility visual card in job details and browsing sidebars','6','50','sponsored_job,banner_image,company_spotlight,candidate_profile','house_ad','1','2026-12-20 22:18:46','2026-12-20 22:18:46'),
('4','candidate_boost','Featured Candidate Profile','general','top','1200x300','600x300','Premium candidate placement in employer talent searches','5','50','sponsored_job,banner_image,company_spotlight,candidate_profile','house_ad','1','2026-12-20 22:18:46','2026-12-20 22:18:46'),
('5','home_middle_banner','Homepage In-Feed Banner','home','middle','1200x250','600x250','High-impact display banner in the center of the homepage','4','50','sponsored_job,banner_image,company_spotlight,candidate_profile','house_ad','1','2026-12-20 22:18:46','2026-12-20 22:18:46'),
('6','job_listing_banner','Job Search In-Feed Banner','jobs_search','middle','728x90','320x100','Interstitial banner between job search cards','4','50','sponsored_job,banner_image,company_spotlight,candidate_profile','house_ad','1','2026-12-20 22:18:46','2026-12-20 22:18:46');

-- ---------------------------------------------------------
-- Seed data for table `assessment_questions` (15 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `assessment_questions` (`id`,`assessment_id`,`question_text`,`option_a`,`option_b`,`option_c`,`option_d`,`correct_option`,`created_at`) VALUES
('1','1','Which of the following is correct to start a session in PHP?','session_start();','session_begin();','start_session();','$session->start();','A','2026-12-20 22:18:27'),
('2','1','How do you define a constant in PHP?','const PI = 3.14;','define(\"PI\", 3.14);','constant PI = 3.14;','Both A and B','D','2026-12-20 22:18:27'),
('3','1','Which PHP array function can be used to check if a key exists?','in_array()','array_key_exists()','key_exists()','Both B and C','D','2026-12-20 22:18:27'),
('4','1','What does PSR stand for in the PHP community?','PHP Standard Recommendation','PHP Syntax Rules','PHP Style Requirement','PHP Server Resource','A','2026-12-20 22:18:27'),
('5','1','Which function is used to convert a JSON string into a PHP associative array?','json_encode($str)','json_decode($str, true)','json_decode($str)','json_to_array($str)','B','2026-12-20 22:18:27'),
('6','2','Which keyword is used to declare block-scoped variables in JS?','var','let','const','Both B and C','D','2026-12-20 22:18:27'),
('7','2','What is the output of console.log(typeof null) in JavaScript?','\"null\"','\"object\"','\"undefined\"','\"function\"','B','2026-12-20 22:18:27'),
('8','2','How do you create a promise in JavaScript?','new Promise((resolve, reject) => { ... })','Promise.create((resolve, reject) => { ... })','Promise.new((resolve, reject) => { ... })','new Promise(resolve, reject)','A','2026-12-20 22:18:27'),
('9','2','Which method is used to add one or more elements to the end of an array and return the new length?','pop()','push()','shift()','unshift()','B','2026-12-20 22:18:27'),
('10','2','Which operator is used to compare both value and type in JavaScript?','==','===','=','!=','B','2026-12-20 22:18:27'),
('11','3','Which SQL statement is used to retrieve data from a database?','GET','SELECT','EXTRACT','RETRIEVE','B','2026-12-20 22:18:27'),
('12','3','Which keyword is used to sort the result-set in SQL?','SORT BY','ORDER BY','ARRANGE BY','GROUP BY','B','2026-12-20 22:18:27'),
('13','3','Which constraint uniquely identifies each record in a database table?','FOREIGN KEY','UNIQUE','PRIMARY KEY','CHECK','C','2026-12-20 22:18:27'),
('14','3','What is the function of the GROUP BY clause in SQL?','To filter records based on a list of values','To combine rows that have duplicate values into summary rows','To join two or more tables','To sort rows by column value','B','2026-12-20 22:18:27'),
('15','3','Which type of JOIN returns all records when there is a match in either left or right table?','INNER JOIN','LEFT JOIN','RIGHT JOIN','FULL OUTER JOIN','D','2026-12-20 22:18:27');

-- ---------------------------------------------------------
-- Seed data for table `automation_funnels` (5 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `automation_funnels` (`id`,`title`,`trigger_event`,`status`,`is_active`,`created_at`,`updated_at`) VALUES
('4','Contact Created (Created at 2026-02-20)','Contact Created','draft','0','2026-12-20 22:18:28','2026-12-20 22:18:28'),
('8','List Applied conform intership 2000','List Applied','published','1','2026-12-20 22:18:28','2026-12-20 22:18:28'),
('9','intership applicant 2200','List Applied','published','1','2026-12-20 22:18:28','2026-12-20 22:18:28'),
('10','intership starting application','List Applied','published','1','2026-12-20 22:18:28','2026-12-20 22:18:28'),
('11','List Applied (Created at 2026-05-24)','List Applied','draft','0','2026-12-20 22:18:28','2026-12-20 22:18:28');

-- ---------------------------------------------------------
-- Seed data for table `blog_categories` (5 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `blog_categories` (`id`,`name`,`slug`,`created_at`) VALUES
('1','Career Tips','career-tips','2026-12-20 22:18:27'),
('2','Resume Advice','resume-advice','2026-12-20 22:18:27'),
('3','Interview Prep','interview-prep','2026-12-20 22:18:27'),
('4','Industry Trends','industry-trends','2026-12-20 22:18:27'),
('5','Hiring Guides','hiring-guides','2026-12-20 22:18:27');

-- ---------------------------------------------------------
-- Seed data for table `career_portals` (2 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `career_portals` (`id`,`company_name`,`portal_url`,`parser_type`,`is_active`,`consecutive_failures`,`last_error`,`auto_paused_at`,`last_scraped_at`,`created_at`) VALUES
('1','We Work Remotely','https://weworkremotely.com/categories/remote-programming-jobs.rss','rss','1','0',NULL,NULL,NULL,'2026-12-20 22:18:31'),
('2','RemoteOK','https://remoteok.com/remote-jobs.rss','rss','1','0',NULL,NULL,NULL,'2026-12-20 22:18:31');

-- ---------------------------------------------------------
-- Seed data for table `communities` (8 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `communities` (`id`,`name`,`slug`,`description`,`icon`,`cover_color`,`image_path`,`category`,`member_count`,`post_count`,`is_active`,`created_by`,`created_at`,`updated_at`) VALUES
('1','IT & Software Professionals','it-software-professionals','Connect with fellow developers, engineers, and tech professionals.','fa-laptop-code','#6c63ff',NULL,'industry','0','0','1',NULL,'2026-12-20 22:18:26','2026-12-20 22:18:26'),
('2','Marketing & Sales Hub','marketing-sales-hub','A community for marketing, sales, and BD professionals.','fa-bullhorn','#e74c3c',NULL,'industry','0','0','1',NULL,'2026-12-20 22:18:26','2026-12-20 22:18:26'),
('3','Finance & Accounting','finance-accounting','Discuss financial analysis, CA/CMA prep, and career growth.','fa-chart-pie','#f39c12',NULL,'industry','0','0','1',NULL,'2026-12-20 22:18:26','2026-12-20 22:18:26'),
('4','Healthcare & Medical','healthcare-medical','For doctors, nurses, pharma professionals.','fa-heartbeat','#27ae60',NULL,'industry','0','0','1',NULL,'2026-12-20 22:18:26','2026-12-20 22:18:26'),
('5','Freshers & Career Starters','freshers-career-starters','Tips, entry-level opportunities, and mentorship.','fa-graduation-cap','#3498db',NULL,'career','0','0','1',NULL,'2026-12-20 22:18:26','2026-12-20 22:18:26'),
('6','Interview Preparation','interview-preparation','Share interview experiences and practice questions.','fa-comments','#9b59b6',NULL,'skill','0','0','1',NULL,'2026-12-20 22:18:26','2026-12-20 22:18:26'),
('7','Remote Work & Freelancing','remote-work-freelancing','Tips for remote work and freelance gigs.','fa-home','#1abc9c',NULL,'career','0','0','1',NULL,'2026-12-20 22:18:26','2026-12-20 22:18:26'),
('8','Government Jobs & MPSC','government-jobs-mpsc','MPSC, SSC, Banking, Railway exam discussions.','fa-landmark','#e67e22',NULL,'career','0','0','1',NULL,'2026-12-20 22:18:26','2026-12-20 22:18:26');

-- ---------------------------------------------------------
-- Seed data for table `companies` (13 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `companies` (`id`,`name`,`legal_name`,`company_type`,`slug`,`logo_path`,`cover_path`,`website`,`official_email`,`phone`,`industry`,`description`,`mission`,`culture`,`benefits`,`headquarters`,`employee_count`,`founded_year`,`city`,`district`,`district_id`,`taluka_id`,`village_id`,`state`,`state_id`,`country`,`address`,`gstin`,`pan`,`cin`,`incorporation_date`,`pincode`,`is_verified`,`verified_at`,`status`,`created_at`,`updated_at`,`deleted_at`,`deleted_by`,`is_active`,`company_document_path`,`kyc_document_hash`,`company_document_status`,`kyc_status`,`company_document_notes`) VALUES
('1','TCS',NULL,'company','tcs',NULL,NULL,NULL,NULL,NULL,'IT Services','Tata Consultancy Services is a global leader in IT services, consulting, and business solutions.',NULL,NULL,NULL,NULL,'500,000+','1968','Mumbai',NULL,NULL,NULL,NULL,'Maharashtra',NULL,'India',NULL,NULL,NULL,NULL,NULL,NULL,'1',NULL,'active','2026-12-20 22:18:29','2026-12-20 22:18:29',NULL,NULL,'1',NULL,NULL,'not_submitted','not_submitted',NULL),
('2','Infosys',NULL,'company','infosys',NULL,NULL,NULL,NULL,NULL,'IT Services','Infosys is a global leader in next-generation digital services and consulting.',NULL,NULL,NULL,NULL,'300,000+','1981','Bengaluru',NULL,NULL,NULL,NULL,'Karnataka',NULL,'India',NULL,NULL,NULL,NULL,NULL,NULL,'1',NULL,'active','2026-12-20 22:18:29','2026-12-20 22:18:29',NULL,NULL,'1',NULL,NULL,'not_submitted','not_submitted',NULL),
('3','Wipro',NULL,'company','wipro',NULL,NULL,NULL,NULL,NULL,'IT Services','Wipro Limited is a leading technology services and consulting company.',NULL,NULL,NULL,NULL,'250,000+','1945','Bengaluru',NULL,NULL,NULL,NULL,'Karnataka',NULL,'India',NULL,NULL,NULL,NULL,NULL,NULL,'1',NULL,'active','2026-12-20 22:18:29','2026-12-20 22:18:29',NULL,NULL,'1',NULL,NULL,'not_submitted','not_submitted',NULL),
('4','Capgemini',NULL,'company','capgemini',NULL,NULL,NULL,NULL,NULL,'IT Services','Capgemini is a global leader in partnering with companies to transform and manage their business through technology.',NULL,NULL,NULL,NULL,'340,000+','1967','Paris (India HQ: Mumbai)',NULL,NULL,NULL,NULL,'Maharashtra',NULL,'India',NULL,NULL,NULL,NULL,NULL,NULL,'1',NULL,'active','2026-12-20 22:18:29','2026-12-20 22:18:29',NULL,NULL,'1',NULL,NULL,'not_submitted','not_submitted',NULL),
('5','Cognizant',NULL,'company','cognizant',NULL,NULL,NULL,NULL,NULL,'IT Services','Cognizant engineers modern businesses, helping clients modernize technology, reimagine processes and transform experiences.',NULL,NULL,NULL,NULL,'300,000+','1994','Teaneck (India HQ: Chennai)',NULL,NULL,NULL,NULL,'Tamil Nadu',NULL,'India',NULL,NULL,NULL,NULL,NULL,NULL,'1',NULL,'active','2026-12-20 22:18:29','2026-12-20 22:18:29',NULL,NULL,'1',NULL,NULL,'not_submitted','not_submitted',NULL),
('6','Google',NULL,'company','google',NULL,NULL,NULL,NULL,NULL,'Big Tech','Google is a global technology leader focused on improving the ways people connect with information.',NULL,NULL,NULL,NULL,'150,000+','1998','Mountain View (India HQ: Bengaluru)',NULL,NULL,NULL,NULL,'Karnataka',NULL,'India',NULL,NULL,NULL,NULL,NULL,NULL,'1',NULL,'active','2026-12-20 22:18:29','2026-12-20 22:18:29',NULL,NULL,'1',NULL,NULL,'not_submitted','not_submitted',NULL),
('7','Microsoft',NULL,'company','microsoft',NULL,NULL,NULL,NULL,NULL,'Big Tech','Microsoft enables digital transformation for the era of an intelligent cloud and an intelligent edge.',NULL,NULL,NULL,NULL,'220,000+','1975','Redmond (India HQ: Hyderabad)',NULL,NULL,NULL,NULL,'Telangana',NULL,'India',NULL,NULL,NULL,NULL,NULL,NULL,'1',NULL,'active','2026-12-20 22:18:29','2026-12-20 22:18:29',NULL,NULL,'1',NULL,NULL,'not_submitted','not_submitted',NULL),
('8','Amazon',NULL,'company','amazon',NULL,NULL,NULL,NULL,NULL,'Big Tech','Amazon is guided by four principles: customer obsession, passion for invention, commitment to operational excellence, and long-term thinking.',NULL,NULL,NULL,NULL,'1,500,000+','1994','Seattle (India HQ: Hyderabad)',NULL,NULL,NULL,NULL,'Telangana',NULL,'India',NULL,NULL,NULL,NULL,NULL,NULL,'1',NULL,'active','2026-12-20 22:18:29','2026-12-20 22:18:29',NULL,NULL,'1',NULL,NULL,'not_submitted','not_submitted',NULL),
('9','McKinsey & Company',NULL,'company','mckinsey',NULL,NULL,NULL,NULL,NULL,'Consulting','McKinsey & Company is a global management consulting firm that serves a broad mix of private, public, and social sector institutions.',NULL,NULL,NULL,NULL,'38,000+','1926','New York (India HQ: Mumbai)',NULL,NULL,NULL,NULL,'Maharashtra',NULL,'India',NULL,NULL,NULL,NULL,NULL,NULL,'1',NULL,'active','2026-12-20 22:18:29','2026-12-20 22:18:29',NULL,NULL,'1',NULL,NULL,'not_submitted','not_submitted',NULL),
('10','PwC',NULL,'company','pwc',NULL,NULL,NULL,NULL,NULL,'Consulting','PwC is a network of firms in 152 countries committed to delivering quality in assurance, advisory and tax services.',NULL,NULL,NULL,NULL,'328,000+','1998','London (India HQ: Gurugram)',NULL,NULL,NULL,NULL,'Haryana',NULL,'India',NULL,NULL,NULL,NULL,NULL,NULL,'1',NULL,'active','2026-12-20 22:18:29','2026-12-20 22:18:29',NULL,NULL,'1',NULL,NULL,'not_submitted','not_submitted',NULL),
('11','Paytm',NULL,'company','paytm',NULL,NULL,NULL,NULL,NULL,'Fintech','Paytm is India\'s leading financial services company, offering payments, banking, lending, and insurance.',NULL,NULL,NULL,NULL,'20,000+','2010','Noida',NULL,NULL,NULL,NULL,'Uttar Pradesh',NULL,'India',NULL,NULL,NULL,NULL,NULL,NULL,'1',NULL,'active','2026-12-20 22:18:29','2026-12-20 22:18:29',NULL,NULL,'1',NULL,NULL,'not_submitted','not_submitted',NULL),
('12','PhonePe',NULL,'company','phonepe',NULL,NULL,NULL,NULL,NULL,'Fintech','PhonePe is a mobile payments platform that allows users to transfer money, pay utility bills, invest in gold, and more.',NULL,NULL,NULL,NULL,'10,000+','2015','Bengaluru',NULL,NULL,NULL,NULL,'Karnataka',NULL,'India',NULL,NULL,NULL,NULL,NULL,NULL,'1',NULL,'active','2026-12-20 22:18:29','2026-12-20 22:18:29',NULL,NULL,'1',NULL,NULL,'not_submitted','not_submitted',NULL),
('13','Flipkart',NULL,'company','flipkart',NULL,NULL,NULL,NULL,NULL,'E-commerce','Flipkart is one of India\'s leading e-commerce marketplaces, offering millions of products across diverse categories.',NULL,NULL,NULL,NULL,'30,000+','2007','Bengaluru',NULL,NULL,NULL,NULL,'Karnataka',NULL,'India',NULL,NULL,NULL,NULL,NULL,NULL,'1',NULL,'active','2026-12-20 22:18:29','2026-12-20 22:18:29',NULL,NULL,'1',NULL,NULL,'not_submitted','not_submitted',NULL);

-- ---------------------------------------------------------
-- Seed data for table `countries` (1 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `countries` (`id`,`name`) VALUES
('1','India');

-- ---------------------------------------------------------
-- Seed data for table `coupons` (3 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `coupons` (`id`,`code`,`user_id`,`discount_percent`,`starts_at`,`max_uses`,`max_uses_per_user`,`used_count`,`expires_at`,`is_active`,`created_at`) VALUES
('1','LAUNCH50',NULL,'50.00',NULL,'100','1','0','2027-01-19 22:18:27','1','2026-12-20 22:18:27'),
('2','WELCOME10',NULL,'10.00',NULL,'500','1','0','2027-03-20 22:18:27','1','2026-12-20 22:18:27'),
('3','TRIAL100',NULL,'100.00',NULL,'10','1','0','2027-01-04 22:18:27','1','2026-12-20 22:18:27');

-- ---------------------------------------------------------
-- Seed data for table `districts` (758 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `districts` (`id`,`state_id`,`name`) VALUES
('1','1','Alluri Sitharama Raju'),
('2','1','Anakapalli'),
('3','1','Anantapur'),
('4','1','Bapatla'),
('5','1','Chittoor'),
('6','1','East Godavari'),
('7','1','Eluru'),
('8','1','Guntur'),
('9','1','Kadapa'),
('10','1','Kakinada'),
('11','1','Krishna'),
('12','1','Kurnool'),
('13','1','Nandyal'),
('14','1','NTR'),
('15','1','Palnadu'),
('16','1','Prakasam'),
('17','1','Sri Sathya Sai'),
('18','1','Srikakulam'),
('19','1','Tirupati'),
('20','1','Visakhapatnam'),
('21','1','Vizianagaram'),
('22','1','West Godavari'),
('23','2','Anjaw'),
('24','2','Changlang'),
('25','2','Dibang Valley'),
('26','2','East Kameng'),
('27','2','East Siang'),
('28','2','Kamle'),
('29','2','Kra Daadi'),
('30','2','Kurung Kumey'),
('31','2','Lepa Rada'),
('32','2','Lohit'),
('33','2','Longding'),
('34','2','Lower Dibang Valley'),
('35','2','Lower Siang'),
('36','2','Lower Subansiri'),
('37','2','Namsai'),
('38','2','Pakke Kessang'),
('39','2','Papum Pare'),
('40','2','Shi Yomi'),
('41','2','Siang'),
('42','2','Tawang'),
('43','2','Tirap'),
('44','2','Upper Siang'),
('45','2','Upper Subansiri'),
('46','2','West Kameng'),
('47','2','West Siang'),
('48','3','Bajali'),
('49','3','Baksa'),
('50','3','Barpeta'),
('51','3','Biswanath'),
('52','3','Bongaigaon'),
('53','3','Cachar'),
('54','3','Charaideo'),
('55','3','Chirang'),
('56','3','Darrang'),
('57','3','Dhemaji'),
('58','3','Dhubri'),
('59','3','Dibrugarh'),
('60','3','Dima Hasao'),
('61','3','Goalpara'),
('62','3','Golaghat'),
('63','3','Hailakandi'),
('64','3','Hojai'),
('65','3','Jorhat'),
('66','3','Kamrup'),
('67','3','Kamrup Metropolitan'),
('68','3','Karbi Anglong'),
('69','3','Karimganj'),
('70','3','Kokrajhar'),
('71','3','Lakhimpur'),
('72','3','Majuli'),
('73','3','Morigaon'),
('74','3','Nagaon'),
('75','3','Nalbari'),
('76','3','Sivasagar'),
('77','3','Sonitpur'),
('78','3','South Salmara-Mankachar'),
('79','3','Tamulpur'),
('80','3','Tinsukia'),
('81','3','Udalguri'),
('82','3','West Karbi Anglong'),
('83','4','Araria'),
('84','4','Arwal'),
('85','4','Aurangabad'),
('86','4','Banka'),
('87','4','Begusarai'),
('88','4','Bhagalpur'),
('89','4','Bhojpur'),
('90','4','Buxar'),
('91','4','Darbhanga'),
('92','4','East Champaran'),
('93','4','Gaya'),
('94','4','Gopalganj'),
('95','4','Jamui'),
('96','4','Jehanabad'),
('97','4','Kaimur'),
('98','4','Katihar'),
('99','4','Khagaria'),
('100','4','Kishanganj'),
('101','4','Lakhisarai'),
('102','4','Madhepura'),
('103','4','Madhubani'),
('104','4','Munger'),
('105','4','Muzaffarpur'),
('106','4','Nalanda'),
('107','4','Nawada'),
('108','4','Patna'),
('109','4','Purnia'),
('110','4','Rohtas'),
('111','4','Saharsa'),
('112','4','Samastipur'),
('113','4','Saran'),
('114','4','Sheikhpura'),
('115','4','Sheohar'),
('116','4','Sitamarhi'),
('117','4','Siwan'),
('118','4','Supaul'),
('119','4','Vaishali'),
('120','4','West Champaran'),
('121','5','Balod'),
('122','5','Baloda Bazar'),
('123','5','Balrampur'),
('124','5','Bastar'),
('125','5','Bemetara'),
('126','5','Bijapur'),
('127','5','Bilaspur'),
('128','5','Dantewada'),
('129','5','Dhamtari'),
('130','5','Durg'),
('131','5','Gariaband'),
('132','5','Gaurela-Pendra-Marwahi'),
('133','5','Janjgir-Champa'),
('134','5','Jashpur'),
('135','5','Kabirdham'),
('136','5','Kanker'),
('137','5','Kondagaon'),
('138','5','Korba'),
('139','5','Koriya'),
('140','5','Mahasamund'),
('141','5','Manendragarh'),
('142','5','Mohla-Manpur'),
('143','5','Mungeli'),
('144','5','Narayanpur'),
('145','5','Raigarh'),
('146','5','Raipur'),
('147','5','Rajnandgaon'),
('148','5','Sakti'),
('149','5','Sarangarh-Bilaigarh'),
('150','5','Sukma'),
('151','5','Surajpur'),
('152','5','Surguja'),
('153','6','North Goa'),
('154','6','South Goa'),
('155','7','Ahmedabad'),
('156','7','Amreli'),
('157','7','Anand'),
('158','7','Aravalli'),
('159','7','Banaskantha'),
('160','7','Bharuch'),
('161','7','Bhavnagar'),
('162','7','Botad'),
('163','7','Chhota Udaipur'),
('164','7','Dahod'),
('165','7','Dang'),
('166','7','Devbhoomi Dwarka'),
('167','7','Gandhinagar'),
('168','7','Gir Somnath'),
('169','7','Jamnagar'),
('170','7','Junagadh'),
('171','7','Kheda'),
('172','7','Kutch'),
('173','7','Mahisagar'),
('174','7','Mehsana'),
('175','7','Morbi'),
('176','7','Narmada'),
('177','7','Navsari'),
('178','7','Panchmahal'),
('179','7','Patan'),
('180','7','Porbandar'),
('181','7','Rajkot'),
('182','7','Sabarkantha'),
('183','7','Surat'),
('184','7','Surendranagar'),
('185','7','Tapi'),
('186','7','Vadodara'),
('187','7','Valsad'),
('188','8','Ambala'),
('189','8','Bhiwani'),
('190','8','Charkhi Dadri'),
('191','8','Faridabad'),
('192','8','Fatehabad'),
('193','8','Gurugram'),
('194','8','Hisar'),
('195','8','Jhajjar'),
('196','8','Jind'),
('197','8','Kaithal'),
('198','8','Karnal'),
('199','8','Kurukshetra'),
('200','8','Mahendragarh');

INSERT IGNORE INTO `districts` (`id`,`state_id`,`name`) VALUES
('201','8','Nuh'),
('202','8','Palwal'),
('203','8','Panchkula'),
('204','8','Panipat'),
('205','8','Rewari'),
('206','8','Rohtak'),
('207','8','Sirsa'),
('208','8','Sonipat'),
('209','8','Yamunanagar'),
('210','9','Bilaspur'),
('211','9','Chamba'),
('212','9','Hamirpur'),
('213','9','Kangra'),
('214','9','Kinnaur'),
('215','9','Kullu'),
('216','9','Lahaul and Spiti'),
('217','9','Mandi'),
('218','9','Shimla'),
('219','9','Sirmaur'),
('220','9','Solan'),
('221','9','Una'),
('222','10','Bokaro'),
('223','10','Chatra'),
('224','10','Deoghar'),
('225','10','Dhanbad'),
('226','10','Dumka'),
('227','10','East Singhbhum'),
('228','10','Garhwa'),
('229','10','Giridih'),
('230','10','Godda'),
('231','10','Gumla'),
('232','10','Hazaribagh'),
('233','10','Jamtara'),
('234','10','Khunti'),
('235','10','Koderma'),
('236','10','Latehar'),
('237','10','Lohardaga'),
('238','10','Pakur'),
('239','10','Palamu'),
('240','10','Ramgarh'),
('241','10','Ranchi'),
('242','10','Sahibganj'),
('243','10','Seraikela Kharsawan'),
('244','10','Simdega'),
('245','10','West Singhbhum'),
('246','11','Bagalkot'),
('247','11','Ballari'),
('248','11','Belagavi'),
('249','11','Bengaluru Rural'),
('250','11','Bengaluru Urban'),
('251','11','Bidar'),
('252','11','Chamarajanagar'),
('253','11','Chikkaballapur'),
('254','11','Chikkamagaluru'),
('255','11','Chitradurga'),
('256','11','Dakshina Kannada'),
('257','11','Davanagere'),
('258','11','Dharwad'),
('259','11','Gadag'),
('260','11','Hassan'),
('261','11','Haveri'),
('262','11','Kalaburagi'),
('263','11','Kodagu'),
('264','11','Kolar'),
('265','11','Koppal'),
('266','11','Mandya'),
('267','11','Mysuru'),
('268','11','Raichur'),
('269','11','Ramanagara'),
('270','11','Shivamogga'),
('271','11','Tumakuru'),
('272','11','Udupi'),
('273','11','Uttara Kannada'),
('274','11','Vijayapura'),
('275','11','Yadgir'),
('276','12','Alappuzha'),
('277','12','Ernakulam'),
('278','12','Idukki'),
('279','12','Kannur'),
('280','12','Kasaragod'),
('281','12','Kollam'),
('282','12','Kottayam'),
('283','12','Kozhikode'),
('284','12','Malappuram'),
('285','12','Palakkad'),
('286','12','Pathanamthitta'),
('287','12','Thiruvananthapuram'),
('288','12','Thrissur'),
('289','12','Wayanad'),
('290','13','Agar Malwa'),
('291','13','Alirajpur'),
('292','13','Anuppur'),
('293','13','Ashoknagar'),
('294','13','Balaghat'),
('295','13','Barwani'),
('296','13','Betul'),
('297','13','Bhind'),
('298','13','Bhopal'),
('299','13','Burhanpur'),
('300','13','Chhatarpur'),
('301','13','Chhindwara'),
('302','13','Damoh'),
('303','13','Datia'),
('304','13','Dewas'),
('305','13','Dhar'),
('306','13','Dindori'),
('307','13','Guna'),
('308','13','Gwalior'),
('309','13','Harda'),
('310','13','Narmadapuram'),
('311','13','Indore'),
('312','13','Jabalpur'),
('313','13','Jhabua'),
('314','13','Katni'),
('315','13','Khandwa'),
('316','13','Khargone'),
('317','13','Mandla'),
('318','13','Mandsaur'),
('319','13','Morena'),
('320','13','Narsinghpur'),
('321','13','Neemuch'),
('322','13','Niwari'),
('323','13','Panna'),
('324','13','Raisen'),
('325','13','Rajgarh'),
('326','13','Ratlam'),
('327','13','Rewa'),
('328','13','Sagar'),
('329','13','Satna'),
('330','13','Sehore'),
('331','13','Seoni'),
('332','13','Shahdol'),
('333','13','Shajapur'),
('334','13','Sheopur'),
('335','13','Shivpuri'),
('336','13','Sidhi'),
('337','13','Singrauli'),
('338','13','Tikamgarh'),
('339','13','Ujjain'),
('340','13','Umaria'),
('341','13','Vidisha'),
('342','14','Ahmednagar'),
('343','14','Akola'),
('344','14','Amravati'),
('345','14','Aurangabad (Chhatrapati Sambhajinagar)'),
('346','14','Beed'),
('347','14','Bhandara'),
('348','14','Buldhana'),
('349','14','Chandrapur'),
('350','14','Dhule'),
('351','14','Gadchiroli'),
('352','14','Gondia'),
('353','14','Hingoli'),
('354','14','Jalgaon'),
('355','14','Jalna'),
('356','14','Kolhapur'),
('357','14','Latur'),
('358','14','Mumbai City'),
('359','14','Mumbai Suburban'),
('360','14','Nagpur'),
('361','14','Nanded'),
('362','14','Nandurbar'),
('363','14','Nashik'),
('364','14','Osmanabad (Dharashiv)'),
('365','14','Palghar'),
('366','14','Parbhani'),
('367','14','Pune'),
('368','14','Raigad'),
('369','14','Ratnagiri'),
('370','14','Sangli'),
('371','14','Satara'),
('372','14','Sindhudurg'),
('373','14','Solapur'),
('374','14','Thane'),
('375','14','Wardha'),
('376','14','Washim'),
('377','14','Yavatmal'),
('378','15','Bishnupur'),
('379','15','Chandel'),
('380','15','Churachandpur'),
('381','15','Imphal East'),
('382','15','Imphal West'),
('383','15','Jiribam'),
('384','15','Kakching'),
('385','15','Kamjong'),
('386','15','Kangpokpi'),
('387','15','Noney'),
('388','15','Pherzawl'),
('389','15','Senapati'),
('390','15','Tamenglong'),
('391','15','Tengnoupal'),
('392','15','Thoubal'),
('393','15','Ukhrul'),
('394','16','East Garo Hills'),
('395','16','East Jaintia Hills'),
('396','16','East Khasi Hills'),
('397','16','Eastern West Khasi Hills'),
('398','16','North Garo Hills'),
('399','16','Ri Bhoi'),
('400','16','South Garo Hills');

INSERT IGNORE INTO `districts` (`id`,`state_id`,`name`) VALUES
('401','16','South West Garo Hills'),
('402','16','South West Khasi Hills'),
('403','16','West Garo Hills'),
('404','16','West Jaintia Hills'),
('405','16','West Khasi Hills'),
('406','17','Aizawl'),
('407','17','Champhai'),
('408','17','Hnahthial'),
('409','17','Khawzawl'),
('410','17','Kolasib'),
('411','17','Lawngtlai'),
('412','17','Lunglei'),
('413','17','Mamit'),
('414','17','Saiha'),
('415','17','Saitual'),
('416','17','Serchhip'),
('417','18','Chumoukedima'),
('418','18','Dimapur'),
('419','18','Kiphire'),
('420','18','Kohima'),
('421','18','Longleng'),
('422','18','Mokokchung'),
('423','18','Mon'),
('424','18','Niuland'),
('425','18','Noklak'),
('426','18','Peren'),
('427','18','Phek'),
('428','18','Shamator'),
('429','18','Tseminyu'),
('430','18','Tuensang'),
('431','18','Wokha'),
('432','18','Zunheboto'),
('433','19','Angul'),
('434','19','Balangir'),
('435','19','Balasore'),
('436','19','Bargarh'),
('437','19','Bhadrak'),
('438','19','Boudh'),
('439','19','Cuttack'),
('440','19','Debagarh'),
('441','19','Dhenkanal'),
('442','19','Gajapati'),
('443','19','Ganjam'),
('444','19','Jagatsinghpur'),
('445','19','Jajpur'),
('446','19','Jharsuguda'),
('447','19','Kalahandi'),
('448','19','Kandhamal'),
('449','19','Kendrapara'),
('450','19','Kendujhar'),
('451','19','Khordha'),
('452','19','Koraput'),
('453','19','Malkangiri'),
('454','19','Mayurbhanj'),
('455','19','Nabarangpur'),
('456','19','Nayagarh'),
('457','19','Nuapada'),
('458','19','Puri'),
('459','19','Rayagada'),
('460','19','Sambalpur'),
('461','19','Sonepur'),
('462','19','Sundargarh'),
('463','20','Amritsar'),
('464','20','Barnala'),
('465','20','Bathinda'),
('466','20','Faridkot'),
('467','20','Fatehgarh Sahib'),
('468','20','Fazilka'),
('469','20','Ferozepur'),
('470','20','Gurdaspur'),
('471','20','Hoshiarpur'),
('472','20','Jalandhar'),
('473','20','Kapurthala'),
('474','20','Ludhiana'),
('475','20','Mansa'),
('476','20','Moga'),
('477','20','Sri Muktsar Sahib'),
('478','20','Nawanshahr'),
('479','20','Pathankot'),
('480','20','Patiala'),
('481','20','Rupnagar'),
('482','20','Sahibzada Ajit Singh Nagar'),
('483','20','Sangrur'),
('484','20','Tarn Taran'),
('485','21','Ajmer'),
('486','21','Alwar'),
('487','21','Banswara'),
('488','21','Baran'),
('489','21','Barmer'),
('490','21','Bharatpur'),
('491','21','Bhilwara'),
('492','21','Bikaner'),
('493','21','Bundi'),
('494','21','Chittorgarh'),
('495','21','Churu'),
('496','21','Dausa'),
('497','21','Dholpur'),
('498','21','Dungarpur'),
('499','21','Hanumangarh'),
('500','21','Jaipur'),
('501','21','Jaisalmer'),
('502','21','Jalore'),
('503','21','Jhalawar'),
('504','21','Jhunjhunu'),
('505','21','Jodhpur'),
('506','21','Karauli'),
('507','21','Kota'),
('508','21','Nagaur'),
('509','21','Pali'),
('510','21','Pratapgarh'),
('511','21','Rajsamand'),
('512','21','Sawai Madhopur'),
('513','21','Sikar'),
('514','21','Sirohi'),
('515','21','Sri Ganganagar'),
('516','21','Tonk'),
('517','21','Udaipur'),
('518','22','East Sikkim'),
('519','22','North Sikkim'),
('520','22','Pakyong'),
('521','22','Soreng'),
('522','22','South Sikkim'),
('523','22','West Sikkim'),
('524','23','Ariyalur'),
('525','23','Chengalpattu'),
('526','23','Chennai'),
('527','23','Coimbatore'),
('528','23','Cuddalore'),
('529','23','Dharmapuri'),
('530','23','Dindigul'),
('531','23','Erode'),
('532','23','Kallakurichi'),
('533','23','Kanchipuram'),
('534','23','Kanyakumari'),
('535','23','Karur'),
('536','23','Krishnagiri'),
('537','23','Madurai'),
('538','23','Mayiladuthurai'),
('539','23','Nagapattinam'),
('540','23','Namakkal'),
('541','23','Nilgiris'),
('542','23','Perambalur'),
('543','23','Pudukkottai'),
('544','23','Ramanathapuram'),
('545','23','Ranipet'),
('546','23','Salem'),
('547','23','Sivaganga'),
('548','23','Tenkasi'),
('549','23','Thanjavur'),
('550','23','Theni'),
('551','23','Thoothukudi'),
('552','23','Tiruchirappalli'),
('553','23','Tirunelveli'),
('554','23','Tirupathur'),
('555','23','Tiruppur'),
('556','23','Tiruvallur'),
('557','23','Tiruvannamalai'),
('558','23','Tiruvarur'),
('559','23','Vellore'),
('560','23','Villupuram'),
('561','23','Virudhunagar'),
('562','24','Adilabad'),
('563','24','Bhadradri Kothagudem'),
('564','24','Hanumakonda'),
('565','24','Hyderabad'),
('566','24','Jagtial'),
('567','24','Jangaon'),
('568','24','Jayashankar Bhupalpally'),
('569','24','Jogulamba Gadwal'),
('570','24','Kamareddy'),
('571','24','Karimnagar'),
('572','24','Khammam'),
('573','24','Kumuram Bheem'),
('574','24','Mahabubabad'),
('575','24','Mahabubnagar'),
('576','24','Mancherial'),
('577','24','Medak'),
('578','24','Medchal-Malkajgiri'),
('579','24','Mulugu'),
('580','24','Nagarkurnool'),
('581','24','Nalgonda'),
('582','24','Narayanpet'),
('583','24','Nirmal'),
('584','24','Nizamabad'),
('585','24','Peddapalli'),
('586','24','Rajanna Sircilla'),
('587','24','Rangareddy'),
('588','24','Sangareddy'),
('589','24','Siddipet'),
('590','24','Suryapet'),
('591','24','Vikarabad'),
('592','24','Wanaparthy'),
('593','24','Warangal'),
('594','24','Yadadri Bhuvanagiri'),
('595','25','Dhalai'),
('596','25','Gomati'),
('597','25','Khowai'),
('598','25','North Tripura'),
('599','25','Sepahijala'),
('600','25','South Tripura');

INSERT IGNORE INTO `districts` (`id`,`state_id`,`name`) VALUES
('601','25','Unakoti'),
('602','25','West Tripura'),
('603','26','Agra'),
('604','26','Aligarh'),
('605','26','Ambedkar Nagar'),
('606','26','Amethi'),
('607','26','Amroha'),
('608','26','Auraiya'),
('609','26','Ayodhya'),
('610','26','Azamgarh'),
('611','26','Baghpat'),
('612','26','Bahraich'),
('613','26','Ballia'),
('614','26','Balrampur'),
('615','26','Banda'),
('616','26','Barabanki'),
('617','26','Bareilly'),
('618','26','Basti'),
('619','26','Bhadohi'),
('620','26','Bijnor'),
('621','26','Budaun'),
('622','26','Bulandshahr'),
('623','26','Chandauli'),
('624','26','Chitrakoot'),
('625','26','Deoria'),
('626','26','Etah'),
('627','26','Etawah'),
('628','26','Farrukhabad'),
('629','26','Fatehpur'),
('630','26','Firozabad'),
('631','26','Gautam Buddha Nagar'),
('632','26','Ghaziabad'),
('633','26','Ghazipur'),
('634','26','Gonda'),
('635','26','Gorakhpur'),
('636','26','Hamirpur'),
('637','26','Hapur'),
('638','26','Hardoi'),
('639','26','Hathras'),
('640','26','Jalaun'),
('641','26','Jaunpur'),
('642','26','Jhansi'),
('643','26','Kannauj'),
('644','26','Kanpur Dehat'),
('645','26','Kanpur Nagar'),
('646','26','Kasganj'),
('647','26','Kaushambi'),
('648','26','Kheri'),
('649','26','Kushinagar'),
('650','26','Lalitpur'),
('651','26','Lucknow'),
('652','26','Maharajganj'),
('653','26','Mahoba'),
('654','26','Mainpuri'),
('655','26','Mathura'),
('656','26','Mau'),
('657','26','Meerut'),
('658','26','Mirzapur'),
('659','26','Moradabad'),
('660','26','Muzaffarnagar'),
('661','26','Pilibhit'),
('662','26','Pratapgarh'),
('663','26','Prayagraj'),
('664','26','Raebareli'),
('665','26','Rampur'),
('666','26','Saharanpur'),
('667','26','Sambhal'),
('668','26','Sant Kabir Nagar'),
('669','26','Shahjahanpur'),
('670','26','Shamli'),
('671','26','Shravasti'),
('672','26','Siddharthnagar'),
('673','26','Sitapur'),
('674','26','Sonbhadra'),
('675','26','Sultanpur'),
('676','26','Unnao'),
('677','26','Varanasi'),
('678','27','Almora'),
('679','27','Bageshwar'),
('680','27','Chamoli'),
('681','27','Champawat'),
('682','27','Dehradun'),
('683','27','Haridwar'),
('684','27','Nainital'),
('685','27','Pauri Garhwal'),
('686','27','Pithoragarh'),
('687','27','Rudraprayag'),
('688','27','Tehri Garhwal'),
('689','27','Udham Singh Nagar'),
('690','27','Uttarkashi'),
('691','28','Alipurduar'),
('692','28','Bankura'),
('693','28','Birbhum'),
('694','28','Cooch Behar'),
('695','28','Dakshin Dinajpur'),
('696','28','Darjeeling'),
('697','28','Hooghly'),
('698','28','Howrah'),
('699','28','Jalpaiguri'),
('700','28','Jhargram'),
('701','28','Kalimpong'),
('702','28','Kolkata'),
('703','28','Malda'),
('704','28','Murshidabad'),
('705','28','Nadia'),
('706','28','North 24 Parganas'),
('707','28','Paschim Bardhaman'),
('708','28','Paschim Medinipur'),
('709','28','Purba Bardhaman'),
('710','28','Purba Medinipur'),
('711','28','Purulia'),
('712','28','South 24 Parganas'),
('713','28','Uttar Dinajpur'),
('714','29','Nicobar'),
('715','29','North and Middle Andaman'),
('716','29','South Andaman'),
('717','30','Chandigarh'),
('718','31','Dadra and Nagar Haveli'),
('719','31','Daman'),
('720','31','Diu'),
('721','32','Central Delhi'),
('722','32','East Delhi'),
('723','32','New Delhi'),
('724','32','North Delhi'),
('725','32','North East Delhi'),
('726','32','North West Delhi'),
('727','32','Shahdara'),
('728','32','South Delhi'),
('729','32','South East Delhi'),
('730','32','South West Delhi'),
('731','32','West Delhi'),
('732','33','Anantnag'),
('733','33','Bandipora'),
('734','33','Baramulla'),
('735','33','Budgam'),
('736','33','Doda'),
('737','33','Ganderbal'),
('738','33','Jammu'),
('739','33','Kathua'),
('740','33','Kishtwar'),
('741','33','Kulgam'),
('742','33','Kupwara'),
('743','33','Poonch'),
('744','33','Pulwama'),
('745','33','Rajouri'),
('746','33','Ramban'),
('747','33','Reasi'),
('748','33','Samba'),
('749','33','Shopian'),
('750','33','Srinagar'),
('751','33','Udhampur'),
('752','34','Kargil'),
('753','34','Leh'),
('754','35','Lakshadweep'),
('755','36','Karaikal'),
('756','36','Mahe'),
('757','36','Puducherry'),
('758','36','Yanam');

-- ---------------------------------------------------------
-- Seed data for table `email_campaigns` (4 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `email_campaigns` (`id`,`title`,`subject`,`body`,`status`,`target_role`,`scheduled_at`,`sent_at`,`recipients_count`,`open_rate`,`created_at`,`updated_at`) VALUES
('1','Summer Internship Drive 2026','Exciting Summer Internship Openings at NexHire!','<h1>Accelerate Your Career</h1><p>Hi {{user_name}},</p><p>We are excited to share that several major recruiters have launched their summer internship applications on NexHire.</p><p>Check them out and apply today!</p>','sent','jobseeker',NULL,'2026-05-15 10:00:00','120','85.50','2026-12-20 22:18:28','2026-12-20 22:18:28'),
('2','Recruiter Talent-Search Tips','Find the Perfect Talent Fast: NexHire Analytics Suite','<h1>Recruiting Made Easy</h1><p>Dear Partner,</p><p>Explore our premium analytics dashboard to filter candidates by skill assessments, qualifications, and performance metrics.</p>','sent','recruiter',NULL,'2026-06-01 11:30:00','88','92.10','2026-12-20 22:18:28','2026-12-20 22:18:28'),
('3','Monthly Newsletter - July 2026','Top Job Trends, Salary Insights & Typing Tools','<h1>Monthly Roundup</h1><p>Hi Seeker,</p><p>Here is your career digest for July 2026.</p>','draft','jobseeker',NULL,NULL,'0','0.00','2026-12-20 22:18:28','2026-12-20 22:18:28'),
('4','Weekly Scraper Summary report','Weekly automated jobs sync confirmation','<h1>System Scan Report</h1><p>Automated scraper finished synchronizing 250+ new jobs.</p>','scheduled','admin','2026-06-25 09:00:00',NULL,'5','0.00','2026-12-20 22:18:28','2026-12-20 22:18:28');

-- ---------------------------------------------------------
-- Seed data for table `email_templates` (12 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `email_templates` (`id`,`template_key`,`slug`,`name`,`subject`,`body`,`variables`,`is_active`,`updated_at`) VALUES
('1','job_alert','job-alert','Job Alert Notification','New jobs matching your alert: {{alert_keywords}}','<div style=\"font-family:Inter,sans-serif;max-width:600px;margin:0 auto;padding:30px;background:#f8f9fa;border-radius:12px\"><div style=\"background:linear-gradient(135deg,#6c63ff,#5a52d5);color:#fff;padding:24px 30px;border-radius:12px 12px 0 0;text-align:center\"><h1 style=\"margin:0;font-size:24px\">🔔 New Job Alert</h1><p style=\"margin:8px 0 0;opacity:0.9\">Jobs matching: {{alert_keywords}}</p></div><div style=\"background:#fff;padding:30px;border-radius:0 0 12px 12px\">{{job_cards}}<div style=\"text-align:center;margin-top:20px\"><a href=\"{{site_url}}/jobs\" style=\"display:inline-block;background:#6c63ff;color:#fff;padding:12px 30px;border-radius:8px;text-decoration:none;font-weight:600\">Browse All Jobs</a></div></div></div>','[\"alert_keywords\",\"job_cards\",\"site_url\",\"site_name\"]','1','2026-12-20 22:18:26'),
('2','new_application','new-application','New Application Received','New application for {{job_title}}','<div style=\"font-family:Inter,sans-serif;max-width:600px;margin:0 auto;padding:30px;background:#f8f9fa;border-radius:12px\"><div style=\"background:linear-gradient(135deg,#00d9a5,#00b386);color:#fff;padding:24px 30px;border-radius:12px 12px 0 0;text-align:center\"><h1 style=\"margin:0;font-size:24px\">📄 New Application</h1></div><div style=\"background:#fff;padding:30px;border-radius:0 0 12px 12px\"><p>Hi {{recruiter_name}},</p><p><strong>{{applicant_name}}</strong> has applied for <strong>{{job_title}}</strong>.</p><div style=\"text-align:center;margin-top:20px\"><a href=\"{{applicant_url}}\" style=\"display:inline-block;background:#00d9a5;color:#fff;padding:12px 30px;border-radius:8px;text-decoration:none;font-weight:600\">View Application</a></div></div></div>','[\"recruiter_name\",\"applicant_name\",\"job_title\",\"applicant_url\"]','1','2026-12-20 22:18:26'),
('3','application_status','application-status','Application Status Update','Update on your application for {{job_title}}','<div style=\"font-family:Inter,sans-serif;max-width:600px;margin:0 auto;padding:30px;background:#f8f9fa;border-radius:12px\"><div style=\"background:linear-gradient(135deg,#6c63ff,#5a52d5);color:#fff;padding:24px 30px;border-radius:12px 12px 0 0;text-align:center\"><h1 style=\"margin:0;font-size:24px\">📋 Application Update</h1></div><div style=\"background:#fff;padding:30px;border-radius:0 0 12px 12px\"><p>Hi {{seeker_name}},</p><p>Your application for <strong>{{job_title}}</strong> at <strong>{{company_name}}</strong> has been updated to: <strong style=\"color:#6c63ff\">{{status}}</strong></p><div style=\"text-align:center;margin-top:20px\"><a href=\"{{site_url}}/seeker/applications\" style=\"display:inline-block;background:#6c63ff;color:#fff;padding:12px 30px;border-radius:8px;text-decoration:none;font-weight:600\">View Applications</a></div></div></div>','[\"seeker_name\",\"job_title\",\"company_name\",\"status\",\"site_url\"]','1','2026-12-20 22:18:26'),
('4','welcome','welcome','Welcome to NexHire!','Welcome to {{site_name}}, {{user_name}}!','<div style=\"font-family:Inter,sans-serif;max-width:600px;margin:0 auto;padding:30px;background:#f8f9fa;border-radius:12px\"><div style=\"background:linear-gradient(135deg,#6c63ff,#5a52d5);color:#fff;padding:24px 30px;border-radius:12px 12px 0 0;text-align:center\"><h1 style=\"margin:0;font-size:24px\">🎉 Welcome!</h1></div><div style=\"background:#fff;padding:30px;border-radius:0 0 12px 12px\"><p>Hi {{user_name}},</p><p>Welcome to {{site_name}}!</p><div style=\"text-align:center;margin-top:20px\"><a href=\"{{site_url}}/dashboard\" style=\"display:inline-block;background:#6c63ff;color:#fff;padding:12px 30px;border-radius:8px;text-decoration:none;font-weight:600\">Go to Dashboard</a></div></div></div>','[\"user_name\",\"site_url\",\"site_name\"]','1','2026-12-20 22:18:26'),
('5','interview_scheduled','interview-scheduled','Interview Scheduled Notification','Interview Scheduled: {{job_title}} at {{company_name}} ({{date}})','<div style=\"font-family:Inter,Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#f8fafc;border-radius:12px;\"><h2 style=\"color:#4f46e5;margin-top:0;\">Interview Confirmed</h2><p>Hi <strong>{{seeker_name}}</strong>,</p><p>Your interview for <strong>{{job_title}}</strong> at <strong>{{company_name}}</strong> has been scheduled.</p><div style=\"background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:16px;margin:16px 0;\"><p style=\"margin:4px 0;\"><strong>Date:</strong> {{date}}</p><p style=\"margin:4px 0;\"><strong>Time:</strong> {{time}}</p><p style=\"margin:4px 0;\"><strong>Format:</strong> {{type}}</p><p style=\"margin:4px 0;\"><strong>Join / Location:</strong> {{meeting_link}}</p></div><p>{{notes}}</p><p style=\"margin:20px 0;\"><a href=\"{{meeting_link}}\" style=\"background:#4f46e5;color:#fff;padding:10px 20px;border-radius:8px;text-decoration:none;font-weight:700;\">Join Interview</a> &nbsp; <a href=\"{{google_calendar_url}}\" style=\"background:#0f172a;color:#fff;padding:10px 20px;border-radius:8px;text-decoration:none;font-weight:700;\">Add to Google Calendar</a></p><p style=\"font-size:12px;color:#64748b;\">A standard <code>.ics</code> calendar invitation is attached to this email.</p></div>','[\"seeker_name\",\"job_title\",\"company_name\",\"date\",\"time\",\"type\",\"meeting_link\",\"notes\",\"google_calendar_url\"]','1','2026-12-20 22:18:28'),
('6','interview_panel_invitation','interview-panel-invitation','Interview Panelist Invitation','Panel Invite: Interviewing {{candidate_name}} for {{job_title}}','<div style=\"font-family:Inter,Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#f8fafc;border-radius:12px;\"><h2 style=\"color:#4f46e5;margin-top:0;\">Interview Panel Invitation</h2><p>Hello <strong>{{panelist_name}}</strong>,</p><p>You have been invited as <strong>{{role_title}}</strong> for the interview of <strong>{{candidate_name}}</strong> ({{job_title}} at {{company_name}}).</p><div style=\"background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:16px;margin:16px 0;\"><p style=\"margin:4px 0;\"><strong>Date &amp; Time:</strong> {{date}} at {{time}}</p><p style=\"margin:4px 0;\"><strong>Panel Join Link:</strong> <a href=\"{{panel_join_url}}\">{{panel_join_url}}</a></p></div><p><a href=\"{{panel_join_url}}\" style=\"background:#4f46e5;color:#fff;padding:10px 20px;border-radius:8px;text-decoration:none;font-weight:700;\">Open Panel Room</a> &nbsp; <a href=\"{{google_calendar_url}}\" style=\"background:#0f172a;color:#fff;padding:10px 20px;border-radius:8px;text-decoration:none;font-weight:700;\">Add to Google Calendar</a></p></div>','[\"panelist_name\",\"role_title\",\"candidate_name\",\"job_title\",\"company_name\",\"date\",\"time\",\"panel_join_url\",\"google_calendar_url\"]','1','2026-12-20 22:18:28'),
('7','team_invitation','team-invitation','Company Team Seat Invitation','You are invited to join {{company_name}} hiring team on {{site_name}}','<div style=\"font-family:Inter,Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#f8fafc;border-radius:12px;\"><h2 style=\"color:#4f46e5;margin-top:0;\">Team Collaboration Invite</h2><p>Hi <strong>{{invitee_name}}</strong>,</p><p><strong>{{inviter_name}}</strong> has invited you to join <strong>{{company_name}}</strong> as a <strong>{{team_role}}</strong> on {{site_name}}.</p><p style=\"margin:24px 0;\"><a href=\"{{accept_url}}\" style=\"background:#4f46e5;color:#fff;padding:12px 24px;border-radius:8px;text-decoration:none;font-weight:700;\">Accept Team Invitation</a></p><p style=\"font-size:12px;color:#64748b;\">Or open: {{accept_url}}</p></div>','[\"invitee_name\",\"inviter_name\",\"company_name\",\"team_role\",\"accept_url\",\"site_name\"]','1','2026-12-20 22:18:29'),
('8','referral_reward','referral-reward','Referral Credit Reward Notification','You earned {{currency_symbol}}{{reward_amount}} in {{site_name}} Wallet Credits!','<div style=\"font-family:Inter,Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#f8fafc;border-radius:12px;\"><h2 style=\"color:#10b981;margin-top:0;\">Referral Credit Credited!</h2><p>Hi <strong>{{user_name}}</strong>,</p><p>Great news! You just received <strong>{{currency_symbol}}{{reward_amount}}</strong> in {{site_name}} wallet credits ({{reason}}).</p><p>Your current wallet balance is <strong>{{currency_symbol}}{{new_balance}}</strong>. Apply credits at checkout for profile boosts, job promotions, or subscription upgrades.</p></div>','[\"user_name\",\"reward_amount\",\"reason\",\"new_balance\",\"site_name\",\"currency_symbol\"]','1','2026-12-20 22:18:29'),
('9','otp','otp-verification','OTP Security Verification Code','Your {{site_name}} Security Code: {{otp}}','<div style=\"font-family:Inter,Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#f8fafc;border-radius:12px;\"><h2 style=\"color:#4f46e5;margin-top:0;\">Verification Code</h2><p>Your one-time security code for <strong>{{purpose}}</strong> is:</p><h1 style=\"color:#4f46e5;letter-spacing:4px;margin:12px 0;\">{{otp}}</h1><p style=\"font-size:13px;color:#64748b;\">This code expires shortly. Never share your OTP with anyone.</p></div>','[\"otp\",\"purpose\",\"site_name\"]','1','2026-12-20 22:18:29'),
('10','interview_invite','interview-invite','Direct Interview Room Invitation','Interview Invitation: {{job_title}}','<div style=\"font-family:Inter,Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#f8fafc;border-radius:12px;\"><h2 style=\"color:#4f46e5;margin-top:0;\">You Have Been Invited to an Interview!</h2><p>Hello <strong>{{name}}</strong>,</p><p>You have an interview scheduled for <strong>{{job_title}}</strong> on {{site_name}}.</p><p><strong>Scheduled Time:</strong> {{scheduled_at}}</p><p style=\"margin:20px 0;\"><a href=\"{{room_url}}\" style=\"background:#059669;color:#fff;padding:12px 24px;border-radius:8px;text-decoration:none;font-weight:700;\">Join Interview Room</a> &nbsp; <a href=\"{{google_calendar_url}}\" style=\"background:#4f46e5;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:700;\">Add to Google Calendar</a></p></div>','[\"name\",\"job_title\",\"scheduled_at\",\"room_url\",\"google_calendar_url\",\"site_name\"]','1','2026-12-20 22:18:29'),
('11','payment_receipt','payment-receipt','Payment Confirmation Receipt','Payment Receipt: {{site_name}} {{plan_name}} Plan','<div style=\"font-family:Inter,Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#f8fafc;border-radius:12px;\"><h2 style=\"color:#4f46e5;margin-top:0;\">Payment Confirmation</h2><p>Hello <strong>{{name}}</strong>,</p><p>We received your payment of <strong>{{amount}}</strong> for the <strong>{{plan_name}}</strong> plan on {{site_name}}.</p><p><strong>Invoice ID:</strong> {{invoice_id}}</p><p style=\"margin:20px 0;\"><a href=\"{{site_url}}/recruiter/invoices\" style=\"background:#4f46e5;color:#fff;padding:10px 20px;border-radius:8px;text-decoration:none;font-weight:700;\">View Invoices</a></p></div>','[\"name\",\"plan_name\",\"amount\",\"invoice_id\",\"site_name\",\"site_url\"]','1','2026-12-20 22:18:29'),
('12','application-confirmation','application-confirmation','Application Confirmation (Seeker)','Application Received: {{job_title}} at {{company_name}}','<p>Hi {{applicant_name}},</p><p>Thank you for applying for <strong>{{job_title}}</strong> at <strong>{{company_name}}</strong>. Your application has been saved and shared with the hiring team.</p><p>Track your application status anytime here: <a href=\"{{applications_url}}\">{{applications_url}}</a></p><p>Best regards,<br>{{site_name}}</p>','[\"applicant_name\",\"job_title\",\"company_name\",\"applications_url\",\"site_name\"]','1','2026-12-20 22:18:49');

-- ---------------------------------------------------------
-- Seed data for table `faq_categories` (5 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `faq_categories` (`id`,`name`,`slug`,`created_at`) VALUES
('1','General Help','general-help','2026-12-20 22:18:27'),
('2','For Job Seekers','for-job-seekers','2026-12-20 22:18:27'),
('3','For Recruiters','for-recruiters','2026-12-20 22:18:27'),
('4','Billing & Accounts','billing-accounts','2026-12-20 22:18:27'),
('5','Technical Support','technical-support','2026-12-20 22:18:27');

-- ---------------------------------------------------------
-- Seed data for table `interview_questions` (11 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `interview_questions` (`id`,`company_id`,`company_name_text`,`role_title`,`question`,`answer_hint`,`difficulty`,`question_type`,`submitted_by`,`status`,`upvotes`,`created_at`) VALUES
('1','1',NULL,'Software Engineer','Explain the Core Object-Oriented Programming (OOP) concepts with real-world analogies.','OOPs stands for Object-Oriented Programming. The four main pillars are:\n1. Inheritance: Child inheriting traits from a parent (e.g. Car class extending Vehicle).\n2. Polymorphism: Performing a single action in different ways (e.g., sound() method behaving differently in Dog vs Cat).\n3. Encapsulation: Binding data and code together and hiding internal implementation (e.g. private variables accessed via getters/setters).\n4. Abstraction: Hiding complexity and showing only essential features (e.g., driving a car without knowing its detailed engine workings).','easy','technical',NULL,'approved','50','2026-12-20 22:18:29'),
('2','1',NULL,'Software Engineer','What is the difference between an Abstract Class and an Interface in Java/C++?','Key differences include:\n- Multiple Inheritance: A class can implement multiple interfaces, but can extend only one abstract class.\n- Variables: Abstract classes can have state variables, whereas interfaces can only have public static final constants.\n- Methods: Abstract classes can have fully implemented methods. In older versions of Java, interfaces could only have abstract methods, though default/static methods are allowed now.\n- Constructors: Abstract classes can have constructors, while interfaces cannot.','medium','technical',NULL,'approved','22','2026-12-20 22:18:29'),
('3','1',NULL,'Systems Engineer','Why do you want to join TCS, and where do you see yourself in 5 years?','A good answer highlights:\n- TCS\'s massive global footprint, learning opportunities via platform certifications, and stability.\n- Career path: Transitioning from an entry-level developer to a technical lead or project manager, specializing in high-demand technologies.','easy','hr',NULL,'approved','50','2026-12-20 22:18:29'),
('4','1',NULL,'Software Engineer','Write a program to reverse a string without using built-in methods.','PHP Example:\n```php\nfunction reverseString($str) {\n    $len = strlen($str);\n    $reversed = \"\";\n    for ($i = $len - 1; $i >= 0; $i--) {\n        $reversed .= $str[$i];\n    }\n    return $reversed;\n}\n```','easy','aptitude',NULL,'approved','19','2026-12-20 22:18:29'),
('5','6',NULL,'Software Engineer','Given an array of integers, find the length of the longest consecutive elements sequence.','Use a Hash Set to store all elements for O(1) lookups. Iterate through each element, check if it is the start of a sequence (i.e. num - 1 is not in the set). If so, count the consecutive elements (num + 1, num + 2, etc.) and update the maximum length. This achieves an O(n) time complexity.','hard','technical',NULL,'approved','46','2026-12-20 22:18:29'),
('6','6',NULL,'Site Reliability Engineer','How does HTTPS work? Detail the TLS handshake mechanism.','HTTPS is HTTP secured with TLS/SSL. Handshake steps:\n1. Client Hello: Sends cipher suites and random bytes.\n2. Server Hello: Returns certificate containing public key, chosen cipher suite, and server random bytes.\n3. Key Exchange: Client verifies certificate, generates Pre-Master Secret, encrypts it with server\'s public key, and sends it.\n4. Session Keys: Both derive Master Secret and symmetric session keys.\n5. Finished: Secure encrypted communication begins.','medium','technical',NULL,'approved','25','2026-12-20 22:18:29'),
('7','6',NULL,'Product Manager','Tell me about a time you took a significant product risk and failed. What did you learn?','Structure with STAR methodology (Situation, Task, Action, Result):\n- Highlight calculated risks based on signals.\n- Describe the failure objectively without placing blame.\n- Focus heavily on key learnings, data collection improvements, and how you applied those insights to later successes.','hard','behavioral',NULL,'approved','32','2026-12-20 22:18:29'),
('8','7',NULL,'Software Engineer','Explain how to reverse a Singly Linked List in-place.','Iterative approach:\n- Keep track of three pointers: `prev` (initialized to null), `curr` (initialized to head), and `next`.\n- Loop through the list. In each step: store `next = curr->next`, reverse link `curr->next = prev`, shift pointers `prev = curr`, `curr = next`.\n- Finally, return `prev` as the new head.\n- Time Complexity: O(n), Space Complexity: O(1).','medium','technical',NULL,'approved','49','2026-12-20 22:18:29'),
('9','7',NULL,'Software Engineer','What is a Deadlock in operating systems, and how can it be prevented?','A deadlock is a situation where two or more processes are blocked forever, waiting for resource locks held by each other. Four Coffman conditions must hold: Mutual Exclusion, Hold & Wait, No Preemption, Circular Wait. Prevention involves breaking any of these conditions (e.g., ordering lock acquisition to prevent Circular Wait).','medium','technical',NULL,'approved','38','2026-12-20 22:18:29'),
('10','8',NULL,'Software Engineer','Tell me about a time you had to make a quick decision without having all the required data.','This evaluates the \"Bias for Action\" leadership principle.\n- Discuss how you assessed the risks of waiting vs moving forward.\n- Explain the logic behind your decision and how you mitigated potential downsides.\n- Detail the outcome and how you gathered data post-decision to iterate.','medium','behavioral',NULL,'approved','47','2026-12-20 22:18:29'),
('11','8',NULL,'Support Engineer','Give an example of a situation where you went above and beyond for a customer.','Evaluates the \"Customer Obsession\" principle.\n- Detail a customer issue that had serious business consequences.\n- Explain how you took personal ownership, worked outside your role, and communicated clearly to resolve it.\n- Show how you fixed the root cause to prevent future issues.','easy','behavioral',NULL,'approved','24','2026-12-20 22:18:29');

-- ---------------------------------------------------------
-- Seed data for table `job_categories` (5 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `job_categories` (`id`,`name`,`slug`,`icon`,`parent_id`,`sort_order`,`is_active`,`created_at`) VALUES
('1','Software Engineering','software-engineering','fa-code',NULL,'1','1','2026-12-20 22:18:48'),
('2','Product & Design','product-design','fa-pencil-ruler',NULL,'2','1','2026-12-20 22:18:48'),
('3','Data Science & AI','data-science-ai','fa-brain',NULL,'3','1','2026-12-20 22:18:48'),
('4','DevOps & Cloud','devops-cloud','fa-cloud',NULL,'4','1','2026-12-20 22:18:48'),
('5','Sales & Marketing','sales-marketing','fa-bullhorn',NULL,'5','1','2026-12-20 22:18:48');

-- ---------------------------------------------------------
-- Seed data for table `llm_providers` (7 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `llm_providers` (`id`,`provider_key`,`name`,`logo_icon`,`model`,`default_model`,`available_models`,`api_key`,`api_endpoint`,`is_active`,`is_fallback`,`is_connected`,`latency_ms`,`total_requests`,`total_tokens`,`error_count`,`last_tested_at`,`last_error`,`settings_json`,`updated_at`) VALUES
('1','gemini','Google Gemini Cloud','fab fa-google','gemini-1.5-flash','gemini-1.5-flash','[\"gemini-2.0-flash\",\"gemini-1.5-flash\",\"gemini-1.5-pro\"]',NULL,'https://generativelanguage.googleapis.com/v1beta/models','1','0','0','0','0','0','0',NULL,NULL,NULL,'2026-12-20 22:18:48'),
('2','chatgpt','OpenAI ChatGPT','fas fa-robot','gpt-4o-mini','gpt-4o-mini','[\"gpt-4o\",\"gpt-4o-mini\",\"gpt-4-turbo\",\"gpt-3.5-turbo\"]',NULL,'https://api.openai.com/v1/chat/completions','0','1','0','0','0','0','0',NULL,NULL,NULL,'2026-12-20 22:18:48'),
('3','claude','Anthropic Claude','fas fa-feather-alt','claude-3-5-haiku-20241022','claude-3-5-haiku-20241022','[\"claude-3-5-sonnet-20241022\",\"claude-3-5-haiku-20241022\",\"claude-3-opus-20240229\"]',NULL,'https://api.anthropic.com/v1/messages','0','0','0','0','0','0','0',NULL,NULL,NULL,'2026-12-20 22:18:48'),
('4','deepseek','DeepSeek AI','fas fa-bolt','deepseek-chat','deepseek-chat','[\"deepseek-chat\",\"deepseek-reasoner\"]',NULL,'https://api.deepseek.com/chat/completions','0','0','0','0','0','0','0',NULL,NULL,NULL,'2026-12-20 22:18:48'),
('5','groq','Groq Cloud (Llama 3.3)','fas fa-microchip','llama-3.3-70b-versatile','llama-3.3-70b-versatile','[\"llama-3.3-70b-versatile\",\"llama-3.1-8b-instant\",\"mixtral-8x7b-32768\"]',NULL,'https://api.groq.com/openai/v1/chat/completions','0','0','0','0','0','0','0',NULL,NULL,NULL,'2026-12-20 22:18:48'),
('6','mistral','Mistral AI','fas fa-wind','mistral-small-latest','mistral-small-latest','[\"mistral-large-latest\",\"mistral-small-latest\",\"codestral-latest\"]',NULL,'https://api.mistral.ai/v1/chat/completions','0','0','0','0','0','0','0',NULL,NULL,NULL,'2026-12-20 22:18:48'),
('7','custom','Custom OpenAI-Compatible','fas fa-network-wired','default','default','[\"default\",\"llama3\",\"mistral\",\"qwen\"]',NULL,'http://localhost:11434/v1/chat/completions','0','0','0','0','0','0','0',NULL,NULL,NULL,'2026-12-20 22:18:48');

-- ---------------------------------------------------------
-- Seed data for table `menus` (79 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `menus` (`id`,`menu_group`,`label`,`link_path`,`icon_class`,`sort_order`,`is_active`,`visibility_scope`,`created_at`) VALUES
('1','public_header','Home','/','','1','1','all','2026-12-20 22:18:27'),
('2','public_header','Jobs','/jobs','','2','1','all','2026-12-20 22:18:27'),
('3','public_header','Companies','/companies','','3','1','all','2026-12-20 22:18:27'),
('4','public_header','Community','/communities','','4','1','all','2026-12-20 22:18:27'),
('5','public_header','Tools','/tools','','5','1','all','2026-12-20 22:18:27'),
('6','public_header','About Us','/about','','6','1','all','2026-12-20 22:18:27'),
('7','public_header','Contact','/contact','','7','1','all','2026-12-20 22:18:27'),
('8','public_footer_seekers','Browse Jobs','/jobs','','1','1','all','2026-12-20 22:18:27'),
('9','public_footer_seekers','🏛️ Govt / Sarkari Jobs','/govt-jobs','','2','1','all','2026-12-20 22:18:27'),
('10','public_footer_seekers','🎓 Internships','/internships','','3','1','all','2026-12-20 22:18:27'),
('11','public_footer_seekers','🏠 Remote Jobs','/jobs?work_type=remote','','4','1','all','2026-12-20 22:18:27'),
('12','public_footer_seekers','💰 Salary Insights','/salary-insights','','5','1','all','2026-12-20 22:18:27'),
('13','public_footer_seekers','🔔 Job Alerts','/seeker/job-alerts','','6','1','all','2026-12-20 22:18:27'),
('14','public_footer_seekers','Create Account','/register','','7','1','all','2026-12-20 22:18:27'),
('15','public_footer_seekers','Career Blogs','/blogs','','8','1','all','2026-12-20 22:18:27'),
('16','public_footer_employers','Post a Job','/recruiter/jobs/create','','1','1','all','2026-12-20 22:18:27'),
('17','public_footer_employers','Browse Companies','/companies','','2','1','all','2026-12-20 22:18:27'),
('18','public_footer_employers','Talent Search','/recruiter/talent-search','','3','1','all','2026-12-20 22:18:27'),
('19','public_footer_employers','Analytics','/recruiter/analytics','','4','1','all','2026-12-20 22:18:27'),
('20','public_footer_employers','Pricing','/recruiter/plans','','5','1','all','2026-12-20 22:18:27'),
('21','public_footer_company','About Us','/about','','1','1','all','2026-12-20 22:18:27'),
('22','public_footer_company','Contact','/contact','','2','1','all','2026-12-20 22:18:28'),
('23','public_footer_company','Blogs','/blogs','','3','1','all','2026-12-20 22:18:28'),
('24','public_footer_company','FAQs','/faqs','','4','1','all','2026-12-20 22:18:28'),
('26','seeker_dashboard','Dashboard','/seeker/dashboard','fas fa-th-large','2','1','all','2026-12-20 22:18:28'),
('27','seeker_dashboard','My Profile','/seeker/profile','fas fa-user','3','1','all','2026-12-20 22:18:28'),
('28','seeker_dashboard','Find Jobs','/jobs','fas fa-search','4','1','all','2026-12-20 22:18:28'),
('29','seeker_dashboard','Companies','/companies','fas fa-building','5','1','all','2026-12-20 22:18:28'),
('31','seeker_dashboard','AI Tools Suite','/seeker/ai-tools','fas fa-wand-magic-sparkles','8','1','all','2026-12-20 22:18:28'),
('32','seeker_dashboard','AI Resume Tailor','/seeker/ai-tailor-wizard','fas fa-magic','9','1','all','2026-12-20 22:18:28'),
('33','seeker_dashboard','ATS Resume Builder','/seeker/resume-builder','fas fa-file-invoice','10','1','all','2026-12-20 22:18:28'),
('34','seeker_dashboard','Skill Assessments','/seeker/assessments','fas fa-graduation-cap','11','1','all','2026-12-20 22:18:28'),
('36','seeker_dashboard','My Applications','/seeker/applications','fas fa-paper-plane','13','1','all','2026-12-20 22:18:28'),
('37','seeker_dashboard','Saved Jobs','/seeker/saved-jobs','fas fa-heart','15','1','all','2026-12-20 22:18:28'),
('38','seeker_dashboard','Job Alerts','/seeker/job-alerts','fas fa-bell','16','1','all','2026-12-20 22:18:28'),
('39','seeker_dashboard','Job Preferences & Alerts','/seeker/preferences','fas fa-sliders-h','18','1','all','2026-12-20 22:18:28'),
('40','seeker_dashboard','Messages','/messages','fas fa-comments','19','1','all','2026-12-20 22:18:28'),
('41','seeker_dashboard','Notifications','/notifications','fas fa-bell','20','1','all','2026-12-20 22:18:28'),
('43','seeker_dashboard','Settings','/seeker/settings','fas fa-cog','22','1','all','2026-12-20 22:18:28'),
('44','seeker_dashboard','Blocked Companies','/seeker/blocked-companies','fas fa-ban','23','1','all','2026-12-20 22:18:28'),
('46','recruiter_dashboard','Dashboard','/recruiter/dashboard','fas fa-th-large','2','1','all','2026-12-20 22:18:28'),
('47','recruiter_dashboard','Company Profile','/recruiter/company','fas fa-building','4','1','all','2026-12-20 22:18:28'),
('49','recruiter_dashboard','Post a Job','/recruiter/jobs/create','fas fa-plus-circle','7','1','all','2026-12-20 22:18:28'),
('50','recruiter_dashboard','Manage Jobs','/recruiter/jobs','fas fa-briefcase','8','1','all','2026-12-20 22:18:28'),
('52','recruiter_dashboard','Talent Search','/recruiter/talent-search','fas fa-users','10','1','all','2026-12-20 22:18:28'),
('53','recruiter_dashboard','Analytics','/recruiter/analytics','fas fa-chart-line','12','1','all','2026-12-20 22:18:28'),
('54','recruiter_dashboard','Messages','/messages','fas fa-comments','13','1','all','2026-12-20 22:18:28'),
('56','recruiter_dashboard','Upgrade Pricing Plans','/recruiter/plans','fas fa-credit-card','15','1','all','2026-12-20 22:18:28'),
('58','recruiter_dashboard','Notifications','/notifications','fas fa-bell','19','1','all','2026-12-20 22:18:28'),
('60','recruiter_dashboard','Settings','/recruiter/settings','fas fa-cog','20','1','all','2026-12-20 22:18:28'),
('61','public_tools','PDF Compressor','/tools/pdf-compress','fas fa-file-pdf','1','1','all','2026-12-20 22:18:28'),
('62','public_tools','Image Compressor','/tools/image-compress','fas fa-image','2','1','all','2026-12-20 22:18:28'),
('63','public_tools','Typing Speed Test','/tools/typing-test','fas fa-keyboard','3','1','all','2026-12-20 22:18:28'),
('64','public_tools','Age Calculator','/tools/age-calculator','fas fa-calculator','4','1','all','2026-12-20 22:18:28'),
('65','public_tools','ATS Resume Checker','/tools/resume-checker','fas fa-file-invoice','5','1','all','2026-12-20 22:18:28'),
('66','public_tools','LinkedIn Optimizer','/tools/linkedin-optimizer','fab fa-linkedin','6','1','all','2026-12-20 22:18:28'),
('67','public_tools','AI Mock Interview','/tools/mock-interview','fas fa-comments','7','1','all','2026-12-20 22:18:28'),
('68','recruiter_dashboard','Team & Seats','/recruiter/team','fas fa-users-cog','11','1','all','2026-12-20 22:18:29'),
('69','recruiter_dashboard','Refer & Earn','/recruiter/referrals','fas fa-gift','19','1','all','2026-12-20 22:18:29'),
('70','seeker_dashboard','Refer & Earn','/seeker/referrals','fas fa-gift','19','1','all','2026-12-20 22:18:29'),
('71','seeker_dashboard','Main','#section:Main','','1','1','all','2026-12-20 22:18:47'),
('76','seeker_dashboard','AI Career Suite','#section:AI Career Suite','','6','1','all','2026-12-20 22:18:47'),
('77','seeker_dashboard','Boost My Profile','/seeker/boost-profile','fas fa-bolt','7','1','all','2026-12-20 22:18:47'),
('82','seeker_dashboard','Activity & Pipeline','#section:Activity & Pipeline','','12','1','all','2026-12-20 22:18:47'),
('84','seeker_dashboard','My Interviews','/seeker/interviews','fas fa-video','14','1','all','2026-12-20 22:18:47'),
('87','seeker_dashboard','Profile Insights','/seeker/profile-views','fas fa-eye','17','1','all','2026-12-20 22:18:47'),
('91','seeker_dashboard','Account & Privacy','#section:Account & Privacy','','21','1','all','2026-12-20 22:18:47'),
('94','seeker_dashboard','My Fraud Reports','/seeker/fraud-reports','fas fa-shield-virus','24','1','all','2026-12-20 22:18:47'),
('95','recruiter_dashboard','Main','#section:Main','','1','1','all','2026-12-20 22:18:47'),
('98','recruiter_dashboard','KYC Verification','/recruiter/approval','fas fa-id-card','5','1','all','2026-12-20 22:18:47'),
('99','recruiter_dashboard','Jobs','#section:Jobs','','6','1','all','2026-12-20 22:18:47'),
('102','recruiter_dashboard','Talent & Pipeline','#section:Talent & Pipeline','','9','1','all','2026-12-20 22:18:47'),
('104','recruiter_dashboard','Interviews Hub','/recruiter/interviews','fas fa-video','11','1','all','2026-12-20 22:18:47'),
('107','recruiter_dashboard','Monetization','#section:Monetization','','14','1','all','2026-12-20 22:18:47'),
('109','recruiter_dashboard','Promote / Ads','/recruiter/ads','fas fa-bullhorn','16','1','all','2026-12-20 22:18:47'),
('110','recruiter_dashboard','Billing & Invoices','/recruiter/billing','fas fa-file-invoice-dollar','17','1','all','2026-12-20 22:18:47'),
('111','recruiter_dashboard','Activity & Account','#section:Activity & Account','','18','1','all','2026-12-20 22:18:47'),
('114','public_footer_seekers','Free Career Tools','/tools','fas fa-toolbox','9','1','all','2026-12-20 22:18:47'),
('115','recruiter_dashboard','My Profile','/recruiter/profile','fas fa-user-tie','3','1','all','2026-12-20 22:18:47');

-- ---------------------------------------------------------
-- Seed data for table `migration_history` (95 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `migration_history` (`id`,`migration`,`batch`,`executed_at`) VALUES
('1','migrate_phase1','1','2026-12-20 22:18:26'),
('2','migrate_phase2','1','2026-12-20 22:18:26'),
('3','migrate_phase4','1','2026-12-20 22:18:26'),
('4','add_notification_preferences','1','2026-12-20 22:18:26'),
('5','migrate_2026_11_29_audit_remediation','1','2026-12-20 22:18:26'),
('6','migrate_2026_11_29_batch4_cleanup','1','2026-12-20 22:18:26'),
('7','migrate_2026_11_29_seo_sync','1','2026-12-20 22:18:26'),
('8','migrate_add_job_benefits','1','2026-12-20 22:18:27'),
('9','migrate_add_missing_foreign_indexes','1','2026-12-20 22:18:27'),
('10','migrate_add_screening_foreign_keys','1','2026-12-20 22:18:27'),
('11','migrate_admin_login','1','2026-12-20 22:18:27'),
('12','migrate_admin_upgrades','1','2026-12-20 22:18:27'),
('13','migrate_assessments','1','2026-12-20 22:18:27'),
('14','migrate_ats','1','2026-12-20 22:18:27'),
('15','migrate_audit_optimizations','1','2026-12-20 22:18:27'),
('16','migrate_blogs_and_faqs','1','2026-12-20 22:18:27'),
('17','migrate_bulk_imports','1','2026-12-20 22:18:27'),
('18','migrate_chatbot_feedback','1','2026-12-20 22:18:27'),
('19','migrate_cms_categories','1','2026-12-20 22:18:27'),
('20','migrate_data_transfer_batches','1','2026-12-20 22:18:27'),
('21','migrate_dynamic_configs','1','2026-12-20 22:18:27'),
('22','migrate_dynamic_menus','1','2026-12-20 22:18:28'),
('23','migrate_email_automation','1','2026-12-20 22:18:28'),
('24','migrate_enterprise_features','1','2026-12-20 22:18:29'),
('25','migrate_fix_recruiter_columns','1','2026-12-20 22:18:29'),
('26','migrate_interview_data','1','2026-12-20 22:18:29'),
('27','migrate_interview_question_upvotes','1','2026-12-20 22:18:29'),
('28','migrate_moderation_logs','1','2026-12-20 22:18:29'),
('29','migrate_optimized_images','1','2026-12-20 22:18:29'),
('30','migrate_passwords_to_argon2_bcrypt','1','2026-12-20 22:18:29'),
('31','migrate_payment_hardening','1','2026-12-20 22:18:29'),
('32','migrate_performance_security','1','2026-12-20 22:18:30'),
('33','migrate_row_level_security','1','2026-12-20 22:18:30'),
('35','migrate_scrapers','1','2026-12-20 22:18:31'),
('36','migrate_seo_404_detection','1','2026-12-20 22:18:31'),
('37','migrate_seo_indexing_reports','1','2026-12-20 22:18:31'),
('38','migrate_seo_multi_search_engines','1','2026-12-20 22:18:31'),
('39','migrate_seo_phase1_core','1','2026-12-20 22:18:31'),
('40','migrate_seo_phase2_indexing','1','2026-12-20 22:18:31'),
('41','migrate_seo_phase3_audit','1','2026-12-20 22:18:31'),
('42','migrate_seo_phase4_performance','1','2026-12-20 22:18:31'),
('43','migrate_seo_phase5_advanced','1','2026-12-20 22:18:31'),
('44','migrate_seo_phase6_automation','1','2026-12-20 22:18:31'),
('45','migrate_seo_security','1','2026-12-20 22:18:31'),
('46','migrate_setup_locations','1','2026-12-20 22:18:44'),
('47','migrate_site_customization','1','2026-12-20 22:18:45'),
('48','migrate_skills','1','2026-12-20 22:18:45'),
('49','migrate_subscription_management','1','2026-12-20 22:18:45'),
('50','migrate_video_interviews','1','2026-12-20 22:18:45'),
('51','migrate_video_interviews_table','1','2026-12-20 22:18:45'),
('52','2026_08_13_001_hiring_lifecycle','1','2026-12-20 22:18:45'),
('53','2026_08_14_001_production_hardening','1','2026-12-20 22:18:45'),
('54','2026_09_08_001_core_schema_and_performance_indexes','1','2026-12-20 22:18:45'),
('56','2026_09_10_001_consolidate_fulltext_and_remove_legacy_locations','1','2026-12-20 22:18:45'),
('57','2026_09_11_001_add_integrity_foreign_keys','1','2026-12-20 22:18:45'),
('58','2026_09_11_002_add_payments_unique_transaction_id','1','2026-12-20 22:18:45'),
('59','2026_09_11_003_database_integrity_and_indexes','1','2026-12-20 22:18:46'),
('60','2026_09_11_004_performance_indexes','1','2026-12-20 22:18:46'),
('61','2026_09_11_005_data_integrity_and_foreign_keys','1','2026-12-20 22:18:46'),
('62','2026_09_11_006_schema_and_data_integrity_fixes','1','2026-12-20 22:18:46'),
('63','2026_09_12_007_performance_and_scalability_indexes','1','2026-12-20 22:18:46'),
('64','2026_09_12_008_performance_remaining_indexes','1','2026-12-20 22:18:46'),
('65','2026_09_12_009_add_banned_to_user_status','1','2026-12-20 22:18:46'),
('66','2026_09_13_010_add_impressions_count_to_ads','1','2026-12-20 22:18:46'),
('67','2026_09_14_001_flow_hardening_and_fraud_protection','1','2026-12-20 22:18:46'),
('68','2026_09_14_002_job_rejection_tracking','1','2026-12-20 22:18:46'),
('69','2026_09_14_003_self_service_ads_marketplace','1','2026-12-20 22:18:46'),
('70','2026_09_14_004_advertising_marketplace_complete','1','2026-12-20 22:18:47'),
('71','2026_09_14_005_ad_status_history','1','2026-12-20 22:18:47'),
('72','2026_09_14_006_navigation_map_sync','1','2026-12-20 22:18:47'),
('73','2026_09_14_007_recruiter_employer_management_system','1','2026-12-20 22:18:47'),
('74','2026_09_14_008_jobseeker_complete_profile_system','1','2026-12-20 22:18:47'),
('75','2026_09_16_001_performance_composite_indexes','1','2026-12-20 22:18:47'),
('76','2026_09_17_001_create_personal_access_tokens','1','2026-12-20 22:18:47'),
('77','2026_11_24_hostinger_database_optimization','1','2026-12-20 22:18:47'),
('78','2026_11_26_populate_rls_policies','1','2026-12-20 22:18:48'),
('79','2026_11_27_001_performance_speed_indexes','1','2026-12-20 22:18:48'),
('80','2026_11_27_002_relevant_seo_keywords_expansion','1','2026-12-20 22:18:48'),
('81','2026_11_27_003_add_microsoft_clarity_setting','1','2026-12-20 22:18:48'),
('82','2026_11_27_004_create_llm_providers_and_logs','1','2026-12-20 22:18:48'),
('83','2026_11_28_001_data_import_export_hardening','1','2026-12-20 22:18:48'),
('84','2026_11_28_002_reports_engine_indexes_and_downloads','1','2026-12-20 22:18:48'),
('85','2026_12_04_001_runtime_policies_and_sidebar_visibility','1','2026-12-20 22:18:48'),
('86','2026_12_06_001_add_contact_messages_indexes','1','2026-12-20 22:18:48'),
('87','2026_12_07_001_seed_default_categories_and_plans','1','2026-12-20 22:18:48'),
('88','2026_12_07_002_sync_missing_rls_policies','1','2026-12-20 22:18:48'),
('89','2026_12_07_003_encrypt_sensitive_kyc_and_2fa','1','2026-12-20 22:18:49'),
('90','2026_12_07_004_enhance_system_updates_table','1','2026-12-20 22:18:49'),
('91','2026_12_08_001_soft_deletes_and_pii_encryption','1','2026-12-20 22:18:49'),
('92','2026_12_08_002_jobs_speed_indexes','1','2026-12-20 22:18:49'),
('93','2026_12_15_001_data_exchange_expansion','1','2026-12-20 22:18:49'),
('94','2026_12_17_worst_case_resilience','1','2026-12-20 22:18:49'),
('95','2026_12_18_001_consolidate_jobs_and_queue_indexes','1','2026-12-20 22:18:49'),
('96','2026_12_20_001_ensure_core_runtime_tables','1','2026-12-20 22:18:49'),
('97','2026_12_20_002_financial_fk_restrict_and_soft_delete','1','2026-12-20 22:18:50');

-- ---------------------------------------------------------
-- Seed data for table `migrations` (95 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `migrations` (`id`,`migration`,`executed_at`,`batch`) VALUES
('1','migrate_phase1','2026-12-20 22:18:26','1'),
('2','migrate_phase2','2026-12-20 22:18:26','1'),
('3','migrate_phase4','2026-12-20 22:18:26','1'),
('4','add_notification_preferences','2026-12-20 22:18:26','1'),
('5','migrate_2026_11_29_audit_remediation','2026-12-20 22:18:26','1'),
('6','migrate_2026_11_29_batch4_cleanup','2026-12-20 22:18:26','1'),
('7','migrate_2026_11_29_seo_sync','2026-12-20 22:18:27','1'),
('8','migrate_add_job_benefits','2026-12-20 22:18:27','1'),
('9','migrate_add_missing_foreign_indexes','2026-12-20 22:18:27','1'),
('10','migrate_add_screening_foreign_keys','2026-12-20 22:18:27','1'),
('11','migrate_admin_login','2026-12-20 22:18:27','1'),
('12','migrate_admin_upgrades','2026-12-20 22:18:27','1'),
('13','migrate_assessments','2026-12-20 22:18:27','1'),
('14','migrate_ats','2026-12-20 22:18:27','1'),
('15','migrate_audit_optimizations','2026-12-20 22:18:27','1'),
('16','migrate_blogs_and_faqs','2026-12-20 22:18:27','1'),
('17','migrate_bulk_imports','2026-12-20 22:18:27','1'),
('18','migrate_chatbot_feedback','2026-12-20 22:18:27','1'),
('19','migrate_cms_categories','2026-12-20 22:18:27','1'),
('20','migrate_data_transfer_batches','2026-12-20 22:18:27','2'),
('22','migrate_dynamic_configs','2026-12-20 22:18:27','1'),
('23','migrate_dynamic_menus','2026-12-20 22:18:28','1'),
('24','migrate_email_automation','2026-12-20 22:18:28','1'),
('25','migrate_enterprise_features','2026-12-20 22:18:29','1'),
('26','migrate_fix_recruiter_columns','2026-12-20 22:18:29','1'),
('27','migrate_interview_data','2026-12-20 22:18:29','1'),
('28','migrate_interview_question_upvotes','2026-12-20 22:18:29','1'),
('29','migrate_moderation_logs','2026-12-20 22:18:29','1'),
('30','migrate_optimized_images','2026-12-20 22:18:29','1'),
('31','migrate_passwords_to_argon2_bcrypt','2026-12-20 22:18:29','1'),
('32','migrate_payment_hardening','2026-12-20 22:18:29','1'),
('33','migrate_performance_security','2026-12-20 22:18:30','1'),
('34','migrate_row_level_security','2026-12-20 22:18:30','1'),
('36','migrate_scrapers','2026-12-20 22:18:31','1'),
('37','migrate_seo_404_detection','2026-12-20 22:18:31','1'),
('38','migrate_seo_indexing_reports','2026-12-20 22:18:31','1'),
('39','migrate_seo_multi_search_engines','2026-12-20 22:18:31','1'),
('40','migrate_seo_phase1_core','2026-12-20 22:18:31','1'),
('41','migrate_seo_phase2_indexing','2026-12-20 22:18:31','1'),
('42','migrate_seo_phase3_audit','2026-12-20 22:18:31','1'),
('43','migrate_seo_phase4_performance','2026-12-20 22:18:31','1'),
('44','migrate_seo_phase5_advanced','2026-12-20 22:18:31','1'),
('45','migrate_seo_phase6_automation','2026-12-20 22:18:31','1'),
('46','migrate_seo_security','2026-12-20 22:18:31','1'),
('47','migrate_setup_locations','2026-12-20 22:18:44','1'),
('48','migrate_site_customization','2026-12-20 22:18:45','1'),
('49','migrate_skills','2026-12-20 22:18:45','1'),
('50','migrate_subscription_management','2026-12-20 22:18:45','1'),
('51','migrate_video_interviews','2026-12-20 22:18:45','1'),
('52','migrate_video_interviews_table','2026-12-20 22:18:45','1'),
('53','2026_08_13_001_hiring_lifecycle','2026-12-20 22:18:45','1'),
('54','2026_08_14_001_production_hardening','2026-12-20 22:18:45','1'),
('55','2026_09_08_001_core_schema_and_performance_indexes','2026-12-20 22:18:45','1'),
('56','2026_09_10_001_consolidate_fulltext_and_remove_legacy_locations','2026-12-20 22:18:45','1'),
('57','2026_09_11_001_add_integrity_foreign_keys','2026-12-20 22:18:45','1'),
('58','2026_09_11_002_add_payments_unique_transaction_id','2026-12-20 22:18:45','1'),
('59','2026_09_11_003_database_integrity_and_indexes','2026-12-20 22:18:46','1'),
('60','2026_09_11_004_performance_indexes','2026-12-20 22:18:46','1'),
('61','2026_09_11_005_data_integrity_and_foreign_keys','2026-12-20 22:18:46','1'),
('62','2026_09_11_006_schema_and_data_integrity_fixes','2026-12-20 22:18:46','1'),
('63','2026_09_12_007_performance_and_scalability_indexes','2026-12-20 22:18:46','1'),
('64','2026_09_12_008_performance_remaining_indexes','2026-12-20 22:18:46','1'),
('65','2026_09_12_009_add_banned_to_user_status','2026-12-20 22:18:46','1'),
('66','2026_09_13_010_add_impressions_count_to_ads','2026-12-20 22:18:46','1'),
('67','2026_09_14_001_flow_hardening_and_fraud_protection','2026-12-20 22:18:46','1'),
('68','2026_09_14_002_job_rejection_tracking','2026-12-20 22:18:46','1'),
('69','2026_09_14_003_self_service_ads_marketplace','2026-12-20 22:18:46','1'),
('70','2026_09_14_004_advertising_marketplace_complete','2026-12-20 22:18:47','1'),
('71','2026_09_14_005_ad_status_history','2026-12-20 22:18:47','1'),
('72','2026_09_14_006_navigation_map_sync','2026-12-20 22:18:47','1'),
('73','2026_09_14_007_recruiter_employer_management_system','2026-12-20 22:18:47','1'),
('74','2026_09_14_008_jobseeker_complete_profile_system','2026-12-20 22:18:47','1'),
('75','2026_09_16_001_performance_composite_indexes','2026-12-20 22:18:47','1'),
('76','2026_09_17_001_create_personal_access_tokens','2026-12-20 22:18:47','1'),
('77','2026_11_24_hostinger_database_optimization','2026-12-20 22:18:47','1'),
('78','2026_11_26_populate_rls_policies','2026-12-20 22:18:48','1'),
('79','2026_11_27_001_performance_speed_indexes','2026-12-20 22:18:48','1'),
('80','2026_11_27_002_relevant_seo_keywords_expansion','2026-12-20 22:18:48','1'),
('81','2026_11_27_003_add_microsoft_clarity_setting','2026-12-20 22:18:48','1'),
('82','2026_11_27_004_create_llm_providers_and_logs','2026-12-20 22:18:48','1'),
('83','2026_11_28_001_data_import_export_hardening','2026-12-20 22:18:48','3'),
('85','2026_11_28_002_reports_engine_indexes_and_downloads','2026-12-20 22:18:48','1'),
('86','2026_12_04_001_runtime_policies_and_sidebar_visibility','2026-12-20 22:18:48','1'),
('87','2026_12_06_001_add_contact_messages_indexes','2026-12-20 22:18:48','1'),
('88','2026_12_07_001_seed_default_categories_and_plans','2026-12-20 22:18:48','1'),
('89','2026_12_07_002_sync_missing_rls_policies','2026-12-20 22:18:48','1'),
('90','2026_12_07_003_encrypt_sensitive_kyc_and_2fa','2026-12-20 22:18:49','1'),
('91','2026_12_07_004_enhance_system_updates_table','2026-12-20 22:18:49','1'),
('92','2026_12_08_001_soft_deletes_and_pii_encryption','2026-12-20 22:18:49','1'),
('93','2026_12_08_002_jobs_speed_indexes','2026-12-20 22:18:49','1'),
('94','2026_12_15_001_data_exchange_expansion','2026-12-20 22:18:49','1'),
('95','2026_12_17_worst_case_resilience','2026-12-20 22:18:49','1'),
('96','2026_12_18_001_consolidate_jobs_and_queue_indexes','2026-12-20 22:18:49','1'),
('97','2026_12_20_001_ensure_core_runtime_tables','2026-12-20 22:18:49','1'),
('98','2026_12_20_002_financial_fk_restrict_and_soft_delete','2026-12-20 22:18:50','1');

-- ---------------------------------------------------------
-- Seed data for table `rls_policies` (125 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `rls_policies` (`table_name`,`rls_enabled`,`read_policy`,`write_policy`,`owner_column`,`tenant_column`,`public_read`,`access_roles`,`write_roles`,`enforcement_mode`,`created_at`,`updated_at`) VALUES
('activity_log','1','Admin only: System audit trail for security and regulatory compliance.','System helpers (logActivity) insert records on mutations.',NULL,NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('ad_analytics_daily','1','Advertiser views impressions/clicks for own ads (user_id = actor.id); Admin views all.','System tracker increments impressions/clicks daily.','user_id',NULL,'0','admin,recruiter','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('ad_blocked_dates','1','Advertisers check slot availability during checkout; Admin reads all.','Admin blocks calendar dates for exclusive campaigns.',NULL,NULL,'1','admin,recruiter,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('ad_bookings','1','Advertiser reads own booking orders (user_id = actor.id); Admin reads all.','Advertiser creates booking; Admin approves or requests changes.','user_id',NULL,'0','admin,recruiter','admin,recruiter','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('ad_packages','1','Advertisers and public browse ad placement tiers; Admin reads all.','Admin only: Configures advertising packages.',NULL,NULL,'1','admin,recruiter,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('ad_placements','1','Public and advertisers view ad slot definitions; Admin reads all.','Admin only: Configures ad slot positions.',NULL,NULL,'1','admin,recruiter,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('ad_status_history','1','Advertiser reviews campaign status audit trail; Admin reads all.','System logs campaign status transitions.',NULL,'ad_id','0','admin,recruiter','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('addon_packages','1','Recruiters and public browse available add-on packages; Admin reads all.','Admin only: Configures add-on packages.',NULL,NULL,'1','admin,recruiter,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('ads','1','Public reads active running ads; Advertiser reads own campaign ads; Admin reads all.','Advertiser creates/modifies own ads; Admin reviews, pauses, or rejects.','user_id',NULL,'1','admin,recruiter,jobseeker,guest','admin,recruiter','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('application_answers','1','Applicant reads own answers; Reviewing recruiter reads answers; Admin reads all.','Applicant submits answers upon job application.',NULL,'application_id','0','admin,recruiter,jobseeker','admin,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('application_status_history','1','Applicant reads own application timeline; Hiring recruiter reads candidate timeline; Admin reads all.','System inserts transition records during state changes.',NULL,'application_id','0','admin,recruiter,jobseeker','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('assessment_attempts','1','Candidate reads own assessment test scores (jobseeker_id = actor.id); Admin reads all.','Candidate initiates attempt; Server-side grader evaluates and locks final score.','jobseeker_id',NULL,'0','admin,jobseeker','admin,jobseeker,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('assessment_questions','1','Candidate reads questions only within active authorized attempt token; Admin reads all.','Admin only: Creates and maintains authoritative question bank.',NULL,NULL,'0','admin,jobseeker','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('automation_funnels','1','Admin only: Email sequence automations and onboarding funnels.','Admin only: Configures funnel trigger conditions.',NULL,NULL,'0','admin','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('blocked_companies','1','Candidate can view their own blocked companies list (seeker_id = actor.id).','Candidate can block or unblock companies for their own profile.','seeker_id',NULL,'0','admin,jobseeker','admin,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('blog_categories','1','Public reads blog topic categories; Admin reads all.','Admin only: Manages article taxonomy.',NULL,NULL,'1','admin,recruiter,jobseeker,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('blog_comments','1','Public can read approved comments (status = \"approved\"); Authors can read own comments; Admin reads all.','Authenticated users and verified guests can insert comments with bot check; Authors can delete own comments; Admin moderates.','user_id',NULL,'1','admin,recruiter,jobseeker,guest','admin,recruiter,jobseeker,guest','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('blogs','1','Public reads published career articles; Admin reads drafts and manages articles.','Admin only: Publishes, updates, or deletes blog articles.','author_id',NULL,'1','admin,recruiter,jobseeker,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('bulk_import_batches','1','Admin only: Tracks mass job import batch status.','Admin only: Submits and runs bulk imports.',NULL,NULL,'0','admin','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('bulk_import_urls','1','Admin only: URLs queued for bulk scraping and import.','Admin only: Inserts and moderates bulk URLs.',NULL,NULL,'0','admin','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('career_portals','1','Public can view active branded career pages; Company recruiters view own; Admin views all.','Company recruiters customize own portal; Admin moderates.',NULL,'company_id','1','admin,recruiter,jobseeker,guest','admin,recruiter','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('chatbot_feedback','1','Admin only: Reviews AI response ratings and user suggestions.','End user submits thumbs up/down and feedback comments.',NULL,NULL,'0','admin','admin,guest,jobseeker,recruiter','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('communities','1','Public and members read active communities; Admin reads all.','Admin creates/moderates communities.',NULL,NULL,'1','admin,recruiter,jobseeker,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('community_likes','1','Public reads like totals; User reads own likes; Admin reads all.','User likes or unlikes post/reply (user_id = actor.id).','user_id',NULL,'1','admin,recruiter,jobseeker','admin,recruiter,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('community_members','1','Members and public view community roster; Admin reads all.','User joins or leaves community (user_id = actor.id).','user_id','community_id','1','admin,recruiter,jobseeker,guest','admin,recruiter,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('community_posts','1','Public and community members read published posts; Admin reads all.','Author creates/edits own post (user_id = actor.id); Admin moderates/deletes.','user_id','community_id','1','admin,recruiter,jobseeker,guest','admin,recruiter,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('community_replies','1','Public and community members read post replies; Admin reads all.','Author creates/edits own reply (user_id = actor.id); Admin moderates/deletes.','user_id','post_id','1','admin,recruiter,jobseeker,guest','admin,recruiter,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('companies','1','Public can view verified company directory; Recruiter views own company; Admin views all.','Recruiter modifies own company profile; Admin moderates and verifies.','user_id','id','1','admin,recruiter,jobseeker,guest','admin,recruiter','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('company_reviews','1','Public can view approved reviews; Reviewer views own reviews; Admin views all.','Candidate can submit review (user_id = actor.id); Admin moderates/approves.','user_id','company_id','1','admin,recruiter,jobseeker,guest','admin,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('company_team_members','1','Company owner/members read seats in own company; Admin reads all.','Company owner/admin invites or updates seats within plan quota.','user_id','company_id','0','admin,recruiter','admin,recruiter','strict','2026-12-20 22:18:28','2026-12-20 22:18:28'),
('contact_messages','1','Admin only: Support team reviews incoming contact requests.','Public guest or authenticated user submits support ticket via contact form.',NULL,NULL,'0','admin','admin,guest,jobseeker,recruiter','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('conversations','1','Strictly limited to participants (seeker_id = actor.id OR recruiter_id = actor.id); Admin audit read.','Participants can archive or delete conversation from their own inbox.','seeker_id','recruiter_id','0','admin,recruiter,jobseeker','admin,recruiter,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('countries','1','Public reads countries reference data; Admin reads all.','Admin only: Manages country master list.',NULL,NULL,'1','admin,recruiter,jobseeker,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('coupons','1','Users validate active coupon codes at checkout; Admin reads all.','Admin only: Creates and modifies promotional discount coupons.',NULL,NULL,'1','admin,recruiter,jobseeker,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('credit_transactions','1','Owner reads own wallet ledger; Admin reads all.','Server-side transaction ledger appends immutable credit/debit entries.','user_id',NULL,'0','admin,jobseeker,recruiter','admin,system','strict','2026-12-20 22:18:28','2026-12-20 22:18:28'),
('credit_wallets','1','Owner reads own wallet balance; Admin reads all.','Server-side referral & checkout wallet engine credits/debits atomically.','user_id',NULL,'0','admin,jobseeker,recruiter','admin,system','strict','2026-12-20 22:18:28','2026-12-20 22:18:28'),
('data_import_batch_items','1','Admin only: Reads per-row bulk data import batch audit items.','Admin only: Records and reverts per-row bulk data import batch items.',NULL,NULL,'0','admin','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('data_import_batches','1','Admin only: Reads bulk data import batch history and validation summaries.','Admin only: Creates, executes, and reverts bulk data import batches.','created_by',NULL,'0','admin','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('data_import_schedules','1','Admin only: Reads scheduled Data Exchange import feeds and run status.','Admin configures scheduled import feeds; cron worker updates execution timestamps.','created_by',NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('districts','1','Public reads district administrative units; Admin reads all.','Admin only: Manages district master list.',NULL,NULL,'1','admin,recruiter,jobseeker,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('email_campaigns','1','Admin only: Email campaign marketing performance dashboard.','Admin only: Creates and executes scheduled outreach campaigns.',NULL,NULL,'0','admin','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('email_queue','1','Admin and queue recovery worker inspect pending emails.','System mailer pushes notifications to queue.',NULL,NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('email_suppressions','1','Admin only: Inspects bounced, complained, and manually suppressed email addresses.','System email webhook/cron and Admin record email delivery suppressions.',NULL,NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('email_templates','1','Admin only: Email layout definitions.','Admin only: Edits system transactional email templates.',NULL,NULL,'0','admin','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('faq_categories','1','Public reads support categories; Admin reads all.','Admin only: Manages FAQ taxonomy.',NULL,NULL,'1','admin,recruiter,jobseeker,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('faqs','1','Public reads active support FAQs; Admin reads all.','Admin only: Creates and modifies FAQ entries.',NULL,NULL,'1','admin,recruiter,jobseeker,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('fraud_reports','1','Reporter can read status of own report; Scoped Admin can read tenant reports; Super Admin reads all.','Authenticated user submits fraud report; Admin reviews and resolves.','reporter_user_id','reported_company_id','0','admin,jobseeker,recruiter','admin,jobseeker,recruiter','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('hiring_records','1','Hiring recruiter reads own records; Hired candidate reads own confirmation; Admin reads all.','Recruiter creates record upon hiring candidate; Admin moderates.','recruiter_id','company_id','0','admin,recruiter,jobseeker','admin,recruiter','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('idempotency_keys','1','System only: Validates unique request keys to prevent duplicate payments.','Payment controller logs transaction idempotency keys.',NULL,NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('interview_feedback','1','Recruiters and assigned panelists read evaluation feedback; Admin reads all; Hidden from candidate.','Interview panelist or recruiter submits evaluation feedback.','panelist_user_id',NULL,'0','admin,recruiter','admin,recruiter','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('interview_panelists','1','Panelist reads assigned interviews; Organizing recruiter reads company panelists; Admin reads all.','Organizing recruiter assigns or removes panelists.','user_id',NULL,'0','admin,recruiter','admin,recruiter','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('interview_question_upvotes','1','Public reads upvote counts; User reads own upvotes; Admin reads all.','Authenticated user upvotes or removes upvote (user_id = actor.id).','user_id',NULL,'1','admin,recruiter,jobseeker','admin,recruiter,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('interview_questions','1','Public reads community approved questions; Recruiter reads company questions; Admin reads all.','Recruiter adds questions for own company; Admin approves/moderates.',NULL,'company_id','1','admin,recruiter,jobseeker,guest','admin,recruiter','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('interview_room_participants','1','Participants in active room and organizing recruiter read participant list; Admin reads all.','System logs joining and leaving of video room.','user_id',NULL,'0','admin,recruiter,jobseeker','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('interview_schedules','1','Participants and organizing recruiter read schedule slots; Admin reads all.','Organizing recruiter creates/updates schedule slots.',NULL,'company_id','0','admin,recruiter,jobseeker','admin,recruiter','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('interviews','1','Candidate reads own scheduled interviews; Recruiter reads company interviews; Admin reads all.','Recruiter schedules/reschedules/cancels own interviews; Admin moderates.','candidate_id','company_id','0','admin,recruiter,jobseeker','admin,recruiter','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('job_alerts','1','Strictly isolated to row owner (user_id = actor.id); Admin read allowed.','Candidate can create, toggle, or delete own job alerts.','user_id',NULL,'0','admin,jobseeker','admin,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('job_applications','1','Candidate reads own applications; Recruiter reads applications for their own posted jobs; Admin reads all.','Candidate creates/withdraws own application; Recruiter updates status, rating, and notes; Admin moderates.','jobseeker_id','job_id','0','admin,recruiter,jobseeker','admin,recruiter,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('job_categories','1','Public reads job industry classifications; Admin reads all.','Admin only: Configures industry taxonomy.',NULL,NULL,'1','admin,recruiter,jobseeker,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('job_questions','1','Applicants and public read questions for that job; Recruiter reads own; Admin reads all.','Recruiter who posted the job manages screening questions; Admin moderates.',NULL,'job_id','1','admin,recruiter,jobseeker,guest','admin,recruiter','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('jobs','1','Public reads active published jobs; Recruiter reads own draft/active jobs; Admin reads all.','Recruiter can create, update, or close own jobs; Cross-recruiter tampering blocked; Admin moderates.','recruiter_id','company_id','1','admin,recruiter,jobseeker,guest','admin,recruiter','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('jobseeker_achievements','1','Candidate can read own achievements; Recruiter can read for active applicants; Admin can read all.','Candidate can create, edit, or delete own achievement records only.','user_id',NULL,'0','admin,recruiter,jobseeker','admin,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('jobseeker_certifications','1','Candidate can read own certifications; Recruiter can read for active applicants; Admin can read all.','Candidate can create, edit, or delete own certification records only.','user_id',NULL,'0','admin,recruiter,jobseeker','admin,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('jobseeker_education','1','Candidate can read own education; Recruiter can read for active applicants; Admin can read all.','Candidate can create, edit, or delete own education records only.','user_id',NULL,'0','admin,recruiter,jobseeker','admin,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('jobseeker_experience','1','Candidate can read own experience; Recruiter can read for active applicants; Admin can read all.','Candidate can create, edit, or delete own experience records only.','user_id',NULL,'0','admin,recruiter,jobseeker','admin,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('jobseeker_languages','1','Candidate can read own languages; Recruiter can read for active applicants; Admin can read all.','Candidate can create, edit, or delete own language records only.','user_id',NULL,'0','admin,recruiter,jobseeker','admin,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('jobseeker_preferred_categories','1','Candidate can read own category preferences; Admin can read all.','Candidate can update own category preferences.','user_id',NULL,'0','admin,jobseeker','admin,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('jobseeker_profiles','1','Candidate owns profile (user_id = actor.id); Recruiters can view if public/applied; Admin has full view.','Candidate can modify own profile (user_id = actor.id); Admin can moderate.','user_id',NULL,'0','admin,recruiter,jobseeker','admin,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('jobseeker_projects','1','Candidate can read own projects; Recruiter can read for active applicants; Admin can read all.','Candidate can create, edit, or delete own project records only.','user_id',NULL,'0','admin,recruiter,jobseeker','admin,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('jobseeker_skills','1','Candidate can read own skills; Recruiter can read for applicants; Admin can read all.','Candidate can add/remove skills; Assessment engine sets verified badge.','user_id',NULL,'0','admin,recruiter,jobseeker','admin,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('llm_logs','1','Admin only: Reviews AI/LLM request telemetry, token usage, and latency logs.','System AI router appends execution telemetry logs.','user_id',NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('llm_providers','1','Admin only: Reads configured LLM provider endpoints, models, and health status.','Super Admin only: Configures LLM providers, API keys, and fallback order.',NULL,NULL,'0','admin','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('login_attempts','1','Strictly restricted to Admin and automated security subsystem for brute-force analysis.','Security subsystem logs login attempts; Admin can clear lockouts.',NULL,NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('menus','1','Public reads navigation links; Admin reads all.','Admin only: Configures header and footer navigation menus.',NULL,NULL,'1','admin,recruiter,jobseeker,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('messages','1','Participants of parent conversation read messages; Admin audit read; Unauthorized third-parties blocked.','Authenticated sender (sender_id = actor.id) inserts message into conversation.','sender_id','conversation_id','0','admin,recruiter,jobseeker','admin,recruiter,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('migration_history','1','Admin only: Authoritative schema versioning ledger.','Migration runner records executed database migrations.',NULL,NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('migrations','1','Admin only: Legacy migration tracker.','Migration runner records completed migrations.',NULL,NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('moderation_logs','1','Admin only: Audit log of approvals, rejections, suspensions, and changes.','Admin controllers record moderation decisions.','uploader_user_id',NULL,'0','admin','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('notifications','1','Strictly isolated to recipient (user_id = actor.id); Admin audit read.','System/Admin dispatches notification; Recipient can mark read or clear.','user_id',NULL,'0','admin,recruiter,jobseeker','admin,recruiter,jobseeker,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('optimized_images','1','Admin and media scanner check WebP compression metadata.','Image optimizer records converted file hashes.',NULL,NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('otp_codes','1','System only: OTP hashes verified during authentication; strictly isolated by user_id/identifier.','System only: Created during registration, login 2FA, or password recovery.','user_id',NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('pages','1','Public reads published custom pages (terms, privacy, about); Admin reads all.','Admin only: Creates and edits custom CMS pages.',NULL,NULL,'1','admin,recruiter,jobseeker,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('password_resets','1','System only: Verified against cryptographically hashed token.','System only: Created on forgot password, consumed and deleted on reset.','user_id',NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('payments','1','Payer reads own transactions and invoices (user_id = actor.id); Admin reads all.','Payment gateway webhook records payments; Admin processes verified refunds.','user_id',NULL,'0','admin,recruiter','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('personal_access_tokens','1','Token owner can inspect active tokens (user_id = actor.id); Admin can inspect all.','Token owner can create/revoke own API tokens (user_id = actor.id).','user_id',NULL,'0','admin,recruiter,jobseeker','admin,recruiter,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('profile_views','1','Candidate views analytics on who viewed their profile; Admin can read all.','System inserts record when an authorized recruiter views candidate profile.','jobseeker_id',NULL,'0','admin,jobseeker','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('push_subscriptions','1','Owner manages own device push endpoints; Admin reads aggregates.','Authenticated device registers/unregisters own Web Push subscription.','user_id',NULL,'0','admin,jobseeker,recruiter','admin,jobseeker,recruiter,system','strict','2026-12-20 22:18:28','2026-12-20 22:18:28'),
('recruiter_profiles','1','Recruiter can view own profile and colleagues in same company_id; Admin can view all.','Recruiter can edit own profile; Admin can verify KYC/employer status.','user_id','company_id','0','admin,recruiter','admin,recruiter','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('redirects','1','Public router resolves 301/302 URL redirects; Admin manages all redirect rules.','Admin manages redirect rules; Router increments hit counters.',NULL,NULL,'1','admin,guest,jobseeker,recruiter','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('referrals','1','Referrer reads own referral invitations; Admin moderates all.','System records validated signups and reward status.','referrer_id',NULL,'0','admin,jobseeker,recruiter','admin,system','strict','2026-12-20 22:18:28','2026-12-20 22:18:28'),
('report_downloads','1','Owner (Recruiter) reads own report download audit entries; Admin reads all.','Recruiter and Admin export services record report download audit entries.','user_id',NULL,'0','admin,recruiter','admin,recruiter,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('resume_parse_jobs','1','Candidate can view own parse jobs (user_id = actor.id); Admin can view all.','System updates status; Candidate can initiate parse jobs.','user_id',NULL,'0','admin,jobseeker','admin,jobseeker,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('rls_policies','1','Admin & RLS Engine read table access policy definitions.','Super Admin & RLS Engine register and update security policies.',NULL,NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('saved_jobs','1','Strictly isolated to row owner (user_id = actor.id); Admin read allowed.','Candidate can save or unsave jobs for own account only.','user_id',NULL,'0','admin,jobseeker','admin,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('screening_answers','1','Applicant reads own answers; Reviewing recruiter reads answers; Admin reads all.','Applicant submits answers during application flow.',NULL,'application_id','0','admin,recruiter,jobseeker','admin,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('screening_questions','1','Company recruiters read own question library; Admin reads all.','Company recruiters create/update questions in own library.',NULL,'company_id','0','admin,recruiter','admin,recruiter','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('seo_404_logs','1','Admin only: Reviews detected 404 dead links and 301 redirection rules.','Router logs 404 events; Admin configures 301 redirects.',NULL,NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('seo_audit_issues','1','Admin only: SEO health audit findings.','SEO audit engine records issues; Admin marks resolved.',NULL,NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('seo_audit_runs','1','Admin only: SEO audit batch logs.','Audit daemon records batch runs.',NULL,NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('seo_automation_jobs','1','Admin only: Background SEO automation jobs.','System cron schedules and updates job status.',NULL,NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('seo_bot_visits','1','Admin only: Inspects search engine and AI crawler bot visit telemetry.','System tracker logs search engine and AI crawler bot hits.',NULL,NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('seo_competitors','1','Admin only: Competitor search performance monitoring.','Admin only: Adds or removes competitor domains.',NULL,NULL,'0','admin','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('seo_indexing_logs','1','Admin only: Search engine ping and IndexNow delivery logs.','SeoService logs responses from Google, Bing, Yandex, IndexNow.',NULL,NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('seo_indexing_queue','1','Admin and index dispatcher inspect pending URLs.','System inserts newly published job/blog URLs.',NULL,NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('seo_integrations','1','Admin only: Google Search Console and Bing Webmaster API credentials.','Admin only: Stores OAuth credentials and IndexNow keys.',NULL,NULL,'0','admin','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('seo_keywords','1','Admin only: Targeted search ranking keywords.','Admin only: Manages keyword list.',NULL,NULL,'0','admin','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('seo_local_business','1','Public reads local business schema markup; Admin reads all.','Admin only: Configures local business NAP (Name, Address, Phone).',NULL,NULL,'1','admin,guest,jobseeker,recruiter','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('seo_notifications','1','Admin only: SEO ranking drop alerts and crawl anomaly notifications.','SEO audit daemon generates alerts.',NULL,NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('seo_page_metadata','1','Public reads meta titles, descriptions, and OpenGraph tags; Admin reads all.','Admin only: Customizes per-route SEO tags.',NULL,NULL,'1','admin,guest,jobseeker,recruiter','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('seo_performance_reports','1','Admin only: Search engine impression and click-through reports.','System fetches and persists Google Search Console metrics.',NULL,NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('seo_schema_settings','1','Public reads structured data (JSON-LD) configuration; Admin reads all.','Admin only: Configures Schema.org JobPosting, Organization, and FAQPage.',NULL,NULL,'1','admin,guest,jobseeker,recruiter','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('site_settings','1','Public reads safe settings (site_name, currency); Admin reads and manages all.','Super Admin only: Modifies system configuration parameters.',NULL,NULL,'1','admin,recruiter,jobseeker,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('skill_assessments','1','Public and jobseekers browse active skill tests; Admin reads all.','Admin only: Configures assessment categories, time limits, and passing thresholds.',NULL,NULL,'1','admin,jobseeker,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('states','1','Public reads state/province reference data; Admin reads all.','Admin only: Manages state master list.',NULL,NULL,'1','admin,recruiter,jobseeker,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('subscription_plans','1','Public reads active pricing tiers; Admin reads all.','Admin only: Manages subscription plan packages and pricing.',NULL,NULL,'1','admin,recruiter,jobseeker,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('system_updates','1','Admin only: System maintenance announcements and update notices.','Super Admin only: Posts system updates.',NULL,NULL,'0','admin','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('talukas','1','Public reads taluka/subdistrict reference data; Admin reads all.','Admin only: Manages taluka master list.',NULL,NULL,'1','admin,recruiter,jobseeker,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('translations','1','Public reads localization strings; Admin reads all.','Admin only: Manages multi-language translation dictionaries.',NULL,NULL,'1','admin,recruiter,jobseeker,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('user_resumes','1','Candidate can view own resumes; Recruiter can view submitted resumes; Admin can view all.','Candidate can upload/delete own resumes; unauthorized deletion blocked.','user_id',NULL,'0','admin,recruiter,jobseeker','admin,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('user_subscriptions','1','Subscriber reads own active plan (user_id = actor.id); Admin reads all.','Payment gateway activates/cancels plans; Admin manages quotas.','user_id','company_id','0','admin,recruiter','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('users','1','Users can read their own account record (id = actor.id); Super Admin can read all users; Scoped Admin can read users within assigned tenant/region.','Users can mutate own profile/password (id = actor.id); Admin can suspend, activate, or update roles.','id',NULL,'0','admin,recruiter,jobseeker','admin,recruiter,jobseeker','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('utm_conversions','1','Admin only: Marketing attribution metrics.','System logs UTM campaign conversions.',NULL,NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('video_interviews','1','Invited applicant and organizing recruiter read video interview session; Admin reads all.','Organizing recruiter creates and updates session state; Admin moderates.','applicant_id','recruiter_id','0','admin,recruiter,jobseeker','admin,recruiter','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('villages','1','Public reads village and PIN code mappings; Admin reads all.','Admin only: Manages village data.',NULL,NULL,'1','admin,recruiter,jobseeker,guest','admin','strict','2026-12-20 22:18:30','2026-12-20 22:18:30'),
('webhook_events','1','Admin only: Payment gateway webhook delivery payloads.','Webhook controller logs incoming verified HMAC payloads.',NULL,NULL,'0','admin','admin,system','strict','2026-12-20 22:18:30','2026-12-20 22:18:30');

-- ---------------------------------------------------------
-- Seed data for table `seo_automation_jobs` (5 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `seo_automation_jobs` (`id`,`job_key`,`job_name`,`frequency`,`last_run_at`,`status`,`result_summary`,`next_due_at`,`created_at`,`updated_at`) VALUES
('1','sitemap_sync','Automated XML Sitemap Sync & Validation','daily',NULL,'idle','Initialized and awaiting next schedule trigger.','2026-12-20 22:18:31','2026-12-20 22:18:31','2026-12-20 22:18:31'),
('2','indexing_dispatcher','Search Engine Indexing Queue Batch Dispatcher','hourly',NULL,'idle','Initialized and awaiting next schedule trigger.','2026-12-20 22:18:31','2026-12-20 22:18:31','2026-12-20 22:18:31'),
('3','broken_link_monitor','404 Spike & Broken Link Anomaly Detector','hourly',NULL,'idle','Initialized and awaiting next schedule trigger.','2026-12-20 22:18:31','2026-12-20 22:18:31','2026-12-20 22:18:31'),
('4','technical_audit_crawl','Weekly Technical SEO Health Audit & Crawler','weekly',NULL,'idle','Initialized and awaiting next schedule trigger.','2026-12-20 22:18:31','2026-12-20 22:18:31','2026-12-20 22:18:31'),
('5','core_web_vitals_check','Core Web Vitals & Server Latency Profiler','daily',NULL,'idle','Initialized and awaiting next schedule trigger.','2026-12-20 22:18:31','2026-12-20 22:18:31','2026-12-20 22:18:31');

-- ---------------------------------------------------------
-- Seed data for table `seo_competitors` (2 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `seo_competitors` (`id`,`domain_name`,`competitor_name`,`strengths`,`content_gaps`,`target_keywords`,`created_at`) VALUES
('1','naukri.com','Naukri.com','Massive corporate database, high brand awareness in India','Cluttered search UI, lack of transparent salary bands','jobs in bangalore, developer jobs, sales jobs','2026-12-20 22:18:31'),
('2','foundit.in','FoundIt India','Mid-tier recruitment presence, email alerts','Slow mobile TTFB, aggressive sponsored job ads','tech careers, remote jobs india','2026-12-20 22:18:31');

-- ---------------------------------------------------------
-- Seed data for table `seo_integrations` (21 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `seo_integrations` (`id`,`provider`,`is_connected`,`credentials_json`,`auth_token`,`refresh_token`,`expires_at`,`last_synced_at`,`last_error`,`updated_at`) VALUES
('1','google','0','{\"name\":\"Google Search Console\",\"type\":\"direct_api\",\"sitemap_submitted\":false,\"last_submission\":null,\"verification_tag\":\"\",\"api_key\":\"\"}',NULL,NULL,NULL,NULL,NULL,'2026-12-20 22:18:31'),
('2','bing','0','{\"name\":\"Microsoft Bing Webmaster\",\"type\":\"direct_api\",\"sitemap_submitted\":false,\"last_submission\":null,\"verification_tag\":\"\",\"api_key\":\"\"}',NULL,NULL,NULL,NULL,NULL,'2026-12-20 22:18:31'),
('3','yahoo','0','{\"name\":\"Yahoo Search (Powered by Bing)\",\"type\":\"partner_index\",\"sitemap_submitted\":false,\"last_submission\":null,\"verification_tag\":\"\",\"api_key\":\"\"}',NULL,NULL,NULL,NULL,NULL,'2026-12-20 22:18:31'),
('4','duckduckgo','0','{\"name\":\"DuckDuckGo (Bing + DDGBot)\",\"type\":\"partner_index\",\"sitemap_submitted\":false,\"last_submission\":null,\"verification_tag\":\"\",\"api_key\":\"\"}',NULL,NULL,NULL,NULL,NULL,'2026-12-20 22:18:31'),
('5','brave','0','{\"name\":\"Brave Search\",\"type\":\"independent_index\",\"sitemap_submitted\":false,\"last_submission\":null,\"verification_tag\":\"\",\"api_key\":\"\"}',NULL,NULL,NULL,NULL,NULL,'2026-12-20 22:18:31'),
('6','yandex','0','{\"name\":\"Yandex Webmaster\",\"type\":\"indexnow_api\",\"sitemap_submitted\":false,\"last_submission\":null,\"verification_tag\":\"\",\"api_key\":\"\"}',NULL,NULL,NULL,NULL,NULL,'2026-12-20 22:18:31'),
('7','baidu','0','{\"name\":\"Baidu Ziyuan Search\",\"type\":\"token_api\",\"sitemap_submitted\":false,\"last_submission\":null,\"verification_tag\":\"\",\"api_key\":\"\"}',NULL,NULL,NULL,NULL,NULL,'2026-12-20 22:18:31'),
('8','naver','0','{\"name\":\"Naver Search Advisor\",\"type\":\"indexnow_api\",\"sitemap_submitted\":false,\"last_submission\":null,\"verification_tag\":\"\",\"api_key\":\"\"}',NULL,NULL,NULL,NULL,NULL,'2026-12-20 22:18:31'),
('9','ecosia','0','{\"name\":\"Ecosia (Powered by Bing)\",\"type\":\"partner_index\",\"sitemap_submitted\":false,\"last_submission\":null,\"verification_tag\":\"\",\"api_key\":\"\"}',NULL,NULL,NULL,NULL,NULL,'2026-12-20 22:18:31'),
('10','qwant','0','{\"name\":\"Qwant (Bing + Qwantify)\",\"type\":\"partner_index\",\"sitemap_submitted\":false,\"last_submission\":null,\"verification_tag\":\"\",\"api_key\":\"\"}',NULL,NULL,NULL,NULL,NULL,'2026-12-20 22:18:31'),
('11','aol','0','{\"name\":\"AOL Search (Powered by Bing)\",\"type\":\"partner_index\",\"sitemap_submitted\":false,\"last_submission\":null,\"verification_tag\":\"\",\"api_key\":\"\"}',NULL,NULL,NULL,NULL,NULL,'2026-12-20 22:18:31'),
('12','startpage','0','{\"name\":\"Startpage (Google Index Proxy)\",\"type\":\"partner_index\",\"sitemap_submitted\":false,\"last_submission\":null,\"verification_tag\":\"\",\"api_key\":\"\"}',NULL,NULL,NULL,NULL,NULL,'2026-12-20 22:18:31'),
('13','perplexity','0','{\"name\":\"Perplexity AI Search\",\"type\":\"ai_crawler\",\"sitemap_submitted\":false,\"last_submission\":null,\"verification_tag\":\"\",\"api_key\":\"\"}',NULL,NULL,NULL,NULL,NULL,'2026-12-20 22:18:31'),
('14','chatgpt_search','0','{\"name\":\"ChatGPT Search (OpenAI)\",\"type\":\"ai_crawler\",\"sitemap_submitted\":false,\"last_submission\":null,\"verification_tag\":\"\",\"api_key\":\"\"}',NULL,NULL,NULL,NULL,NULL,'2026-12-20 22:18:31'),
('15','microsoft_copilot','0','{\"name\":\"Microsoft Copilot\",\"type\":\"ai_crawler\",\"sitemap_submitted\":false,\"last_submission\":null,\"verification_tag\":\"\",\"api_key\":\"\"}',NULL,NULL,NULL,NULL,NULL,'2026-12-20 22:18:31'),
('16','google_gemini','0','{\"name\":\"Google Gemini Search\",\"type\":\"ai_crawler\",\"sitemap_submitted\":false,\"last_submission\":null,\"verification_tag\":\"\",\"api_key\":\"\"}',NULL,NULL,NULL,NULL,NULL,'2026-12-20 22:18:31'),
('17','google_search_console','0','{\"label\":\"Google Search Console API\",\"api_key\":\"\",\"site_url\":\"https:\\/\\/yourdomain.com\\/\"}',NULL,NULL,NULL,NULL,NULL,'2026-12-20 22:18:31'),
('18','bing_webmaster','0','{\"label\":\"Bing Webmaster Tools API\",\"api_key\":\"\",\"site_url\":\"https:\\/\\/yourdomain.com\\/\"}',NULL,NULL,NULL,NULL,NULL,'2026-12-20 22:18:31'),
('19','google_pagespeed','0','{\"label\":\"Google PageSpeed Insights API\",\"api_key\":\"\",\"site_url\":\"https:\\/\\/yourdomain.com\\/\"}',NULL,NULL,NULL,NULL,NULL,'2026-12-20 22:18:31'),
('20','google_analytics','0','{\"label\":\"Google Analytics 4 Data API\",\"api_key\":\"\",\"site_url\":\"https:\\/\\/yourdomain.com\\/\"}',NULL,NULL,NULL,NULL,NULL,'2026-12-20 22:18:31'),
('21','microsoft_clarity','0','{\"api_key\":\"\",\"site_url\":\"\",\"verification_tag\":\"\"}',NULL,NULL,NULL,NULL,NULL,'2026-12-20 22:18:48');

-- ---------------------------------------------------------
-- Seed data for table `seo_keywords` (5 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `seo_keywords` (`id`,`keyword`,`group_name`,`search_intent`,`target_page_url`,`monthly_volume`,`difficulty`,`cpc`,`current_rank`,`created_at`,`updated_at`) VALUES
('1','jobs in bangalore','Location Hubs','Commercial','/jobs','27100','45','0.00','Awaiting SERP Update','2026-12-20 22:18:31','2026-12-20 22:18:31'),
('2','remote developer jobs','Tech Careers','Transactional','/jobs','18100','52','0.00','Awaiting SERP Update','2026-12-20 22:18:31','2026-12-20 22:18:31'),
('3','government jobs in india','Govt Sector','Informational','/govt-jobs','33000','38','0.00','Awaiting SERP Update','2026-12-20 22:18:31','2026-12-20 22:18:31'),
('4','top hiring tech companies','Employers','Commercial','/companies','9900','35','0.00','Awaiting SERP Update','2026-12-20 22:18:31','2026-12-20 22:18:31'),
('5','ats resume optimization tips','Career Guides','Informational','/blogs','6600','28','0.00','Awaiting SERP Update','2026-12-20 22:18:31','2026-12-20 22:18:31');

-- ---------------------------------------------------------
-- Seed data for table `seo_local_business` (1 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `seo_local_business` (`id`,`business_name`,`address_street`,`city`,`state`,`postal_code`,`country`,`phone`,`email`,`opening_hours`,`updated_at`) VALUES
('1','NexHire Talent Corp','Tech Park Road, Whitefield','Bengaluru','Karnataka','560066','IN','','','Mo-Fr 09:00-18:00','2026-12-20 22:18:51');

-- ---------------------------------------------------------
-- Seed data for table `seo_notifications` (1 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `seo_notifications` (`id`,`alert_type`,`title`,`message`,`severity`,`is_read`,`created_at`) VALUES
('1','system_init','SEO Management System Operational','All 6 phases of the SEO Suite are active. Automated cron monitoring and anomaly detectors have been configured.','info','0','2026-12-20 22:18:31');

-- ---------------------------------------------------------
-- Seed data for table `seo_page_metadata` (23 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `seo_page_metadata` (`id`,`page_url`,`page_title`,`page_type`,`seo_title`,`meta_description`,`focus_keyword`,`secondary_keywords`,`canonical_url`,`meta_robots`,`og_title`,`og_description`,`og_image`,`twitter_card`,`twitter_title`,`twitter_description`,`twitter_image`,`custom_schema_json`,`seo_score`,`seo_checks_json`,`is_indexed`,`last_crawled_at`,`last_analyzed_at`,`created_at`,`updated_at`) VALUES
('1','/','NexHire - AI-Powered Job Search & Tech Recruitment Portal','static','Home - NexHire Placement Hub','Find verified jobs, internships, government employment, and hiring companies across India.','jobs in India','IT jobs, software developer jobs, tech recruitment, remote jobs, freshers hiring 2026, find jobs online, career portal, top tech employers, resume ATS matcher',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'85',NULL,'0',NULL,NULL,'2026-12-20 22:18:31','2026-12-20 22:18:48'),
('2','/jobs','Browse Jobs & Career Vacancies | NexHire','job_listing','Browse Jobs & Career Vacancies','Search thousands of verified active job listings from top employers and startups.','job search India','IT jobs, software engineer jobs, full stack developer jobs, remote jobs, urgent hiring, work from home jobs, startup careers, tech job vacancies, tech hiring 2026',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'85',NULL,'0',NULL,NULL,'2026-12-20 22:18:31','2026-12-20 22:18:48'),
('3','/companies','Top Hiring Companies Directory & Reviews | NexHire','company_directory','Top Hiring Companies Directory','Explore profiles, reviews, benefits, and current openings of top corporate employers.','hiring companies India','top IT companies, tech MNCs hiring, corporate directory, company reviews, startup jobs, unicorn companies, salary benchmarks, employer ratings',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'85',NULL,'0',NULL,NULL,'2026-12-20 22:18:31','2026-12-20 22:18:48'),
('4','/salary-insights','Tech & Corporate Salary Insights 2026 | NexHire','static','Tech & Corporate Salary Insights','Benchmark industry salaries, compensation trends, and pay scales across key roles.','salary insights India','software engineer salary 2026, tech compensation benchmark, IT pay scale, developer salaries, CTC breakdown, salary calculator, pay scale survey',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'85',NULL,'0',NULL,NULL,'2026-12-20 22:18:31','2026-12-20 22:18:48'),
('5','/govt-jobs','Government & PSU Jobs Portal - Sarkari Naukri | NexHire','static','Government & PSU Jobs Portal','Latest public sector, civil service, and PSU job opportunities with application guidelines.','government jobs','sarkari naukri 2026, PSU recruitment, central govt jobs, state govt vacancies, railway jobs, SSC recruitment, public sector careers, banking exams',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'85',NULL,'0',NULL,NULL,'2026-12-20 22:18:31','2026-12-20 22:18:48'),
('6','/internships','Internships & Fresher Careers | NexHire','static','Internships & Fresher Careers','Kickstart your career with paid internships, summer training, and fresher opportunities.','internships for freshers','summer internships 2026, paid tech internships, software engineer intern, college student internships, virtual internships, fresher IT jobs, campus placements',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'85',NULL,'0',NULL,NULL,'2026-12-20 22:18:31','2026-12-20 22:18:48'),
('7','/blogs','Career Advice, Resume Tips & Tech Job Trends | NexHire Blog','blog_feed','Career Advice, Resumes & AI Insights','Actionable career guides, interview preparation strategies, and resume optimization tips.','career advice','resume tips, interview preparation, tech salary trends, job search strategy, ATS optimization, LinkedIn profile tips, coding career path',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'85',NULL,'0',NULL,NULL,'2026-12-20 22:18:31','2026-12-20 22:18:48'),
('8','/about','About Us - Mission, Vision & Team | NexHire','static','About NexHire Platform','Learn about the NexHire vision, leadership team, and mission to empower talent and employers.','about NexHire','NexHire company profile, hiring platform mission, AI job portal team, recruitment technology, career placement solutions',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'85',NULL,'0',NULL,NULL,'2026-12-20 22:18:31','2026-12-20 22:18:48'),
('9','/contact','Contact Us & Recruiter Support Helpdesk | NexHire','static','Contact & Support Helpdesk','Get in touch with the NexHire customer support and technical assistance team.','contact NexHire','recruiter support, candidate helpdesk, customer service job portal, employer assistance, NexHire contact email',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'85',NULL,'0',NULL,NULL,'2026-12-20 22:18:31','2026-12-20 22:18:48'),
('10','/faqs','Frequently Asked Questions (FAQ) | NexHire','static','Frequently Asked Questions (FAQ)','Answers to common questions for job seekers, recruiters, and platform subscribers.','job portal FAQ','NexHire candidate guide, employer FAQ, job application help, resume upload FAQ, account troubleshooting',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'85',NULL,'0',NULL,NULL,'2026-12-20 22:18:31','2026-12-20 22:18:48'),
('11','/privacy-policy','Privacy Policy & Data Protection | NexHire','static','Privacy Policy','Understand how NexHire collects, stores, protects, and manages your personal information.','privacy policy','data protection, candidate confidentiality, recruiter privacy, GDPR compliance, secure resume storage',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'85',NULL,'0',NULL,NULL,'2026-12-20 22:18:31','2026-12-20 22:18:48'),
('12','/terms-of-service','Terms of Service & User Agreement | NexHire','static','Terms of Service','Review the official terms, acceptable use policies, and legal guidelines of NexHire.','terms of service','terms and conditions, user agreement, employer terms, candidate terms, portal usage policy',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'85',NULL,'0',NULL,NULL,'2026-12-20 22:18:31','2026-12-20 22:18:48'),
('16','/pricing','Recruiter Pricing & Job Posting Plans | NexHire','static',NULL,NULL,'recruiter pricing plans','post a job, employer hiring packages, talent recruitment pricing, applicant tracking pricing, hire developers, bulk resume search, recruitment subscription',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'0',NULL,'0',NULL,NULL,'2026-12-20 22:18:48','2026-12-20 22:18:48'),
('20','/interview-questions','Top Technical & HR Interview Questions with Answers | NexHire','static',NULL,NULL,'technical interview questions','coding interview questions, HR interview questions, DSA questions, system design interview, frontend interview questions, Java interview questions, Python interview',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'0',NULL,'0',NULL,NULL,'2026-12-20 22:18:48','2026-12-20 22:18:48'),
('22','/communities','Tech & Career Communities | NexHire','static',NULL,NULL,'career communities','developer community, professional networking, tech job discussions, peer mentorship, career advice forums, IT networking group',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'0',NULL,'0',NULL,NULL,'2026-12-20 22:18:48','2026-12-20 22:18:48'),
('23','/tools','Free AI Career & Document Tools | NexHire','static',NULL,NULL,'free career tools','resume builder, ATS resume checker, PDF compressor, image compressor, typing test, age calculator, LinkedIn profile optimizer, AI mock interview',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'0',NULL,'0',NULL,NULL,'2026-12-20 22:18:48','2026-12-20 22:18:48'),
('24','/tools/pdf-compress','Free PDF Compressor Online | NexHire','tool',NULL,NULL,'pdf compressor online','compress PDF for resume, reduce PDF size, free document compressor, PDF optimizer, resume file size reducer, fast PDF compression',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'0',NULL,'0',NULL,NULL,'2026-12-20 22:18:48','2026-12-20 22:18:48'),
('25','/tools/image-compress','Free Image Compressor Online | NexHire','tool',NULL,NULL,'image compressor online','compress image for resume, reduce JPG PNG size, free photo compressor, profile picture optimizer, lossless image compression',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'0',NULL,'0',NULL,NULL,'2026-12-20 22:18:48','2026-12-20 22:18:48'),
('26','/tools/typing-test','Free Typing Speed Test - WPM & Accuracy | NexHire','tool',NULL,NULL,'typing speed test','WPM test online, typing accuracy test, speed typing practice, job typing test, free typing certificate, data entry typing test',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'0',NULL,'0',NULL,NULL,'2026-12-20 22:18:48','2026-12-20 22:18:48'),
('27','/tools/age-calculator','Free Online Age Calculator for Job Eligibility | NexHire','tool',NULL,NULL,'online age calculator','calculate age for exam, job age eligibility calculator, DOB calculator, exact age in years months days, government exam age limit',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'0',NULL,'0',NULL,NULL,'2026-12-20 22:18:48','2026-12-20 22:18:48'),
('28','/tools/resume-checker','Free AI Resume Checker & ATS Score Scanner | NexHire','tool',NULL,NULL,'ATS resume checker','free resume scanner, ATS resume score, resume keywords optimizer, CV critique AI, resume review tool, ATS compatibility check',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'0',NULL,'0',NULL,NULL,'2026-12-20 22:18:48','2026-12-20 22:18:48'),
('29','/tools/linkedin-optimizer','Free LinkedIn Profile Optimizer & Headline Generator | NexHire','tool',NULL,NULL,'LinkedIn profile optimizer','LinkedIn headline generator, optimize LinkedIn summary, LinkedIn SEO keywords, recruiter visibility booster, LinkedIn profile review',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'0',NULL,'0',NULL,NULL,'2026-12-20 22:18:48','2026-12-20 22:18:48'),
('30','/tools/mock-interview','AI Mock Interview Simulator & Practice | NexHire','tool',NULL,NULL,'AI mock interview','job interview practice, automated interview questions, AI interview feedback, behavioural interview simulator, coding interview practice',NULL,'index, follow',NULL,NULL,NULL,'summary_large_image',NULL,NULL,NULL,NULL,'0',NULL,'0',NULL,NULL,'2026-12-20 22:18:48','2026-12-20 22:18:48');

-- ---------------------------------------------------------
-- Seed data for table `seo_performance_reports` (4 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `seo_performance_reports` (`id`,`url`,`device`,`performance_score`,`lcp_ms`,`inp_ms`,`cls`,`fcp_ms`,`ttfb_ms`,`speed_index_ms`,`tbt_ms`,`diagnostics_json`,`tested_at`) VALUES
('1','https://yourdomain.com/','desktop','96','1200','65','0.020','750','180','1100','40','{\"lab_source\":\"Baseline Benchmark\",\"optimized\":true}','2026-12-20 22:18:31'),
('2','https://yourdomain.com/','mobile','91','1800','95','0.040','1100','240','1650','80','{\"lab_source\":\"Baseline Benchmark\",\"optimized\":true}','2026-12-20 22:18:31'),
('3','https://yourdomain.com/jobs','desktop','94','1350','70','0.020','820','190','1250','50','{\"lab_source\":\"Baseline Benchmark\",\"optimized\":true}','2026-12-20 22:18:31'),
('4','https://yourdomain.com/jobs','mobile','89','2100','110','0.050','1300','260','1850','95','{\"lab_source\":\"Baseline Benchmark\",\"optimized\":true}','2026-12-20 22:18:31');

-- ---------------------------------------------------------
-- Seed data for table `seo_schema_settings` (5 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `seo_schema_settings` (`id`,`schema_type`,`is_enabled`,`config_data`,`updated_at`) VALUES
('1','organization','1','{\n    \"name\": \"NexHire\",\n    \"url\": \"https://yourdomain.com\",\n    \"logo\": \"https://yourdomain.com/assets/images/logo.png\",\n    \"contact_email\": \"\",\n    \"contact_phone\": \"\",\n    \"same_as\": []\n}','2026-12-20 22:18:51'),
('2','website','1','{\n    \"name\": \"NexHire Job Portal\",\n    \"url\": \"https:\\/\\/yourdomain.com\",\n    \"search_action_url\": \"https:\\/\\/yourdomain.com\\/jobs\\/search?q={search_term_string}\"\n}','2026-12-20 22:18:50'),
('3','job_posting','1','{\n    \"enabled\": true,\n    \"default_employment_type\": \"FULL_TIME\",\n    \"currency\": \"INR\",\n    \"applicant_location_requirements\": \"India\"\n}','2026-12-20 22:18:31'),
('4','article','1','{\n    \"enabled\": true,\n    \"default_publisher_type\": \"Organization\"\n}','2026-12-20 22:18:31'),
('5','breadcrumb','1','{\n    \"enabled\": true\n}','2026-12-20 22:18:31');

-- ---------------------------------------------------------
-- Seed data for table `site_settings` (202 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `site_settings` (`id`,`setting_key`,`setting_value`,`setting_group`,`setting_type`,`description`,`updated_at`) VALUES
('1','robots_allow_googlebot','1','seo','boolean',NULL,'2026-12-20 22:18:26'),
('2','robots_allow_bingbot','1','seo','boolean',NULL,'2026-12-20 22:18:26'),
('3','robots_allow_oai_searchbot','1','seo','boolean',NULL,'2026-12-20 22:18:26'),
('4','robots_allow_gptbot','1','seo','boolean',NULL,'2026-12-20 22:18:26'),
('5','robots_allow_chatgpt_user','1','seo','boolean',NULL,'2026-12-20 22:18:26'),
('6','robots_allow_claudebot','1','seo','boolean',NULL,'2026-12-20 22:18:26'),
('7','robots_allow_claude_searchbot','1','seo','boolean',NULL,'2026-12-20 22:18:26'),
('8','robots_allow_claude_user','1','seo','boolean',NULL,'2026-12-20 22:18:26'),
('9','robots_allow_perplexitybot','1','seo','boolean',NULL,'2026-12-20 22:18:26'),
('10','robots_allow_google_extended','1','seo','boolean',NULL,'2026-12-20 22:18:26'),
('11','robots_txt_content','# =============================================================================\n# NexHire Job Portal - Production Robots.txt\n# Generated dynamically with per-bot crawler access management\n# =============================================================================\n\nUser-agent: *\nAllow: /\nAllow: /jobs\nAllow: /companies\nAllow: /blogs\nAllow: /how-it-works\nAllow: /salary-insights\nAllow: /govt-jobs\nAllow: /internships\nAllow: /interview-questions\nAllow: /communities\nAllow: /tools\nAllow: /faqs\nAllow: /pricing\nAllow: /about\nAllow: /contact\nAllow: /privacy-policy\nAllow: /terms-of-service\nAllow: /cookie-policy\nDisallow: /admin/\nDisallow: /seeker/\nDisallow: /recruiter/\nDisallow: /user/\nDisallow: /api/\nDisallow: /login\nDisallow: /register\nDisallow: /verify-otp\nDisallow: /reset-password\nDisallow: /forgot-password\nDisallow: /checkout/\nDisallow: /payment/\nDisallow: /app/\nDisallow: /vendor/\nDisallow: /writable/\nDisallow: /storage/\nDisallow: /uploads/resumes/\nDisallow: /uploads/documents/\nDisallow: /uploads/kyc/\nDisallow: /uploads/reports/\nDisallow: /uploads/screenshots/\nDisallow: /webhook/\nDisallow: /webhooks/\nDisallow: /cron/\nDisallow: /*?*sort=\nDisallow: /*?*q=\nDisallow: /*?*filter=\nDisallow: /*?*keyword=\n\nSitemap: https://yourdomain.com/sitemap.xml\n# LLM Knowledge Index: https://yourdomain.com/llms.txt\n','seo','textarea',NULL,'2026-12-20 22:18:26'),
('12','admin_login_path','admin-login','auth','text','Custom URL slug for administrator login. For security, admins can only log in through this path.','2026-12-20 22:18:27'),
('13','ats_webhook_enabled','0','jobs','boolean','Enable or disable sending candidate applications to an external ATS webhook','2026-12-20 22:18:27'),
('14','ats_webhook_url','','jobs','text','Webhook URL of the external ATS system (must accept JSON POST requests)','2026-12-20 22:18:27'),
('15','ai_provider','gemini','ai_suite','text','Active AI provider. Supported options: gemini, chatgpt, disabled','2026-12-20 22:18:48'),
('16','gemini_api_key','','ai_suite','text','API Key for Google Gemini 1.5 Flash','2026-12-20 22:18:27'),
('17','chatgpt_api_key','','ai_suite','text','API Key for OpenAI ChatGPT (gpt-4o-mini)','2026-12-20 22:18:27'),
('18','payment_gateway','simulated','payments','text','Active payment gateway for recruiter subscriptions. Supported options: simulated, stripe, razorpay, phonepe','2026-12-20 22:18:27'),
('19','stripe_publishable_key','','payments','text','Stripe Publishable Key','2026-12-20 22:18:27'),
('20','stripe_secret_key','','payments','text','Stripe Secret API Key','2026-12-20 22:18:27'),
('21','stripe_webhook_secret','','payments','text','Stripe Webhook Signing Secret','2026-12-20 22:18:27'),
('22','razorpay_key_id','','payments','text','Razorpay Key ID','2026-12-20 22:18:27'),
('23','razorpay_key_secret','','payments','text','Razorpay Key Secret','2026-12-20 22:18:27'),
('24','phonepe_merchant_id','','payments','text','PhonePe Merchant ID','2026-12-20 22:18:27'),
('25','phonepe_salt_key','','payments','text','PhonePe Salt Key','2026-12-20 22:18:27'),
('26','phonepe_salt_index','1','payments','text','PhonePe Salt Key Index (default: 1)','2026-12-20 22:18:27'),
('27','phonepe_env','sandbox','payments','text','PhonePe API Environment. Options: sandbox, production','2026-12-20 22:18:27'),
('28','homepage_hero_image','images/hero_premium.webp','general','file','Homepage hero section mockup image (Upload custom image)','2026-12-20 22:18:27'),
('29','payment_razorpay_enabled','1','payments','boolean','Enable Razorpay payment gateway checkout','2026-12-20 22:18:28'),
('30','payment_stripe_enabled','1','payments','boolean','Enable Stripe card checkout','2026-12-20 22:18:28'),
('31','payment_phonepe_enabled','1','payments','boolean','Enable PhonePe UPI/wallet checkout','2026-12-20 22:18:28'),
('32','payment_allow_wallet_credits','1','payments','boolean','Allow applying Referral Wallet credits at checkout','2026-12-20 22:18:28'),
('33','razorpay_webhook_secret','','payments','text','Razorpay webhook HMAC secret','2026-12-20 22:18:28'),
('34','calendar_invites_enabled','1','jobs','boolean','Master toggle for interview calendar features','2026-12-20 22:18:28'),
('35','calendar_ics_attachment_enabled','1','jobs','boolean','Attach .ics calendar invite file to interview confirmation emails','2026-12-20 22:18:28'),
('36','calendar_google_button_enabled','1','jobs','boolean','Show Add to Google Calendar and .ics buttons in dashboards','2026-12-20 22:18:28'),
('37','calendar_default_duration_minutes','45','jobs','number','Default interview duration in minutes','2026-12-20 22:18:28'),
('38','calendar_organizer_name','NexHire Interviews','jobs','text','Organizer display name inside .ics invites','2026-12-20 22:18:28'),
('39','calendar_organizer_email','noreply@nexhire.com','jobs','text','Organizer email inside .ics calendar events','2026-12-20 22:18:28'),
('40','company_teams_enabled','1','jobs','boolean','Allow companies to invite HR managers and interviewers','2026-12-20 22:18:28'),
('41','company_team_default_max_seats','5','jobs','number','Default team seats when recruiter has no custom plan quota','2026-12-20 22:18:28'),
('42','company_team_allow_panel_auto_invite','1','jobs','boolean','Allow mentioning and assigning team members on Kanban cards','2026-12-20 22:18:28'),
('43','referral_program_enabled','1','general','boolean','Enable Referral & Credit Rewards Program','2026-12-20 22:18:28'),
('44','referral_referrer_reward','100','general','number','Credit reward (INR value) awarded to referrer','2026-12-20 22:18:28'),
('45','referral_referee_reward','50','general','number','Welcome bonus credits awarded to referred new user','2026-12-20 22:18:28'),
('46','referral_reward_trigger','verified','general','text','Trigger timing: verified (after OTP/KYC) or signup (immediate)','2026-12-20 22:18:28'),
('47','referral_max_monthly_per_user','20','general','number','Maximum rewarded referrals per user each calendar month','2026-12-20 22:18:28'),
('48','wallet_max_checkout_discount_pct','100','payments','number','Maximum % of checkout payable using wallet credits (1-100)','2026-12-20 22:18:28'),
('49','pwa_enabled','1','general','boolean','Enable Progressive Web App service worker registration','2026-12-20 22:18:28'),
('50','pwa_offline_cache_enabled','1','general','boolean','Cache static assets and saved jobs for offline access','2026-12-20 22:18:28'),
('51','web_push_enabled','1','realtime','boolean','Master switch for browser/mobile Web Push notifications','2026-12-20 22:18:28'),
('52','web_push_messages_enabled','1','realtime','boolean','Send Web Push alerts for new chat messages','2026-12-20 22:18:28'),
('53','web_push_interviews_enabled','1','realtime','boolean','Send Web Push alerts for scheduled interviews','2026-12-20 22:18:28'),
('54','web_push_job_alerts_enabled','1','realtime','boolean','Send Web Push alerts for matching jobs','2026-12-20 22:18:28'),
('55','web_push_applications_enabled','1','realtime','boolean','Send Web Push alerts for application updates','2026-12-20 22:18:28'),
('56','vapid_subject','mailto:admin@yourdomain.com','realtime','text','VAPID contact mailto URI or site URL','2026-12-20 22:18:51'),
('57','webrtc_turn_enabled','1','realtime','boolean','Enable WebRTC TURN relay server configuration','2026-12-20 22:18:28'),
('58','stun_urls','stun:stun.l.google.com:19302, stun:stun1.l.google.com:19302, stun:global.stun.twilio.com:3478','realtime','textarea','Comma-separated STUN server URLs for WebRTC','2026-12-20 22:18:28'),
('59','turn_ttl','3600','realtime','number','Time-limited Coturn HMAC credential lifetime in seconds','2026-12-20 22:18:28'),
('60','sitemap_mode','master','seo','text','Sitemap architecture: master (unified single urlset) or individual (sitemapindex + sub-sitemaps)','2026-12-20 22:18:28'),
('61','sitemap_include_pages','1','seo','boolean','Include core public static pages in XML sitemap','2026-12-20 22:18:28'),
('62','sitemap_include_tools','1','seo','boolean','Include public Career & AI tools in XML sitemap','2026-12-20 22:18:28'),
('63','sitemap_include_jobs','1','seo','boolean','Include active jobs in XML sitemap','2026-12-20 22:18:28'),
('64','sitemap_include_companies','1','seo','boolean','Include active verified employers in XML sitemap','2026-12-20 22:18:28'),
('65','sitemap_include_categories','1','seo','boolean','Include job categories in XML sitemap','2026-12-20 22:18:28'),
('66','sitemap_include_blogs','1','seo','boolean','Include published blog posts in XML sitemap','2026-12-20 22:18:28'),
('67','sitemap_include_communities','1','seo','boolean','Include active communities in XML sitemap','2026-12-20 22:18:28'),
('68','sitemap_include_interviews','1','seo','boolean','Include company interview questions in XML sitemap','2026-12-20 22:18:28'),
('69','currency_locale','en-IN','payments','text','Number formatting locale for currency display (en-IN, en-US, en-GB)','2026-12-20 22:18:28'),
('70','min_job_salary','10000','payments','number','Minimum salary floor enforced when posting or editing jobs (0 for none)','2026-12-20 22:18:28'),
('71','company_cin','','contact','text','Corporate Identification Number (CIN) or Business Registration ID shown on legal pages','2026-12-20 22:18:28'),
('72','web_push_welcome_title','','realtime','text','Custom title shown in test/welcome Web Push alerts','2026-12-20 22:18:28'),
('73','web_push_welcome_body','','realtime','text','Custom message body shown in test/welcome Web Push alerts','2026-12-20 22:18:28'),
('74','module_communities_enabled','1','modules','boolean','Enable Communities & Forums module','2026-12-20 22:18:28'),
('75','module_tools_enabled','1','modules','boolean','Enable Career & AI Online Tools module','2026-12-20 22:18:28'),
('76','module_resume_builder_enabled','1','modules','boolean','Enable ATS Resume Builder workspace','2026-12-20 22:18:28'),
('77','module_interview_questions_enabled','1','modules','boolean','Enable Crowdsourced Interview Questions module','2026-12-20 22:18:28'),
('78','module_salary_insights_enabled','1','modules','boolean','Enable Salary Insights guide module','2026-12-20 22:18:28'),
('79','module_govt_jobs_enabled','1','modules','boolean','Enable Government / Sarkari Jobs directory','2026-12-20 22:18:28'),
('80','module_internships_enabled','1','modules','boolean','Enable Internships directory','2026-12-20 22:18:28'),
('81','module_ads_enabled','1','modules','boolean','Enable Employer Self-Service Advertising marketplace','2026-12-20 22:18:28'),
('82','module_profile_boost_enabled','1','modules','boolean','Enable Job Seeker Profile Boost promotions','2026-12-20 22:18:28'),
('83','vapid_public_key','','realtime','text','EC P-256 public key for Web Push subscriptions','2026-12-20 22:18:51'),
('84','vapid_private_key','','realtime','text','Encrypted EC P-256 VAPID private key','2026-12-20 22:18:51'),
('85','seo_google_verification','','seo','text','Google Search Console Verification Meta Code','2026-12-20 22:18:44'),
('86','seo_bing_verification','','seo','text','Bing Webmaster Tools Verification Meta Code','2026-12-20 22:18:44'),
('87','seo_yandex_verification','','seo','text',NULL,'2026-12-20 22:18:31'),
('88','seo_baidu_verification','','seo','text',NULL,'2026-12-20 22:18:31'),
('89','seo_naver_verification','','seo','text',NULL,'2026-12-20 22:18:31'),
('90','indexnow_api_key','','seo','text',NULL,'2026-12-20 22:18:31'),
('91','seo_meta_title','NexHire - AI-Powered Job Portal','seo','text','Site Global SEO Meta Title for Search Engines','2026-12-20 22:18:44'),
('92','seo_meta_description','Discover top talent or find your dream job with NexHire, the smart job portal matching system.','seo','textarea','Global Meta Description for Google SERP','2026-12-20 22:18:44'),
('93','seo_meta_keywords','jobs in India, IT jobs, software engineer jobs, remote jobs, government jobs, sarkari naukri, internships for freshers, resume builder, AI mock interview, ATS resume checker, walk-in jobs, tech recruitment, employer hiring portal, career advice, salary insights 2026, tech placement','seo','text','SEO Keywords meta tag','2026-12-20 22:18:48'),
('94','google_analytics_id','G-XXXXXXXXXX','seo','text','Google Analytics GA4 Measurement ID (G-XXXXXXXXXX)','2026-12-20 22:18:45'),
('96','recaptcha_enabled','1','security','boolean','Enable anti-bot CAPTCHA challenge on login, register, and public forms.','2026-12-20 22:18:31'),
('97','recaptcha_site_key','','security','text','reCAPTCHA Google API Site Key.','2026-12-20 22:18:31'),
('98','recaptcha_secret_key','','security','text','reCAPTCHA Google API Secret verification key.','2026-12-20 22:18:31'),
('99','force_https','0','security','boolean','Force HTTPS routing redirection for all non-secure requests.','2026-12-20 22:18:31'),
('100','allowed_upload_extensions','pdf,doc,docx,jpg,jpeg,png,webp','security','text','Comma-separated list of permitted upload extensions.','2026-12-20 22:18:31'),
('101','site_logo_desktop','','branding','file','Primary Desktop Header Logo image','2026-12-20 22:18:44'),
('102','site_logo_mobile','','branding','file','Mobile View Header Logo image','2026-12-20 22:18:44'),
('103','site_logo_footer','','branding','file','Footer / Tablet Logo image','2026-12-20 22:18:44'),
('104','site_favicon','','branding','file','Browser Favicon Icon (.ico, .png, .svg)','2026-12-20 22:18:44'),
('105','site_name','NexHire Job Portal','branding','text','Main Website Title / Brand Name','2026-12-20 22:18:44'),
('106','site_tagline','Your Next Career Starts Here','branding','text','Website Tagline & Slogan','2026-12-20 22:18:44'),
('107','site_description','NexHire bridges the gap between ambitious tech professionals and elite companies globally. Explore thousands of scraped and verified developer positions.','branding','textarea','Default Site Meta & Brand Description','2026-12-20 22:18:44'),
('108','theme_primary_color','#6c63ff','appearance','text','Primary Brand Color (Buttons, Links, Accents)','2026-12-20 22:18:44'),
('109','theme_accent_color','#00d9a5','appearance','text','Accent / Highlight Color (Badges, Active highlights)','2026-12-20 22:18:44'),
('110','theme_primary_dark','#4a42d1','appearance','text','Primary Dark Shade (Button hovers, deep gradient headers)','2026-12-20 22:18:44'),
('111','theme_font_family','\'Inter\', sans-serif','appearance','text','Body Typography Font Family','2026-12-20 22:18:44'),
('112','theme_heading_font_family','\'Plus Jakarta Sans\', \'Inter\', sans-serif','appearance','text','Heading & Title Font Family','2026-12-20 22:18:44'),
('113','header_announcement_enabled','0','header','boolean','Show or hide top announcement bar in header','2026-12-20 22:18:44'),
('114','header_announcement_text','⚡ Next-Gen Automated Career Portal • Explore 1000+ verified positions!','header','text','Announcement bar message','2026-12-20 22:18:44'),
('115','header_cta_login_text','Log In','header','text','Header Login button label','2026-12-20 22:18:44'),
('116','header_cta_register_text','Register','header','text','Header Register button label','2026-12-20 22:18:44'),
('117','header_explore_enabled','1','header','boolean','Show or hide Explore dropdown in navbar','2026-12-20 22:18:44'),
('118','hero_badge_text','Next-Gen Automated Career Portal','homepage','text','Hero section top pill badge text','2026-12-20 22:18:44'),
('119','hero_title','Find Your Dream Job Build Your Future','homepage','text','Hero section main headline','2026-12-20 22:18:44'),
('120','hero_subtitle','NexHire bridges the gap between ambitious tech professionals and elite companies globally. Explore thousands of scraped and verified developer positions.','homepage','textarea','Hero section subtitle paragraph','2026-12-20 22:18:44'),
('121','hero_stat_1_val','558','homepage','text','Hero Stat 1 Value (e.g. 558 or 10K+)','2026-12-20 22:18:44'),
('122','hero_stat_1_lbl','TOTAL POSITIONS','homepage','text','Hero Stat 1 Label','2026-12-20 22:18:44'),
('123','hero_stat_2_val','100%','homepage','text','Hero Stat 2 Value','2026-12-20 22:18:44'),
('124','hero_stat_2_lbl','FREE FOR JOB SEEKERS','homepage','text','Hero Stat 2 Label','2026-12-20 22:18:44'),
('125','hero_stat_3_val','99%','homepage','text','Hero Stat 3 Value','2026-12-20 22:18:44'),
('126','hero_stat_3_lbl','DIRECT VERIFIED HIRING','homepage','text','Hero Stat 3 Label','2026-12-20 22:18:44'),
('127','hub_badge_text','Dual Placement Hub','homepage','text','Placement Hub pill badge text','2026-12-20 22:18:44'),
('128','hub_title','India\'s Largest Job Portal','homepage','text','Placement Hub main headline','2026-12-20 22:18:44'),
('129','hub_subtitle','Connecting over 4Cr+ candidates with India\'s top employers. Select your path below to begin matching skills with real-time vacancies.','homepage','textarea','Placement Hub subtitle paragraph','2026-12-20 22:18:44'),
('130','hub_emp_title','For Employers','homepage','text','Employer Card Title','2026-12-20 22:18:44'),
('131','hub_emp_desc','Post job openings, parse resume pools, and connect with top-tier talent within 48 hours.','homepage','textarea','Employer Card Description','2026-12-20 22:18:44'),
('132','hub_emp_btn','Hire now','homepage','text','Employer Card Button Text','2026-12-20 22:18:44'),
('133','hub_seeker_title','For Job Seekers','homepage','text','Job Seeker Card Title','2026-12-20 22:18:44'),
('134','hub_seeker_desc','Build an AI-compatible resume, explore verified openings, and land your next role.','homepage','textarea','Job Seeker Card Description','2026-12-20 22:18:44'),
('135','hub_seeker_btn','Get a job','homepage','text','Job Seeker Card Button Text','2026-12-20 22:18:44'),
('136','faq_badge_text','Got Questions?','homepage','text','FAQ section top pill badge text','2026-12-20 22:18:44'),
('137','faq_title','Frequently Asked Questions','homepage','text','FAQ section main headline','2026-12-20 22:18:44'),
('138','faq_subtitle','Quick answers to help you navigate our career platform and hiring tools.','homepage','textarea','FAQ section subtitle paragraph','2026-12-20 22:18:44'),
('139','chatbot_enabled','1','chatbot','boolean','Enable or disable AI Chatbot globally across the website','2026-12-20 22:18:44'),
('140','chatbot_name','NexHire Visitor Assistant','chatbot','text','Chatbot Display Name in Chat Window Header','2026-12-20 22:18:44'),
('141','chatbot_status','Online • 24/7 Platform Helper','chatbot','text','Chatbot Header Subtitle / Status indicator','2026-12-20 22:18:44'),
('142','chatbot_welcome_message','Welcome to <strong>NexHire</strong>! I can assist you with searching verified jobs, Govt/Sarkari notifications, ATS resume builder, employer plans, and support.','chatbot','textarea','Default Bot Greeting message shown to guests','2026-12-20 22:18:44'),
('143','footer_about_text','Your Next Career Starts Here. Connect with top companies and find opportunities that match your skills and aspirations.','footer','textarea','About text displayed under the footer logo','2026-12-20 22:18:44'),
('144','footer_col1_title','For Job Seekers','footer','text','Footer Column 1 Title','2026-12-20 22:18:44'),
('145','footer_col2_title','For Employers','footer','text','Footer Column 2 Title','2026-12-20 22:18:44'),
('146','footer_col3_title','Company','footer','text','Footer Column 3 Title','2026-12-20 22:18:44'),
('147','footer_copyright_text','© {year} {site_name}. All rights reserved. Built with ❤️','footer','text','Copyright notice text ({year} and {site_name} are auto-replaced)','2026-12-20 22:18:44'),
('148','header_logo_display_type','badge_text','header','text','Logo display style: badge_text, image, or text','2026-12-20 22:18:44'),
('149','header_logo_badge_text','NH','header','text','Logo monogram badge letters','2026-12-20 22:18:44'),
('150','header_brand_name','NexHire','header','text','Header brand title text','2026-12-20 22:18:44'),
('151','header_resume_enabled','0','header','boolean','Show or hide Header Action / Resume button','2026-12-20 22:18:44'),
('152','header_resume_label','Download App','header','text','Header Action Button Label','2026-12-20 22:18:44'),
('153','header_resume_url','','header','text','Header Action Button link or document URL','2026-12-20 22:18:44'),
('154','contact_email','','contact','text','Primary Support / Admin Email','2026-12-20 22:18:51'),
('155','contact_phone','','contact','text','Primary Support / Admin Phone Number','2026-12-20 22:18:44'),
('156','contact_address','Tech Park, Bandra Kurla Complex, Mumbai, Maharashtra 400051','contact','textarea','Official Office Address','2026-12-20 22:18:44'),
('157','cta_box_title','Ready to Take Your Career to the Next Level?','homepage','text','Homepage Pre-Footer CTA Title','2026-12-20 22:18:44'),
('158','cta_box_subtitle','Join thousands of professionals finding verified opportunities daily with instant ATS resume matching.','homepage','textarea','Homepage Pre-Footer CTA Subtitle','2026-12-20 22:18:44'),
('159','cta_box_btn1_text','Get Started Free','homepage','text','CTA Button 1 Label','2026-12-20 22:18:44'),
('160','cta_box_btn1_url','/register','homepage','text','CTA Button 1 Link URL','2026-12-20 22:18:44'),
('161','cta_box_btn2_text','Browse All Jobs','homepage','text','CTA Button 2 Label','2026-12-20 22:18:44'),
('162','cta_box_btn2_url','/jobs','homepage','text','CTA Button 2 Link URL','2026-12-20 22:18:44'),
('163','seo_robots_indexing','index, follow','seo','text','Robots Indexing Directive (index, follow or noindex, nofollow)','2026-12-20 22:18:44'),
('164','seo_share_image','','seo','file','Social Share Card Open Graph Image (1200x630px)','2026-12-20 22:18:45'),
('165','smtp_enabled','0','mail','boolean','Enable Authenticated SMTP Mailer','2026-12-20 22:18:45'),
('166','smtp_host','smtp.gmail.com','mail','text','SMTP Server Host (e.g. smtp.gmail.com or smtp.hostinger.com)','2026-12-20 22:18:45'),
('167','smtp_port','465','mail','text','SMTP Port (465 for SSL, 587 for TLS)','2026-12-20 22:18:45'),
('168','smtp_encryption','ssl','mail','text','SMTP Encryption (ssl or tls)','2026-12-20 22:18:45'),
('169','smtp_username','','mail','text','SMTP Username / Sender Email','2026-12-20 22:18:51'),
('170','smtp_password','','mail','text','SMTP Password or Google 16-character App Password','2026-12-20 22:18:45'),
('171','from_email','','mail','text','Sender From Email Address','2026-12-20 22:18:51'),
('172','from_name','NexHire Support','mail','text','Sender Display Name','2026-12-20 22:18:45'),
('173','sms_gateway_provider','disabled','security','text','SMS Gateway Provider: disabled, fast2sms, or twilio','2026-12-20 22:18:45'),
('174','sms_gateway_api_key','','security','text','Fast2SMS API Key or Twilio Auth Token','2026-12-20 22:18:45'),
('175','sms_gateway_sender_id','','security','text','Sender ID or Twilio Phone Number','2026-12-20 22:18:45'),
('176','admin_phone','','security','text','Registered Admin Mobile Number for OTP','2026-12-20 22:18:45'),
('177','login_otp_required','0','security','text','Login OTP Policy: 0 (Optional), 1 (Mandatory All), admin_only (Admin Only)','2026-12-20 22:18:45'),
('178','login_otp_channel','email','security','text','Preferred OTP Channel: email, sms, or both','2026-12-20 22:18:45'),
('179','advertising_enabled','1','ads','boolean','Emergency global kill-switch for all paid advertising placements','2026-12-20 22:18:47'),
('180','jobseeker_ads_enabled','1','ads','boolean','Controls whether eligible job seekers can purchase profile boost promotions','2026-12-20 22:18:47'),
('181','ad_auto_approval_enabled','1','ads','boolean','Allows fast-track auto-approval for KYC-verified companies with zero open fraud reports','2026-12-20 22:18:47'),
('183','clarity_project_id','','seo','text','Microsoft Clarity Project ID for heatmaps, scroll depth, and user session recordings','2026-12-20 22:18:48'),
('184','seo_clarity_project_id','','seo','text','Microsoft Clarity Project ID alias','2026-12-20 22:18:48'),
('186','ai_fallback_provider','chatgpt','ai','text','Secondary failover LLM provider if primary fails','2026-12-20 22:18:48'),
('187','ai_fallback_enabled','1','ai','text','Enable automatic failover to fallback LLM on error','2026-12-20 22:18:48'),
('188','ai_temperature','0.3','ai','text','Default temperature for AI responses','2026-12-20 22:18:48'),
('189','ai_max_tokens','1000','ai','text','Default max output tokens','2026-12-20 22:18:48'),
('190','ai_timeout_seconds','15','ai','text','Timeout in seconds for LLM HTTP calls','2026-12-20 22:18:48'),
('191','site_timezone','Asia/Kolkata','general','text','Default portal timezone (PHP DateTimeZone identifier)','2026-12-20 22:18:48'),
('192','items_per_page','6','general','number','Public listings pagination limit per page','2026-12-20 22:18:48'),
('193','admin_items_per_page','20','general','number','Admin management table rows per page','2026-12-20 22:18:48'),
('194','max_login_attempts','5','security','number','Failed login attempts allowed before temporary lockout','2026-12-20 22:18:48'),
('195','lockout_duration_minutes','15','security','number','Lockout window duration in minutes','2026-12-20 22:18:48'),
('196','otp_expiry_minutes','10','security','number','Verification OTP lifespan in minutes','2026-12-20 22:18:48'),
('197','session_timeout_minutes','120','security','number','Authenticated session idle timeout in minutes','2026-12-20 22:18:48'),
('198','remember_me_days','30','security','number','Persistent Remember-Me cookie duration in days','2026-12-20 22:18:48'),
('200','max_resume_mb','5','security','number','Maximum resume upload size in MB (capped by PHP ini)','2026-12-20 22:18:48'),
('201','max_image_mb','2','security','number','Maximum image/avatar/logo upload size in MB (capped by PHP ini)','2026-12-20 22:18:48'),
('202','max_doc_mb','5','security','number','Maximum KYC/proof document upload size in MB (capped by PHP ini)','2026-12-20 22:18:48'),
('203','ai_rate_limit_per_min','10','ai_suite','number','Max AI career tool requests allowed per user per minute','2026-12-20 22:18:48'),
('204','chatbot_rate_limit_per_min','30','ai_suite','number','Max AI chatbot requests allowed per user/IP per minute','2026-12-20 22:18:48');

INSERT IGNORE INTO `site_settings` (`id`,`setting_key`,`setting_value`,`setting_group`,`setting_type`,`description`,`updated_at`) VALUES
('205','role_sidebar_hidden_jobseeker','[]','modules','textarea','JSON array of sidebar paths hidden globally for Job Seekers','2026-12-20 22:18:48'),
('206','role_sidebar_hidden_recruiter','[]','modules','textarea','JSON array of sidebar paths hidden globally for Recruiters','2026-12-20 22:18:48');

-- ---------------------------------------------------------
-- Seed data for table `skill_assessments` (3 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `skill_assessments` (`id`,`title`,`slug`,`description`,`duration_minutes`,`passing_score`,`is_active`,`created_at`,`cooldown_minutes`) VALUES
('1','PHP Core Basics','php-core-basics','Test your core understanding of PHP syntax, functions, arrays, and object-oriented programming concepts.','5','80','1','2026-12-20 22:18:27','60'),
('2','JavaScript fundamentals','javascript-fundamentals','Assess your knowledge of ES6+ syntax, asynchronous programming, DOM manipulation, and closure logic.','5','80','1','2026-12-20 22:18:27','60'),
('3','SQL & Database Design','sql-database-design','Verify your database skills in writing joins, aggregations, schemas, indexes, and optimizing queries.','5','80','1','2026-12-20 22:18:27','60');

-- ---------------------------------------------------------
-- Seed data for table `states` (36 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `states` (`id`,`country_id`,`name`) VALUES
('1','1','Andhra Pradesh'),
('2','1','Arunachal Pradesh'),
('3','1','Assam'),
('4','1','Bihar'),
('5','1','Chhattisgarh'),
('6','1','Goa'),
('7','1','Gujarat'),
('8','1','Haryana'),
('9','1','Himachal Pradesh'),
('10','1','Jharkhand'),
('11','1','Karnataka'),
('12','1','Kerala'),
('13','1','Madhya Pradesh'),
('14','1','Maharashtra'),
('15','1','Manipur'),
('16','1','Meghalaya'),
('17','1','Mizoram'),
('18','1','Nagaland'),
('19','1','Odisha'),
('20','1','Punjab'),
('21','1','Rajasthan'),
('22','1','Sikkim'),
('23','1','Tamil Nadu'),
('24','1','Telangana'),
('25','1','Tripura'),
('26','1','Uttar Pradesh'),
('27','1','Uttarakhand'),
('28','1','West Bengal'),
('29','1','Andaman and Nicobar Islands'),
('30','1','Chandigarh'),
('31','1','Dadra and Nagar Haveli and Daman and Diu'),
('32','1','Delhi'),
('33','1','Jammu and Kashmir'),
('34','1','Ladakh'),
('35','1','Lakshadweep'),
('36','1','Puducherry');

-- ---------------------------------------------------------
-- Seed data for table `subscription_plans` (3 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `subscription_plans` (`id`,`name`,`slug`,`description`,`price`,`duration_days`,`job_post_limit`,`resume_view_limit`,`featured_jobs`,`urgent_jobs`,`max_team_seats`,`features`,`is_popular`,`is_active`,`sort_order`,`created_at`,`updated_at`,`deleted_at`,`deleted_by`,`plan_name`) VALUES
('1','Free Starter','free-starter','Basic hiring plan for startups.','0.00','30','3','25','0','0','1','[\"3 Job Postings\",\"25 Candidate Views\",\"Standard Support\"]','0','1','1','2026-12-20 22:18:48','2026-12-20 22:18:48',NULL,NULL,'Free Starter'),
('2','Growth Pro','growth-pro','Full hiring toolkit with featured slots and team seats.','2499.00','30','25','500','5','2','5','[\"25 Job Postings\",\"500 Resume Views\",\"5 Featured Slots\",\"5 Team Seats\"]','1','1','2','2026-12-20 22:18:48','2026-12-20 22:18:48',NULL,NULL,'Growth Pro'),
('3','Enterprise Scale','enterprise-scale','Unlimited hiring and priority support.','7999.00','90','100','2000','20','10','15','[\"100 Job Postings\",\"2000 Resume Views\",\"20 Featured Slots\",\"Priority Support\"]','0','1','3','2026-12-20 22:18:48','2026-12-20 22:18:48',NULL,NULL,'Enterprise Scale');

-- ---------------------------------------------------------
-- Seed data for table `talukas` (845 rows)
-- ---------------------------------------------------------
INSERT IGNORE INTO `talukas` (`id`,`district_id`,`name`) VALUES
('1','342','Akole'),
('2','342','Jamkhed'),
('3','342','Karjat'),
('4','342','Kopargaon'),
('5','342','Nagar'),
('6','342','Nevasa'),
('7','342','Parner'),
('8','342','Pathardi'),
('9','342','Rahata'),
('10','342','Rahuri'),
('11','342','Sangamner'),
('12','342','Shevgaon'),
('13','342','Shrigonda'),
('14','342','Shrirampur'),
('15','343','Akola'),
('16','343','Akot'),
('17','343','Balapur'),
('18','343','Barshitakli'),
('19','343','Murtijapur'),
('20','343','Patur'),
('21','343','Telhara'),
('22','344','Achalpur'),
('23','344','Amravati'),
('24','344','Anjangaon Surji'),
('25','344','Chandur Bazar'),
('26','344','Chandur Railway'),
('27','344','Chikhaldara'),
('28','344','Daryapur'),
('29','344','Dhamangaon Railway'),
('30','344','Dharni'),
('31','344','Morshi'),
('32','344','Nandgaon Khandeshwar'),
('33','344','Teosa'),
('34','344','Warud'),
('35','345','Aurangabad'),
('36','345','Gangapur'),
('37','345','Kannad'),
('38','345','Khuldabad'),
('39','345','Paithan'),
('40','345','Phulambri'),
('41','345','Silod'),
('42','345','Soegaon'),
('43','345','Vaijapur'),
('44','346','Ambejogai'),
('45','346','Ashti'),
('46','346','Beed'),
('47','346','Dharur'),
('48','346','Georai'),
('49','346','Kaij'),
('50','346','Manjlegaon'),
('51','346','Parli'),
('52','346','Patoda'),
('53','346','Shirur Kasar'),
('54','346','Wadwani'),
('55','347','Bhandara'),
('56','347','Lakhandur'),
('57','347','Lakhani'),
('58','347','Mohadi'),
('59','347','Pauni'),
('60','347','Sakoli'),
('61','347','Tumsar'),
('62','348','Buldana'),
('63','348','Chikhli'),
('64','348','Deolgaon Raja'),
('65','348','Jalgaon Jamod'),
('66','348','Khamgaon'),
('67','348','Lonar'),
('68','348','Malkapur'),
('69','348','Mehkar'),
('70','348','Motala'),
('71','348','Nandura'),
('72','348','Sangrampur'),
('73','348','Shegaon'),
('74','348','Sindkhed Raja'),
('75','349','Ballarpur'),
('76','349','Bhadravati'),
('77','349','Brahmapuri'),
('78','349','Chandrapur'),
('79','349','Chimur'),
('80','349','Gondpipri'),
('81','349','Jiwati'),
('82','349','Korpana'),
('83','349','Mul'),
('84','349','Nagbhid'),
('85','349','Pombhurna'),
('86','349','Rajura'),
('87','349','Sawali'),
('88','349','Sindewahi'),
('89','349','Warora'),
('90','350','Dhule'),
('91','350','Sakri'),
('92','350','Shindkheda'),
('93','350','Shirpur'),
('94','351','Aheri'),
('95','351','Armori'),
('96','351','Bhamragad'),
('97','351','Chamorshi'),
('98','351','Desaiganj'),
('99','351','Dhanora'),
('100','351','Etapalli'),
('101','351','Gadchiroli'),
('102','351','Korchi'),
('103','351','Kurkheda'),
('104','351','Mulchera'),
('105','351','Sironcha'),
('106','352','Amgaon'),
('107','352','Arjuni Morgaon'),
('108','352','Deori'),
('109','352','Gondia'),
('110','352','Goregaon'),
('111','352','Sadak Arjuni'),
('112','352','Salekasa'),
('113','352','Tirora'),
('114','353','Aundha Nagnath'),
('115','353','Basmath'),
('116','353','Hingoli'),
('117','353','Kalamnuri'),
('118','353','Sengaon'),
('119','354','Amalner'),
('120','354','Bhadgaon'),
('121','354','Bhusawal'),
('122','354','Bodwad'),
('123','354','Chalisgaon'),
('124','354','Chopda'),
('125','354','Dharangaon'),
('126','354','Erandol'),
('127','354','Jalgaon'),
('128','354','Jamner'),
('129','354','Muktainagar'),
('130','354','Pachora'),
('131','354','Parola'),
('132','354','Raver'),
('133','354','Yawal'),
('134','355','Ambad'),
('135','355','Badnapur'),
('136','355','Bhokardan'),
('137','355','Ghansawangi'),
('138','355','Jafferabad'),
('139','355','Jalna'),
('140','355','Mantha'),
('141','355','Partur'),
('142','356','Ajara'),
('143','356','Bavada'),
('144','356','Bhudargad'),
('145','356','Chandgad'),
('146','356','Gadhinglaj'),
('147','356','Hatkanangle'),
('148','356','Kagal'),
('149','356','Karvir'),
('150','356','Panhala'),
('151','356','Radhanagari'),
('152','356','Shahuwadi'),
('153','356','Shirol'),
('154','357','Ahmadpur'),
('155','357','Ausa'),
('156','357','Chakur'),
('157','357','Deoni'),
('158','357','Jalkot'),
('159','357','Latur'),
('160','357','Nilanga'),
('161','357','Renapur'),
('162','357','Shirur Anantpal'),
('163','357','Udgir'),
('164','358','Wards A-T'),
('165','359','Andheri'),
('166','359','Borivali'),
('167','359','Kurla'),
('168','360','Bhiwapur'),
('169','360','Hingna'),
('170','360','Kalmeshwar'),
('171','360','Kamptee'),
('172','360','Katol'),
('173','360','Kuhi'),
('174','360','Mauda'),
('175','360','Nagpur Rural'),
('176','360','Nagpur Urban'),
('177','360','Narkhed'),
('178','360','Parseoni'),
('179','360','Ramtek'),
('180','360','Savner'),
('181','360','Umred'),
('182','361','Ardhapur'),
('183','361','Biloli'),
('184','361','Bhokar'),
('185','361','Deglur'),
('186','361','Dharmabad'),
('187','361','Hadgaon'),
('188','361','Himayatnagar'),
('189','361','Kandhar'),
('190','361','Kinwat'),
('191','361','Loha'),
('192','361','Mahoor'),
('193','361','Mudkhed'),
('194','361','Mukhed'),
('195','361','Naigaon'),
('196','361','Nanded'),
('197','361','Umri'),
('198','362','Akkalkuwa'),
('199','362','Akrani'),
('200','362','Nandurbar');

INSERT IGNORE INTO `talukas` (`id`,`district_id`,`name`) VALUES
('201','362','Nawapur'),
('202','362','Shahada'),
('203','362','Taloda'),
('204','363','Baglan'),
('205','363','Chandvad'),
('206','363','Deola'),
('207','363','Dindori'),
('208','363','Igatpuri'),
('209','363','Kalwan'),
('210','363','Malegaon'),
('211','363','Nandgaon'),
('212','363','Nashik'),
('213','363','Niphad'),
('214','363','Peint'),
('215','363','Sinnar'),
('216','363','Surgana'),
('217','363','Trimbakeshwar'),
('218','363','Yeola'),
('219','364','Bhoom'),
('220','364','Kalamb'),
('221','364','Lohara'),
('222','364','Osmanabad'),
('223','364','Paranda'),
('224','364','Tuljapur'),
('225','364','Umarga'),
('226','364','Washi'),
('227','365','Dahanu'),
('228','365','Jawhar'),
('229','365','Mokhada'),
('230','365','Palghar'),
('231','365','Talasari'),
('232','365','Vasai'),
('233','365','Vikramgad'),
('234','365','Wada'),
('235','366','Gangakhed'),
('236','366','Jintur'),
('237','366','Manwath'),
('238','366','Palam'),
('239','366','Parbhani'),
('240','366','Pathri'),
('241','366','Purna'),
('242','366','Sailu'),
('243','366','Sonpeth'),
('244','367','Ambegaon'),
('245','367','Baramati'),
('246','367','Bhor'),
('247','367','Daund'),
('248','367','Haveli'),
('249','367','Indapur'),
('250','367','Junnar'),
('251','367','Khed'),
('252','367','Maval'),
('253','367','Mulshi'),
('254','367','Purandar'),
('255','367','Shirur'),
('256','367','Velhe'),
('257','368','Alibag'),
('258','368','Karjat'),
('259','368','Khalapur'),
('260','368','Mahad'),
('261','368','Mangaon'),
('262','368','Mhasla'),
('263','368','Murud'),
('264','368','Panvel'),
('265','368','Pen'),
('266','368','Poladpur'),
('267','368','Roha'),
('268','368','Shrivardhan'),
('269','368','Sudhagad'),
('270','368','Tala'),
('271','368','Uran'),
('272','369','Chiplun'),
('273','369','Dapoli'),
('274','369','Guhagar'),
('275','369','Khed'),
('276','369','Lanja'),
('277','369','Mandangad'),
('278','369','Rajapur'),
('279','369','Ratnagiri'),
('280','369','Sangameshwar'),
('281','370','Atpadi'),
('282','370','Jat'),
('283','370','Kadegaon'),
('284','370','Kavathemahankal'),
('285','370','Khanapur'),
('286','370','Miraj'),
('287','370','Palus'),
('288','370','Shirala'),
('289','370','Tasgaon'),
('290','370','Valva'),
('291','370','Walwa'),
('292','371','Jaoli'),
('293','371','Karad'),
('294','371','Khandala'),
('295','371','Khatav'),
('296','371','Koregaon'),
('297','371','Mahabaleshwar'),
('298','371','Man'),
('299','371','Patan'),
('300','371','Phaltan'),
('301','371','Satara'),
('302','371','Wai'),
('303','372','Deogad'),
('304','372','Dodamarg'),
('305','372','Kankavli'),
('306','372','Kudal'),
('307','372','Malvan'),
('308','372','Sawantwadi'),
('309','372','Vaibhavwadi'),
('310','372','Vengurla'),
('311','373','Akkalkot'),
('312','373','Barshi'),
('313','373','Karmala'),
('314','373','Madha'),
('315','373','Malshiras'),
('316','373','Mangalvedha'),
('317','373','Mohol'),
('318','373','Pandharpur'),
('319','373','Sangole'),
('320','373','Solapur North'),
('321','373','Solapur South'),
('322','374','Ambarnath'),
('323','374','Bhiwandi'),
('324','374','Kalyan'),
('325','374','Murbad'),
('326','374','Shahapur'),
('327','374','Thane'),
('328','374','Ulhasnagar'),
('329','375','Arvi'),
('330','375','Ashti'),
('331','375','Deoli'),
('332','375','Hinganghat'),
('333','375','Karanja'),
('334','375','Samudrapur'),
('335','375','Seloo'),
('336','375','Wardha'),
('337','376','Arni'),
('338','376','Karanja'),
('339','376','Malegaon'),
('340','376','Mangrulpir'),
('341','376','Manora'),
('342','376','Risod'),
('343','376','Washim'),
('344','377','Arni'),
('345','377','Babulgaon'),
('346','377','Darwha'),
('347','377','Digras'),
('348','377','Ghatanji'),
('349','377','Kalamb'),
('350','377','Kelapur'),
('351','377','Mahagaon'),
('352','377','Maregaon'),
('353','377','Ner'),
('354','377','Pusad'),
('355','377','Ralegaon'),
('356','377','Umarkhed'),
('357','377','Wani'),
('358','377','Yavatmal'),
('359','377','Zari Jamani'),
('360','155','Ahmedabad City'),
('361','155','Bavla'),
('362','155','Detroj-Rampura'),
('363','155','Dholka'),
('364','155','Dhandhuka'),
('365','155','Mandal'),
('366','155','Sanand'),
('367','155','Viramgam'),
('368','183','Bardoli'),
('369','183','Choryasi'),
('370','183','Kamrej'),
('371','183','Mahuva'),
('372','183','Mandvi'),
('373','183','Mangrol'),
('374','183','Olpad'),
('375','183','Palsana'),
('376','183','Surat City'),
('377','183','Umarpada'),
('378','181','Dhoraji'),
('379','181','Gondal'),
('380','181','Jasdan'),
('381','181','Jetpur'),
('382','181','Kotda Sangani'),
('383','181','Lodhika'),
('384','181','Paddhari'),
('385','181','Rajkot'),
('386','181','Upleta'),
('387','181','Vinchhiya'),
('388','186','Dabhoi'),
('389','186','Karjan'),
('390','186','Padra'),
('391','186','Savli'),
('392','186','Sinor'),
('393','186','Vaghodia'),
('394','186','Vadodara City'),
('395','167','Dahegam'),
('396','167','Gandhinagar'),
('397','167','Kalol'),
('398','167','Mansa'),
('399','250','Anekal'),
('400','250','Bengaluru East');

INSERT IGNORE INTO `talukas` (`id`,`district_id`,`name`) VALUES
('401','250','Bengaluru North'),
('402','250','Bengaluru South'),
('403','250','Yelahanka'),
('404','267','H.D. Kote'),
('405','267','Hunsur'),
('406','267','K.R. Nagar'),
('407','267','Mysuru'),
('408','267','Nanjangud'),
('409','267','Periyapatna'),
('410','267','T. Narasipur'),
('411','248','Athani'),
('412','248','Bailhongal'),
('413','248','Belagavi'),
('414','248','Chikodi'),
('415','248','Gokak'),
('416','248','Hukkeri'),
('417','248','Khanapur'),
('418','248','Raibag'),
('419','248','Ramdurg'),
('420','248','Savadatti'),
('421','274','Basavana Bagewadi'),
('422','274','Bijapur'),
('423','274','Indi'),
('424','274','Muddebihal'),
('425','274','Sindagi'),
('426','258','Dharwad'),
('427','258','Hubli'),
('428','258','Kalghatgi'),
('429','258','Navalgund'),
('430','258','Kundgol'),
('431','526','Ambattur'),
('432','526','Alandur'),
('433','526','Egmore'),
('434','526','Fort St. George'),
('435','526','Mambalam'),
('436','526','Perambur'),
('437','526','Sholinganallur'),
('438','526','Tondiarpet'),
('439','527','Annur'),
('440','527','Coimbatore North'),
('441','527','Coimbatore South'),
('442','527','Mettupalayam'),
('443','527','Pollachi'),
('444','527','Sulur'),
('445','527','Valparai'),
('446','537','Kalligudi'),
('447','537','Madurai East'),
('448','537','Madurai North'),
('449','537','Madurai South'),
('450','537','Madurai West'),
('451','537','Melur'),
('452','537','Peraiyur'),
('453','537','Thiruppuvanam'),
('454','537','Usilampatti'),
('455','537','Vadipatti'),
('456','546','Attur'),
('457','546','Edapadi'),
('458','546','Gangavalli'),
('459','546','Mettur'),
('460','546','Omalur'),
('461','546','Salem'),
('462','546','Sankagiri'),
('463','546','Valapadi'),
('464','546','Yercaud'),
('465','549','Kumbakonam'),
('466','549','Orathanadu'),
('467','549','Papanasam'),
('468','549','Pattukkottai'),
('469','549','Peravurani'),
('470','549','Thanjavur'),
('471','549','Thiruvaiyaru'),
('472','549','Thiruvidaimarudur'),
('473','463','Ajnala'),
('474','463','Amritsar East'),
('475','463','Amritsar North'),
('476','463','Amritsar South'),
('477','463','Amritsar West'),
('478','463','Baba Bakala'),
('479','463','Majitha'),
('480','463','Tarn Taran'),
('481','474','Jagraon'),
('482','474','Khanna'),
('483','474','Ludhiana East'),
('484','474','Ludhiana West'),
('485','474','Payal'),
('486','474','Raikot'),
('487','474','Samrala'),
('488','472','Jalandhar Central'),
('489','472','Jalandhar East'),
('490','472','Jalandhar North'),
('491','472','Jalandhar West'),
('492','472','Nakodar'),
('493','472','Phillaur'),
('494','472','Shahkot'),
('495','480','Nabha'),
('496','480','Patiala'),
('497','480','Rajpura'),
('498','480','Samana'),
('499','480','Sanaur'),
('500','465','Bathinda'),
('501','465','Phul'),
('502','465','Rampura Phul'),
('503','465','Sangat'),
('504','465','Talwandi Sabo'),
('505','500','Amer'),
('506','500','Bassi'),
('507','500','Chaksu'),
('508','500','Jaipur North'),
('509','500','Jaipur South'),
('510','500','Kotputli'),
('511','500','Phagi'),
('512','500','Sambhar'),
('513','500','Sanganer'),
('514','500','Shahpura'),
('515','500','Viratnagar'),
('516','505','Bhopalgarh'),
('517','505','Bilara'),
('518','505','Jodhpur North'),
('519','505','Jodhpur South'),
('520','505','Luni'),
('521','505','Mandore'),
('522','505','Osian'),
('523','505','Phalodi'),
('524','505','Shergarh'),
('525','517','Girwa'),
('526','517','Gogunda'),
('527','517','Jhadol'),
('528','517','Kherwara'),
('529','517','Kotra'),
('530','517','Lasadiya'),
('531','517','Mavli'),
('532','517','Sarada'),
('533','517','Vallabhnagar'),
('534','507','Digod'),
('535','507','Itawa'),
('536','507','Kanwas'),
('537','507','Kota North'),
('538','507','Kota South'),
('539','507','Ladpura'),
('540','507','Pipalda'),
('541','507','Sangod'),
('542','492','Bikaner'),
('543','492','Chhatargarh'),
('544','492','Dungargarh'),
('545','492','Khajuwala'),
('546','492','Kolayat'),
('547','492','Loonkaransar'),
('548','492','Nokha'),
('549','492','Poogal'),
('550','651','Lucknow'),
('551','651','Malihabad'),
('552','651','Mohanlalganj'),
('553','651','Bakshi Ka Talab'),
('554','651','Sarojininagar'),
('555','603','Agra'),
('556','603','Bah'),
('557','603','Etmadpur'),
('558','603','Fatehabad'),
('559','603','Fatehpur Sikri'),
('560','603','Kheragarh'),
('561','603','Kiraoli'),
('562','645','Bilhaur'),
('563','645','Ghatampur'),
('564','645','Kanpur'),
('565','645','Kalyanpur'),
('566','645','Rsikesh'),
('567','677','Varanasi'),
('568','677','Pindra'),
('569','677','Rajatalab'),
('570','677','Sewapuri'),
('571','663','Allahabad'),
('572','663','Bara'),
('573','663','Handia'),
('574','663','Karchana'),
('575','663','Koraon'),
('576','663','Meja'),
('577','663','Phulpur'),
('578','663','Soraon'),
('579','657','Hapur'),
('580','657','Meerut'),
('581','657','Mawana'),
('582','657','Sardhana'),
('583','657','Modinagar'),
('584','632','Ghaziabad'),
('585','632','Loni'),
('586','632','Modinagar'),
('587','632','Muradnagar'),
('588','655','Chhata'),
('589','655','Govardhan'),
('590','655','Mathura'),
('591','655','Mant'),
('592','655','Nandgaon'),
('593','655','Vrindavan'),
('594','702','Kolkata'),
('595','706','Barasat'),
('596','706','Barrackpore'),
('597','706','Basirhat'),
('598','706','Bongaon'),
('599','706','Deganga'),
('600','706','Gaighata');

INSERT IGNORE INTO `talukas` (`id`,`district_id`,`name`) VALUES
('601','706','Habra'),
('602','706','Haroa'),
('603','706','Hingalganj'),
('604','706','Rajarhat'),
('605','706','Sandeshkhali'),
('606','712','Baruipur'),
('607','712','Bishnupur'),
('608','712','Canning'),
('609','712','Diamond Harbour'),
('610','712','Gosaba'),
('611','712','Jaynagar'),
('612','712','Kakdwip'),
('613','712','Kulpi'),
('614','712','Mathurapur'),
('615','712','Namkhana'),
('616','712','Patharpratima'),
('617','698','Amta'),
('618','698','Bagnan'),
('619','698','Bally-Jagachha'),
('620','698','Domjur'),
('621','698','Jagatballavpur'),
('622','698','Panchla'),
('623','698','Sankrail'),
('624','698','Uluberia'),
('625','697','Arambag'),
('626','697','Chandannagar'),
('627','697','Goghat'),
('628','697','Haripal'),
('629','697','Khanakul'),
('630','697','Pursurah'),
('631','697','Serampore'),
('632','697','Singur'),
('633','697','Tarakeswar'),
('634','708','Belda'),
('635','708','Dantan'),
('636','708','Debra'),
('637','708','Ghatal'),
('638','708','Keshpur'),
('639','708','Medinipur'),
('640','708','Narayangarh'),
('641','708','Pingla'),
('642','708','Sabang'),
('643','708','Salbani'),
('644','108','Athmalgola'),
('645','108','Bakhtiyarpur'),
('646','108','Barh'),
('647','108','Bihta'),
('648','108','Danapur'),
('649','108','Dulhin Bazar'),
('650','108','Fatwah'),
('651','108','Ghoswari'),
('652','108','Khusrupur'),
('653','108','Maner'),
('654','108','Masaurhi'),
('655','108','Naubatpur'),
('656','108','Paliganj'),
('657','108','Patna Sahib'),
('658','108','Phulwari'),
('659','108','Sampatchak'),
('660','105','Aurai'),
('661','105','Bochahan'),
('662','105','Gaighat'),
('663','105','Kanti'),
('664','105','Kurhani'),
('665','105','Maniyari'),
('666','105','Motipur'),
('667','105','Mushari'),
('668','105','Paroo'),
('669','105','Sahebganj'),
('670','105','Saraiya'),
('671','105','Minapur'),
('672','105','Muraul'),
('673','93','Amas'),
('674','93','Atri'),
('675','93','Barachatti'),
('676','93','Belaganj'),
('677','93','Bodh Gaya'),
('678','93','Dobhi'),
('679','93','Gurua'),
('680','93','Gaya'),
('681','93','Imamganj'),
('682','93','Khizarsarai'),
('683','93','Konch'),
('684','93','Manpur'),
('685','93','Mohanpur'),
('686','93','Paraiya'),
('687','93','Sherghati'),
('688','93','Tekari'),
('689','93','Wazirganj'),
('690','88','Bihpur'),
('691','88','Bhagalpur'),
('692','88','Gopalpur'),
('693','88','Jagdishpur'),
('694','88','Kahalgaon'),
('695','88','Kharik'),
('696','88','Naugachhia'),
('697','88','Nathpur'),
('698','88','Sanhaula'),
('699','88','Shahkund'),
('700','88','Sultanganj'),
('701','298','Bhopal'),
('702','298','Berasia'),
('703','298','Huzur'),
('704','298','Phanda'),
('705','311','Depalpur'),
('706','311','Indore'),
('707','311','Mhow'),
('708','311','Sanwer'),
('709','312','Jabalpur'),
('710','312','Kundam'),
('711','312','Patan'),
('712','312','Panagar'),
('713','312','Shahpura'),
('714','312','Sihora'),
('715','308','Bhitarwar'),
('716','308','Dabra'),
('717','308','Gwalior'),
('718','308','Morar'),
('719','308','Pichhore'),
('720','339','Badnagar'),
('721','339','Ghattia'),
('722','339','Khachrod'),
('723','339','Mahidpur'),
('724','339','Nagda'),
('725','339','Tarana'),
('726','339','Ujjain'),
('727','328','Banda'),
('728','328','Bina'),
('729','328','Deori'),
('730','328','Kesli'),
('731','328','Khurai'),
('732','328','Rahatgarh'),
('733','328','Rehli'),
('734','328','Sagar'),
('735','327','Gangeo'),
('736','327','Gurh'),
('737','327','Hanumana'),
('738','327','Huzur'),
('739','327','Mauganj'),
('740','327','Rewa'),
('741','327','Sirmour'),
('742','327','Teonthar'),
('743','327','Tyonthar'),
('744','146','Arang'),
('745','146','Abhanpur'),
('746','146','Baloda Bazar'),
('747','146','Dharsiwa'),
('748','146','Raipur'),
('749','130','Bhilai'),
('750','130','Durg'),
('751','130','Patan'),
('752','127','Bilaspur'),
('753','127','Kotba'),
('754','127','Mungeli'),
('755','127','Takhatpur'),
('756','138','Katghora'),
('757','138','Korba'),
('758','138','Pali'),
('759','138','Kartala'),
('760','241','Angara'),
('761','241','Bero'),
('762','241','Bundu'),
('763','241','Chanho'),
('764','241','Kanke'),
('765','241','Lapung'),
('766','241','Mandar'),
('767','241','Namkum'),
('768','241','Ormanjhi'),
('769','241','Ratu'),
('770','241','Silli'),
('771','241','Sonahatu'),
('772','241','Tamar'),
('773','225','Baghmara'),
('774','225','Baliapur'),
('775','225','Dhanbad'),
('776','225','Jharia'),
('777','225','Nirsa'),
('778','225','Topchanchi'),
('779','222','Bokaro'),
('780','222','Chas'),
('781','222','Chandankiyari'),
('782','222','Gomia'),
('783','222','Jaridih'),
('784','222','Kasmar'),
('785','222','Nawadih'),
('786','222','Peterbar'),
('787','227','Baharagora'),
('788','227','Boram'),
('789','227','Chaibasa'),
('790','227','Dhalbhumgarh'),
('791','227','Ghatsila'),
('792','227','Jamshedpur'),
('793','227','Patamda'),
('794','451','Balianta'),
('795','451','Balipatna'),
('796','451','Bhubaneswar'),
('797','451','Bolagarh'),
('798','451','Chilika'),
('799','451','Jatni'),
('800','451','Khordha');

INSERT IGNORE INTO `talukas` (`id`,`district_id`,`name`) VALUES
('801','451','Kujang'),
('802','451','Tangi-Chhatia'),
('803','439','Athagarh'),
('804','439','Athamallik'),
('805','439','Banki'),
('806','439','Baramba'),
('807','439','Balikuda'),
('808','439','Cuttack'),
('809','439','Dampara'),
('810','439','Kantapada'),
('811','439','Mahanga'),
('812','439','Narsinghpur'),
('813','439','Niali'),
('814','439','Nischintakoili'),
('815','439','Salepur'),
('816','439','Tigiria'),
('817','443','Asika'),
('818','443','Bhanjanagar'),
('819','443','Berhampur'),
('820','443','Buguda'),
('821','443','Chhatrapur'),
('822','443','Chikiti'),
('823','443','Digapahandi'),
('824','443','Hinjili'),
('825','443','Jagannathprasad'),
('826','443','Kabisuryanagar'),
('827','443','Khalikote'),
('828','443','Kodala'),
('829','443','Kukudakhandi'),
('830','443','Patrapur'),
('831','443','Polasara'),
('832','443','Purusottampur'),
('833','443','Sanakhemundi'),
('834','443','Sorada'),
('835','458','Astaranga'),
('836','458','Brahmagiri'),
('837','458','Delanga'),
('838','458','Gop'),
('839','458','Kakatpur'),
('840','458','Kanas'),
('841','458','Konark'),
('842','458','Krushnaprasad'),
('843','458','Nimapara'),
('844','458','Puri'),
('845','458','Satyabadi');

SET FOREIGN_KEY_CHECKS = 1;
