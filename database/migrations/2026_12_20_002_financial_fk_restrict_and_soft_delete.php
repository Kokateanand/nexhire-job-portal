<?php
/**
 * NexHire - Migration: 2026_12_20_002_financial_fk_restrict_and_soft_delete
 * Switches financial/hiring foreign keys from ON DELETE CASCADE to ON DELETE RESTRICT
 * and adds missing RESTRICT foreign keys on ad_bookings.
 */

return [
    'up' => static function (PDO $db): void {
        $getFkRule = static function (string $table, string $constraint) use ($db): ?string {
            $st = $db->prepare("
                SELECT DELETE_RULE
                FROM information_schema.REFERENTIAL_CONSTRAINTS
                WHERE CONSTRAINT_SCHEMA = DATABASE()
                  AND TABLE_NAME = ?
                  AND CONSTRAINT_NAME = ?
                LIMIT 1
            ");
            $st->execute([$table, $constraint]);
            $rule = $st->fetchColumn();
            $st->closeCursor();
            return $rule !== false ? strtoupper((string)$rule) : null;
        };

        $ensureRestrictFk = static function (string $table, string $constraint, string $col, string $refTable, string $refCol) use ($db, $getFkRule): void {
            $current = $getFkRule($table, $constraint);
            if ($current === 'RESTRICT') {
                return;
            }
            if ($current !== null) {
                $db->exec("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$constraint}`");
            }
            $db->exec("ALTER TABLE `{$table}` ADD CONSTRAINT `{$constraint}` FOREIGN KEY (`{$col}`) REFERENCES `{$refTable}` (`{$refCol}`) ON DELETE RESTRICT");
        };

        $ensureRestrictFk('credit_transactions', 'fk_ct_user', 'user_id', 'users', 'id');
        $ensureRestrictFk('credit_wallets', 'fk_cw_user', 'user_id', 'users', 'id');
        $ensureRestrictFk('ad_bookings', 'fk_ad_bookings_user', 'user_id', 'users', 'id');
        $ensureRestrictFk('ad_bookings', 'fk_ad_bookings_payment', 'payment_id', 'payments', 'id');
        $ensureRestrictFk('hiring_records', 'fk_hr_application', 'application_id', 'job_applications', 'id');
        $ensureRestrictFk('hiring_records', 'fk_hr_candidate', 'candidate_id', 'users', 'id');
        $ensureRestrictFk('hiring_records', 'fk_hr_job', 'job_id', 'jobs', 'id');
        $ensureRestrictFk('hiring_records', 'fk_hr_recruiter', 'recruiter_id', 'users', 'id');
        $ensureRestrictFk('payments', 'payments_ibfk_1', 'user_id', 'users', 'id');
        $ensureRestrictFk('user_subscriptions', 'user_subscriptions_ibfk_1', 'user_id', 'users', 'id');
        $ensureRestrictFk('user_subscriptions', 'user_subscriptions_ibfk_2', 'plan_id', 'subscription_plans', 'id');
    },
];
