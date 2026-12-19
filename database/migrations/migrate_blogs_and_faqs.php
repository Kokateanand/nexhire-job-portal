<?php
/**
 * NexHire — Migration to create Blogs & FAQs tables and seed default data
 */
if (!defined('APP_DEBUG')) define('APP_DEBUG', true);

if (!function_exists('getDB')) {
    $dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
    if (file_exists($dbConfig)) {
        require_once $dbConfig;
    } else {
        die("❌ Error: Database config file could not be located.\n");
    }
}

try {
    $db = getDB();
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "<h2>Starting Blogs & FAQs Migration...</h2>";
    echo "<pre>";

    // 1. Verify/Create blog_categories table
    $db->exec("CREATE TABLE IF NOT EXISTS blog_categories (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL UNIQUE,
        slug VARCHAR(100) NOT NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    echo "✅ Table 'blog_categories' verified/created.\n";

    // 2. Verify/Create faq_categories table
    $db->exec("CREATE TABLE IF NOT EXISTS faq_categories (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL UNIQUE,
        slug VARCHAR(100) NOT NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    echo "✅ Table 'faq_categories' verified/created.\n";

    // 3. Verify/Create blogs table
    $db->exec("CREATE TABLE IF NOT EXISTS blogs (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        slug VARCHAR(255) NOT NULL UNIQUE,
        content LONGTEXT NOT NULL,
        image_path VARCHAR(255) DEFAULT NULL,
        author_id INT UNSIGNED NOT NULL,
        status ENUM('published','draft') NOT NULL DEFAULT 'draft',
        category_id INT UNSIGNED DEFAULT NULL,
        excerpt TEXT DEFAULT NULL,
        tags VARCHAR(255) DEFAULT NULL,
        meta_title VARCHAR(255) DEFAULT NULL,
        meta_description VARCHAR(255) DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_blogs_author FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE CASCADE,
        CONSTRAINT fk_blogs_category FOREIGN KEY (category_id) REFERENCES blog_categories(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    echo "✅ Table 'blogs' verified/created.\n";

    // 4. Verify/Create faqs table
    $db->exec("CREATE TABLE IF NOT EXISTS faqs (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        question TEXT NOT NULL,
        answer TEXT NOT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        category_id INT UNSIGNED DEFAULT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_faqs_category FOREIGN KEY (category_id) REFERENCES faq_categories(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    echo "✅ Table 'faqs' verified/created.\n";

    // 5. Seed default blog categories if empty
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

    // 6. Seed default FAQ categories if empty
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

    // 7. Fetch active categories for mapping
    $blogCatId = $db->query("SELECT id FROM blog_categories WHERE slug = 'career-tips'")->fetchColumn() ?: 1;
    $seekerFaqCatId = $db->query("SELECT id FROM faq_categories WHERE slug = 'for-job-seekers'")->fetchColumn() ?: 1;
    $recruiterFaqCatId = $db->query("SELECT id FROM faq_categories WHERE slug = 'for-recruiters'")->fetchColumn() ?: 1;
    $billingFaqCatId = $db->query("SELECT id FROM faq_categories WHERE slug = 'billing-accounts'")->fetchColumn() ?: 1;

    // 8. Fetch admin user id for blog authoring
    $adminId = $db->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn();
    if (!$adminId) {
        // Fallback to first user
        $adminId = $db->query("SELECT id FROM users LIMIT 1")->fetchColumn() ?: 1;
    }

    // 9. Seed a sample blog post if empty
    $chkBlogs = $db->query("SELECT COUNT(*) FROM blogs")->fetchColumn();
    if ($chkBlogs == 0) {
        $stmt = $db->prepare("INSERT INTO blogs (title, slug, content, author_id, status, category_id, excerpt, tags, meta_title, meta_description) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            'Top 10 Tech Skills in Demand for 2026',
            'top-tech-skills-2026',
            '<h3>The Future of Tech Hiring</h3><p>As we enter 2026, the technology landscape continues to evolve rapidly. AI integration, advanced cybersecurity protocols, and next-generation cloud architectures are leading the charge. Here are the top skills that employers look for on resumes today:</p><ul><li>AI Prompt Engineering & Fine-tuning</li><li>Rust & Go Systems Programming</li><li>Kubernetes & Cloud Orchestration</li><li>Zero-Trust Network Architectures</li><li>Data Analytics & Real-time Stream Parsing</li></ul>',
            $adminId,
            'published',
            $blogCatId,
            'Discover the most in-demand skills in the technology sector for 2026 and learn how to optimize your developer profile.',
            'tech,skills,careers,2026',
            'Top 10 Tech Skills in Demand for 2026',
            'Stay ahead of the curve with our comprehensive guide to the top tech skills sought by employers in 2026.'
        ]);
        echo "✅ Seeded default sample blog post.\n";
    }

    // 10. Seed standard FAQs if empty
    $chkFaqs = $db->query("SELECT COUNT(*) FROM faqs")->fetchColumn();
    if ($chkFaqs == 0) {
        $faqsList = [
            [
                'How do I create a Job Seeker account?',
                'To register as a job seeker, click on the "Register" button in the navigation header, fill in your details, select "Job Seeker" as your role, and verify your account via the OTP sent to your registered email.',
                1,
                $seekerFaqCatId
            ],
            [
                'How can I get my resume parsed and tailored by AI?',
                'Once logged in, navigate to "AI Tools" from your dashboard. Upload your PDF resume, and the platform will automatically structure it, calculate keyword compatibility, and suggest changes to match specific target job descriptions.',
                2,
                $seekerFaqCatId
            ],
            [
                'How do I post a new job vacancy?',
                'Log in as a Recruiter, purchase/activate a subscription plan (starting with the Free Trial), navigate to "Manage Jobs" from the sidebar, and click "Add Job". Complete the description, category, and requirements to post.',
                3,
                $recruiterFaqCatId
            ],
            [
                'What happens if I request a refund for a plan?',
                'Recruiters can request a refund for standard subscription packages from their dashboard within the refund eligibility period. Once initiated, the admin reviews the request, processes the refund, and terminates the plan.',
                4,
                $billingFaqCatId
            ],
        ];

        $stmt = $db->prepare("INSERT INTO faqs (question, answer, sort_order, category_id, is_active) VALUES (?, ?, ?, ?, 1)");
        foreach ($faqsList as $faq) {
            $stmt->execute($faq);
        }
        echo "✅ Seeded default frequently asked questions (FAQs).\n";
    }

    echo "\n🎉 Blogs and FAQs Migration Completed Successfully! 🎉\n";
    echo "</pre>";

} catch (Exception $e) {
    echo "\n❌ Migration Error: " . $e->getMessage() . "\n";
    echo "</pre>";
}
