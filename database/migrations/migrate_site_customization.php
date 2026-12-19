<?php
/**
 * NexHire - Migration for Complete Site Customization & Dynamic Branding
 * Installs dynamic configurations for Branding, Colors, Fonts, Header, Hero, Placement Hub, FAQs, Chatbot, and Footer.
 */
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;
$db = getDB();

$settings = [
    // Branding
    ['key' => 'site_logo_desktop', 'value' => '', 'group' => 'branding', 'type' => 'file', 'desc' => 'Primary Desktop Header Logo image'],
    ['key' => 'site_logo_mobile', 'value' => '', 'group' => 'branding', 'type' => 'file', 'desc' => 'Mobile View Header Logo image'],
    ['key' => 'site_logo_footer', 'value' => '', 'group' => 'branding', 'type' => 'file', 'desc' => 'Footer / Tablet Logo image'],
    ['key' => 'site_favicon', 'value' => '', 'group' => 'branding', 'type' => 'file', 'desc' => 'Browser Favicon Icon (.ico, .png, .svg)'],
    ['key' => 'site_name', 'value' => 'NexHire Job Portal', 'group' => 'branding', 'type' => 'text', 'desc' => 'Main Website Title / Brand Name'],
    ['key' => 'site_tagline', 'value' => 'Your Next Career Starts Here', 'group' => 'branding', 'type' => 'text', 'desc' => 'Website Tagline & Slogan'],
    ['key' => 'site_description', 'value' => 'NexHire bridges the gap between ambitious tech professionals and elite companies globally. Explore thousands of scraped and verified developer positions.', 'group' => 'branding', 'type' => 'textarea', 'desc' => 'Default Site Meta & Brand Description'],

    // Appearance (Colors & Typography)
    ['key' => 'theme_primary_color', 'value' => '#6c63ff', 'group' => 'appearance', 'type' => 'text', 'desc' => 'Primary Brand Color (Buttons, Links, Accents)'],
    ['key' => 'theme_accent_color', 'value' => '#00d9a5', 'group' => 'appearance', 'type' => 'text', 'desc' => 'Accent / Highlight Color (Badges, Active highlights)'],
    ['key' => 'theme_primary_dark', 'value' => '#4a42d1', 'group' => 'appearance', 'type' => 'text', 'desc' => 'Primary Dark Shade (Button hovers, deep gradient headers)'],
    ['key' => 'theme_font_family', 'value' => "'Inter', sans-serif", 'group' => 'appearance', 'type' => 'text', 'desc' => 'Body Typography Font Family'],
    ['key' => 'theme_heading_font_family', 'value' => "'Plus Jakarta Sans', 'Inter', sans-serif", 'group' => 'appearance', 'type' => 'text', 'desc' => 'Heading & Title Font Family'],

    // Header & Navigation
    ['key' => 'header_announcement_enabled', 'value' => '0', 'group' => 'header', 'type' => 'boolean', 'desc' => 'Show or hide top announcement bar in header'],
    ['key' => 'header_announcement_text', 'value' => '⚡ Next-Gen Automated Career Portal • Explore 1000+ verified positions!', 'group' => 'header', 'type' => 'text', 'desc' => 'Announcement bar message'],
    ['key' => 'header_cta_login_text', 'value' => 'Log In', 'group' => 'header', 'type' => 'text', 'desc' => 'Header Login button label'],
    ['key' => 'header_cta_register_text', 'value' => 'Register', 'group' => 'header', 'type' => 'text', 'desc' => 'Header Register button label'],
    ['key' => 'header_explore_enabled', 'value' => '1', 'group' => 'header', 'type' => 'boolean', 'desc' => 'Show or hide Explore dropdown in navbar'],

    // Homepage Hero Section
    ['key' => 'hero_badge_text', 'value' => 'Next-Gen Automated Career Portal', 'group' => 'homepage', 'type' => 'text', 'desc' => 'Hero section top pill badge text'],
    ['key' => 'hero_title', 'value' => 'Find Your Dream Job Build Your Future', 'group' => 'homepage', 'type' => 'text', 'desc' => 'Hero section main headline'],
    ['key' => 'hero_subtitle', 'value' => 'NexHire bridges the gap between ambitious tech professionals and elite companies globally. Explore thousands of scraped and verified developer positions.', 'group' => 'homepage', 'type' => 'textarea', 'desc' => 'Hero section subtitle paragraph'],
    ['key' => 'hero_stat_1_val', 'value' => '558', 'group' => 'homepage', 'type' => 'text', 'desc' => 'Hero Stat 1 Value (e.g. 558 or 10K+)'],
    ['key' => 'hero_stat_1_lbl', 'value' => 'TOTAL POSITIONS', 'group' => 'homepage', 'type' => 'text', 'desc' => 'Hero Stat 1 Label'],
    ['key' => 'hero_stat_2_val', 'value' => '100%', 'group' => 'homepage', 'type' => 'text', 'desc' => 'Hero Stat 2 Value'],
    ['key' => 'hero_stat_2_lbl', 'value' => 'FREE FOR JOB SEEKERS', 'group' => 'homepage', 'type' => 'text', 'desc' => 'Hero Stat 2 Label'],
    ['key' => 'hero_stat_3_val', 'value' => '99%', 'group' => 'homepage', 'type' => 'text', 'desc' => 'Hero Stat 3 Value'],
    ['key' => 'hero_stat_3_lbl', 'value' => 'DIRECT VERIFIED HIRING', 'group' => 'homepage', 'type' => 'text', 'desc' => 'Hero Stat 3 Label'],

    // Homepage Dual Placement Hub Section
    ['key' => 'hub_badge_text', 'value' => 'Dual Placement Hub', 'group' => 'homepage', 'type' => 'text', 'desc' => 'Placement Hub pill badge text'],
    ['key' => 'hub_title', 'value' => "India's Largest Job Portal", 'group' => 'homepage', 'type' => 'text', 'desc' => 'Placement Hub main headline'],
    ['key' => 'hub_subtitle', 'value' => "Connecting over 4Cr+ candidates with India's top employers. Select your path below to begin matching skills with real-time vacancies.", 'group' => 'homepage', 'type' => 'textarea', 'desc' => 'Placement Hub subtitle paragraph'],
    ['key' => 'hub_emp_title', 'value' => 'For Employers', 'group' => 'homepage', 'type' => 'text', 'desc' => 'Employer Card Title'],
    ['key' => 'hub_emp_desc', 'value' => 'Post job openings, parse resume pools, and connect with top-tier talent within 48 hours.', 'group' => 'homepage', 'type' => 'textarea', 'desc' => 'Employer Card Description'],
    ['key' => 'hub_emp_btn', 'value' => 'Hire now', 'group' => 'homepage', 'type' => 'text', 'desc' => 'Employer Card Button Text'],
    ['key' => 'hub_seeker_title', 'value' => 'For Job Seekers', 'group' => 'homepage', 'type' => 'text', 'desc' => 'Job Seeker Card Title'],
    ['key' => 'hub_seeker_desc', 'value' => 'Build an AI-compatible resume, explore verified openings, and land your next role.', 'group' => 'homepage', 'type' => 'textarea', 'desc' => 'Job Seeker Card Description'],
    ['key' => 'hub_seeker_btn', 'value' => 'Get a job', 'group' => 'homepage', 'type' => 'text', 'desc' => 'Job Seeker Card Button Text'],

    // Homepage FAQ Section
    ['key' => 'faq_badge_text', 'value' => 'Got Questions?', 'group' => 'homepage', 'type' => 'text', 'desc' => 'FAQ section top pill badge text'],
    ['key' => 'faq_title', 'value' => 'Frequently Asked Questions', 'group' => 'homepage', 'type' => 'text', 'desc' => 'FAQ section main headline'],
    ['key' => 'faq_subtitle', 'value' => 'Quick answers to help you navigate our career platform and hiring tools.', 'group' => 'homepage', 'type' => 'textarea', 'desc' => 'FAQ section subtitle paragraph'],

    // AI Chatbot
    ['key' => 'chatbot_enabled', 'value' => '1', 'group' => 'chatbot', 'type' => 'boolean', 'desc' => 'Enable or disable AI Chatbot globally across the website'],
    ['key' => 'chatbot_name', 'value' => 'NexHire Visitor Assistant', 'group' => 'chatbot', 'type' => 'text', 'desc' => 'Chatbot Display Name in Chat Window Header'],
    ['key' => 'chatbot_status', 'value' => 'Online • 24/7 Platform Helper', 'group' => 'chatbot', 'type' => 'text', 'desc' => 'Chatbot Header Subtitle / Status indicator'],
    ['key' => 'chatbot_welcome_message', 'value' => 'Welcome to <strong>NexHire</strong>! I can assist you with searching verified jobs, Govt/Sarkari notifications, ATS resume builder, employer plans, and support.', 'group' => 'chatbot', 'type' => 'textarea', 'desc' => 'Default Bot Greeting message shown to guests'],

    // Footer & Social Links
    ['key' => 'footer_about_text', 'value' => 'Your Next Career Starts Here. Connect with top companies and find opportunities that match your skills and aspirations.', 'group' => 'footer', 'type' => 'textarea', 'desc' => 'About text displayed under the footer logo'],
    ['key' => 'footer_col1_title', 'value' => 'For Job Seekers', 'group' => 'footer', 'type' => 'text', 'desc' => 'Footer Column 1 Title'],
    ['key' => 'footer_col2_title', 'value' => 'For Employers', 'group' => 'footer', 'type' => 'text', 'desc' => 'Footer Column 2 Title'],
    ['key' => 'footer_col3_title', 'value' => 'Company', 'group' => 'footer', 'type' => 'text', 'desc' => 'Footer Column 3 Title'],
    ['key' => 'footer_copyright_text', 'value' => '© {year} {site_name}. All rights reserved. Built with ❤️', 'group' => 'footer', 'type' => 'text', 'desc' => 'Copyright notice text ({year} and {site_name} are auto-replaced)'],

    // Header Resume / Action Button
    ['key' => 'header_logo_display_type', 'value' => 'badge_text', 'group' => 'header', 'type' => 'text', 'desc' => 'Logo display style: badge_text, image, or text'],
    ['key' => 'header_logo_badge_text', 'value' => 'NH', 'group' => 'header', 'type' => 'text', 'desc' => 'Logo monogram badge letters'],
    ['key' => 'header_brand_name', 'value' => 'NexHire', 'group' => 'header', 'type' => 'text', 'desc' => 'Header brand title text'],
    ['key' => 'header_resume_enabled', 'value' => '0', 'group' => 'header', 'type' => 'boolean', 'desc' => 'Show or hide Header Action / Resume button'],
    ['key' => 'header_resume_label', 'value' => 'Download App', 'group' => 'header', 'type' => 'text', 'desc' => 'Header Action Button Label'],
    ['key' => 'header_resume_url', 'value' => '', 'group' => 'header', 'type' => 'text', 'desc' => 'Header Action Button link or document URL'],

    // Contact & Office details
    ['key' => 'contact_email', 'value' => 'srshekhu235@gmail.com', 'group' => 'contact', 'type' => 'text', 'desc' => 'Primary Support / Admin Email'],
    ['key' => 'contact_phone', 'value' => '', 'group' => 'contact', 'type' => 'text', 'desc' => 'Primary Support / Admin Phone Number'],
    ['key' => 'contact_address', 'value' => 'Tech Park, Bandra Kurla Complex, Mumbai, Maharashtra 400051', 'group' => 'contact', 'type' => 'textarea', 'desc' => 'Official Office Address'],

    // CTA Box
    ['key' => 'cta_box_title', 'value' => 'Ready to Take Your Career to the Next Level?', 'group' => 'homepage', 'type' => 'text', 'desc' => 'Homepage Pre-Footer CTA Title'],
    ['key' => 'cta_box_subtitle', 'value' => 'Join thousands of professionals finding verified opportunities daily with instant ATS resume matching.', 'group' => 'homepage', 'type' => 'textarea', 'desc' => 'Homepage Pre-Footer CTA Subtitle'],
    ['key' => 'cta_box_btn1_text', 'value' => 'Get Started Free', 'group' => 'homepage', 'type' => 'text', 'desc' => 'CTA Button 1 Label'],
    ['key' => 'cta_box_btn1_url', 'value' => '/register', 'group' => 'homepage', 'type' => 'text', 'desc' => 'CTA Button 1 Link URL'],
    ['key' => 'cta_box_btn2_text', 'value' => 'Browse All Jobs', 'group' => 'homepage', 'type' => 'text', 'desc' => 'CTA Button 2 Label'],
    ['key' => 'cta_box_btn2_url', 'value' => '/jobs', 'group' => 'homepage', 'type' => 'text', 'desc' => 'CTA Button 2 Link URL'],

    // SEO & Meta
    ['key' => 'seo_meta_title', 'value' => 'NexHire - Find Your Dream Job & Hire Top Tech Talent', 'group' => 'seo', 'type' => 'text', 'desc' => 'Site Global SEO Meta Title for Search Engines'],
    ['key' => 'seo_meta_description', 'value' => 'NexHire bridges the gap between ambitious professionals and elite companies globally. Explore thousands of verified job vacancies.', 'group' => 'seo', 'type' => 'textarea', 'desc' => 'Global Meta Description for Google SERP'],
    ['key' => 'seo_meta_keywords', 'value' => 'jobs, careers, recruitment, tech jobs, resume builder, India jobs, hiring', 'group' => 'seo', 'type' => 'text', 'desc' => 'SEO Keywords meta tag'],
    ['key' => 'seo_google_verification', 'value' => '', 'group' => 'seo', 'type' => 'text', 'desc' => 'Google Search Console Verification Meta Code'],
    ['key' => 'seo_bing_verification', 'value' => '', 'group' => 'seo', 'type' => 'text', 'desc' => 'Bing Webmaster Tools Verification Meta Code'],
    ['key' => 'seo_robots_indexing', 'value' => 'index, follow', 'group' => 'seo', 'type' => 'text', 'desc' => 'Robots Indexing Directive (index, follow or noindex, nofollow)'],
    ['key' => 'seo_share_image', 'value' => '', 'group' => 'seo', 'type' => 'file', 'desc' => 'Social Share Card Open Graph Image (1200x630px)'],
    ['key' => 'google_analytics_id', 'value' => '', 'group' => 'seo', 'type' => 'text', 'desc' => 'Google Analytics GA4 Measurement ID (G-XXXXXXXXXX)'],

    // OTP Delivery Gateways (Email SMTP & Indian SMS)
    ['key' => 'smtp_enabled', 'value' => '0', 'group' => 'mail', 'type' => 'boolean', 'desc' => 'Enable Authenticated SMTP Mailer'],
    ['key' => 'smtp_host', 'value' => 'smtp.gmail.com', 'group' => 'mail', 'type' => 'text', 'desc' => 'SMTP Server Host (e.g. smtp.gmail.com or smtp.hostinger.com)'],
    ['key' => 'smtp_port', 'value' => '465', 'group' => 'mail', 'type' => 'text', 'desc' => 'SMTP Port (465 for SSL, 587 for TLS)'],
    ['key' => 'smtp_encryption', 'value' => 'ssl', 'group' => 'mail', 'type' => 'text', 'desc' => 'SMTP Encryption (ssl or tls)'],
    ['key' => 'smtp_username', 'value' => 'srshekhu235@gmail.com', 'group' => 'mail', 'type' => 'text', 'desc' => 'SMTP Username / Sender Email'],
    ['key' => 'smtp_password', 'value' => '', 'group' => 'mail', 'type' => 'text', 'desc' => 'SMTP Password or Google 16-character App Password'],
    ['key' => 'from_email', 'value' => 'srshekhu235@gmail.com', 'group' => 'mail', 'type' => 'text', 'desc' => 'Sender From Email Address'],
    ['key' => 'from_name', 'value' => 'NexHire Support', 'group' => 'mail', 'type' => 'text', 'desc' => 'Sender Display Name'],

    // SMS Gateway
    ['key' => 'sms_gateway_provider', 'value' => 'disabled', 'group' => 'security', 'type' => 'text', 'desc' => 'SMS Gateway Provider: disabled, fast2sms, or twilio'],
    ['key' => 'sms_gateway_api_key', 'value' => '', 'group' => 'security', 'type' => 'text', 'desc' => 'Fast2SMS API Key or Twilio Auth Token'],
    ['key' => 'sms_gateway_sender_id', 'value' => '', 'group' => 'security', 'type' => 'text', 'desc' => 'Sender ID or Twilio Phone Number'],
    ['key' => 'admin_phone', 'value' => '', 'group' => 'security', 'type' => 'text', 'desc' => 'Registered Admin Mobile Number for OTP'],
    ['key' => 'login_otp_required', 'value' => '0', 'group' => 'security', 'type' => 'text', 'desc' => 'Login OTP Policy: 0 (Optional), 1 (Mandatory All), admin_only (Admin Only)'],
    ['key' => 'login_otp_channel', 'value' => 'email', 'group' => 'security', 'type' => 'text', 'desc' => 'Preferred OTP Channel: email, sms, or both'],
];

foreach ($settings as $s) {
    $stmt = $db->prepare("SELECT id FROM site_settings WHERE setting_key = ?");
    $stmt->execute([$s['key']]);
    if ($stmt->fetch()) {
        $up = $db->prepare("UPDATE site_settings SET setting_group = ?, setting_type = ?, description = ? WHERE setting_key = ?");
        $up->execute([$s['group'], $s['type'], $s['desc'], $s['key']]);
    } else {
        $ins = $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type, description) VALUES (?, ?, ?, ?, ?)");
        $ins->execute([$s['key'], $s['value'], $s['group'], $s['type'], $s['desc']]);
    }
}

if (class_exists('Cache')) {
    Cache::forget('site_settings_all');
}
