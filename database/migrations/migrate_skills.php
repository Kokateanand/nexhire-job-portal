<?php
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;
$db = getDB();
$stmt = $db->query("SHOW COLUMNS FROM `jobseeker_skills` LIKE 'is_verified'");
$exists = (bool)($stmt && $stmt->fetch(PDO::FETCH_ASSOC));
if ($stmt) $stmt->closeCursor();
if (!$exists) {
    $db->exec("ALTER TABLE `jobseeker_skills` ADD COLUMN `is_verified` TINYINT(1) DEFAULT 0");
    echo "Column is_verified added successfully!\n";
} else {
    echo "Column is_verified already exists.\n";
}
