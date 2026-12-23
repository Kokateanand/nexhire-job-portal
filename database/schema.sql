-- NexHire Authoritative Database Schema Export
-- Synchronized from schema + migrations: 2026-12-20 16:48:51 UTC
-- Edition: 3.1.0 Enterprise Schema (125 Tables, 1465 Columns)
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
  KEY `idx_jobs_comp_status_del` (`company_id`,`status`,`deleted_at`),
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

SET FOREIGN_KEY_CHECKS = 1;
