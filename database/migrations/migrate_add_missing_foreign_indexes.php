<?php
/**
 * Migration: Add Missing Indexes on Foreign Key & Search Filter Columns
 * Optimizes candidate location searches, job alert processing, and relational joins.
 */

require_once __DIR__ . '/../../app/Config/database.php';

echo "=== Running Migration: Add Missing Foreign Key Indexes ===\n";

$db = getDB();

$targets = [
    'activity_log' => ['entity_id' => 'idx_act_entity_id'],
    'companies' => [
        'taluka_id' => 'idx_comp_taluka_id',
        'village_id' => 'idx_comp_village_id'
    ],
    'interview_room_participants' => ['user_id' => 'idx_irp_user_id'],
    'interviews' => ['schedule_id' => 'idx_int_schedule_id'],
    'job_alerts' => [
        'state_id' => 'idx_ja_state_id',
        'district_id' => 'idx_ja_district_id',
        'category_id' => 'idx_ja_category_id'
    ],
    'jobs' => [
        'bulk_import_id' => 'idx_jobs_bulk_import_id',
        'village_id' => 'idx_jobs_village_id'
    ],
    'jobseeker_profiles' => [
        'state_id' => 'idx_jsp_state_id',
        'district_id' => 'idx_jsp_district_id',
        'taluka_id' => 'idx_jsp_taluka_id',
        'village_id' => 'idx_jsp_village_id'
    ],
    'moderation_logs' => [
        'admin_user_id' => 'idx_mod_admin_user_id',
        'uploader_user_id' => 'idx_mod_uploader_user_id'
    ],
    'payments' => ['subscription_id' => 'idx_pay_subscription_id'],
    'user_subscriptions' => ['payment_id' => 'idx_us_payment_id'],
    'video_interviews' => [
        'interview_schedule_id' => 'idx_vi_interview_schedule_id',
        'job_id' => 'idx_vi_job_id',
        'application_id' => 'idx_vi_application_id'
    ]
];

$added = 0;
$skipped = 0;

foreach ($targets as $table => $columns) {
    $tableSafe = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $res = $db->query("SHOW TABLES LIKE '{$tableSafe}'");
    if (!$res || !$res->fetch()) {
        echo "Table {$table} does not exist. Skipping.\n";
        continue;
    }

    $idxStmt = $db->query("SHOW INDEX FROM `{$tableSafe}`");
    $existingIndexes = [];
    while ($row = $idxStmt->fetch(PDO::FETCH_ASSOC)) {
        $existingIndexes[$row['Column_name']] = true;
        $existingIndexes[$row['Key_name']] = true;
    }

    $colStmt = $db->query("SHOW COLUMNS FROM `{$tableSafe}`");
    $existingCols = [];
    while ($col = $colStmt->fetch(PDO::FETCH_ASSOC)) {
        $existingCols[$col['Field']] = true;
    }

    foreach ($columns as $column => $indexName) {
        $columnSafe = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
        $indexNameSafe = preg_replace('/[^a-zA-Z0-9_]/', '', $indexName);

        if (!isset($existingCols[$columnSafe])) {
            echo "Column {$table}.{$column} does not exist. Skipping.\n";
            continue;
        }

        if (isset($existingIndexes[$indexNameSafe]) || isset($existingIndexes[$columnSafe])) {
            echo "Index for {$table}.{$column} already exists.\n";
            $skipped++;
            continue;
        }

        try {
            $sql = "ALTER TABLE `{$tableSafe}` ADD INDEX `{$indexNameSafe}` (`{$columnSafe}`)";
            $db->exec($sql);
            echo "[SUCCESS] Added index {$indexNameSafe} on {$tableSafe}.{$columnSafe}\n";
            $added++;
        } catch (Exception $e) {
            echo "[ERROR] Failed to add index on {$tableSafe}.{$columnSafe}: " . $e->getMessage() . "\n";
        }
    }
}

echo "=== Migration Complete: Added {$added}, Skipped {$skipped} ===\n";
