<?php
/**
 * Migration: 2026_09_11_004_performance_indexes.php
 * Adds performance indexes on high-frequency tables (notifications, messages, status history)
 * and schema enhancements to resume_parse_jobs for queue processing, retries, timeout, and duplicate protection.
 */

return new class {
    public function up(PDO $db): void {
        // 1. Index on notifications (user_id, id) for ultra-fast polling & descending reads
        $this->addIndexIfNotExists($db, 'notifications', 'idx_notif_user_id', '(user_id, id)');

        // 2. Index on application_status_history (application_id, changed_at) for fast event polling
        $this->addIndexIfNotExists($db, 'application_status_history', 'idx_ash_app_changed', '(application_id, changed_at)');

        // 3. Indexes on messages
        $this->addIndexIfNotExists($db, 'messages', 'idx_msg_conv_id', '(conversation_id, id)');
        $this->addIndexIfNotExists($db, 'messages', 'idx_msg_sender_created', '(sender_id, created_at)');

        // 4. Enhance resume_parse_jobs for async background worker, retries, timeout, and duplicate protection
        $this->addColumnIfNotExists($db, 'resume_parse_jobs', 'file_hash', 'VARCHAR(64) NULL AFTER file_ext');
        $this->addColumnIfNotExists($db, 'resume_parse_jobs', 'attempts', 'INT NOT NULL DEFAULT 0 AFTER status');
        $this->addColumnIfNotExists($db, 'resume_parse_jobs', 'max_attempts', 'INT NOT NULL DEFAULT 3 AFTER attempts');
        $this->addColumnIfNotExists($db, 'resume_parse_jobs', 'started_at', 'DATETIME NULL AFTER max_attempts');
        $this->addColumnIfNotExists($db, 'resume_parse_jobs', 'timeout_seconds', 'INT NOT NULL DEFAULT 60 AFTER started_at');

        $this->addIndexIfNotExists($db, 'resume_parse_jobs', 'idx_rpj_user_hash', '(user_id, file_hash)');
        $this->addIndexIfNotExists($db, 'resume_parse_jobs', 'idx_rpj_status_created', '(status, created_at)');
    }

    public function down(PDO $db): void {
        $this->dropIndexIfExists($db, 'notifications', 'idx_notif_user_id');
        $this->dropIndexIfExists($db, 'application_status_history', 'idx_ash_app_changed');
        $this->dropIndexIfExists($db, 'messages', 'idx_msg_conv_id');
        $this->dropIndexIfExists($db, 'messages', 'idx_msg_sender_created');
        $this->dropIndexIfExists($db, 'resume_parse_jobs', 'idx_rpj_user_hash');
        $this->dropIndexIfExists($db, 'resume_parse_jobs', 'idx_rpj_status_created');
    }

    private function addIndexIfNotExists(PDO $db, string $table, string $indexName, string $columns): void {
        $stmt = $db->prepare("SHOW INDEX FROM `{$table}` WHERE Key_name = ?");
        $stmt->execute([$indexName]);
        if (!$stmt->fetch()) {
            $db->exec("ALTER TABLE `{$table}` ADD INDEX `{$indexName}` {$columns}");
        }
    }

    private function dropIndexIfExists(PDO $db, string $table, string $indexName): void {
        $stmt = $db->prepare("SHOW INDEX FROM `{$table}` WHERE Key_name = ?");
        $stmt->execute([$indexName]);
        if ($stmt->fetch()) {
            $db->exec("ALTER TABLE `{$table}` DROP INDEX `{$indexName}`");
        }
    }

    private function addColumnIfNotExists(PDO $db, string $table, string $column, string $definition): void {
        $stmt = $db->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
        if (!$stmt->fetch()) {
            $db->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        }
    }
};
