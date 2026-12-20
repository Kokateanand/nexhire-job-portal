<?php
/**
 * NexHire - Enterprise Growth, Payments, Calendar, Company Teams, Referrals & PWA Web Push Migration
 * Idempotently upgrades both primary (`nexhire_db`) and testing (`nexhire_testing`) databases if present.
 */

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/RowLevelSecurity.php';

if (!function_exists('runEnterpriseMigrationOnDsn')) {
function runEnterpriseMigrationOnDsn(PDO $db, string $dbLabel): void {
    echo "Migrating [{$dbLabel}]...\n";

    // 1. email_queue: add attachments_json column
    $colEq = $db->query("SHOW COLUMNS FROM `email_queue` LIKE 'attachments_json'")->fetch();
    if (!$colEq) {
        $db->exec("ALTER TABLE `email_queue` ADD COLUMN `attachments_json` LONGTEXT NULL AFTER `body_html`");
    }

    // 2. subscription_plans: add max_team_seats column
    $colPlanSeats = $db->query("SHOW COLUMNS FROM `subscription_plans` LIKE 'max_team_seats'")->fetch();
    if (!$colPlanSeats) {
        $db->exec("ALTER TABLE `subscription_plans` ADD COLUMN `max_team_seats` INT UNSIGNED NOT NULL DEFAULT 3 AFTER `urgent_jobs`");
        $db->exec("UPDATE `subscription_plans` SET `max_team_seats` = CASE WHEN price >= 5000 THEN 20 WHEN price >= 1000 THEN 10 WHEN price > 0 THEN 5 ELSE 2 END");
    }

    // 3. users: add referral_code & referred_by_user_id columns
    $colRefCode = $db->query("SHOW COLUMNS FROM `users` LIKE 'referral_code'")->fetch();
    if (!$colRefCode) {
        $db->exec("ALTER TABLE `users` ADD COLUMN `referral_code` VARCHAR(32) NULL AFTER `last_login_ip`, ADD UNIQUE INDEX `uk_users_referral_code` (`referral_code`)");
    }
    $colRefBy = $db->query("SHOW COLUMNS FROM `users` LIKE 'referred_by_user_id'")->fetch();
    if (!$colRefBy) {
        $db->exec("ALTER TABLE `users` ADD COLUMN `referred_by_user_id` INT UNSIGNED NULL AFTER `referral_code`, ADD INDEX `idx_users_referred_by` (`referred_by_user_id`)");
    }

    // Backfill referral codes cleanly for existing users lacking one
    $usersWithoutRef = $db->query("SELECT id FROM users WHERE referral_code IS NULL OR referral_code = ''")->fetchAll(PDO::FETCH_COLUMN);
    $updRef = $db->prepare("UPDATE users SET referral_code = ? WHERE id = ?");
    foreach ($usersWithoutRef as $uid) {
        $code = 'NH' . strtoupper(substr(hash('sha256', $uid . '_' . (defined('APP_KEY') ? APP_KEY : 'nexhire')), 0, 6));
        try {
            $updRef->execute([$code, (int)$uid]);
        } catch (Throwable $e) {
            $updRef->execute(['NH' . strtoupper(bin2hex(random_bytes(3))), (int)$uid]);
        }
    }

    // 4. company_team_members table
    $db->exec("
        CREATE TABLE IF NOT EXISTS `company_team_members` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `company_id` INT UNSIGNED NOT NULL,
            `user_id` INT UNSIGNED NULL,
            `invited_by` INT UNSIGNED NULL,
            `email` VARCHAR(150) NOT NULL,
            `full_name` VARCHAR(120) NULL,
            `team_role` ENUM('owner','admin','hiring_manager','interviewer') NOT NULL DEFAULT 'hiring_manager',
            `permissions_json` TEXT NULL,
            `invite_token` VARCHAR(100) NULL,
            `status` ENUM('pending','active','revoked','declined') NOT NULL DEFAULT 'pending',
            `invited_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `accepted_at` DATETIME NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uk_ctm_company_email` (`company_id`, `email`),
            UNIQUE KEY `uk_ctm_invite_token` (`invite_token`),
            KEY `idx_ctm_user_status` (`user_id`, `status`),
            KEY `idx_ctm_company_status` (`company_id`, `status`),
            CONSTRAINT `fk_ctm_company` FOREIGN KEY (`company_id`) REFERENCES `companies`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_ctm_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Backfill existing company recruiters as active owners/admins if not already present
    $existingRecs = $db->query("
        SELECT rp.user_id, rp.company_id, u.email, u.full_name
        FROM recruiter_profiles rp
        JOIN users u ON u.id = rp.user_id
        WHERE rp.company_id IS NOT NULL AND rp.company_id > 0
        ORDER BY rp.id ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $seenCompanyOwner = [];
    $insTeam = $db->prepare("
        INSERT IGNORE INTO company_team_members
        (company_id, user_id, invited_by, email, full_name, team_role, status, invited_at, accepted_at)
        VALUES (?, ?, ?, ?, ?, ?, 'active', NOW(), NOW())
    ");
    foreach ($existingRecs as $er) {
        $cid = (int)$er['company_id'];
        $role = !isset($seenCompanyOwner[$cid]) ? 'owner' : 'admin';
        $seenCompanyOwner[$cid] = true;
        $insTeam->execute([$cid, (int)$er['user_id'], (int)$er['user_id'], strtolower(trim($er['email'])), $er['full_name'], $role]);
    }

    // 5. credit_wallets & credit_transactions
    $db->exec("
        CREATE TABLE IF NOT EXISTS `credit_wallets` (
            `user_id` INT UNSIGNED NOT NULL PRIMARY KEY,
            `balance` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `lifetime_earned` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `lifetime_spent` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT `fk_cw_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $db->exec("
        CREATE TABLE IF NOT EXISTS `credit_transactions` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `user_id` INT UNSIGNED NOT NULL,
            `type` ENUM('referral_bonus','signup_bonus','admin_adjustment','checkout_redemption','boost_redemption','ad_redemption','refund') NOT NULL,
            `amount` DECIMAL(10,2) NOT NULL,
            `balance_after` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `reference_type` VARCHAR(50) NULL,
            `reference_id` INT UNSIGNED NULL,
            `description` VARCHAR(255) NOT NULL,
            `created_by` INT UNSIGNED NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY `idx_ct_user_created` (`user_id`, `created_at`),
            CONSTRAINT `fk_ct_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 6. referrals
    $db->exec("
        CREATE TABLE IF NOT EXISTS `referrals` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `referrer_id` INT UNSIGNED NOT NULL,
            `referred_user_id` INT UNSIGNED NOT NULL,
            `referral_code` VARCHAR(32) NOT NULL,
            `status` ENUM('pending','qualified','rewarded','rejected') NOT NULL DEFAULT 'pending',
            `referrer_reward` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `referee_reward` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `rewarded_at` DATETIME NULL,
            `ip_address` VARCHAR(45) NULL,
            `notes` VARCHAR(255) NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uk_ref_referred_user` (`referred_user_id`),
            KEY `idx_ref_referrer_status` (`referrer_id`, `status`),
            CONSTRAINT `fk_ref_referrer` FOREIGN KEY (`referrer_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_ref_referred` FOREIGN KEY (`referred_user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 7. push_subscriptions
    $db->exec("
        CREATE TABLE IF NOT EXISTS `push_subscriptions` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `user_id` INT UNSIGNED NOT NULL,
            `endpoint_hash` CHAR(64) NOT NULL,
            `endpoint` TEXT NOT NULL,
            `public_key` VARCHAR(255) NOT NULL,
            `auth_token` VARCHAR(255) NOT NULL,
            `content_encoding` VARCHAR(32) NOT NULL DEFAULT 'aes128gcm',
            `user_agent` VARCHAR(255) NULL,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `fail_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `last_pushed_at` DATETIME NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uk_ps_endpoint_hash` (`endpoint_hash`),
            KEY `idx_ps_user_active` (`user_id`, `is_active`),
            CONSTRAINT `fk_ps_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 8. Register all tables into rls_policies (ensures test_row_level_security_all_tables passes cleanly)
    $allPolicies = \App\Core\RowLevelSecurity::getAllPolicies();
    $insRls = $db->prepare("
        INSERT INTO rls_policies (table_name, rls_enabled, owner_column, tenant_column, public_read, access_roles, write_roles, enforcement_mode, read_policy, write_policy)
        VALUES (:tname, 1, :ocol, :tcol, :pub, :aroles, :wroles, 'strict', :rpol, :wpol)
        ON DUPLICATE KEY UPDATE
            rls_enabled = 1,
            owner_column = VALUES(owner_column),
            tenant_column = VALUES(tenant_column),
            public_read = VALUES(public_read),
            access_roles = VALUES(access_roles),
            write_roles = VALUES(write_roles),
            enforcement_mode = 'strict',
            read_policy = VALUES(read_policy),
            write_policy = VALUES(write_policy)
    ");
    foreach (['company_team_members', 'credit_wallets', 'credit_transactions', 'referrals', 'push_subscriptions'] as $tbl) {
        if (isset($allPolicies[$tbl])) {
            $p = $allPolicies[$tbl];
            $insRls->execute([
                'tname'  => $tbl,
                'ocol'   => $p['owner_column'],
                'tcol'   => $p['tenant_column'],
                'pub'    => !empty($p['public_read']) ? 1 : 0,
                'aroles' => implode(',', $p['access_roles'] ?? ['admin']),
                'wroles' => implode(',', $p['write_roles'] ?? ['admin']),
                'rpol'   => $p['read_policy'],
                'wpol'   => $p['write_policy'],
            ]);
        }
    }

    // 9. Generate EC P-256 VAPID keys once if missing or undecryptable under current APP_KEY
    require_once __DIR__ . '/../../app/Services/WebPushService.php';
    $existingVapidPub = (string)($db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'vapid_public_key' LIMIT 1")->fetchColumn() ?: '');
    $existingVapidPriv = (string)($db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'vapid_private_key' LIMIT 1")->fetchColumn() ?: '');
    $decExistingVapidPriv = ($existingVapidPriv !== '' && function_exists('decryptSettingSecret'))
        ? decryptSettingSecret($existingVapidPriv)
        : $existingVapidPriv;
    $needsVapidGeneration = ($existingVapidPub === '' || $decExistingVapidPriv === '');
    $vapidPub = '';
    $vapidPrivEnc = '';
    if ($needsVapidGeneration && function_exists('openssl_pkey_new')) {
        $res = WebPushService::createEcP256Key();
        if ($res) {
            $details = openssl_pkey_get_details($res);
            $ec = $details['ec'] ?? [];
            if (!empty($ec['x']) && !empty($ec['y']) && !empty($ec['d'])) {
                $x = str_pad($ec['x'], 32, "\0", STR_PAD_LEFT);
                $y = str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
                $d = str_pad($ec['d'], 32, "\0", STR_PAD_LEFT);
                $b64Url = static function (string $bin): string {
                    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
                };
                $vapidPub = $b64Url("\x04" . $x . $y);
                $vapidPrivRaw = $b64Url($d);
                $vapidPrivEnc = function_exists('encryptSettingSecret') ? encryptSettingSecret($vapidPrivRaw) : $vapidPrivRaw;
            }
        }
    }

    // 10. Seed Admin-Controlled site_settings defaults (insert only if missing)
    $defaults = [
        // Payment Gateway Admin Controls
        ['payment_razorpay_enabled', '1', 'payments', 'boolean', 'Enable Razorpay payment gateway checkout'],
        ['payment_stripe_enabled', '1', 'payments', 'boolean', 'Enable Stripe card checkout'],
        ['payment_phonepe_enabled', '1', 'payments', 'boolean', 'Enable PhonePe UPI/wallet checkout'],
        ['payment_allow_wallet_credits', '1', 'payments', 'boolean', 'Allow applying Referral Wallet credits at checkout'],
        ['razorpay_webhook_secret', '', 'payments', 'text', 'Razorpay webhook HMAC secret'],

        // Interview Calendar & .ics Controls
        ['calendar_invites_enabled', '1', 'jobs', 'boolean', 'Master toggle for interview calendar features'],
        ['calendar_ics_attachment_enabled', '1', 'jobs', 'boolean', 'Attach .ics calendar invite file to interview confirmation emails'],
        ['calendar_google_button_enabled', '1', 'jobs', 'boolean', 'Show Add to Google Calendar and .ics buttons in dashboards'],
        ['calendar_default_duration_minutes', '45', 'jobs', 'number', 'Default interview duration in minutes'],
        ['calendar_organizer_name', 'NexHire Interviews', 'jobs', 'text', 'Organizer display name inside .ics invites'],
        ['calendar_organizer_email', 'noreply@nexhire.com', 'jobs', 'text', 'Organizer email inside .ics calendar events'],

        // Company Teams & Collaboration Controls
        ['company_teams_enabled', '1', 'jobs', 'boolean', 'Allow companies to invite HR managers and interviewers'],
        ['company_team_default_max_seats', '5', 'jobs', 'number', 'Default team seats when recruiter has no custom plan quota'],
        ['company_team_allow_panel_auto_invite', '1', 'jobs', 'boolean', 'Allow mentioning and assigning team members on Kanban cards'],

        // Referral & Credit Rewards Controls
        ['referral_program_enabled', '1', 'general', 'boolean', 'Enable Referral & Credit Rewards Program'],
        ['referral_referrer_reward', '100', 'general', 'number', 'Credit reward (INR value) awarded to referrer'],
        ['referral_referee_reward', '50', 'general', 'number', 'Welcome bonus credits awarded to referred new user'],
        ['referral_reward_trigger', 'verified', 'general', 'text', 'Trigger timing: verified (after OTP/KYC) or signup (immediate)'],
        ['referral_max_monthly_per_user', '20', 'general', 'number', 'Maximum rewarded referrals per user each calendar month'],
        ['wallet_max_checkout_discount_pct', '100', 'payments', 'number', 'Maximum % of checkout payable using wallet credits (1-100)'],

        // PWA & Pure-PHP Web Push Controls
        ['pwa_enabled', '1', 'general', 'boolean', 'Enable Progressive Web App service worker registration'],
        ['pwa_offline_cache_enabled', '1', 'general', 'boolean', 'Cache static assets and saved jobs for offline access'],
        ['web_push_enabled', '1', 'realtime', 'boolean', 'Master switch for browser/mobile Web Push notifications'],
        ['web_push_messages_enabled', '1', 'realtime', 'boolean', 'Send Web Push alerts for new chat messages'],
        ['web_push_interviews_enabled', '1', 'realtime', 'boolean', 'Send Web Push alerts for scheduled interviews'],
        ['web_push_job_alerts_enabled', '1', 'realtime', 'boolean', 'Send Web Push alerts for matching jobs'],
        ['web_push_applications_enabled', '1', 'realtime', 'boolean', 'Send Web Push alerts for application updates'],
        ['vapid_subject', 'mailto:admin@nexhire.com', 'realtime', 'text', 'VAPID contact mailto URI or site URL'],
        ['webrtc_turn_enabled', '1', 'realtime', 'boolean', 'Enable WebRTC TURN relay server configuration'],
        ['stun_urls', 'stun:stun.l.google.com:19302, stun:stun1.l.google.com:19302, stun:global.stun.twilio.com:3478', 'realtime', 'textarea', 'Comma-separated STUN server URLs for WebRTC'],
        ['turn_ttl', '3600', 'realtime', 'number', 'Time-limited Coturn HMAC credential lifetime in seconds'],

        // XML Sitemap Mode & Per-Module Controls
        ['sitemap_mode', 'master', 'seo', 'text', 'Sitemap architecture: master (unified single urlset) or individual (sitemapindex + sub-sitemaps)'],
        ['sitemap_include_pages', '1', 'seo', 'boolean', 'Include core public static pages in XML sitemap'],
        ['sitemap_include_tools', '1', 'seo', 'boolean', 'Include public Career & AI tools in XML sitemap'],
        ['sitemap_include_jobs', '1', 'seo', 'boolean', 'Include active jobs in XML sitemap'],
        ['sitemap_include_companies', '1', 'seo', 'boolean', 'Include active verified employers in XML sitemap'],
        ['sitemap_include_categories', '1', 'seo', 'boolean', 'Include job categories in XML sitemap'],
        ['sitemap_include_blogs', '1', 'seo', 'boolean', 'Include published blog posts in XML sitemap'],
        ['sitemap_include_communities', '1', 'seo', 'boolean', 'Include active communities in XML sitemap'],
        ['sitemap_include_interviews', '1', 'seo', 'boolean', 'Include company interview questions in XML sitemap'],

        // Multi-Currency, Job Salary Floor, Legal Metadata, Push Copy & Module Feature Switches
        ['currency_locale', 'en-IN', 'payments', 'text', 'Number formatting locale for currency display (en-IN, en-US, en-GB)'],
        ['min_job_salary', '10000', 'payments', 'number', 'Minimum salary floor enforced when posting or editing jobs (0 for none)'],
        ['company_cin', '', 'contact', 'text', 'Corporate Identification Number (CIN) or Business Registration ID shown on legal pages'],
        ['web_push_welcome_title', '', 'realtime', 'text', 'Custom title shown in test/welcome Web Push alerts'],
        ['web_push_welcome_body', '', 'realtime', 'text', 'Custom message body shown in test/welcome Web Push alerts'],
        ['module_communities_enabled', '1', 'modules', 'boolean', 'Enable Communities & Forums module'],
        ['module_tools_enabled', '1', 'modules', 'boolean', 'Enable Career & AI Online Tools module'],
        ['module_resume_builder_enabled', '1', 'modules', 'boolean', 'Enable ATS Resume Builder workspace'],
        ['module_interview_questions_enabled', '1', 'modules', 'boolean', 'Enable Crowdsourced Interview Questions module'],
        ['module_salary_insights_enabled', '1', 'modules', 'boolean', 'Enable Salary Insights guide module'],
        ['module_govt_jobs_enabled', '1', 'modules', 'boolean', 'Enable Government / Sarkari Jobs directory'],
        ['module_internships_enabled', '1', 'modules', 'boolean', 'Enable Internships directory'],
        ['module_ads_enabled', '1', 'modules', 'boolean', 'Enable Employer Self-Service Advertising marketplace'],
        ['module_profile_boost_enabled', '1', 'modules', 'boolean', 'Enable Job Seeker Profile Boost promotions'],
    ];

    $insSet = $db->prepare("
        INSERT IGNORE INTO site_settings (setting_key, setting_value, setting_group, setting_type, description)
        VALUES (?, ?, ?, ?, ?)
    ");
    foreach ($defaults as $row) {
        $insSet->execute($row);
    }

    // hostinger_ready_database.sql / install_schema.php pre-seed empty VAPID placeholders;
    // populate generated keys when missing, empty, or undecryptable under APP_KEY.
    if ($vapidPub !== '') {
        $upsertVapid = $db->prepare("
            INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type, description)
            VALUES (?, ?, 'realtime', 'text', ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ");
        $upsertVapid->execute(['vapid_public_key', $vapidPub, 'EC P-256 public key for Web Push subscriptions']);
        $upsertVapid->execute(['vapid_private_key', $vapidPrivEnc, 'Encrypted EC P-256 VAPID private key']);
    }

    // Normalize non-secret WebRTC TURN settings if previously encrypted by a foreign APP_KEY
    foreach (['webrtc_turn_enabled' => '1', 'turn_ttl' => '3600'] as $nKey => $nDefault) {
        $nVal = (string)($db->query("SELECT setting_value FROM site_settings WHERE setting_key = " . $db->quote($nKey) . " LIMIT 1")->fetchColumn() ?: '');
        if ($nVal !== '' && (str_starts_with($nVal, 'enc2:') || str_starts_with($nVal, 'enc:'))) {
            $dec = function_exists('decryptSettingSecret') ? decryptSettingSecret($nVal) : '';
            $clean = ($dec !== '') ? $dec : $nDefault;
            $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = ?")->execute([$clean, $nKey]);
        }
    }

    // Remove legacy language switcher menus if any exist cleanly
    $db->exec("DELETE FROM menus WHERE link_path LIKE '/language%' OR link_path LIKE '/lang/%'");

    // 11. Email templates for Interview .ics, Panelists, Team Invites, and Referral Rewards
    $templates = [
        [
            'key' => 'interview_scheduled',
            'slug' => 'interview-scheduled',
            'name' => 'Interview Scheduled Notification',
            'subject' => 'Interview Scheduled: {{job_title}} at {{company_name}} ({{date}})',
            'body' => '<div style="font-family:Inter,Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#f8fafc;border-radius:12px;"><h2 style="color:#4f46e5;margin-top:0;">Interview Confirmed</h2><p>Hi <strong>{{seeker_name}}</strong>,</p><p>Your interview for <strong>{{job_title}}</strong> at <strong>{{company_name}}</strong> has been scheduled.</p><div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:16px;margin:16px 0;"><p style="margin:4px 0;"><strong>Date:</strong> {{date}}</p><p style="margin:4px 0;"><strong>Time:</strong> {{time}}</p><p style="margin:4px 0;"><strong>Format:</strong> {{type}}</p><p style="margin:4px 0;"><strong>Join / Location:</strong> {{meeting_link}}</p></div><p>{{notes}}</p><p style="margin:20px 0;"><a href="{{meeting_link}}" style="background:#4f46e5;color:#fff;padding:10px 20px;border-radius:8px;text-decoration:none;font-weight:700;">Join Interview</a> &nbsp; <a href="{{google_calendar_url}}" style="background:#0f172a;color:#fff;padding:10px 20px;border-radius:8px;text-decoration:none;font-weight:700;">Add to Google Calendar</a></p><p style="font-size:12px;color:#64748b;">A standard <code>.ics</code> calendar invitation is attached to this email.</p></div>',
            'vars' => '["seeker_name","job_title","company_name","date","time","type","meeting_link","notes","google_calendar_url"]'
        ],
        [
            'key' => 'interview_panel_invitation',
            'slug' => 'interview-panel-invitation',
            'name' => 'Interview Panelist Invitation',
            'subject' => 'Panel Invite: Interviewing {{candidate_name}} for {{job_title}}',
            'body' => '<div style="font-family:Inter,Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#f8fafc;border-radius:12px;"><h2 style="color:#4f46e5;margin-top:0;">Interview Panel Invitation</h2><p>Hello <strong>{{panelist_name}}</strong>,</p><p>You have been invited as <strong>{{role_title}}</strong> for the interview of <strong>{{candidate_name}}</strong> ({{job_title}} at {{company_name}}).</p><div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:16px;margin:16px 0;"><p style="margin:4px 0;"><strong>Date &amp; Time:</strong> {{date}} at {{time}}</p><p style="margin:4px 0;"><strong>Panel Join Link:</strong> <a href="{{panel_join_url}}">{{panel_join_url}}</a></p></div><p><a href="{{panel_join_url}}" style="background:#4f46e5;color:#fff;padding:10px 20px;border-radius:8px;text-decoration:none;font-weight:700;">Open Panel Room</a> &nbsp; <a href="{{google_calendar_url}}" style="background:#0f172a;color:#fff;padding:10px 20px;border-radius:8px;text-decoration:none;font-weight:700;">Add to Google Calendar</a></p></div>',
            'vars' => '["panelist_name","role_title","candidate_name","job_title","company_name","date","time","panel_join_url","google_calendar_url"]'
        ],
        [
            'key' => 'team_invitation',
            'slug' => 'team-invitation',
            'name' => 'Company Team Seat Invitation',
            'subject' => 'You are invited to join {{company_name}} hiring team on {{site_name}}',
            'body' => '<div style="font-family:Inter,Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#f8fafc;border-radius:12px;"><h2 style="color:#4f46e5;margin-top:0;">Team Collaboration Invite</h2><p>Hi <strong>{{invitee_name}}</strong>,</p><p><strong>{{inviter_name}}</strong> has invited you to join <strong>{{company_name}}</strong> as a <strong>{{team_role}}</strong> on {{site_name}}.</p><p style="margin:24px 0;"><a href="{{accept_url}}" style="background:#4f46e5;color:#fff;padding:12px 24px;border-radius:8px;text-decoration:none;font-weight:700;">Accept Team Invitation</a></p><p style="font-size:12px;color:#64748b;">Or open: {{accept_url}}</p></div>',
            'vars' => '["invitee_name","inviter_name","company_name","team_role","accept_url","site_name"]'
        ],
        [
            'key' => 'referral_reward',
            'slug' => 'referral-reward',
            'name' => 'Referral Credit Reward Notification',
            'subject' => 'You earned {{currency_symbol}}{{reward_amount}} in {{site_name}} Wallet Credits!',
            'body' => '<div style="font-family:Inter,Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#f8fafc;border-radius:12px;"><h2 style="color:#10b981;margin-top:0;">Referral Credit Credited!</h2><p>Hi <strong>{{user_name}}</strong>,</p><p>Great news! You just received <strong>{{currency_symbol}}{{reward_amount}}</strong> in {{site_name}} wallet credits ({{reason}}).</p><p>Your current wallet balance is <strong>{{currency_symbol}}{{new_balance}}</strong>. Apply credits at checkout for profile boosts, job promotions, or subscription upgrades.</p></div>',
            'vars' => '["user_name","reward_amount","reason","new_balance","site_name","currency_symbol"]'
        ],
        [
            'key' => 'otp',
            'slug' => 'otp-verification',
            'name' => 'OTP Security Verification Code',
            'subject' => 'Your {{site_name}} Security Code: {{otp}}',
            'body' => '<div style="font-family:Inter,Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#f8fafc;border-radius:12px;"><h2 style="color:#4f46e5;margin-top:0;">Verification Code</h2><p>Your one-time security code for <strong>{{purpose}}</strong> is:</p><h1 style="color:#4f46e5;letter-spacing:4px;margin:12px 0;">{{otp}}</h1><p style="font-size:13px;color:#64748b;">This code expires shortly. Never share your OTP with anyone.</p></div>',
            'vars' => '["otp","purpose","site_name"]'
        ],
        [
            'key' => 'interview_invite',
            'slug' => 'interview-invite',
            'name' => 'Direct Interview Room Invitation',
            'subject' => 'Interview Invitation: {{job_title}}',
            'body' => '<div style="font-family:Inter,Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#f8fafc;border-radius:12px;"><h2 style="color:#4f46e5;margin-top:0;">You Have Been Invited to an Interview!</h2><p>Hello <strong>{{name}}</strong>,</p><p>You have an interview scheduled for <strong>{{job_title}}</strong> on {{site_name}}.</p><p><strong>Scheduled Time:</strong> {{scheduled_at}}</p><p style="margin:20px 0;"><a href="{{room_url}}" style="background:#059669;color:#fff;padding:12px 24px;border-radius:8px;text-decoration:none;font-weight:700;">Join Interview Room</a> &nbsp; <a href="{{google_calendar_url}}" style="background:#4f46e5;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:700;">Add to Google Calendar</a></p></div>',
            'vars' => '["name","job_title","scheduled_at","room_url","google_calendar_url","site_name"]'
        ],
        [
            'key' => 'payment_receipt',
            'slug' => 'payment-receipt',
            'name' => 'Payment Confirmation Receipt',
            'subject' => 'Payment Receipt: {{site_name}} {{plan_name}} Plan',
            'body' => '<div style="font-family:Inter,Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#f8fafc;border-radius:12px;"><h2 style="color:#4f46e5;margin-top:0;">Payment Confirmation</h2><p>Hello <strong>{{name}}</strong>,</p><p>We received your payment of <strong>{{amount}}</strong> for the <strong>{{plan_name}}</strong> plan on {{site_name}}.</p><p><strong>Invoice ID:</strong> {{invoice_id}}</p><p style="margin:20px 0;"><a href="{{site_url}}/recruiter/invoices" style="background:#4f46e5;color:#fff;padding:10px 20px;border-radius:8px;text-decoration:none;font-weight:700;">View Invoices</a></p></div>',
            'vars' => '["name","plan_name","amount","invoice_id","site_name","site_url"]'
        ],
    ];
    $insTpl = $db->prepare("
        INSERT IGNORE INTO email_templates (template_key, slug, name, subject, body, variables, is_active)
        VALUES (:k, :s, :n, :sub, :b, :v, 1)
    ");
    foreach ($templates as $tpl) {
        $insTpl->execute([
            'k' => $tpl['key'], 's' => $tpl['slug'], 'n' => $tpl['name'],
            'sub' => $tpl['subject'], 'b' => $tpl['body'], 'v' => $tpl['vars']
        ]);
    }
    // Upgrade legacy hardcoded ₹ placeholder in referral_reward template if untouched
    $db->prepare("UPDATE email_templates SET subject = :sub, body = :b, variables = :v WHERE (template_key = 'referral_reward' OR slug = 'referral-reward') AND body LIKE '%₹{{reward_amount}}%'")
       ->execute([
           'sub' => 'You earned {{currency_symbol}}{{reward_amount}} in {{site_name}} Wallet Credits!',
           'b'   => '<div style="font-family:Inter,Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#f8fafc;border-radius:12px;"><h2 style="color:#10b981;margin-top:0;">Referral Credit Credited!</h2><p>Hi <strong>{{user_name}}</strong>,</p><p>Great news! You just received <strong>{{currency_symbol}}{{reward_amount}}</strong> in {{site_name}} wallet credits ({{reason}}).</p><p>Your current wallet balance is <strong>{{currency_symbol}}{{new_balance}}</strong>. Apply credits at checkout for profile boosts, job promotions, or subscription upgrades.</p></div>',
           'v'   => '["user_name","reward_amount","reason","new_balance","site_name","currency_symbol"]'
       ]);

    // Ensure pages table has optional subtitle & version_label columns for Admin Legal/CMS overrides
    try {
        $pageCols = $db->query("DESCRIBE pages")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('subtitle', $pageCols, true)) {
            $db->exec("ALTER TABLE pages ADD COLUMN subtitle varchar(300) DEFAULT NULL AFTER slug");
        }
        if (!in_array('version_label', $pageCols, true)) {
            $db->exec("ALTER TABLE pages ADD COLUMN version_label varchar(80) DEFAULT NULL AFTER subtitle");
        }
    } catch (Throwable $e) {
        error_log("pages migration column alter note: " . $e->getMessage());
    }

    // 12. Ensure Recruiter Team & Referrals menu items exist idempotently & without section order collision
    $db->exec("UPDATE menus SET sort_order = 19 WHERE menu_group = 'recruiter_dashboard' AND link_path = '#section:Activity & Account' AND sort_order <= 18");
    $db->exec("UPDATE menus SET sort_order = 20 WHERE menu_group = 'recruiter_dashboard' AND link_path = '/notifications' AND sort_order <= 19");
    $db->exec("UPDATE menus SET sort_order = 21 WHERE menu_group = 'recruiter_dashboard' AND link_path = '/recruiter/settings' AND sort_order <= 20");
    $menuSeeds = [
        ['recruiter_dashboard', 'Team & Seats', '/recruiter/team', 'fas fa-users-cog', 10],
        ['recruiter_dashboard', 'Refer & Earn', '/recruiter/referrals', 'fas fa-gift', 18],
        ['seeker_dashboard', 'Refer & Earn', '/seeker/referrals', 'fas fa-gift', 19],
    ];
    $chkMenu = $db->prepare("SELECT id FROM menus WHERE menu_group = ? AND link_path = ? LIMIT 1");
    $insMenu = $db->prepare("INSERT INTO menus (menu_group, label, link_path, icon_class, sort_order, is_active) VALUES (?, ?, ?, ?, ?, 1)");
    foreach ($menuSeeds as $ms) {
        $chkMenu->execute([$ms[0], $ms[2]]);
        if (!$chkMenu->fetch()) {
            $insMenu->execute($ms);
        }
    }

    if (class_exists('Cache')) {
        Cache::forget('site_settings_all');
        Cache::forget('menus_recruiter_dashboard');
        Cache::forget('menus_seeker_dashboard');
    }

    echo "Migrated [{$dbLabel}] successfully.\n";
}
}

// Execute against the currently configured database connection only so APP_KEY-encrypted settings
// are never re-encrypted across environments (e.g., local .env vs testing .env.testing).
try {
    runEnterpriseMigrationOnDsn(getDB(), DB_NAME);
} catch (Throwable $e) {
    echo "MIGRATION ERROR [" . DB_NAME . "]: " . $e->getMessage() . " in line " . $e->getLine() . "\n";
    exit(1);
}
