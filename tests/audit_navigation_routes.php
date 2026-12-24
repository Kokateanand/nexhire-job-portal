<?php
declare(strict_types=1);

/**
 * NexHire — Live HTTP Navigation & Route Accessibility Integrity Audit
 *
 * Boots an isolated test server & self-contained users (Seeker, Recruiter, Admin),
 * crawls live authenticated dashboard/menu HTML responses via DOMDocument, and probes
 * every Seeker, Recruiter, and Admin GET route over HTTP to verify discoverability
 * and zero 404/500 responses.
 */

if (!defined('TESTING')) {
    define('TESTING', true);
}
if (!defined('IN_UNIT_TEST')) {
    define('IN_UNIT_TEST', true);
}

require_once __DIR__ . '/Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();
require_once __DIR__ . '/../vendor/autoload.php';

require_once __DIR__ . '/../app/Config/constants.php';
require_once __DIR__ . '/../app/Config/database.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();

require_once __DIR__ . '/../app/Core/helpers.php';

echo "===============================================================\n";
echo "  NexHire Live HTTP Navigation & Feature Accessibility Audit  \n";
echo "===============================================================\n\n";

$db = getDB();
\Tests\Support\SelfContainedTestBootstrap::flushRuntimeFiles();
$srv = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $srv['baseUrl'];

$seekerJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_seeker@example.test');
$recJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_rec_approved@example.test');
$adminJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_admin@example.test', 'TestPass#2026!', '/admin-login');

// Fail explicitly if any of the 3 role sessions failed to authenticate before auditing
foreach ([
    ['JOB SEEKER', '/seeker/dashboard', $seekerJar],
    ['RECRUITER', '/recruiter/dashboard', $recJar],
    ['ADMIN', '/admin/dashboard', $adminJar],
] as [$rLabel, $dashPath, $jar]) {
    $probeDash = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $dashPath, 'GET', null, [], $jar);
    if ($probeDash['code'] !== 200) {
        fwrite(STDERR, "Failed to authenticate {$rLabel} session at {$dashPath} (HTTP {$probeDash['code']}, Location: {$probeDash['location']})\n");
        exit(1);
    }
}

$dbMenuPaths = $db->query("SELECT DISTINCT link_path FROM menus WHERE is_active = 1")->fetchAll(PDO::FETCH_COLUMN);
$seekerFallback = array_column(getMenusByGroup('seeker_dashboard'), 'link_path');
$recruiterFallback = array_column(getMenusByGroup('recruiter_dashboard'), 'link_path');

$liveLinks = [];
$extractHrefPaths = static function (string $html) use (&$liveLinks): void {
    if ($html === '') {
        return;
    }
    $dom = new DOMDocument();
    @$dom->loadHTML($html);
    foreach ($dom->getElementsByTagName('a') as $a) {
        $href = trim((string)$a->getAttribute('href'));
        if ($href === '' || str_starts_with($href, '#') || str_starts_with($href, 'javascript:')) {
            continue;
        }
        $path = (string)(parse_url($href, PHP_URL_PATH) ?? '');
        if ($path !== '') {
            $liveLinks[] = $path;
        }
    }
};

$rolePagesToCrawl = [
    [$seekerJar, ['/seeker/dashboard', '/seeker/applications', '/seeker/profile', '/seeker/settings']],
    [$recJar, ['/recruiter/dashboard', '/recruiter/jobs', '/recruiter/analytics', '/recruiter/company']],
    [$adminJar, ['/admin/dashboard', '/admin/jobs', '/admin/users', '/admin/cms/blogs', '/admin/maintenance']],
];

foreach ($rolePagesToCrawl as [$jar, $pages]) {
    foreach ($pages as $pg) {
        $res = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $pg, 'GET', null, [], $jar);
        if ($res['code'] === 200) {
            $extractHrefPaths($res['body']);
        }
    }
}

$allNavLinks = array_unique(array_merge($dbMenuPaths, $seekerFallback, $recruiterFallback, $liveLinks));

$routesToAudit = [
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
        '/seeker/export-data'       => 'GDPR Account Data Export',
    ],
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
        '/recruiter/applicants/{id}/export'  => 'Export Applicants to CSV',
    ],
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
        '/admin/seo/dashboard'       => 'SEO Optimizer & Dynamic Sitemap Rebuilder',
        '/admin/media'               => 'Media & Asset Library',
        '/admin/communities'         => 'Communities Moderation',
        '/admin/interview-questions' => 'Interview Q&A Moderation',
        '/admin/reports'             => 'Financial Reports',
        '/admin/hiring-reports'      => 'Hiring Funnel Analytics',
        '/admin/subscriptions'       => 'Subscriptions, Plans & Coupons CRUD',
        '/admin/activity-log'        => 'System Audit Activity Log',
        '/admin/maintenance'         => 'Database Migrations & Maintenance Backup',
    ],
];

$roleJars = [
    'JOB SEEKER' => $seekerJar,
    'RECRUITER' => $recJar,
    'ADMIN' => $adminJar,
];
$sampleJobId = (int)($db->query("SELECT id FROM jobs ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1);

$totalTested = 0;
$totalPassed = 0;
$failures = [];

foreach ($routesToAudit as $role => $routes) {
    echo "--- Checking {$role} Routes ---\n";
    $jar = $roleJars[$role];
    foreach ($routes as $route => $desc) {
        $totalTested++;
        $matched = in_array($route, $allNavLinks, true);
        if (!$matched && str_contains($route, '{id}')) {
            $prefix = explode('{id}', $route)[0];
            $suffix = explode('{id}', $route)[1] ?? '';
            foreach ($allNavLinks as $nl) {
                if (str_starts_with($nl, $prefix) && ($suffix === '' || str_ends_with($nl, $suffix))) {
                    $matched = true;
                    break;
                }
            }
        }

        // Probe actual route over HTTP (forbid redirects back to login or 404/500 errors)
        $probePath = str_replace('{id}', (string)$sampleJobId, $route);
        $httpRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $probePath, 'GET', null, [], $jar);
        $isLoginRedirect = $httpRes['code'] === 302 && (str_contains($httpRes['location'], '/login') || str_contains($httpRes['location'], '/admin-login'));
        $httpOk = in_array($httpRes['code'], [200, 302], true)
            && !$isLoginRedirect
            && !str_contains($httpRes['body'], 'Fatal error')
            && !str_contains($httpRes['body'], 'Parse error');

        if ($matched && $httpOk) {
            $totalPassed++;
            echo "  [PASS] {$route} -> {$desc} (HTTP {$httpRes['code']}, linked)\n";
        } else {
            $why = !$matched ? 'NO INCOMING NAV LINK' : "HTTP {$httpRes['code']} (loc={$httpRes['location']})";
            $failures[] = "{$role}: {$route} ({$why})";
            echo "  [FAIL] {$route} -> {$desc} ({$why})\n";
        }
    }
    echo "\n";
}

foreach ([$seekerJar, $recJar, $adminJar] as $jarFile) {
    if (is_file($jarFile)) {
        @unlink($jarFile);
    }
}

echo "===============================================================\n";
echo "Audit Summary: {$totalPassed}/{$totalTested} routes verified over HTTP.\n";
echo "===============================================================\n";

exit(empty($failures) ? 0 : 1);
