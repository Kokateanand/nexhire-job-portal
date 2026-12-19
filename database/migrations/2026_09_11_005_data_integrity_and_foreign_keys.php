<?php
/**
 * NexHire Migration: 2026_09_11_005_data_integrity_and_foreign_keys
 * 
 * 1. Safely deduplicates job_applications before enforcing UNIQUE(job_id, jobseeker_id).
 * 2. Enforces UNIQUE KEY uk_job_seeker (job_id, jobseeker_id) on job_applications.
 * 3. Adds notification_preferences column to recruiter_profiles.
 * 4. Aligns column types and applies relational foreign key constraints across:
 *    - interviews
 *    - community_members
 *    - community_posts
 *    - community_replies
 *    - community_likes
 *    - job_questions
 *    - application_answers
 *    - video_interviews
 *    - job_alerts
 * 5. Pre-cleans any dangling orphan records before adding constraints.
 */

$db = getDB();

// -------------------------------------------------------------
// 1. Deduplicate job_applications safely
// -------------------------------------------------------------
try {
    $dupStmt = $db->query("
        SELECT job_id, jobseeker_id, COUNT(*) as cnt, GROUP_CONCAT(id ORDER BY id ASC) as ids
        FROM job_applications
        GROUP BY job_id, jobseeker_id
        HAVING cnt > 1
    ");
    $dups = $dupStmt->fetchAll(PDO::FETCH_ASSOC);
    $dupStmt->closeCursor();

    $statusPriority = [
        'joined'       => 10,
        'hired'        => 9,
        'selected'     => 8,
        'offered'      => 7,
        'interview'    => 6,
        'shortlisted'  => 5,
        'under_review' => 4,
        'applied'      => 3,
        'withdrawn'    => 2,
        'rejected'     => 1
    ];

    foreach ($dups as $d) {
        $ids = explode(',', $d['ids']);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rowsStmt = $db->prepare("SELECT id, status, applied_at FROM job_applications WHERE id IN ({$placeholders})");
        $rowsStmt->execute($ids);
        $rows = $rowsStmt->fetchAll(PDO::FETCH_ASSOC);
        $rowsStmt->closeCursor();

        // Sort descending by status priority, then latest applied_at, then highest ID
        usort($rows, function ($a, $b) use ($statusPriority) {
            $pA = $statusPriority[$a['status']] ?? 0;
            $pB = $statusPriority[$b['status']] ?? 0;
            if ($pA !== $pB) return $pB <=> $pA;
            $tA = strtotime($a['applied_at'] ?? '1970-01-01');
            $tB = strtotime($b['applied_at'] ?? '1970-01-01');
            if ($tA !== $tB) return $tB <=> $tA;
            return $b['id'] <=> $a['id'];
        });

        $winner = $rows[0];
        $winnerId = (int)$winner['id'];

        for ($i = 1; $i < count($rows); $i++) {
            $loserId = (int)$rows[$i]['id'];
            // Re-link child records to the winner before deleting the loser row
            $db->prepare("UPDATE IGNORE screening_answers SET application_id = ? WHERE application_id = ?")->execute([$winnerId, $loserId]);
            $db->prepare("UPDATE IGNORE application_status_history SET application_id = ? WHERE application_id = ?")->execute([$winnerId, $loserId]);
            $db->prepare("UPDATE IGNORE interview_schedules SET application_id = ? WHERE application_id = ?")->execute([$winnerId, $loserId]);
            $db->prepare("UPDATE IGNORE interviews SET application_id = ? WHERE application_id = ?")->execute([$winnerId, $loserId]);
            $db->prepare("UPDATE IGNORE hiring_records SET application_id = ? WHERE application_id = ?")->execute([$winnerId, $loserId]);
            $db->prepare("UPDATE IGNORE video_interviews SET application_id = ? WHERE application_id = ?")->execute([$winnerId, $loserId]);

            // Delete remaining orphan child records tied uniquely to loser
            $db->prepare("DELETE FROM screening_answers WHERE application_id = ?")->execute([$loserId]);
            $db->prepare("DELETE FROM application_status_history WHERE application_id = ?")->execute([$loserId]);
            $db->prepare("DELETE FROM job_applications WHERE id = ?")->execute([$loserId]);
        }
    }
} catch (\Throwable $e) {
    error_log("Notice in job_applications deduplication: " . $e->getMessage());
}

// -------------------------------------------------------------
// 2. Enforce UNIQUE constraint uk_job_seeker on job_applications
// -------------------------------------------------------------
try {
    $ukStmt = $db->query("SHOW INDEX FROM `job_applications` WHERE Key_name = 'uk_job_seeker'");
    $ukCheck = $ukStmt->fetchAll();
    $ukStmt->closeCursor();
    if (empty($ukCheck)) {
        $db->exec("ALTER TABLE `job_applications` ADD UNIQUE KEY `uk_job_seeker` (`job_id`, `jobseeker_id`)");
    }
} catch (\Throwable $e) {
    error_log("Notice in uk_job_seeker creation: " . $e->getMessage());
}

// -------------------------------------------------------------
// 3. Add notification_preferences column to recruiter_profiles
// -------------------------------------------------------------
try {
    $npStmt = $db->query("SHOW COLUMNS FROM `recruiter_profiles` LIKE 'notification_preferences'");
    $npCheck = $npStmt->fetchAll();
    $npStmt->closeCursor();
    if (empty($npCheck)) {
        $db->exec("ALTER TABLE `recruiter_profiles` ADD COLUMN `notification_preferences` JSON DEFAULT NULL AFTER `account_type`");
    }
} catch (\Throwable $e) {
    error_log("Notice in recruiter_profiles.notification_preferences: " . $e->getMessage());
}

// -------------------------------------------------------------
// 4. Pre-clean orphan records before adding foreign keys
// -------------------------------------------------------------
try {
    // community_members orphans
    $db->exec("DELETE cm FROM community_members cm LEFT JOIN communities c ON cm.community_id = c.id WHERE c.id IS NULL");
    $db->exec("DELETE cm FROM community_members cm LEFT JOIN users u ON cm.user_id = u.id WHERE u.id IS NULL");

    // community_posts orphans
    $db->exec("DELETE cp FROM community_posts cp LEFT JOIN communities c ON cp.community_id = c.id WHERE c.id IS NULL");
    $db->exec("DELETE cp FROM community_posts cp LEFT JOIN users u ON cp.user_id = u.id WHERE u.id IS NULL");

    // community_replies orphans
    $db->exec("DELETE cr FROM community_replies cr LEFT JOIN community_posts cp ON cr.post_id = cp.id WHERE cp.id IS NULL");
    $db->exec("DELETE cr FROM community_replies cr LEFT JOIN users u ON cr.user_id = u.id WHERE u.id IS NULL");

    // community_likes orphans
    $db->exec("DELETE cl FROM community_likes cl LEFT JOIN users u ON cl.user_id = u.id WHERE u.id IS NULL");
    $db->exec("DELETE cl FROM community_likes cl LEFT JOIN community_posts cp ON cl.post_id = cp.id WHERE cl.post_id IS NOT NULL AND cl.post_id != 0 AND cp.id IS NULL");
    $db->exec("DELETE cl FROM community_likes cl LEFT JOIN community_replies cr ON cl.reply_id = cr.id WHERE cl.reply_id IS NOT NULL AND cl.reply_id != 0 AND cr.id IS NULL");

    // job_questions orphans
    $db->exec("DELETE jq FROM job_questions jq LEFT JOIN jobs j ON jq.job_id = j.id WHERE j.id IS NULL");

    // application_answers orphans
    $db->exec("DELETE aa FROM application_answers aa LEFT JOIN job_applications ja ON aa.application_id = ja.id WHERE ja.id IS NULL");
    $db->exec("DELETE aa FROM application_answers aa LEFT JOIN job_questions jq ON aa.question_id = jq.id WHERE jq.id IS NULL");

    // interviews orphans
    $db->exec("DELETE i FROM interviews i LEFT JOIN job_applications ja ON i.application_id = ja.id WHERE ja.id IS NULL");
    $db->exec("UPDATE interviews i LEFT JOIN interview_schedules is2 ON i.schedule_id = is2.id SET i.schedule_id = NULL WHERE i.schedule_id IS NOT NULL AND is2.id IS NULL");

    // video_interviews orphans
    $db->exec("DELETE vi FROM video_interviews vi LEFT JOIN jobs j ON vi.job_id = j.id WHERE j.id IS NULL");
    $db->exec("DELETE vi FROM video_interviews vi LEFT JOIN job_applications ja ON vi.application_id = ja.id WHERE ja.id IS NULL");
    $db->exec("DELETE vi FROM video_interviews vi LEFT JOIN users u ON vi.recruiter_id = u.id WHERE u.id IS NULL");
    $db->exec("DELETE vi FROM video_interviews vi LEFT JOIN users u ON vi.applicant_id = u.id WHERE u.id IS NULL");
    $db->exec("UPDATE video_interviews vi LEFT JOIN interview_schedules is2 ON vi.interview_schedule_id = is2.id SET vi.interview_schedule_id = NULL WHERE vi.interview_schedule_id IS NOT NULL AND is2.id IS NULL");

    // job_alerts orphans
    $db->exec("DELETE ja FROM job_alerts ja LEFT JOIN users u ON ja.user_id = u.id WHERE u.id IS NULL");
    $db->exec("UPDATE job_alerts ja LEFT JOIN job_categories c ON ja.category_id = c.id SET ja.category_id = NULL WHERE ja.category_id IS NOT NULL AND c.id IS NULL");
    $db->exec("UPDATE job_alerts ja LEFT JOIN states s ON ja.state_id = s.id SET ja.state_id = NULL WHERE ja.state_id IS NOT NULL AND s.id IS NULL");
    $db->exec("UPDATE job_alerts ja LEFT JOIN districts d ON ja.district_id = d.id SET ja.district_id = NULL WHERE ja.district_id IS NOT NULL AND d.id IS NULL");
} catch (\Throwable $e) {
    error_log("Notice in pre-clean orphan records: " . $e->getMessage());
}

// -------------------------------------------------------------
// 5. Foreign Key Definitions (with column type alignment)
// -------------------------------------------------------------
$foreignKeys = [
    // interviews
    [
        'table' => 'interviews',
        'constraint' => 'fk_interviews_app',
        'column_sql' => 'ALTER TABLE `interviews` MODIFY COLUMN `application_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql' => 'ALTER TABLE `interviews` ADD CONSTRAINT `fk_interviews_app` FOREIGN KEY (`application_id`) REFERENCES `job_applications`(`id`) ON DELETE CASCADE'
    ],
    [
        'table' => 'interviews',
        'constraint' => 'fk_interviews_schedule',
        'column_sql' => 'ALTER TABLE `interviews` MODIFY COLUMN `schedule_id` INT(10) UNSIGNED NULL',
        'fk_sql' => 'ALTER TABLE `interviews` ADD CONSTRAINT `fk_interviews_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `interview_schedules`(`id`) ON DELETE SET NULL'
    ],

    // community_members
    [
        'table' => 'community_members',
        'constraint' => 'fk_cm_community',
        'column_sql' => 'ALTER TABLE `community_members` MODIFY COLUMN `community_id` INT(11) NOT NULL',
        'fk_sql' => 'ALTER TABLE `community_members` ADD CONSTRAINT `fk_cm_community` FOREIGN KEY (`community_id`) REFERENCES `communities`(`id`) ON DELETE CASCADE'
    ],
    [
        'table' => 'community_members',
        'constraint' => 'fk_cm_user',
        'column_sql' => 'ALTER TABLE `community_members` MODIFY COLUMN `user_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql' => 'ALTER TABLE `community_members` ADD CONSTRAINT `fk_cm_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE'
    ],

    // community_posts
    [
        'table' => 'community_posts',
        'constraint' => 'fk_cp_community',
        'column_sql' => 'ALTER TABLE `community_posts` MODIFY COLUMN `community_id` INT(11) NOT NULL',
        'fk_sql' => 'ALTER TABLE `community_posts` ADD CONSTRAINT `fk_cp_community` FOREIGN KEY (`community_id`) REFERENCES `communities`(`id`) ON DELETE CASCADE'
    ],
    [
        'table' => 'community_posts',
        'constraint' => 'fk_cp_user',
        'column_sql' => 'ALTER TABLE `community_posts` MODIFY COLUMN `user_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql' => 'ALTER TABLE `community_posts` ADD CONSTRAINT `fk_cp_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE'
    ],

    // community_replies
    [
        'table' => 'community_replies',
        'constraint' => 'fk_crp_post',
        'column_sql' => 'ALTER TABLE `community_replies` MODIFY COLUMN `post_id` INT(11) NOT NULL',
        'fk_sql' => 'ALTER TABLE `community_replies` ADD CONSTRAINT `fk_crp_post` FOREIGN KEY (`post_id`) REFERENCES `community_posts`(`id`) ON DELETE CASCADE'
    ],
    [
        'table' => 'community_replies',
        'constraint' => 'fk_crp_user',
        'column_sql' => 'ALTER TABLE `community_replies` MODIFY COLUMN `user_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql' => 'ALTER TABLE `community_replies` ADD CONSTRAINT `fk_crp_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE'
    ],

    // community_likes
    [
        'table' => 'community_likes',
        'constraint' => 'fk_cl_user',
        'column_sql' => 'ALTER TABLE `community_likes` MODIFY COLUMN `user_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql' => 'ALTER TABLE `community_likes` ADD CONSTRAINT `fk_cl_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE'
    ],

    // job_questions
    [
        'table' => 'job_questions',
        'constraint' => 'fk_jq_job',
        'column_sql' => 'ALTER TABLE `job_questions` MODIFY COLUMN `job_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql' => 'ALTER TABLE `job_questions` ADD CONSTRAINT `fk_jq_job` FOREIGN KEY (`job_id`) REFERENCES `jobs`(`id`) ON DELETE CASCADE'
    ],

    // application_answers
    [
        'table' => 'application_answers',
        'constraint' => 'fk_aa_app',
        'column_sql' => 'ALTER TABLE `application_answers` MODIFY COLUMN `application_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql' => 'ALTER TABLE `application_answers` ADD CONSTRAINT `fk_aa_app` FOREIGN KEY (`application_id`) REFERENCES `job_applications`(`id`) ON DELETE CASCADE'
    ],
    [
        'table' => 'application_answers',
        'constraint' => 'fk_aa_q',
        'column_sql' => 'ALTER TABLE `application_answers` MODIFY COLUMN `question_id` INT(11) NOT NULL',
        'fk_sql' => 'ALTER TABLE `application_answers` ADD CONSTRAINT `fk_aa_q` FOREIGN KEY (`question_id`) REFERENCES `job_questions`(`id`) ON DELETE CASCADE'
    ],

    // video_interviews
    [
        'table' => 'video_interviews',
        'constraint' => 'fk_vi_job',
        'column_sql' => 'ALTER TABLE `video_interviews` MODIFY COLUMN `job_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql' => 'ALTER TABLE `video_interviews` ADD CONSTRAINT `fk_vi_job` FOREIGN KEY (`job_id`) REFERENCES `jobs`(`id`) ON DELETE CASCADE'
    ],
    [
        'table' => 'video_interviews',
        'constraint' => 'fk_vi_app',
        'column_sql' => 'ALTER TABLE `video_interviews` MODIFY COLUMN `application_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql' => 'ALTER TABLE `video_interviews` ADD CONSTRAINT `fk_vi_app` FOREIGN KEY (`application_id`) REFERENCES `job_applications`(`id`) ON DELETE CASCADE'
    ],
    [
        'table' => 'video_interviews',
        'constraint' => 'fk_vi_recruiter',
        'column_sql' => 'ALTER TABLE `video_interviews` MODIFY COLUMN `recruiter_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql' => 'ALTER TABLE `video_interviews` ADD CONSTRAINT `fk_vi_recruiter` FOREIGN KEY (`recruiter_id`) REFERENCES `users`(`id`) ON DELETE CASCADE'
    ],
    [
        'table' => 'video_interviews',
        'constraint' => 'fk_vi_applicant',
        'column_sql' => 'ALTER TABLE `video_interviews` MODIFY COLUMN `applicant_id` INT(10) UNSIGNED NOT NULL',
        'fk_sql' => 'ALTER TABLE `video_interviews` ADD CONSTRAINT `fk_vi_applicant` FOREIGN KEY (`applicant_id`) REFERENCES `users`(`id`) ON DELETE CASCADE'
    ],
    [
        'table' => 'video_interviews',
        'constraint' => 'fk_vi_schedule',
        'column_sql' => 'ALTER TABLE `video_interviews` MODIFY COLUMN `interview_schedule_id` INT(10) UNSIGNED NULL',
        'fk_sql' => 'ALTER TABLE `video_interviews` ADD CONSTRAINT `fk_vi_schedule` FOREIGN KEY (`interview_schedule_id`) REFERENCES `interview_schedules`(`id`) ON DELETE SET NULL'
    ],

    // job_alerts
    [
        'table' => 'job_alerts',
        'constraint' => 'fk_ja_state',
        'column_sql' => 'ALTER TABLE `job_alerts` MODIFY COLUMN `state_id` SMALLINT(5) UNSIGNED NULL',
        'fk_sql' => 'ALTER TABLE `job_alerts` ADD CONSTRAINT `fk_ja_state` FOREIGN KEY (`state_id`) REFERENCES `states`(`id`) ON DELETE SET NULL'
    ],
    [
        'table' => 'job_alerts',
        'constraint' => 'fk_ja_district',
        'column_sql' => 'ALTER TABLE `job_alerts` MODIFY COLUMN `district_id` SMALLINT(5) UNSIGNED NULL',
        'fk_sql' => 'ALTER TABLE `job_alerts` ADD CONSTRAINT `fk_ja_district` FOREIGN KEY (`district_id`) REFERENCES `districts`(`id`) ON DELETE SET NULL'
    ]
];

$chkStmt = $db->prepare("
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_NAME = :cname
      AND TABLE_NAME = :tname
      AND TABLE_SCHEMA = DATABASE()
");

foreach ($foreignKeys as $fk) {
    if (!empty($fk['column_sql'])) {
        try {
            $db->exec($fk['column_sql']);
        } catch (\Throwable $e) {
            error_log("Notice: Column modification for {$fk['table']} in migration 005: " . $e->getMessage());
        }
    }
    
    $chkStmt->execute(['cname' => $fk['constraint'], 'tname' => $fk['table']]);
    $exists = (int)$chkStmt->fetchColumn();
    $chkStmt->closeCursor();

    if (!$exists) {
        try {
            $db->exec($fk['fk_sql']);
        } catch (\Throwable $e) {
            error_log("Notice: Failed adding foreign key {$fk['constraint']} on {$fk['table']}: " . $e->getMessage());
        }
    }
}

return [
    'up' => [],
    'down' => []
];
