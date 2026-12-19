<?php
/**
 * Test Stale Mailer Queue Recovery
 */
require dirname(__DIR__, 2) . '/app/Config/database.php';
require dirname(__DIR__, 2) . '/app/Core/helpers.php';
require dirname(__DIR__, 2) . '/app/Core/Mailer.php';

$db = getDB();

// Cleanup any old test records
$db->exec("DELETE FROM email_queue WHERE to_email = 'test_stale@nexhire.com'");

echo "--- Inserting a stale 'sending' email record (15 minutes old) ---\n";
// Set updated_at and created_at to 15 minutes ago
$stmt = $db->prepare("
    INSERT INTO email_queue (to_email, to_name, subject, body_html, status, priority, attempts, created_at, updated_at) 
    VALUES ('test_stale@nexhire.com', 'Stale Candidate', 'Test Stale Recovery', 'This is test content', 'sending', 0, 1, DATE_SUB(NOW(), INTERVAL 15 MINUTE), DATE_SUB(NOW(), INTERVAL 15 MINUTE))
");
$stmt->execute();
$id = $db->lastInsertId();
echo "Inserted record ID: $id\n\n";

Mailer::setSmtpOffline(true);

echo "--- Running Mailer::processQueue() ---\n";
// Call Mailer::processQueue to process
$results = Mailer::processQueue(10);
print_r($results);

// Check if the record was processed
$check = $db->prepare("SELECT status, attempts, error_message FROM email_queue WHERE id = ?");
$check->execute([$id]);
$row = $check->fetch(PDO::FETCH_ASSOC);

echo "\nUpdated Record State:\n";
print_r($row);

if ($row && ($row['status'] === 'sent' || $row['status'] === 'failed' || (in_array($row['status'], ['pending', 'queued']) && $row['attempts'] > 1))) {
    echo "\n✅ SUCCESS: Stale sending email was successfully recovered and processed!\n";
    $exitCode = 0;
} else {
    echo "\n❌ FAILURE: Stale sending email was not recovered.\n";
    $exitCode = 1;
}

// Cleanup
$db->prepare("DELETE FROM email_queue WHERE id = ?")->execute([$id]);
exit($exitCode);
