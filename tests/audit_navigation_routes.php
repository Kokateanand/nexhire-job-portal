<?php
/**
 * NexHire — Automated Navigation & Route Accessibility Integrity Audit
 *
 * Scans all registered dashboard routes for Seekers, Recruiters, and Admins
 * and verifies that every user-facing GET endpoint is reachable from navigation menus,
 * sidebars, action bars, or dashboard view files.
 */
require_once dirname(__DIR__) . '/app/Config/constants.php';
require_once dirname(__DIR__) . '/app/Config/database.php';
require_once dirname(__DIR__) . '/app/Core/helpers.php';

echo "===============================================================\n";
echo "  NexHire Dashboard Navigation & Feature Accessibility Audit  \n";
echo "===============================================================\n\n";

$db = getDB();

// 1. Gather all dynamic menu paths from DB
$stmt = $db->query("SELECT DISTINCT link_path FROM menus WHERE is_active = 1");
$dbMenuPaths = $stmt->fetchAll(PDO::FETCH_COLUMN);

// 2. Gather all fallback menu paths from helpers.php
$seekerFallback = array_column(getMenusByGroup('seeker_dashboard'), 'link_path');
$recruiterFallback = array_column(getMenusByGroup('recruiter_dashboard'), 'link_path');

// 3. Gather all admin sidebar paths from dashboard layout
$dashboardLayout = file_get_contents(dirname(__DIR__) . '/app/Views/layouts/dashboard.php');
preg_match_all('/href="<\?=\s*url\([\'"]([^\'"]+)[\'"]\)\s*\?>"/i', $dashboardLayout, $layoutMatches);
$layoutLinks = array_unique($layoutMatches[1] ?? []);

// 4. Gather all links and url expressions inside all views in app/Views
$allViewLinks = [];
$viewFiles = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__) . '/app/Views'));
foreach ($viewFiles as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $content = file_get_contents($file->getPathname());
        // Match simple string url('/path')
        preg_match_all('/url\([\'"]([^\'"]+)[\'"]\)/i', $content, $vMatches);
        if (!empty($vMatches[1])) {
            foreach ($vMatches[1] as $lnk) {
                $allViewLinks[] = $lnk;
            }
        }
        // Match concatenated url('/prefix/' . $id . '/suffix')
        preg_match_all('/url\([\'"]([^\'"]+)[\'"]\s*\.\s*[^,)]+\s*\.\s*[\'"]([^\'"]+)[\'"]\)/i', $content, $concatMatches, PREG_SET_ORDER);
        foreach ($concatMatches as $cm) {
            $allViewLinks[] = $cm[1] . '{id}' . $cm[2];
        }
    }
}
$allViewLinks = array_unique($allViewLinks);

// Combine all link patterns
$allNavLinks = array_unique(array_merge($dbMenuPaths, $seekerFallback, $recruiterFallback, $layoutLinks, $allViewLinks));

// 5. Define Dashboard User-Facing Routes to Audit
$routesToAudit = [
    // Seeker Dashboard Routes
    'JOB SEEKER' => [
        '/seeker/dashboard'         => 'Dashboard Overview',
        '/jobs'                     => 'Find Jobs Search',
        '/seeker/applications'      => 'My Applications Tracking',
        '/seeker/interviews'        => 'My Scheduled Interviews & WebRTC Rooms',
        '/seeker/saved-jobs'        => 'Saved Jobs',
        '/seeker/job-alerts'        => 'Job Alerts Manager',
        '/seeker/profile-views'     => 'Who Viewed My Profile (Profile Insights)',
        '/seeker/profile'           => 'Profile Management Hub',
        '/seeker/preferences'       => 'Job Preferences & Instant Alerts',
        '/seeker/resume-builder'    => 'ATS Resume Builder',
        '/seeker/ai-tools'          => 'AI Career Suite',
        '/seeker/ai-tailor-wizard'  => 'AI Resume Tailor Wizard',
        '/seeker/assessments'       => 'Skill Assessments & Badges',
        '/seeker/boost-profile'     => 'Boost Profile Sponsored Feature',
        '/messages'                 => 'Direct Messages / Conversations',
        '/seeker/settings'          => 'Account Security & Settings',
        '/seeker/blocked-companies' => 'Privacy / Blocked Companies',
        '/seeker/fraud-reports'     => 'My Fraud & Scam Case Reports',
        '/seeker/export-data'       => 'GDPR Account Data Export'
    ],

    // Recruiter Dashboard Routes
    'RECRUITER' => [
        '/recruiter/dashboard'               => 'Recruiter Dashboard Overview',
        '/recruiter/jobs/create'             => 'Post a Job',
        '/recruiter/jobs'                    => 'Manage Jobs Pipeline',
        '/recruiter/talent-search'           => 'Talent Pool Candidate Search',
        '/recruiter/interviews'              => 'Interviews Hub & Video Rooms',
        '/recruiter/analytics'               => 'Hiring Funnel Analytics',
        '/recruiter/company'                 => 'Company Profile & Business Details',
        '/recruiter/approval'                => 'KYC Document Verification Status',
        '/recruiter/plans'                   => 'Upgrade Pricing Plans',
        '/recruiter/ads'                     => 'Promote Jobs / Self-Service Ads Marketplace',
        '/recruiter/billing'                 => 'Billing & GST Invoices',
        '/recruiter/settings'                => 'Recruiter 2FA & Notification Settings',
        '/recruiter/applicants/{id}/export'  => 'Export Applicants to CSV'
    ],

    // Admin Dashboard Routes
    'ADMIN' => [
        '/admin/dashboard'           => 'Admin Overview & Statistics',
        '/admin/users'               => 'User Management & Status',
        '/admin/jobs'                => 'Job Moderation & Verification',
        '/admin/jobs/create'         => 'Admin Direct Job Posting',
        '/admin/data-exchange'       => 'Data Import & Export',
        '/admin/scrapers'            => 'Automated Job Scrapers',
        '/admin/companies'           => 'Company & Employer KYC Verification',
        '/admin/categories'          => 'Job Categories CRUD',
        '/admin/locations'           => 'State / District / Taluka / Village CRUD',
        '/admin/reviews'             => 'Company Reviews Moderation',
        '/admin/fraud-reports'       => 'Fraud & Scam Reports Queue',
        '/admin/ads'                 => 'Platform Advertisement Management',
        '/admin/cms/blogs'           => 'CMS Blogs & Articles',
        '/admin/cms/faqs'            => 'CMS FAQs Help Desk',
        '/admin/menus'               => 'Dynamic Navigation Menus Builder',
        '/admin/seo'                 => 'SEO Optimizer & Dynamic Sitemap Rebuilder',
        '/admin/media'               => 'Media & Asset Library',
        '/admin/communities'         => 'Communities Moderation',
        '/admin/interview-questions' => 'Interview Q&A Moderation',
        '/admin/reports'             => 'Financial Reports',
        '/admin/hiring-reports'      => 'Hiring Funnel Analytics',
        '/admin/subscriptions'       => 'Subscriptions, Plans & Coupons CRUD',
        '/admin/activity-log'        => 'System Audit Activity Log',
        '/admin/maintenance'         => 'Database Migrations & Maintenance Backup'
    ]
];

$totalTested = 0;
$totalPassed = 0;
$failures = [];

foreach ($routesToAudit as $role => $routes) {
    echo "--- Checking {$role} Routes ---\n";
    foreach ($routes as $route => $desc) {
        $totalTested++;
        $matched = false;
        $matchedVia = '';

        // Check 1: Exact link in nav links
        if (in_array($route, $allNavLinks, true)) {
            $matched = true;
            $matchedVia = 'Dynamic Menus / Layout Navigation';
        }

        // Check 2: Parameterized routes like /recruiter/applicants/{id}/export
        if (!$matched && str_contains($route, '{id}')) {
            $prefix = explode('{id}', $route)[0];
            $suffix = explode('{id}', $route)[1] ?? '';
            foreach ($allNavLinks as $nl) {
                if (str_starts_with($nl, $prefix) && ($suffix === '' || str_ends_with($nl, $suffix))) {
                    $matched = true;
                    $matchedVia = 'Parameterized View Action Button';
                    break;
                }
            }
        }

        if ($matched) {
            $totalPassed++;
            echo "  [PASS] {$route} -> {$desc} (via {$matchedVia})\n";
        } else {
            $failures[] = "{$role}: {$route} ({$desc})";
            echo "  [FAIL] {$route} -> {$desc} (NO INCOMING NAV LINK DETECTED)\n";
        }
    }
    echo "\n";
}

echo "===============================================================\n";
echo "Audit Summary: {$totalPassed}/{$totalTested} routes verified.\n";

if (empty($failures)) {
    echo "Result: ALL DASHBOARD ROUTES HAVE INCOMING DISCOVERABLE NAVIGATION LINKS! [100% ACCESSIBLE]\n";
    echo "===============================================================\n";
    exit(0);
} else {
    echo "Result: " . count($failures) . " ORPHAN ROUTE(S) DETECTED:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "===============================================================\n";
    exit(1);
}
