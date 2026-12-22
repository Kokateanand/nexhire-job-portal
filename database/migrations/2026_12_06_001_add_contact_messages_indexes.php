<?php
/**
 * NexHire - Migration: 2026_12_06_001_add_contact_messages_indexes
 * Adds missing query/sort indexes on contact_messages.status and contact_messages.created_at.
 */

return [
    'up' => function (PDO $db) {
        $indexes = [
            'idx_contact_status'  => "ALTER TABLE `contact_messages` ADD INDEX `idx_contact_status` (`status`)",
            'idx_contact_created' => "ALTER TABLE `contact_messages` ADD INDEX `idx_contact_created` (`created_at`)",
        ];
        foreach ($indexes as $name => $sql) {
            $exists = $db->query("SHOW INDEX FROM `contact_messages` WHERE Key_name = " . $db->quote($name))->fetch();
            if (!$exists) {
                $db->exec($sql);
            }
        }
    },

    'down' => function (PDO $db) {
        foreach (['idx_contact_status', 'idx_contact_created'] as $name) {
            try {
                $exists = $db->query("SHOW INDEX FROM `contact_messages` WHERE Key_name = " . $db->quote($name))->fetch();
                if ($exists) {
                    $db->exec("ALTER TABLE `contact_messages` DROP INDEX `{$name}`");
                }
            } catch (\Throwable $e) {
                error_log("[migration 2026_12_06_001] Drop index {$name}: " . $e->getMessage());
            }
        }
    }
];
