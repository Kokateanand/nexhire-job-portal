<?php
/**
 * NexHire - Migration: 2026_12_29_schema_indexes_and_primary_resume
 *
 * 1. BUG-A06-05: Idempotently add user_resumes.is_primary TINYINT(1) NOT NULL DEFAULT 0.
 * 2. BUG-A21-03: Idempotently normalize and alter ad_bookings.status to strict ENUM (including 'suspended').
 * 3. BUG-A10-04/05: Idempotently deduplicate recruiter_dashboard menu sort_order by link_path
 *    and ensure /recruiter/reports (Performance Reports) menu item exists.
 * 4. BUG-A21-02: Idempotently add targeted indexes on high-cardinality/filtered FK, status,
 *    and created_at columns (verifying via SHOW INDEX / INFORMATION_SCHEMA before ALTER TABLE).
 */

return [
    'up' => static function (PDO $db): void {
        $tableExists = static function (string $table) use ($db): bool {
            $st = $db->prepare("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1");
            $st->execute([$table]);
            $exists = (bool)$st->fetchColumn();
            $st->closeCursor();
            return $exists;
        };

        $getColumnInfo = static function (string $table, string $column) use ($db): ?array {
            $st = $db->prepare("
                SELECT COLUMN_TYPE, DATA_TYPE, IS_NULLABLE, COLUMN_DEFAULT
                FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
                LIMIT 1
            ");
            $st->execute([$table, $column]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            $st->closeCursor();
            return $row ?: null;
        };

        $ensureIndex = static function (string $table, string $indexName, array $columns) use ($db, $tableExists, $getColumnInfo): void {
            if (!$tableExists($table) || empty($columns)) {
                return;
            }

            $blockedTypes = ['text', 'tinytext', 'mediumtext', 'longtext', 'blob', 'tinyblob', 'mediumblob', 'longblob', 'json'];
            foreach ($columns as $col) {
                $colInfo = $getColumnInfo($table, $col);
                if (!$colInfo) {
                    return;
                }
                if (in_array(strtolower((string)$colInfo['DATA_TYPE']), $blockedTypes, true)) {
                    return;
                }
            }

            $existingIndexes = [];
            $idxStmt = $db->query("SHOW INDEX FROM `{$table}`");
            if ($idxStmt) {
                while ($row = $idxStmt->fetch(PDO::FETCH_ASSOC)) {
                    $keyName = (string)($row['Key_name'] ?? '');
                    $seq = (int)($row['Seq_in_index'] ?? 0);
                    $colName = (string)($row['Column_name'] ?? '');
                    if ($keyName !== '') {
                        $existingIndexes[$keyName][$seq] = $colName;
                    }
                }
                $idxStmt->closeCursor();
            }

            if (isset($existingIndexes[$indexName])) {
                return;
            }

            // Avoid creating a redundant index when an existing index already covers the exact column list or leading column
            foreach ($existingIndexes as $idxCols) {
                ksort($idxCols);
                $ordered = array_values($idxCols);
                if ($ordered === $columns || (count($columns) === 1 && ($ordered[0] ?? '') === $columns[0])) {
                    return;
                }
            }

            $quotedCols = implode(', ', array_map(static fn (string $c): string => "`{$c}`", $columns));
            $db->exec("ALTER TABLE `{$table}` ADD INDEX `{$indexName}` ({$quotedCols})");
        };

        // 1. BUG-A06-05: user_resumes.is_primary
        if ($tableExists('user_resumes') && !$getColumnInfo('user_resumes', 'is_primary')) {
            $db->exec("ALTER TABLE `user_resumes` ADD COLUMN `is_primary` TINYINT(1) NOT NULL DEFAULT 0 AFTER `settings_data`");
        }
        $ensureIndex('user_resumes', 'idx_ur_user_primary', ['user_id', 'is_primary']);

        // 2. BUG-A21-03: ad_bookings.status ENUM
        if ($tableExists('ad_bookings')) {
            $allowedStatuses = [
                'cart',
                'expired',
                'paid_pending_review',
                'scheduled',
                'active',
                'completed',
                'rejected_refunded',
                'cancelled',
                'paused',
                'suspended',
            ];
            $quotedList = implode(',', array_map(static fn (string $s): string => "'{$s}'", $allowedStatuses));
            $statusCol = $getColumnInfo('ad_bookings', 'status');
            if ($statusCol) {
                $curType = strtolower(str_replace(' ', '', (string)$statusCol['COLUMN_TYPE']));
                $expectedType = 'enum(' . $quotedList . ')';
                $curDefault = (string)($statusCol['COLUMN_DEFAULT'] ?? '');
                $curNullable = strtoupper((string)($statusCol['IS_NULLABLE'] ?? 'YES'));

                if ($curType !== $expectedType || trim($curDefault, "'") !== 'cart' || $curNullable !== 'NO') {
                    $db->exec("UPDATE `ad_bookings` SET `status` = 'cart' WHERE `status` IS NULL OR `status` NOT IN ({$quotedList})");
                    $db->exec("ALTER TABLE `ad_bookings` MODIFY COLUMN `status` ENUM({$quotedList}) NOT NULL DEFAULT 'cart'");
                }
            }
        }

        // 3. BUG-A10-04 / BUG-A10-05: menus recruiter_dashboard sort_order & /recruiter/reports
        if ($tableExists('menus')) {
            $orderMap = [
                '/recruiter/interviews'       => 12,
                '/recruiter/analytics'        => 13,
                '/messages'                   => 15,
                '#section:Monetization'       => 16,
                '/recruiter/plans'            => 17,
                '/recruiter/ads'              => 18,
                '/recruiter/billing'          => 19,
                '#section:Activity & Account' => 20,
                '/notifications'              => 21,
                '/recruiter/settings'         => 22,
            ];
            $updMenu = $db->prepare("UPDATE `menus` SET `sort_order` = ? WHERE `menu_group` = 'recruiter_dashboard' AND `link_path` = ?");
            foreach ($orderMap as $linkPath => $sortOrder) {
                $updMenu->execute([$sortOrder, $linkPath]);
            }

            $chkReport = $db->query("SELECT 1 FROM `menus` WHERE `menu_group` = 'recruiter_dashboard' AND `link_path` = '/recruiter/reports' LIMIT 1");
            $hasReportsMenu = $chkReport ? (bool)$chkReport->fetchColumn() : false;
            if ($chkReport) {
                $chkReport->closeCursor();
            }
            if (!$hasReportsMenu) {
                $db->exec("
                    INSERT INTO `menus` (`menu_group`, `label`, `link_path`, `icon_class`, `sort_order`, `is_active`)
                    VALUES ('recruiter_dashboard', 'Performance Reports', '/recruiter/reports', 'fas fa-chart-line', 14, 1)
                ");
            } else {
                $updMenu->execute([14, '/recruiter/reports']);
            }
        }

        // 4. BUG-A21-02: Targeted indexes for high-cardinality/filtered FK, status, and created_at columns
        $targetedIndexes = [
            // Foreign / entity / reference IDs
            ['ad_bookings', 'idx_ad_bookings_package_id', ['package_id']],
            ['ad_status_history', 'idx_ash_changed_by_user', ['changed_by_user_id']],
            ['blog_comments', 'idx_blog_comments_user_id', ['user_id']],
            ['coupons', 'idx_coupons_user_id', ['user_id']],
            ['credit_transactions', 'idx_ct_reference_id', ['reference_id']],
            ['data_import_batch_items', 'idx_dibi_record_id', ['record_id']],
            ['data_import_batches', 'idx_dib_schedule_id', ['schedule_id']],
            ['data_import_schedules', 'idx_dis_last_batch_id', ['last_batch_id']],
            ['fraud_reports', 'idx_fr_target_id', ['target_id']],
            ['jobseeker_certifications', 'idx_jsc_credential_id', ['credential_id']],
            ['llm_logs', 'idx_llm_logs_user_id', ['user_id']],
            ['payments', 'idx_payments_entity_id', ['entity_id']],
            ['payments', 'idx_payments_refund_id', ['refund_id']],
            ['system_updates', 'idx_su_admin_user_id', ['admin_user_id']],
            ['utm_conversions', 'idx_utm_session_id', ['session_id']],
            ['utm_conversions', 'idx_utm_reference_id', ['reference_id']],
            ['utm_conversions', 'idx_utm_click_id', ['click_id']],

            // Filtered status columns
            ['assessment_attempts', 'idx_aa_status', ['status']],
            ['automation_funnels', 'idx_af_status', ['status']],
            ['community_posts', 'idx_cp_status', ['status']],
            ['community_replies', 'idx_cr_status', ['status']],
            ['interview_panelists', 'idx_ipanel_status', ['status']],
            ['pages', 'idx_pages_status', ['status']],
            ['seo_audit_runs', 'idx_sar_status', ['status']],
            ['system_updates', 'idx_su_status', ['status']],

            // High-cardinality / time-ordered created_at columns
            ['ad_bookings', 'idx_ad_bookings_created_at', ['created_at']],
            ['blogs', 'idx_blogs_created_at', ['created_at']],
            ['blog_comments', 'idx_blog_comments_created_at', ['created_at']],
            ['bulk_import_batches', 'idx_bib_created_at', ['created_at']],
            ['bulk_import_urls', 'idx_biu_created_at', ['created_at']],
            ['companies', 'idx_companies_created_at', ['created_at']],
            ['company_reviews', 'idx_company_reviews_created_at', ['created_at']],
            ['company_team_members', 'idx_ctm_created_at', ['created_at']],
            ['conversations', 'idx_conversations_created_at', ['created_at']],
            ['coupons', 'idx_coupons_created_at', ['created_at']],
            ['data_import_batch_items', 'idx_dibi_created_at', ['created_at']],
            ['email_campaigns', 'idx_ec_created_at', ['created_at']],
            ['email_suppressions', 'idx_es_created_at', ['created_at']],
            ['hiring_records', 'idx_hr_created_at', ['created_at']],
            ['idempotency_keys', 'idx_idemp_created_at', ['created_at']],
            ['interview_feedback', 'idx_ifb_created_at', ['created_at']],
            ['interview_schedules', 'idx_isch_created_at', ['created_at']],
            ['interviews', 'idx_interviews_created_at', ['created_at']],
            ['job_alerts', 'idx_ja_created_at', ['created_at']],
            ['jobseeker_profiles', 'idx_jsp_created_at', ['created_at']],
            ['otp_codes', 'idx_otp_created_at', ['created_at']],
            ['password_resets', 'idx_pr_created_at', ['created_at']],
            ['personal_access_tokens', 'idx_pat_created_at', ['created_at']],
            ['push_subscriptions', 'idx_ps_created_at', ['created_at']],
            ['referrals', 'idx_ref_created_at', ['created_at']],
            ['seo_404_logs', 'idx_seo404_created_at', ['created_at']],
            ['seo_audit_issues', 'idx_sai_created_at', ['created_at']],
            ['user_resumes', 'idx_ur_created_at', ['created_at']],
            ['user_subscriptions', 'idx_us_created_at', ['created_at']],
            ['video_interviews', 'idx_vi_created_at', ['created_at']],
        ];

        foreach ($targetedIndexes as [$tbl, $idxName, $cols]) {
            $ensureIndex($tbl, $idxName, $cols);
        }
    },
];
