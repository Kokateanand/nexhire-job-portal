<?php
/**
 * Migration: Add Unique Constraint to payments.transaction_id
 * 
 * Prevents payment replay attacks and race condition double-credits
 * by enforcing a database-level UNIQUE index on transaction_id.
 */

$db = getDB();

echo "Starting payments unique transaction_id migration...\n";

try {
    // Check existing indexes on payments
    $indexes = $db->query("SHOW INDEX FROM `payments`")->fetchAll(PDO::FETCH_ASSOC);
    $existingIndexNames = array_unique(array_column($indexes, 'Key_name'));

    // If non-unique idx_transaction exists, drop it
    if (in_array('idx_transaction', $existingIndexNames)) {
        echo "Dropping non-unique index idx_transaction on payments...\n";
        $db->exec("ALTER TABLE `payments` DROP INDEX `idx_transaction`");
    }

    // Add unique index if not already present
    if (!in_array('uq_payments_transaction_id', $existingIndexNames)) {
        echo "Adding UNIQUE KEY uq_payments_transaction_id (transaction_id) on payments...\n";
        $db->exec("ALTER TABLE `payments` ADD UNIQUE KEY `uq_payments_transaction_id` (`transaction_id`)");
        echo "Successfully added UNIQUE index uq_payments_transaction_id!\n";
    } else {
        echo "UNIQUE index uq_payments_transaction_id already exists.\n";
    }

    echo "Payments table unique constraint migration complete.\n";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    throw $e;
}
