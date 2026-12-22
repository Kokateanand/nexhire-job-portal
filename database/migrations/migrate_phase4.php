<?php
/**
 * NexHire — Phase 4 Database Migration (Fixed)
 * Uses correct existing table names and removes problematic FK constraints
 */

if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', true);
}
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;

echo "=== NexHire Phase 4 Migration ===\n\n";

$db = getDB();
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$statements = [

    // ── Pre-Screening Questions ──
    "CREATE TABLE IF NOT EXISTS screening_questions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        job_id INT NOT NULL,
        question_text VARCHAR(500) NOT NULL,
        question_type ENUM('text','yesno','choice') DEFAULT 'text',
        options JSON DEFAULT NULL,
        is_required TINYINT(1) DEFAULT 1,
        sort_order INT DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_screening_job (job_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS screening_answers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        application_id INT NOT NULL,
        question_id INT NOT NULL,
        answer_text TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_screening_app (application_id),
        INDEX idx_screening_q (question_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    // ── Interview Questions Database ──
    "CREATE TABLE IF NOT EXISTS interview_questions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        company_id INT DEFAULT NULL,
        company_name_text VARCHAR(255) DEFAULT NULL,
        role_title VARCHAR(255) NOT NULL,
        question TEXT NOT NULL,
        answer_hint TEXT DEFAULT NULL,
        difficulty ENUM('easy','medium','hard') DEFAULT 'medium',
        question_type ENUM('technical','hr','behavioral','aptitude') DEFAULT 'technical',
        submitted_by INT DEFAULT NULL,
        status ENUM('pending','approved','rejected') DEFAULT 'pending',
        upvotes INT DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_iq_status (status),
        INDEX idx_iq_company (company_id),
        INDEX idx_iq_role (role_title)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    // ── Professional Communities ──
    "CREATE TABLE IF NOT EXISTS communities (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        slug VARCHAR(255) NOT NULL UNIQUE,
        description TEXT,
        icon VARCHAR(50) DEFAULT 'fa-users',
        cover_color VARCHAR(50) DEFAULT '#6c63ff',
        category ENUM('industry','skill','career','general') DEFAULT 'industry',
        member_count INT DEFAULT 0,
        post_count INT DEFAULT 0,
        is_active TINYINT(1) DEFAULT 1,
        created_by INT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_comm_slug (slug),
        INDEX idx_comm_active (is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS community_members (
        id INT AUTO_INCREMENT PRIMARY KEY,
        community_id INT NOT NULL,
        user_id INT NOT NULL,
        role ENUM('member','moderator') DEFAULT 'member',
        joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uk_comm_member (community_id, user_id),
        INDEX idx_cm_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS community_posts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        community_id INT NOT NULL,
        user_id INT NOT NULL,
        title VARCHAR(500) DEFAULT NULL,
        content TEXT NOT NULL,
        post_type ENUM('discussion','question','tip','announcement') DEFAULT 'discussion',
        likes_count INT DEFAULT 0,
        replies_count INT DEFAULT 0,
        is_pinned TINYINT(1) DEFAULT 0,
        status ENUM('active','reported','hidden') DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_cp_community (community_id, created_at),
        INDEX idx_cp_pinned (community_id, is_pinned)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS community_replies (
        id INT AUTO_INCREMENT PRIMARY KEY,
        post_id INT NOT NULL,
        user_id INT NOT NULL,
        content TEXT NOT NULL,
        likes_count INT DEFAULT 0,
        status ENUM('active','reported','hidden') DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_cr_post (post_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS community_likes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        post_id INT DEFAULT NULL,
        reply_id INT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uk_post_like (user_id, post_id),
        UNIQUE KEY uk_reply_like (user_id, reply_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];

// Run table creates
$success = 0; $errors = 0;
foreach ($statements as $sql) {
    try {
        $db->exec($sql);
        preg_match('/CREATE TABLE IF NOT EXISTS (\w+)/', $sql, $m);
        echo "  ✅ {$m[1]}\n";
        $success++;
    } catch (PDOException $e) {
        preg_match('/CREATE TABLE IF NOT EXISTS (\w+)/', $sql, $m);
        echo "  ❌ {$m[1]}: {$e->getMessage()}\n";
        $errors++;
    }
}

// ── Column additions ──
$columns = [
    "ALTER TABLE ads ADD COLUMN IF NOT EXISTS is_active TINYINT(1) DEFAULT 1",
    "ALTER TABLE jobs ADD COLUMN IF NOT EXISTS has_screening TINYINT(1) DEFAULT 0",
];
foreach ($columns as $sql) {
    try { $db->exec($sql); echo "  ✅ Column added\n"; }
    catch (PDOException $e) { echo "  ⚠️ Column: {$e->getMessage()}\n"; }
}

// ── Fix email_templates table structure ──
try {
    $cols = $db->query("DESCRIBE email_templates")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('template_key', $cols)) {
        $db->exec("ALTER TABLE email_templates ADD COLUMN template_key VARCHAR(100) DEFAULT NULL AFTER id");
        $db->exec("ALTER TABLE email_templates ADD COLUMN variables TEXT DEFAULT NULL");
        echo "  ✅ email_templates columns added\n";
    } else {
        echo "  ✅ email_templates already has template_key\n";
    }
} catch (PDOException $e) {
    echo "  ⚠️ email_templates fix: {$e->getMessage()}\n";
}

// ── Insert default email templates ──
$templates = [
    ['job_alert', 'Job Alert Notification', 'New jobs matching your alert: {{alert_keywords}}',
     '<div style="font-family:Inter,sans-serif;max-width:600px;margin:0 auto;padding:30px;background:#f8f9fa;border-radius:12px"><div style="background:linear-gradient(135deg,#6c63ff,#5a52d5);color:#fff;padding:24px 30px;border-radius:12px 12px 0 0;text-align:center"><h1 style="margin:0;font-size:24px">🔔 New Job Alert</h1><p style="margin:8px 0 0;opacity:0.9">Jobs matching: {{alert_keywords}}</p></div><div style="background:#fff;padding:30px;border-radius:0 0 12px 12px">{{job_cards}}<div style="text-align:center;margin-top:20px"><a href="{{site_url}}/jobs" style="display:inline-block;background:#6c63ff;color:#fff;padding:12px 30px;border-radius:8px;text-decoration:none;font-weight:600">Browse All Jobs</a></div></div></div>',
     json_encode(['alert_keywords', 'job_cards', 'site_url', 'site_name'])],
    ['new_application', 'New Application Received', 'New application for {{job_title}}',
     '<div style="font-family:Inter,sans-serif;max-width:600px;margin:0 auto;padding:30px;background:#f8f9fa;border-radius:12px"><div style="background:linear-gradient(135deg,#00d9a5,#00b386);color:#fff;padding:24px 30px;border-radius:12px 12px 0 0;text-align:center"><h1 style="margin:0;font-size:24px">📄 New Application</h1></div><div style="background:#fff;padding:30px;border-radius:0 0 12px 12px"><p>Hi {{recruiter_name}},</p><p><strong>{{applicant_name}}</strong> has applied for <strong>{{job_title}}</strong>.</p><div style="text-align:center;margin-top:20px"><a href="{{applicant_url}}" style="display:inline-block;background:#00d9a5;color:#fff;padding:12px 30px;border-radius:8px;text-decoration:none;font-weight:600">View Application</a></div></div></div>',
     json_encode(['recruiter_name', 'applicant_name', 'job_title', 'applicant_url'])],
    ['application_status', 'Application Status Update', 'Update on your application for {{job_title}}',
     '<div style="font-family:Inter,sans-serif;max-width:600px;margin:0 auto;padding:30px;background:#f8f9fa;border-radius:12px"><div style="background:linear-gradient(135deg,#6c63ff,#5a52d5);color:#fff;padding:24px 30px;border-radius:12px 12px 0 0;text-align:center"><h1 style="margin:0;font-size:24px">📋 Application Update</h1></div><div style="background:#fff;padding:30px;border-radius:0 0 12px 12px"><p>Hi {{seeker_name}},</p><p>Your application for <strong>{{job_title}}</strong> at <strong>{{company_name}}</strong> has been updated to: <strong style="color:#6c63ff">{{status}}</strong></p><div style="text-align:center;margin-top:20px"><a href="{{site_url}}/seeker/applications" style="display:inline-block;background:#6c63ff;color:#fff;padding:12px 30px;border-radius:8px;text-decoration:none;font-weight:600">View Applications</a></div></div></div>',
     json_encode(['seeker_name', 'job_title', 'company_name', 'status', 'site_url'])],
    ['welcome', 'Welcome to NexHire!', 'Welcome to {{site_name}}, {{user_name}}!',
     '<div style="font-family:Inter,sans-serif;max-width:600px;margin:0 auto;padding:30px;background:#f8f9fa;border-radius:12px"><div style="background:linear-gradient(135deg,#6c63ff,#5a52d5);color:#fff;padding:24px 30px;border-radius:12px 12px 0 0;text-align:center"><h1 style="margin:0;font-size:24px">🎉 Welcome!</h1></div><div style="background:#fff;padding:30px;border-radius:0 0 12px 12px"><p>Hi {{user_name}},</p><p>Welcome to {{site_name}}!</p><div style="text-align:center;margin-top:20px"><a href="{{site_url}}/dashboard" style="display:inline-block;background:#6c63ff;color:#fff;padding:12px 30px;border-radius:8px;text-decoration:none;font-weight:600">Go to Dashboard</a></div></div></div>',
     json_encode(['user_name', 'site_url', 'site_name'])],
];

foreach ($templates as $t) {
    try {
        $chk = $db->prepare("SELECT id FROM email_templates WHERE template_key = ? OR slug = ? LIMIT 1");
        $slug = str_replace('_', '-', $t[0]);
        $chk->execute([$t[0], $slug]);
        $existing = $chk->fetch();
        if (!$existing) {
            $stmt = $db->prepare("INSERT INTO email_templates (template_key, slug, name, subject, body, variables) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$t[0], $slug, $t[1], $t[2], $t[3], $t[4]]);
            echo "  ✅ Template: {$t[0]}\n";
        } else {
            $stmt = $db->prepare("UPDATE email_templates SET template_key = ?, name = ?, subject = ?, body = ?, variables = ? WHERE id = ?");
            $stmt->execute([$t[0], $t[1], $t[2], $t[3], $t[4], $existing['id']]);
            echo "  🆙 Template updated: {$t[0]}\n";
        }
    } catch (PDOException $e) {
        echo "  ⚠️ Template {$t[0]}: {$e->getMessage()}\n";
    }
}

// ── SMTP settings ──
$smtpSettings = [
    ['email', 'smtp_enabled', '0', 'Enable SMTP email sending'],
    ['email', 'smtp_host', 'smtp.gmail.com', 'SMTP Server Host'],
    ['email', 'smtp_port', '587', 'SMTP Port'],
    ['email', 'smtp_encryption', 'tls', 'SMTP Encryption'],
    ['email', 'smtp_username', '', 'SMTP Username'],
    ['email', 'smtp_password', '', 'SMTP Password'],
    ['email', 'from_email', 'noreply@nexhire.com', 'From Email'],
    ['email', 'from_name', 'NexHire', 'From Name'],
];
foreach ($smtpSettings as $s) {
    try {
        $chk = $db->prepare("SELECT id FROM site_settings WHERE setting_key = ? LIMIT 1");
        $chk->execute([$s[1]]);
        if (!$chk->fetch()) {
            $db->prepare("INSERT INTO site_settings (setting_group, setting_key, setting_value, setting_label) VALUES (?, ?, ?, ?)")->execute($s);
        }
    } catch (PDOException $e) {
        error_log('[migrate_phase4] SMTP seed note: ' . $e->getMessage());
    }
}
echo "  ✅ SMTP settings\n";

// ── Default communities ──
$communities = [
    ['IT & Software Professionals', 'it-software-professionals', 'Connect with fellow developers, engineers, and tech professionals.', 'fa-laptop-code', '#6c63ff', 'industry'],
    ['Marketing & Sales Hub', 'marketing-sales-hub', 'A community for marketing, sales, and BD professionals.', 'fa-bullhorn', '#e74c3c', 'industry'],
    ['Finance & Accounting', 'finance-accounting', 'Discuss financial analysis, CA/CMA prep, and career growth.', 'fa-chart-pie', '#f39c12', 'industry'],
    ['Healthcare & Medical', 'healthcare-medical', 'For doctors, nurses, pharma professionals.', 'fa-heartbeat', '#27ae60', 'industry'],
    ['Freshers & Career Starters', 'freshers-career-starters', 'Tips, entry-level opportunities, and mentorship.', 'fa-graduation-cap', '#3498db', 'career'],
    ['Interview Preparation', 'interview-preparation', 'Share interview experiences and practice questions.', 'fa-comments', '#9b59b6', 'skill'],
    ['Remote Work & Freelancing', 'remote-work-freelancing', 'Tips for remote work and freelance gigs.', 'fa-home', '#1abc9c', 'career'],
    ['Government Jobs & MPSC', 'government-jobs-mpsc', 'MPSC, SSC, Banking, Railway exam discussions.', 'fa-landmark', '#e67e22', 'career'],
];
foreach ($communities as $c) {
    try {
        $chk = $db->prepare("SELECT id FROM communities WHERE slug = ? LIMIT 1");
        $chk->execute([$c[1]]);
        if (!$chk->fetch()) {
            $db->prepare("INSERT INTO communities (name, slug, description, icon, cover_color, category) VALUES (?, ?, ?, ?, ?, ?)")->execute($c);
            echo "  ✅ Community: {$c[0]}\n";
        }
    } catch (PDOException $e) { echo "  ⚠️ Community: {$e->getMessage()}\n"; }
}

echo "\n=== Migration Complete: {$success} tables, {$errors} errors ===\n";
