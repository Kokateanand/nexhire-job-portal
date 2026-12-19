<?php
/**
 * NexHire Migration: Database Integrity, Foreign Key Constraints & Performance Indexes
 * 
 * 1. Safe pre-cleanup of dangling orphan foreign references (sets invalid foreign IDs to NULL).
 * 2. Foreign key column type alignment (INT(10) UNSIGNED, SMALLINT(5) UNSIGNED).
 * 3. Idempotent relational foreign key constraints across all core entities.
 * 4. High-performance composite indexes for applicant queries, interview lookups, and unread counters.
 * 5. Normalization of migration tracking tables.
 */

$db = getDB();

// 1. Normalize existing migration tracking tables: strip .php suffixes and deduplicate
try {
    $rows = $db->query("SELECT id, migration, batch FROM migration_history")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        $canon = basename($r['migration'], '.php');
        if ($canon !== $r['migration']) {
            $db->prepare("UPDATE IGNORE migration_history SET migration = ? WHERE id = ?")->execute([$canon, $r['id']]);
            $db->prepare("DELETE FROM migration_history WHERE id = ? AND migration LIKE '%.php'")->execute([$r['id']]);
        }
    }
    $rows2 = $db->query("SELECT id, migration, batch FROM migrations")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows2 as $r) {
        $canon = basename($r['migration'], '.php');
        if ($canon !== $r['migration']) {
            $db->prepare("UPDATE IGNORE migrations SET migration = ? WHERE id = ?")->execute([$canon, $r['id']]);
            $db->prepare("DELETE FROM migrations WHERE id = ? AND migration LIKE '%.php'")->execute([$r['id']]);
        }
    }
} catch (\Throwable $e) {
    error_log("Notice: Migration table normalization in migration 003: " . $e->getMessage());
}

// 2. Safe pre-cleanup of dangling invalid orphan IDs before adding foreign key constraints
try {
    // Companies taluka_id / village_id orphans
    $db->exec("UPDATE companies c LEFT JOIN talukas t ON c.taluka_id = t.id SET c.taluka_id = NULL WHERE c.taluka_id IS NOT NULL AND c.taluka_id != 0 AND t.id IS NULL");
    $db->exec("UPDATE companies c LEFT JOIN villages v ON c.village_id = v.id SET c.village_id = NULL WHERE c.village_id IS NOT NULL AND c.village_id != 0 AND v.id IS NULL");
    $db->exec("UPDATE companies c LEFT JOIN districts d ON c.district_id = d.id SET c.district_id = NULL WHERE c.district_id IS NOT NULL AND c.district_id != 0 AND d.id IS NULL");
    $db->exec("UPDATE companies c LEFT JOIN states s ON c.state_id = s.id SET c.state_id = NULL WHERE c.state_id IS NOT NULL AND c.state_id != 0 AND s.id IS NULL");

    // Jobs taluka_id / village_id orphans
    $db->exec("UPDATE jobs j LEFT JOIN talukas t ON j.taluka_id = t.id SET j.taluka_id = NULL WHERE j.taluka_id IS NOT NULL AND j.taluka_id != 0 AND t.id IS NULL");
    $db->exec("UPDATE jobs j LEFT JOIN villages v ON j.village_id = v.id SET j.village_id = NULL WHERE j.village_id IS NOT NULL AND j.village_id != 0 AND v.id IS NULL");
    $db->exec("UPDATE jobs j LEFT JOIN districts d ON j.district_id = d.id SET j.district_id = NULL WHERE j.district_id IS NOT NULL AND j.district_id != 0 AND d.id IS NULL");
    $db->exec("UPDATE jobs j LEFT JOIN states s ON j.state_id = s.id SET j.state_id = NULL WHERE j.state_id IS NOT NULL AND j.state_id != 0 AND s.id IS NULL");

    // Jobseeker profiles orphans
    $db->exec("UPDATE jobseeker_profiles jp LEFT JOIN talukas t ON jp.taluka_id = t.id SET jp.taluka_id = NULL WHERE jp.taluka_id IS NOT NULL AND jp.taluka_id != 0 AND t.id IS NULL");
    $db->exec("UPDATE jobseeker_profiles jp LEFT JOIN villages v ON jp.village_id = v.id SET jp.village_id = NULL WHERE jp.village_id IS NOT NULL AND jp.village_id != 0 AND v.id IS NULL");
    $db->exec("UPDATE jobseeker_profiles jp LEFT JOIN districts d ON jp.district_id = d.id SET jp.district_id = NULL WHERE jp.district_id IS NOT NULL AND jp.district_id != 0 AND d.id IS NULL");
    $db->exec("UPDATE jobseeker_profiles jp LEFT JOIN states s ON jp.state_id = s.id SET jp.state_id = NULL WHERE jp.state_id IS NOT NULL AND jp.state_id != 0 AND s.id IS NULL");

    // Job alerts orphans
    $db->exec("UPDATE job_alerts ja LEFT JOIN districts d ON ja.district_id = d.id SET ja.district_id = NULL WHERE ja.district_id IS NOT NULL AND ja.district_id != 0 AND d.id IS NULL");
    $db->exec("UPDATE job_alerts ja LEFT JOIN states s ON ja.state_id = s.id SET ja.state_id = NULL WHERE ja.state_id IS NOT NULL AND ja.state_id != 0 AND s.id IS NULL");

    // Interview panelists orphan check against interview_schedules
    $db->exec("DELETE ip FROM interview_panelists ip LEFT JOIN interview_schedules is2 ON ip.interview_id = is2.id WHERE is2.id IS NULL");
} catch (\Throwable $e) {
    error_log("Notice: Pre-cleanup in migration 003: " . $e->getMessage());
}

// 3. Foreign key constraints to add safely
$foreignKeys = [
    // Table, Constraint, Column alter SQL, FK SQL
    [
        'table'      => 'interview_panelists',
        'constraint' => 'fk_ipanel_schedule',
        'alter_col'  => 'ALTER TABLE `interview_panelists` MODIFY COLUMN `interview_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql'     => 'ALTER TABLE `interview_panelists` ADD CONSTRAINT `fk_ipanel_schedule` FOREIGN KEY (`interview_id`) REFERENCES `interview_schedules`(`id`) ON DELETE CASCADE'
    ],
    [
        'table'      => 'interview_panelists',
        'constraint' => 'fk_ipanel_inviter',
        'alter_col'  => 'ALTER TABLE `interview_panelists` MODIFY COLUMN `invited_by` INT(10) UNSIGNED DEFAULT NULL',
        'fk_sql'     => 'ALTER TABLE `interview_panelists` ADD CONSTRAINT `fk_ipanel_inviter` FOREIGN KEY (`invited_by`) REFERENCES `users`(`id`) ON DELETE SET NULL'
    ],
    [
        'table'      => 'interview_room_participants',
        'constraint' => 'fk_irp_user',
        'alter_col'  => 'ALTER TABLE `interview_room_participants` MODIFY COLUMN `user_id` INT(10) UNSIGNED DEFAULT NULL',
        'fk_sql'     => 'ALTER TABLE `interview_room_participants` ADD CONSTRAINT `fk_irp_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL'
    ],
    [
        'table'      => 'blogs',
        'constraint' => 'fk_blogs_author',
        'alter_col'  => 'ALTER TABLE `blogs` MODIFY COLUMN `author_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql'     => 'ALTER TABLE `blogs` ADD CONSTRAINT `fk_blogs_author` FOREIGN KEY (`author_id`) REFERENCES `users`(`id`) ON DELETE CASCADE'
    ],
    [
        'table'      => 'company_reviews',
        'constraint' => 'fk_cr_company',
        'alter_col'  => 'ALTER TABLE `company_reviews` MODIFY COLUMN `company_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql'     => 'ALTER TABLE `company_reviews` ADD CONSTRAINT `fk_cr_company` FOREIGN KEY (`company_id`) REFERENCES `companies`(`id`) ON DELETE CASCADE'
    ],
    [
        'table'      => 'company_reviews',
        'constraint' => 'fk_cr_user',
        'alter_col'  => 'ALTER TABLE `company_reviews` MODIFY COLUMN `user_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql'     => 'ALTER TABLE `company_reviews` ADD CONSTRAINT `fk_cr_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE'
    ],
    [
        'table'      => 'blocked_companies',
        'constraint' => 'fk_bc_company',
        'alter_col'  => 'ALTER TABLE `blocked_companies` MODIFY COLUMN `company_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql'     => 'ALTER TABLE `blocked_companies` ADD CONSTRAINT `fk_bc_company` FOREIGN KEY (`company_id`) REFERENCES `companies`(`id`) ON DELETE CASCADE'
    ],
    [
        'table'      => 'blocked_companies',
        'constraint' => 'fk_bc_user',
        'alter_col'  => 'ALTER TABLE `blocked_companies` MODIFY COLUMN `user_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql'     => 'ALTER TABLE `blocked_companies` ADD CONSTRAINT `fk_bc_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE'
    ],
    [
        'table'      => 'profile_views',
        'constraint' => 'fk_pv_profile_user',
        'alter_col'  => 'ALTER TABLE `profile_views` MODIFY COLUMN `profile_user_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql'     => 'ALTER TABLE `profile_views` ADD CONSTRAINT `fk_pv_profile_user` FOREIGN KEY (`profile_user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE'
    ],
    [
        'table'      => 'profile_views',
        'constraint' => 'fk_pv_viewer',
        'alter_col'  => 'ALTER TABLE `profile_views` MODIFY COLUMN `viewer_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql'     => 'ALTER TABLE `profile_views` ADD CONSTRAINT `fk_pv_viewer` FOREIGN KEY (`viewer_id`) REFERENCES `users`(`id`) ON DELETE CASCADE'
    ],
    [
        'table'      => 'resume_parse_jobs',
        'constraint' => 'fk_rpj_user',
        'alter_col'  => 'ALTER TABLE `resume_parse_jobs` MODIFY COLUMN `user_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql'     => 'ALTER TABLE `resume_parse_jobs` ADD CONSTRAINT `fk_rpj_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE'
    ],
    [
        'table'      => 'jobseeker_preferred_categories',
        'constraint' => 'fk_jpc_user',
        'alter_col'  => 'ALTER TABLE `jobseeker_preferred_categories` MODIFY COLUMN `user_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql'     => 'ALTER TABLE `jobseeker_preferred_categories` ADD CONSTRAINT `fk_jpc_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE'
    ],
    [
        'table'      => 'jobseeker_preferred_categories',
        'constraint' => 'fk_jpc_category',
        'alter_col'  => 'ALTER TABLE `jobseeker_preferred_categories` MODIFY COLUMN `category_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql'     => 'ALTER TABLE `jobseeker_preferred_categories` ADD CONSTRAINT `fk_jpc_category` FOREIGN KEY (`category_id`) REFERENCES `job_categories`(`id`) ON DELETE CASCADE'
    ],
    [
        'table'      => 'districts',
        'constraint' => 'fk_dist_state',
        'alter_col'  => 'ALTER TABLE `districts` MODIFY COLUMN `state_id` SMALLINT(5) UNSIGNED NOT NULL',
        'fk_sql'     => 'ALTER TABLE `districts` ADD CONSTRAINT `fk_dist_state` FOREIGN KEY (`state_id`) REFERENCES `states`(`id`) ON DELETE CASCADE'
    ],
    [
        'table'      => 'talukas',
        'constraint' => 'fk_taluka_district',
        'alter_col'  => 'ALTER TABLE `talukas` MODIFY COLUMN `district_id` SMALLINT(5) UNSIGNED NOT NULL',
        'fk_sql'     => 'ALTER TABLE `talukas` ADD CONSTRAINT `fk_taluka_district` FOREIGN KEY (`district_id`) REFERENCES `districts`(`id`) ON DELETE CASCADE'
    ],
    [
        'table'      => 'jobs',
        'constraint' => 'fk_jobs_state',
        'alter_col'  => 'ALTER TABLE `jobs` MODIFY COLUMN `state_id` SMALLINT(5) UNSIGNED DEFAULT NULL',
        'fk_sql'     => 'ALTER TABLE `jobs` ADD CONSTRAINT `fk_jobs_state` FOREIGN KEY (`state_id`) REFERENCES `states`(`id`) ON DELETE SET NULL'
    ],
    [
        'table'      => 'jobs',
        'constraint' => 'fk_jobs_district',
        'alter_col'  => 'ALTER TABLE `jobs` MODIFY COLUMN `district_id` SMALLINT(5) UNSIGNED DEFAULT NULL',
        'fk_sql'     => 'ALTER TABLE `jobs` ADD CONSTRAINT `fk_jobs_district` FOREIGN KEY (`district_id`) REFERENCES `districts`(`id`) ON DELETE SET NULL'
    ],
    [
        'table'      => 'jobs',
        'constraint' => 'fk_jobs_taluka',
        'alter_col'  => 'ALTER TABLE `jobs` MODIFY COLUMN `taluka_id` SMALLINT(5) UNSIGNED DEFAULT NULL',
        'fk_sql'     => 'ALTER TABLE `jobs` ADD CONSTRAINT `fk_jobs_taluka` FOREIGN KEY (`taluka_id`) REFERENCES `talukas`(`id`) ON DELETE SET NULL'
    ],
    [
        'table'      => 'jobs',
        'constraint' => 'fk_jobs_village',
        'alter_col'  => 'ALTER TABLE `jobs` MODIFY COLUMN `village_id` INT(10) UNSIGNED DEFAULT NULL',
        'fk_sql'     => 'ALTER TABLE `jobs` ADD CONSTRAINT `fk_jobs_village` FOREIGN KEY (`village_id`) REFERENCES `villages`(`id`) ON DELETE SET NULL'
    ],
    [
        'table'      => 'companies',
        'constraint' => 'fk_comp_state',
        'alter_col'  => 'ALTER TABLE `companies` MODIFY COLUMN `state_id` SMALLINT(5) UNSIGNED DEFAULT NULL',
        'fk_sql'     => 'ALTER TABLE `companies` ADD CONSTRAINT `fk_comp_state` FOREIGN KEY (`state_id`) REFERENCES `states`(`id`) ON DELETE SET NULL'
    ],
    [
        'table'      => 'companies',
        'constraint' => 'fk_comp_district',
        'alter_col'  => 'ALTER TABLE `companies` MODIFY COLUMN `district_id` SMALLINT(5) UNSIGNED DEFAULT NULL',
        'fk_sql'     => 'ALTER TABLE `companies` ADD CONSTRAINT `fk_comp_district` FOREIGN KEY (`district_id`) REFERENCES `districts`(`id`) ON DELETE SET NULL'
    ],
    [
        'table'      => 'companies',
        'constraint' => 'fk_comp_taluka',
        'alter_col'  => 'ALTER TABLE `companies` MODIFY COLUMN `taluka_id` SMALLINT(5) UNSIGNED DEFAULT NULL',
        'fk_sql'     => 'ALTER TABLE `companies` ADD CONSTRAINT `fk_comp_taluka` FOREIGN KEY (`taluka_id`) REFERENCES `talukas`(`id`) ON DELETE SET NULL'
    ],
    [
        'table'      => 'companies',
        'constraint' => 'fk_comp_village',
        'alter_col'  => 'ALTER TABLE `companies` MODIFY COLUMN `village_id` INT(10) UNSIGNED DEFAULT NULL',
        'fk_sql'     => 'ALTER TABLE `companies` ADD CONSTRAINT `fk_comp_village` FOREIGN KEY (`village_id`) REFERENCES `villages`(`id`) ON DELETE SET NULL'
    ],
    [
        'table'      => 'jobseeker_profiles',
        'constraint' => 'fk_jsp_state',
        'alter_col'  => 'ALTER TABLE `jobseeker_profiles` MODIFY COLUMN `state_id` SMALLINT(5) UNSIGNED DEFAULT NULL',
        'fk_sql'     => 'ALTER TABLE `jobseeker_profiles` ADD CONSTRAINT `fk_jsp_state` FOREIGN KEY (`state_id`) REFERENCES `states`(`id`) ON DELETE SET NULL'
    ],
    [
        'table'      => 'jobseeker_profiles',
        'constraint' => 'fk_jsp_district',
        'alter_col'  => 'ALTER TABLE `jobseeker_profiles` MODIFY COLUMN `district_id` SMALLINT(5) UNSIGNED DEFAULT NULL',
        'fk_sql'     => 'ALTER TABLE `jobseeker_profiles` ADD CONSTRAINT `fk_jsp_district` FOREIGN KEY (`district_id`) REFERENCES `districts`(`id`) ON DELETE SET NULL'
    ],
    [
        'table'      => 'jobseeker_profiles',
        'constraint' => 'fk_jsp_taluka',
        'alter_col'  => 'ALTER TABLE `jobseeker_profiles` MODIFY COLUMN `taluka_id` SMALLINT(5) UNSIGNED DEFAULT NULL',
        'fk_sql'     => 'ALTER TABLE `jobseeker_profiles` ADD CONSTRAINT `fk_jsp_taluka` FOREIGN KEY (`taluka_id`) REFERENCES `talukas`(`id`) ON DELETE SET NULL'
    ],
    [
        'table'      => 'jobseeker_profiles',
        'constraint' => 'fk_jsp_village',
        'alter_col'  => 'ALTER TABLE `jobseeker_profiles` MODIFY COLUMN `village_id` INT(10) UNSIGNED DEFAULT NULL',
        'fk_sql'     => 'ALTER TABLE `jobseeker_profiles` ADD CONSTRAINT `fk_jsp_village` FOREIGN KEY (`village_id`) REFERENCES `villages`(`id`) ON DELETE SET NULL'
    ],
    [
        'table'      => 'job_alerts',
        'constraint' => 'fk_ja_state',
        'alter_col'  => 'ALTER TABLE `job_alerts` MODIFY COLUMN `state_id` SMALLINT(5) UNSIGNED DEFAULT NULL',
        'fk_sql'     => 'ALTER TABLE `job_alerts` ADD CONSTRAINT `fk_ja_state` FOREIGN KEY (`state_id`) REFERENCES `states`(`id`) ON DELETE SET NULL'
    ],
    [
        'table'      => 'job_alerts',
        'constraint' => 'fk_ja_district',
        'alter_col'  => 'ALTER TABLE `job_alerts` MODIFY COLUMN `district_id` SMALLINT(5) UNSIGNED DEFAULT NULL',
        'fk_sql'     => 'ALTER TABLE `job_alerts` ADD CONSTRAINT `fk_ja_district` FOREIGN KEY (`district_id`) REFERENCES `districts`(`id`) ON DELETE SET NULL'
    ],
];

foreach ($foreignKeys as $fk) {
    if (!empty($fk['alter_col'])) {
        try {
            $db->exec($fk['alter_col']);
        } catch (\Throwable $e) {
            error_log("Notice: Column modification for {$fk['table']} in migration 003: " . $e->getMessage());
        }
    }
    $exists = $db->query("
        SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
        WHERE CONSTRAINT_NAME = '{$fk['constraint']}'
          AND TABLE_NAME = '{$fk['table']}'
          AND TABLE_SCHEMA = DATABASE()
    ")->fetchColumn();

    if (!$exists) {
        try {
            $db->exec($fk['fk_sql']);
        } catch (\Throwable $e) {
            error_log("Notice: Failed adding foreign key {$fk['constraint']}: " . $e->getMessage());
        }
    }
}

// 4. Drop redundant duplicate indexes
try {
    $idxCheck = $db->query("SHOW INDEX FROM `job_applications` WHERE Key_name = 'idx_job_applications_candidate_status'")->fetchAll();
    if (!empty($idxCheck)) {
        $db->exec("ALTER TABLE `job_applications` DROP INDEX `idx_job_applications_candidate_status`");
    }
} catch (\Throwable $e) {
    error_log("Notice: Index check in migration 003: " . $e->getMessage());
}

// 5. Performance composite indexes
$indexes = [
    // [table, index_name, columns]
    ['interview_schedules', 'idx_isch_app_id', '`application_id`, `id`'],
    ['interview_schedules', 'idx_isch_sched_date_time', '`scheduled_by`, `interview_date`, `interview_time`, `status`'],
    ['interview_schedules', 'idx_isch_room_token', '`room_token`'],
    ['interview_panelists', 'idx_ipanel_interview_email', '`interview_id`, `email`'],
    ['interview_panelists', 'idx_ipanel_room_token', '`room_token`'],
    ['job_applications', 'idx_app_seeker_applied', '`jobseeker_id`, `applied_at`'],
    ['job_applications', 'idx_app_job_applied', '`job_id`, `applied_at`'],
    ['profile_views', 'idx_pv_profile_viewer_time', '`profile_user_id`, `viewer_id`, `viewed_at`'],
    ['messages', 'idx_msg_conv_read_sender', '`conversation_id`, `is_read`, `sender_id`'],
];

foreach ($indexes as $idx) {
    $tbl = $idx[0];
    $idxName = $idx[1];
    $cols = $idx[2];
    $exists = $db->query("SHOW INDEX FROM `{$tbl}` WHERE Key_name = '{$idxName}'")->fetch();
    if (!$exists) {
        try {
            $db->exec("ALTER TABLE `{$tbl}` ADD INDEX `{$idxName}` ({$cols})");
        } catch (\Throwable $e) {
            error_log("Notice: Failed creating index {$idxName} on {$tbl}: " . $e->getMessage());
        }
    }
}

// 6. Ensure FULLTEXT index `idx_jobs_fulltext` on (title, description, location_text)
try {
    $ftCheck = $db->query("SHOW INDEX FROM `jobs` WHERE Key_name = 'idx_jobs_fulltext'")->fetchAll();
    if (empty($ftCheck)) {
        $db->exec("ALTER TABLE `jobs` ADD FULLTEXT INDEX `idx_jobs_fulltext` (`title`, `description`, `location_text`)");
    }
    // Drop redundant fulltext indexes if they exist
    $oldFt1 = $db->query("SHOW INDEX FROM `jobs` WHERE Key_name = 'ft_search'")->fetchAll();
    if (!empty($oldFt1)) {
        $db->exec("ALTER TABLE `jobs` DROP INDEX `ft_search`");
    }
    $oldFt2 = $db->query("SHOW INDEX FROM `jobs` WHERE Key_name = 'ft_jobs_search'")->fetchAll();
    if (!empty($oldFt2)) {
        $db->exec("ALTER TABLE `jobs` DROP INDEX `ft_jobs_search`");
    }
} catch (\Throwable $e) {
    error_log("Notice: Fulltext index check in migration 003: " . $e->getMessage());
}

return [
    'up' => [],
    'down' => [
        "ALTER TABLE `interview_panelists` DROP FOREIGN KEY IF EXISTS `fk_ipanel_schedule`",
        "ALTER TABLE `interview_panelists` DROP FOREIGN KEY IF EXISTS `fk_ipanel_inviter`",
        "ALTER TABLE `interview_room_participants` DROP FOREIGN KEY IF EXISTS `fk_irp_user`",
        "ALTER TABLE `blogs` DROP FOREIGN KEY IF EXISTS `fk_blogs_author`",
        "ALTER TABLE `company_reviews` DROP FOREIGN KEY IF EXISTS `fk_cr_company`",
        "ALTER TABLE `company_reviews` DROP FOREIGN KEY IF EXISTS `fk_cr_user`",
        "ALTER TABLE `blocked_companies` DROP FOREIGN KEY IF EXISTS `fk_bc_company`",
        "ALTER TABLE `blocked_companies` DROP FOREIGN KEY IF EXISTS `fk_bc_user`",
        "ALTER TABLE `profile_views` DROP FOREIGN KEY IF EXISTS `fk_pv_profile_user`",
        "ALTER TABLE `profile_views` DROP FOREIGN KEY IF EXISTS `fk_pv_viewer`",
        "ALTER TABLE `resume_parse_jobs` DROP FOREIGN KEY IF EXISTS `fk_rpj_user`",
        "ALTER TABLE `districts` DROP FOREIGN KEY IF EXISTS `fk_dist_state`",
        "ALTER TABLE `talukas` DROP FOREIGN KEY IF EXISTS `fk_taluka_district`",
        "ALTER TABLE `jobs` DROP FOREIGN KEY IF EXISTS `fk_jobs_state`",
        "ALTER TABLE `jobs` DROP FOREIGN KEY IF EXISTS `fk_jobs_district`",
        "ALTER TABLE `jobs` DROP FOREIGN KEY IF EXISTS `fk_jobs_taluka`",
        "ALTER TABLE `jobs` DROP FOREIGN KEY IF EXISTS `fk_jobs_village`",
        "ALTER TABLE `companies` DROP FOREIGN KEY IF EXISTS `fk_comp_state`",
        "ALTER TABLE `companies` DROP FOREIGN KEY IF EXISTS `fk_comp_district`",
        "ALTER TABLE `companies` DROP FOREIGN KEY IF EXISTS `fk_comp_taluka`",
        "ALTER TABLE `companies` DROP FOREIGN KEY IF EXISTS `fk_comp_village`",
        "ALTER TABLE `jobseeker_profiles` DROP FOREIGN KEY IF EXISTS `fk_jsp_state`",
        "ALTER TABLE `jobseeker_profiles` DROP FOREIGN KEY IF EXISTS `fk_jsp_district`",
        "ALTER TABLE `jobseeker_profiles` DROP FOREIGN KEY IF EXISTS `fk_jsp_taluka`",
        "ALTER TABLE `jobseeker_profiles` DROP FOREIGN KEY IF EXISTS `fk_jsp_village`",
        "ALTER TABLE `job_alerts` DROP FOREIGN KEY IF EXISTS `fk_ja_state`",
        "ALTER TABLE `job_alerts` DROP FOREIGN KEY IF EXISTS `fk_ja_district`",
        "ALTER TABLE `interview_schedules` DROP INDEX IF EXISTS `idx_isch_app_id`",
        "ALTER TABLE `interview_schedules` DROP INDEX IF EXISTS `idx_isch_sched_date_time`",
        "ALTER TABLE `interview_schedules` DROP INDEX IF EXISTS `idx_isch_room_token`",
        "ALTER TABLE `interview_panelists` DROP INDEX IF EXISTS `idx_ipanel_interview_email`",
        "ALTER TABLE `interview_panelists` DROP INDEX IF EXISTS `idx_ipanel_room_token`",
        "ALTER TABLE `job_applications` DROP INDEX IF EXISTS `idx_app_seeker_applied`",
        "ALTER TABLE `job_applications` DROP INDEX IF EXISTS `idx_app_job_applied`",
        "ALTER TABLE `profile_views` DROP INDEX IF EXISTS `idx_pv_profile_viewer_time`",
        "ALTER TABLE `messages` DROP INDEX IF EXISTS `idx_msg_conv_read_sender`"
    ]
];
