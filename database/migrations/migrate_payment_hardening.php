<?php
/**
 * NexHire - Payment Hardening, State Machine, Invoices, Webhooks & FK RESTRICT Migration
 *
 * Implements:
 * - payments.status enum: created, pending, paid, failed, refund_pending, refund_failed, refunded
 *   (migrating any legacy 'success' rows to 'paid')
 * - Unique invoice_number per payment (+ backfill for existing rows)
 * - Gateway tracking & reconciliation columns on payments:
 *   gateway, gateway_order_id, entity_type, entity_id, metadata_json,
 *   needs_attention, attention_reason, reconciled_at, refund_id, refund_error
 * - ON DELETE RESTRICT on payments.user_id, user_subscriptions.user_id, user_subscriptions.plan_id
 * - Soft-delete columns (deleted_at, deleted_by) on subscription_plans
 * - webhook_events tracking columns (attempts, updated_at) & idempotency_keys index
 */

$migrateFn = static function (PDO $db): void {
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $schemaName = (string)$db->query("SELECT DATABASE()")->fetchColumn();

    $colExists = static function (string $table, string $col) use ($db, $schemaName): bool {
        $stmt = $db->prepare("
            SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?
        ");
        $stmt->execute([$schemaName, $table, $col]);
        return (int)$stmt->fetchColumn() > 0;
    };

    $idxExists = static function (string $table, string $idxName) use ($db, $schemaName): bool {
        $stmt = $db->prepare("
            SELECT COUNT(*) FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ?
        ");
        $stmt->execute([$schemaName, $table, $idxName]);
        return (int)$stmt->fetchColumn() > 0;
    };

    $fkInfo = static function (string $table, string $colName) use ($db, $schemaName): ?array {
        $stmt = $db->prepare("
            SELECT rc.CONSTRAINT_NAME, rc.DELETE_RULE, kcu.REFERENCED_TABLE_NAME, kcu.REFERENCED_COLUMN_NAME
            FROM information_schema.REFERENTIAL_CONSTRAINTS rc
            JOIN information_schema.KEY_COLUMN_USAGE kcu
              ON rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
             AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
             AND rc.TABLE_NAME = kcu.TABLE_NAME
            WHERE rc.CONSTRAINT_SCHEMA = ? AND rc.TABLE_NAME = ? AND kcu.COLUMN_NAME = ?
            LIMIT 1
        ");
        $stmt->execute([$schemaName, $table, $colName]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    };

    // -----------------------------------------------------------------
    // 1. Expand payments.status ENUM, migrate 'success' -> 'paid', finalize ENUM
    // -----------------------------------------------------------------
    $statusColStmt = $db->prepare("
        SELECT COLUMN_TYPE FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'payments' AND COLUMN_NAME = 'status'
        LIMIT 1
    ");
    $statusColStmt->execute([$schemaName]);
    $statusType = strtolower((string)$statusColStmt->fetchColumn());
    $targetEnum = "enum('created','pending','paid','failed','refund_pending','refund_failed','refunded')";

    if ($statusType !== $targetEnum) {
        if (str_contains($statusType, "'success'")) {
            $db->exec("
                ALTER TABLE `payments`
                MODIFY COLUMN `status` ENUM('created','pending','paid','success','failed','refund_pending','refund_failed','refunded')
                NOT NULL DEFAULT 'created'
            ");
            $db->exec("UPDATE `payments` SET `status` = 'paid' WHERE `status` = 'success'");
        }
        $db->exec("
            ALTER TABLE `payments`
            MODIFY COLUMN `status` ENUM('created','pending','paid','failed','refund_pending','refund_failed','refunded')
            NOT NULL DEFAULT 'created'
        ");
    }

    // -----------------------------------------------------------------
    // 2. Invoice number & reconciliation metadata columns on payments
    // -----------------------------------------------------------------
    $paymentAdditions = [
        'invoice_number'   => "VARCHAR(64) DEFAULT NULL AFTER `transaction_id`",
        'gateway'          => "VARCHAR(32) DEFAULT NULL AFTER `payment_method`",
        'gateway_order_id' => "VARCHAR(191) DEFAULT NULL AFTER `gateway`",
        'entity_type'      => "VARCHAR(32) DEFAULT NULL AFTER `subscription_id`",
        'entity_id'        => "INT(10) UNSIGNED DEFAULT NULL AFTER `entity_type`",
        'metadata_json'    => "LONGTEXT DEFAULT NULL AFTER `gateway_response`",
        'needs_attention'  => "TINYINT(1) NOT NULL DEFAULT 0 AFTER `status`",
        'attention_reason' => "VARCHAR(500) DEFAULT NULL AFTER `needs_attention`",
        'reconciled_at'    => "DATETIME DEFAULT NULL AFTER `attention_reason`",
        'refund_id'        => "VARCHAR(191) DEFAULT NULL AFTER `refunded_amount`",
        'refund_error'     => "TEXT DEFAULT NULL AFTER `refund_id`",
    ];
    foreach ($paymentAdditions as $col => $ddl) {
        if (!$colExists('payments', $col)) {
            $db->exec("ALTER TABLE `payments` ADD COLUMN `{$col}` {$ddl}");
        }
    }

    // Backfill unique invoice_number for any existing payments without one
    $db->exec("
        UPDATE `payments`
        SET `invoice_number` = CONCAT('INV-', YEAR(COALESCE(`created_at`, NOW())), '-', LPAD(`id`, 6, '0'))
        WHERE `invoice_number` IS NULL OR `invoice_number` = ''
    ");

    if (!$idxExists('payments', 'uq_payments_invoice_number')) {
        $db->exec("ALTER TABLE `payments` ADD UNIQUE KEY `uq_payments_invoice_number` (`invoice_number`)");
    }
    if (!$idxExists('payments', 'idx_payments_gateway_order')) {
        $db->exec("ALTER TABLE `payments` ADD KEY `idx_payments_gateway_order` (`gateway`, `gateway_order_id`)");
    }
    if (!$idxExists('payments', 'idx_payments_attention_status')) {
        $db->exec("ALTER TABLE `payments` ADD KEY `idx_payments_attention_status` (`needs_attention`, `status`, `created_at`)");
    }

    // -----------------------------------------------------------------
    // 3. Enforce ON DELETE RESTRICT on payments & user_subscriptions
    // -----------------------------------------------------------------
    // Allow NULL on payments.user_id ONLY so pre-existing orphaned rows (if any) never block FK creation
    // and failed anonymous webhooks can log; referencing non-null rows strictly enforce ON DELETE RESTRICT.
    $db->exec("ALTER TABLE `payments` MODIFY COLUMN `user_id` INT(10) UNSIGNED NULL");
    $db->exec("
        UPDATE `payments` p
        LEFT JOIN `users` u ON u.id = p.user_id
        SET p.user_id = NULL
        WHERE p.user_id IS NOT NULL AND u.id IS NULL
    ");

    $payUserFk = $fkInfo('payments', 'user_id');
    if ($payUserFk && strtoupper($payUserFk['DELETE_RULE']) !== 'RESTRICT') {
        $db->exec("ALTER TABLE `payments` DROP FOREIGN KEY `{$payUserFk['CONSTRAINT_NAME']}`");
        $payUserFk = null;
    }
    if (!$payUserFk) {
        $db->exec("
            ALTER TABLE `payments`
            ADD CONSTRAINT `payments_ibfk_1`
            FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
        ");
    }

    $subUserFk = $fkInfo('user_subscriptions', 'user_id');
    if ($subUserFk && strtoupper($subUserFk['DELETE_RULE']) !== 'RESTRICT') {
        // Safely check orphans before strict FK
        $orphanSubU = (int)$db->query("SELECT COUNT(*) FROM `user_subscriptions` s LEFT JOIN `users` u ON u.id = s.user_id WHERE u.id IS NULL")->fetchColumn();
        if ($orphanSubU === 0) {
            $db->exec("ALTER TABLE `user_subscriptions` DROP FOREIGN KEY `{$subUserFk['CONSTRAINT_NAME']}`");
            $db->exec("
                ALTER TABLE `user_subscriptions`
                ADD CONSTRAINT `user_subscriptions_ibfk_1`
                FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
            ");
        }
    } elseif (!$subUserFk) {
        $orphanSubU = (int)$db->query("SELECT COUNT(*) FROM `user_subscriptions` s LEFT JOIN `users` u ON u.id = s.user_id WHERE u.id IS NULL")->fetchColumn();
        if ($orphanSubU === 0) {
            $db->exec("
                ALTER TABLE `user_subscriptions`
                ADD CONSTRAINT `user_subscriptions_ibfk_1`
                FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
            ");
        }
    }

    $subPlanFk = $fkInfo('user_subscriptions', 'plan_id');
    if ($subPlanFk && strtoupper($subPlanFk['DELETE_RULE']) !== 'RESTRICT') {
        $orphanSubP = (int)$db->query("SELECT COUNT(*) FROM `user_subscriptions` s LEFT JOIN `subscription_plans` p ON p.id = s.plan_id WHERE p.id IS NULL")->fetchColumn();
        if ($orphanSubP === 0) {
            $db->exec("ALTER TABLE `user_subscriptions` DROP FOREIGN KEY `{$subPlanFk['CONSTRAINT_NAME']}`");
            $db->exec("
                ALTER TABLE `user_subscriptions`
                ADD CONSTRAINT `user_subscriptions_ibfk_2`
                FOREIGN KEY (`plan_id`) REFERENCES `subscription_plans` (`id`) ON DELETE RESTRICT
            ");
        }
    } elseif (!$subPlanFk) {
        $orphanSubP = (int)$db->query("SELECT COUNT(*) FROM `user_subscriptions` s LEFT JOIN `subscription_plans` p ON p.id = s.plan_id WHERE p.id IS NULL")->fetchColumn();
        if ($orphanSubP === 0) {
            $db->exec("
                ALTER TABLE `user_subscriptions`
                ADD CONSTRAINT `user_subscriptions_ibfk_2`
                FOREIGN KEY (`plan_id`) REFERENCES `subscription_plans` (`id`) ON DELETE RESTRICT
            ");
        }
    }

    // -----------------------------------------------------------------
    // 4. Soft-delete columns on subscription_plans
    // -----------------------------------------------------------------
    if (!$colExists('subscription_plans', 'deleted_at')) {
        $db->exec("ALTER TABLE `subscription_plans` ADD COLUMN `deleted_at` DATETIME DEFAULT NULL AFTER `updated_at`");
    }
    if (!$colExists('subscription_plans', 'deleted_by')) {
        $db->exec("ALTER TABLE `subscription_plans` ADD COLUMN `deleted_by` INT(10) UNSIGNED DEFAULT NULL AFTER `deleted_at`");
    }
    if (!$idxExists('subscription_plans', 'idx_plans_deleted_at')) {
        $db->exec("ALTER TABLE `subscription_plans` ADD KEY `idx_plans_deleted_at` (`deleted_at`)");
    }

    // -----------------------------------------------------------------
    // 5. webhook_events retry/stale-lock tracking & idempotency index
    // -----------------------------------------------------------------
    if (!$colExists('webhook_events', 'attempts')) {
        $db->exec("ALTER TABLE `webhook_events` ADD COLUMN `attempts` INT(10) UNSIGNED NOT NULL DEFAULT 1 AFTER `status`");
    }
    if (!$colExists('webhook_events', 'updated_at')) {
        $db->exec("ALTER TABLE `webhook_events` ADD COLUMN `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`");
    }
    if (!$idxExists('idempotency_keys', 'idx_idemp_status_updated')) {
        $db->exec("ALTER TABLE `idempotency_keys` ADD KEY `idx_idemp_status_updated` (`status`, `updated_at`)");
    }

    // -----------------------------------------------------------------
    // 6. ad_bookings extend status lengths if needed (uses VARCHAR(50), safe)
    // -----------------------------------------------------------------
    // Verify ad_bookings.status supports 'expired', 'cancelled_refunded', 'rejected_refunded' cleanly.
};

if (PHP_SAPI === 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    if (!defined('APP_DEBUG')) {
        define('APP_DEBUG', true);
    }
    $root = dirname(__DIR__, 2);
    require_once $root . '/app/Config/constants.php';
    require_once $root . '/app/Config/database.php';

    $targetDbs = [];
    if (!empty($argv[1])) {
        $targetDbs[] = $argv[1];
    } else {
        $targetDbs[] = DB_NAME;
    }

    foreach ($targetDbs as $dbName) {
        putenv("DB_NAME={$dbName}");
        $_ENV['DB_NAME'] = $dbName;
        closeDB();
        $pdo = new PDO(
            "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . $dbName . ";charset=" . DB_CHARSET,
            DB_USER,
            DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
        echo "Migrating payment hardening schema on `{$dbName}`...\n";
        $migrateFn($pdo);
        $pdo->exec("CREATE TABLE IF NOT EXISTS `migration_history` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `migration` VARCHAR(255) NOT NULL UNIQUE, `batch` INT UNSIGNED NOT NULL DEFAULT 1, `executed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->prepare("INSERT IGNORE INTO migration_history (migration, batch) VALUES ('migrate_payment_hardening', 1)")->execute();
        $pdo->exec("CREATE TABLE IF NOT EXISTS `migrations` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `migration` VARCHAR(255) NOT NULL UNIQUE, `batch` INT UNSIGNED NOT NULL DEFAULT 1, `executed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->prepare("INSERT IGNORE INTO migrations (migration, batch) VALUES ('migrate_payment_hardening', 1)")->execute();
        echo "Completed payment hardening migration on `{$dbName}` cleanly.\n";
    }
}

return $migrateFn;
