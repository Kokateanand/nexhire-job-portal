<?php
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;
$db = getDB();

$migrations = [
    // Add slug and is_active to companies
    "ALTER TABLE companies ADD COLUMN IF NOT EXISTS slug VARCHAR(255) DEFAULT NULL",
    "ALTER TABLE companies ADD COLUMN IF NOT EXISTS is_active TINYINT(1) DEFAULT 1",
    "UPDATE companies SET slug = LOWER(REPLACE(REPLACE(REPLACE(name, ' ', '-'), '.', ''), ',', '')) WHERE slug IS NULL OR slug = ''",
    "ALTER TABLE companies ADD COLUMN IF NOT EXISTS founded_year YEAR DEFAULT NULL",
    
    // Add qualification and walk_in to jobs if not exist
    "ALTER TABLE jobs ADD COLUMN IF NOT EXISTS qualification VARCHAR(100) DEFAULT NULL",
    "ALTER TABLE jobs ADD COLUMN IF NOT EXISTS is_walk_in TINYINT(1) DEFAULT 0",
    "ALTER TABLE jobs ADD COLUMN IF NOT EXISTS whatsapp_number VARCHAR(20) DEFAULT NULL",
    
    // Add profile completion column if not exist
    "ALTER TABLE jobseeker_profiles ADD COLUMN IF NOT EXISTS profile_completion INT DEFAULT 0",
    
    // Admin reviews methods
    "ALTER TABLE company_reviews ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP",
    
    // Add applications_count to jobs if not exist
    "ALTER TABLE jobs ADD COLUMN IF NOT EXISTS applications_count INT DEFAULT 0",
];

$success = 0;
$errors = [];
foreach ($migrations as $sql) {
    try {
        $db->exec($sql);
        $success++;
        echo "✅ OK: " . substr($sql, 0, 70) . "\n";
    } catch (Exception $e) {
        $msg = $e->getMessage();
        if (str_contains($msg, 'Duplicate column') || str_contains($msg, 'already exists')) {
            echo "⏭️  Skip (already exists): " . substr($sql, 0, 70) . "\n";
            $success++;
        } else {
            $errors[] = $msg;
            echo "❌ ERROR: $msg\n";
        }
    }
}
echo "\nDone: $success succeeded, " . count($errors) . " errors.\n";
