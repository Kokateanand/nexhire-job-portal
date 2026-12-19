<?php
/**
 * Migration: 2026_11_27_002_relevant_seo_keywords_expansion
 * 
 * Expands and updates high-intent, relevant SEO keywords across NexHire:
 * 1. Sets site_settings `seo_meta_keywords` with high-volume search queries for universal fallback.
 * 2. Upserts focused, high-intent primary and secondary keywords into `seo_page_metadata`
 *    for all primary platform routes and career tools.
 */

return [
    'up' => function(PDO $db) {
        // 1. Update site-wide default meta keywords in site_settings
        $defaultKeywords = 'jobs in India, IT jobs, software engineer jobs, remote jobs, government jobs, sarkari naukri, internships for freshers, resume builder, AI mock interview, ATS resume checker, walk-in jobs, tech recruitment, employer hiring portal, career advice, salary insights 2026, tech placement';
        
        $settingStmt = $db->prepare("
            INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type, description, updated_at)
            VALUES ('seo_meta_keywords', ?, 'seo', 'textarea', 'Site-wide default meta keywords for SEO', NOW())
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()
        ");
        $settingStmt->execute([$defaultKeywords]);

        // 2. Define comprehensive keyword metadata mapping for all core public routes
        $pages = [
            [
                'page_url' => '/',
                'page_title' => 'NexHire - AI-Powered Job Search & Tech Recruitment Portal',
                'focus_keyword' => 'jobs in India',
                'secondary_keywords' => 'IT jobs, software developer jobs, tech recruitment, remote jobs, freshers hiring 2026, find jobs online, career portal, top tech employers, resume ATS matcher',
                'page_type' => 'static',
            ],
            [
                'page_url' => '/jobs',
                'page_title' => 'Browse Jobs & Career Vacancies | NexHire',
                'focus_keyword' => 'job search India',
                'secondary_keywords' => 'IT jobs, software engineer jobs, full stack developer jobs, remote jobs, urgent hiring, work from home jobs, startup careers, tech job vacancies, tech hiring 2026',
                'page_type' => 'job_listing',
            ],
            [
                'page_url' => '/companies',
                'page_title' => 'Top Hiring Companies Directory & Reviews | NexHire',
                'focus_keyword' => 'hiring companies India',
                'secondary_keywords' => 'top IT companies, tech MNCs hiring, corporate directory, company reviews, startup jobs, unicorn companies, salary benchmarks, employer ratings',
                'page_type' => 'company_directory',
            ],
            [
                'page_url' => '/pricing',
                'page_title' => 'Recruiter Pricing & Job Posting Plans | NexHire',
                'focus_keyword' => 'recruiter pricing plans',
                'secondary_keywords' => 'post a job, employer hiring packages, talent recruitment pricing, applicant tracking pricing, hire developers, bulk resume search, recruitment subscription',
                'page_type' => 'static',
            ],
            [
                'page_url' => '/salary-insights',
                'page_title' => 'Tech & Corporate Salary Insights 2026 | NexHire',
                'focus_keyword' => 'salary insights India',
                'secondary_keywords' => 'software engineer salary 2026, tech compensation benchmark, IT pay scale, developer salaries, CTC breakdown, salary calculator, pay scale survey',
                'page_type' => 'static',
            ],
            [
                'page_url' => '/govt-jobs',
                'page_title' => 'Government & PSU Jobs Portal - Sarkari Naukri | NexHire',
                'focus_keyword' => 'government jobs',
                'secondary_keywords' => 'sarkari naukri 2026, PSU recruitment, central govt jobs, state govt vacancies, railway jobs, SSC recruitment, public sector careers, banking exams',
                'page_type' => 'static',
            ],
            [
                'page_url' => '/internships',
                'page_title' => 'Internships & Fresher Careers | NexHire',
                'focus_keyword' => 'internships for freshers',
                'secondary_keywords' => 'summer internships 2026, paid tech internships, software engineer intern, college student internships, virtual internships, fresher IT jobs, campus placements',
                'page_type' => 'static',
            ],
            [
                'page_url' => '/interview-questions',
                'page_title' => 'Top Technical & HR Interview Questions with Answers | NexHire',
                'focus_keyword' => 'technical interview questions',
                'secondary_keywords' => 'coding interview questions, HR interview questions, DSA questions, system design interview, frontend interview questions, Java interview questions, Python interview',
                'page_type' => 'static',
            ],
            [
                'page_url' => '/blogs',
                'page_title' => 'Career Advice, Resume Tips & Tech Job Trends | NexHire Blog',
                'focus_keyword' => 'career advice',
                'secondary_keywords' => 'resume tips, interview preparation, tech salary trends, job search strategy, ATS optimization, LinkedIn profile tips, coding career path',
                'page_type' => 'blog_feed',
            ],
            [
                'page_url' => '/communities',
                'page_title' => 'Tech & Career Communities | NexHire',
                'focus_keyword' => 'career communities',
                'secondary_keywords' => 'developer community, professional networking, tech job discussions, peer mentorship, career advice forums, IT networking group',
                'page_type' => 'static',
            ],
            [
                'page_url' => '/tools',
                'page_title' => 'Free AI Career & Document Tools | NexHire',
                'focus_keyword' => 'free career tools',
                'secondary_keywords' => 'resume builder, ATS resume checker, PDF compressor, image compressor, typing test, age calculator, LinkedIn profile optimizer, AI mock interview',
                'page_type' => 'static',
            ],
            [
                'page_url' => '/tools/pdf-compress',
                'page_title' => 'Free PDF Compressor Online | NexHire',
                'focus_keyword' => 'pdf compressor online',
                'secondary_keywords' => 'compress PDF for resume, reduce PDF size, free document compressor, PDF optimizer, resume file size reducer, fast PDF compression',
                'page_type' => 'tool',
            ],
            [
                'page_url' => '/tools/image-compress',
                'page_title' => 'Free Image Compressor Online | NexHire',
                'focus_keyword' => 'image compressor online',
                'secondary_keywords' => 'compress image for resume, reduce JPG PNG size, free photo compressor, profile picture optimizer, lossless image compression',
                'page_type' => 'tool',
            ],
            [
                'page_url' => '/tools/typing-test',
                'page_title' => 'Free Typing Speed Test - WPM & Accuracy | NexHire',
                'focus_keyword' => 'typing speed test',
                'secondary_keywords' => 'WPM test online, typing accuracy test, speed typing practice, job typing test, free typing certificate, data entry typing test',
                'page_type' => 'tool',
            ],
            [
                'page_url' => '/tools/age-calculator',
                'page_title' => 'Free Online Age Calculator for Job Eligibility | NexHire',
                'focus_keyword' => 'online age calculator',
                'secondary_keywords' => 'calculate age for exam, job age eligibility calculator, DOB calculator, exact age in years months days, government exam age limit',
                'page_type' => 'tool',
            ],
            [
                'page_url' => '/tools/resume-checker',
                'page_title' => 'Free AI Resume Checker & ATS Score Scanner | NexHire',
                'focus_keyword' => 'ATS resume checker',
                'secondary_keywords' => 'free resume scanner, ATS resume score, resume keywords optimizer, CV critique AI, resume review tool, ATS compatibility check',
                'page_type' => 'tool',
            ],
            [
                'page_url' => '/tools/linkedin-optimizer',
                'page_title' => 'Free LinkedIn Profile Optimizer & Headline Generator | NexHire',
                'focus_keyword' => 'LinkedIn profile optimizer',
                'secondary_keywords' => 'LinkedIn headline generator, optimize LinkedIn summary, LinkedIn SEO keywords, recruiter visibility booster, LinkedIn profile review',
                'page_type' => 'tool',
            ],
            [
                'page_url' => '/tools/mock-interview',
                'page_title' => 'AI Mock Interview Simulator & Practice | NexHire',
                'focus_keyword' => 'AI mock interview',
                'secondary_keywords' => 'job interview practice, automated interview questions, AI interview feedback, behavioural interview simulator, coding interview practice',
                'page_type' => 'tool',
            ],
            [
                'page_url' => '/about',
                'page_title' => 'About Us - Mission, Vision & Team | NexHire',
                'focus_keyword' => 'about NexHire',
                'secondary_keywords' => 'NexHire company profile, hiring platform mission, AI job portal team, recruitment technology, career placement solutions',
                'page_type' => 'static',
            ],
            [
                'page_url' => '/contact',
                'page_title' => 'Contact Us & Recruiter Support Helpdesk | NexHire',
                'focus_keyword' => 'contact NexHire',
                'secondary_keywords' => 'recruiter support, candidate helpdesk, customer service job portal, employer assistance, NexHire contact email',
                'page_type' => 'static',
            ],
            [
                'page_url' => '/faqs',
                'page_title' => 'Frequently Asked Questions (FAQ) | NexHire',
                'focus_keyword' => 'job portal FAQ',
                'secondary_keywords' => 'NexHire candidate guide, employer FAQ, job application help, resume upload FAQ, account troubleshooting',
                'page_type' => 'static',
            ],
            [
                'page_url' => '/privacy-policy',
                'page_title' => 'Privacy Policy & Data Protection | NexHire',
                'focus_keyword' => 'privacy policy',
                'secondary_keywords' => 'data protection, candidate confidentiality, recruiter privacy, GDPR compliance, secure resume storage',
                'page_type' => 'static',
            ],
            [
                'page_url' => '/terms-of-service',
                'page_title' => 'Terms of Service & User Agreement | NexHire',
                'focus_keyword' => 'terms of service',
                'secondary_keywords' => 'terms and conditions, user agreement, employer terms, candidate terms, portal usage policy',
                'page_type' => 'static',
            ],
        ];

        $pageStmt = $db->prepare("
            INSERT INTO seo_page_metadata (page_url, page_title, page_type, focus_keyword, secondary_keywords, created_at, updated_at)
            VALUES (:page_url, :page_title, :page_type, :focus_keyword, :secondary_keywords, NOW(), NOW())
            ON DUPLICATE KEY UPDATE
                page_title = VALUES(page_title),
                page_type = VALUES(page_type),
                focus_keyword = VALUES(focus_keyword),
                secondary_keywords = VALUES(secondary_keywords),
                updated_at = NOW()
        ");

        foreach ($pages as $p) {
            $pageStmt->execute([
                ':page_url' => $p['page_url'],
                ':page_title' => $p['page_title'],
                ':page_type' => $p['page_type'],
                ':focus_keyword' => $p['focus_keyword'],
                ':secondary_keywords' => $p['secondary_keywords'],
            ]);
        }
    },

    'down' => function(PDO $db) {
        // Revert default keywords to previous basic list if rolled back
        $prevKeywords = 'jobs, hiring, recruitment, AI resumes, ATS matching';
        $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'seo_meta_keywords'")
           ->execute([$prevKeywords]);
    }
];
