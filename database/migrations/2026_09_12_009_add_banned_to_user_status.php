<?php
/**
 * Migration: 2026_09_12_009_add_banned_to_user_status
 * 
 * Expands users.status enum to include 'banned':
 * ENUM('pending', 'active', 'suspended', 'banned', 'deleted')
 */

return [
    'up' => function(PDO $db) {
        $db->exec("ALTER TABLE `users` MODIFY COLUMN `status` ENUM('pending', 'active', 'suspended', 'banned', 'deleted') NOT NULL DEFAULT 'pending'");
    },
    'down' => function(PDO $db) {
        $db->exec("ALTER TABLE `users` MODIFY COLUMN `status` ENUM('pending', 'active', 'suspended', 'deleted') NOT NULL DEFAULT 'pending'");
    }
];
