<?php
/**
 * Idempotent Migration: Ensure interview_schedules has internal_notes & calendar_sequence columns
 * Fixes BUG-A13-01 (reschedule 400 SQLSTATE 42S22) and BUG-A13-02 (cancel 400 SQLSTATE 42S22).
 */
return function (PDO $db): void {
    $cols = [];
    foreach ($db->query('SHOW COLUMNS FROM interview_schedules')->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $cols[$c['Field']] = true;
    }
    if (!isset($cols['internal_notes'])) {
        $db->exec("ALTER TABLE `interview_schedules` ADD COLUMN `internal_notes` TEXT NULL AFTER `notes`");
    }
    if (!isset($cols['calendar_sequence'])) {
        $db->exec("ALTER TABLE `interview_schedules` ADD COLUMN `calendar_sequence` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `duration_minutes`");
    }
};
