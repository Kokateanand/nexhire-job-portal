<?php
/**
 * NexHire - Email Campaigns and Automation Suite Migration
 */

if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', true);
}
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;

echo "=== NexHire Email & Automation Suite Migration ===\n\n";

$db = getDB();
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

try {
    // 1. Create email_campaigns table
    echo "Creating email_campaigns table...\n";
    $db->exec("CREATE TABLE IF NOT EXISTS `email_campaigns` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `title` VARCHAR(255) NOT NULL,
        `subject` VARCHAR(255) NOT NULL,
        `body` LONGTEXT NOT NULL,
        `status` ENUM('draft', 'scheduled', 'sending', 'sent') NOT NULL DEFAULT 'draft',
        `target_role` VARCHAR(50) DEFAULT 'all' COMMENT 'all, jobseeker, recruiter, admin',
        `scheduled_at` DATETIME DEFAULT NULL,
        `sent_at` DATETIME DEFAULT NULL,
        `recipients_count` INT UNSIGNED NOT NULL DEFAULT 0,
        `open_rate` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    echo "✅ email_campaigns table created.\n";

    // 2. Create automation_funnels table
    echo "Creating automation_funnels table...\n";
    $db->exec("CREATE TABLE IF NOT EXISTS `automation_funnels` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `title` VARCHAR(255) NOT NULL,
        `trigger_event` VARCHAR(100) NOT NULL COMMENT 'e.g. List Applied, Contact Created',
        `status` ENUM('draft', 'published') NOT NULL DEFAULT 'draft',
        `is_active` TINYINT(1) NOT NULL DEFAULT 1,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    echo "✅ automation_funnels table created.\n";

    // 3. Insert mock/default email campaigns if empty
    $count = $db->query("SELECT COUNT(*) FROM email_campaigns")->fetchColumn();
    if ($count == 0) {
        echo "Seeding email_campaigns table...\n";
        $stmt = $db->prepare("INSERT INTO email_campaigns (title, subject, body, status, target_role, scheduled_at, sent_at, recipients_count, open_rate) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        $stmt->execute([
            'Summer Internship Drive 2026', 
            'Exciting Summer Internship Openings at NexHire!', 
            '<h1>Accelerate Your Career</h1><p>Hi {{user_name}},</p><p>We are excited to share that several major recruiters have launched their summer internship applications on NexHire.</p><p>Check them out and apply today!</p>', 
            'sent', 
            'jobseeker', 
            null, 
            '2026-05-15 10:00:00', 
            120, 
            85.50
        ]);
        
        $stmt->execute([
            'Recruiter Talent-Search Tips', 
            'Find the Perfect Talent Fast: NexHire Analytics Suite', 
            '<h1>Recruiting Made Easy</h1><p>Dear Partner,</p><p>Explore our premium analytics dashboard to filter candidates by skill assessments, qualifications, and performance metrics.</p>', 
            'sent', 
            'recruiter', 
            null, 
            '2026-06-01 11:30:00', 
            88, 
            92.10
        ]);

        $stmt->execute([
            'Monthly Newsletter - July 2026', 
            'Top Job Trends, Salary Insights & Typing Tools', 
            '<h1>Monthly Roundup</h1><p>Hi Seeker,</p><p>Here is your career digest for July 2026.</p>', 
            'draft', 
            'jobseeker', 
            null, 
            null, 
            0, 
            0.00
        ]);

        $stmt->execute([
            'Weekly Scraper Summary report', 
            'Weekly automated jobs sync confirmation', 
            '<h1>System Scan Report</h1><p>Automated scraper finished synchronizing 250+ new jobs.</p>', 
            'scheduled', 
            'admin', 
            '2026-06-25 09:00:00', 
            null, 
            5, 
            0.00
        ]);
        echo "✅ Seeding email_campaigns complete.\n";
    } else {
        echo "ℹ️ email_campaigns table already has data. Skipping seed.\n";
    }

    // 4. Insert mock automation funnels if empty
    $countFun = $db->query("SELECT COUNT(*) FROM automation_funnels")->fetchColumn();
    if ($countFun == 0) {
        echo "Seeding automation_funnels table...\n";
        $stmt = $db->prepare("INSERT INTO automation_funnels (id, title, trigger_event, status, is_active) VALUES (?, ?, ?, ?, ?)");
        
        $stmt->execute([11, 'List Applied (Created at 2026-05-24)', 'List Applied', 'draft', 0]);
        $stmt->execute([10, 'intership starting application', 'List Applied', 'published', 1]);
        $stmt->execute([9, 'intership applicant 2200', 'List Applied', 'published', 1]);
        $stmt->execute([8, 'List Applied conform intership 2000', 'List Applied', 'published', 1]);
        $stmt->execute([4, 'Contact Created (Created at 2026-02-20)', 'Contact Created', 'draft', 0]);
        
        echo "✅ Seeding automation_funnels complete.\n";
    } else {
        echo "ℹ️ automation_funnels table already has data. Skipping seed.\n";
    }

    echo "\nAll migrations completed successfully!\n";

} catch (PDOException $e) {
    echo "❌ Error migrating database: " . $e->getMessage() . "\n";
    exit(1);
}
