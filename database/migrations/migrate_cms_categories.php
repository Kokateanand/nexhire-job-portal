<?php
/**
 * NexHire — Migration to add Blog & FAQ Categories
 */
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;

try {
    $db = getDB();
    echo "Starting CMS Categories Migration...\n";

    // 1. Create blog_categories table
    $db->exec("CREATE TABLE IF NOT EXISTS blog_categories (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL UNIQUE,
        slug VARCHAR(100) NOT NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    echo "✅ Table 'blog_categories' verified/created.\n";

    // 2. Create faq_categories table
    $db->exec("CREATE TABLE IF NOT EXISTS faq_categories (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL UNIQUE,
        slug VARCHAR(100) NOT NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    echo "✅ Table 'faq_categories' verified/created.\n";

    // 3. Alter blogs table
    try {
        $db->exec("ALTER TABLE blogs ADD COLUMN category_id INT UNSIGNED DEFAULT NULL");
        $db->exec("ALTER TABLE blogs ADD CONSTRAINT fk_blogs_category FOREIGN KEY (category_id) REFERENCES blog_categories(id) ON DELETE SET NULL");
        echo "✅ Column 'category_id' and constraint added to 'blogs'.\n";
    } catch (PDOException $e) {
        echo "ℹ️  'category_id' in 'blogs' already exists or skipped: " . $e->getMessage() . "\n";
    }

    // 4. Alter faqs table
    try {
        $db->exec("ALTER TABLE faqs ADD COLUMN category_id INT UNSIGNED DEFAULT NULL");
        $db->exec("ALTER TABLE faqs ADD CONSTRAINT fk_faqs_category FOREIGN KEY (category_id) REFERENCES faq_categories(id) ON DELETE SET NULL");
        echo "✅ Column 'category_id' and constraint added to 'faqs'.\n";
    } catch (PDOException $e) {
        echo "ℹ️  'category_id' in 'faqs' already exists or skipped: " . $e->getMessage() . "\n";
    }

    // 5. Seed Blog Categories if empty
    $chkBlogCat = $db->query("SELECT COUNT(*) FROM blog_categories")->fetchColumn();
    if ($chkBlogCat == 0) {
        $blogCats = [
            ['Career Tips', 'career-tips'],
            ['Resume Advice', 'resume-advice'],
            ['Interview Prep', 'interview-prep'],
            ['Industry Trends', 'industry-trends'],
            ['Hiring Guides', 'hiring-guides']
        ];
        $stmt = $db->prepare("INSERT INTO blog_categories (name, slug) VALUES (?, ?)");
        foreach ($blogCats as $cat) {
            $stmt->execute($cat);
        }
        echo "✅ Seeded default blog categories.\n";
    }

    // 6. Seed FAQ Categories if empty
    $chkFaqCat = $db->query("SELECT COUNT(*) FROM faq_categories")->fetchColumn();
    if ($chkFaqCat == 0) {
        $faqCats = [
            ['General Help', 'general-help'],
            ['For Job Seekers', 'for-job-seekers'],
            ['For Recruiters', 'for-recruiters'],
            ['Billing & Accounts', 'billing-accounts'],
            ['Technical Support', 'technical-support']
        ];
        $stmt = $db->prepare("INSERT INTO faq_categories (name, slug) VALUES (?, ?)");
        foreach ($faqCats as $cat) {
            $stmt->execute($cat);
        }
        echo "✅ Seeded default FAQ categories.\n";
    }

    echo "🎉 Migration Completed Successfully!\n";

} catch (Exception $e) {
    die("❌ Migration Error: " . $e->getMessage() . "\n");
}
