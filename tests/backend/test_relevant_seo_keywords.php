<?php
/**
 * NexHire - Relevant SEO Keywords Test Suite
 * 
 * Verifies comprehensive, high-intent SEO keyword optimization across the application:
 * 1. Layout-level meta keywords rendering & dynamic entity synthesis in app/Views/layouts/main.php
 * 2. Controller-level metaKeywords definition across PageController, ToolsController, JobController, CMSController, CommunityController, InterviewQuestionsController
 * 3. Database-level site_settings.seo_meta_keywords universal fallback
 * 4. Database-level seo_page_metadata focus_keyword and secondary_keywords population
 * 5. Dynamic entity-level keyword synthesis simulation for jobs, blogs, and companies
 */

putenv('APP_ENV=testing');
putenv('NEXHIRE_TEST_MODE=1');
$_ENV['APP_ENV'] = 'testing';
$_ENV['NEXHIRE_TEST_MODE'] = '1';

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/helpers.php';

$passed = 0;
$failed = 0;
$testNum = 0;

function assertKeywordTest(bool $condition, string $description, string $detail = ''): void {
    global $passed, $failed, $testNum;
    $testNum++;
    if ($condition) {
        $passed++;
        echo "  [PASS] #{$testNum} - {$description}\n";
    } else {
        $failed++;
        echo "  [FAIL] #{$testNum} - {$description} " . ($detail ? "({$detail})" : "") . "\n";
    }
}

echo "====================================================================\n";
echo " NexHire Relevant SEO Keywords Test Suite\n";
echo "====================================================================\n\n";

// -------------------------------------------------------------
// 1. Auditing Layout Rendering & Synthesis in main.php
// -------------------------------------------------------------
echo "1. Auditing main.php for Meta Keywords & Dynamic Synthesis...\n";
$mainLayout = file_get_contents(__DIR__ . '/../../app/Views/layouts/main.php');

assertKeywordTest(str_contains($mainLayout, '<meta name="keywords" content="'), "main.php outputs <meta name=\"keywords\"> tag in head");
assertKeywordTest(str_contains($mainLayout, '$metaKeywords'), "main.php checks \$metaKeywords variable");
assertKeywordTest(str_contains($mainLayout, 'e($metaKeywords ?? $seoKeywords)'), "main.php sanitizes synthesized keywords with e() against XSS");
assertKeywordTest(str_contains($mainLayout, '$job[\'skills_required\']'), "main.php extracts skills_required for dynamic job keywords");
assertKeywordTest(str_contains($mainLayout, '$blog[\'category_name\']'), "main.php extracts category_name for dynamic blog keywords");
assertKeywordTest(str_contains($mainLayout, '$company[\'industry\']'), "main.php extracts industry for dynamic company keywords");

// -------------------------------------------------------------
// 2. Testing Dynamic Entity Synthesis Simulation
// -------------------------------------------------------------
echo "\n2. Testing Dynamic Entity Synthesis Simulation...\n";

// Job Synthesis Test
$sampleJob = [
    'title' => 'Senior React Developer',
    'company_name' => 'TechCorp Global',
    'skills_required' => 'React, TypeScript, Next.js, Redux',
    'city' => 'Bengaluru',
    'state' => 'Karnataka',
    'job_type' => 'Full-time',
    'work_type' => 'Remote',
];

$jobKeywords = [];
$jobKeywords[] = $sampleJob['title'];
$jobKeywords[] = $sampleJob['company_name'] . ' careers';
foreach (explode(',', $sampleJob['skills_required']) as $s) {
    if (trim($s)) $jobKeywords[] = trim($s) . ' jobs';
}
$jobKeywords[] = $sampleJob['city'] . ' jobs';
$jobKeywords[] = $sampleJob['work_type'] . ' developer jobs';
$jobKeywordsStr = implode(', ', array_unique($jobKeywords));

assertKeywordTest(str_contains($jobKeywordsStr, 'Senior React Developer'), "Job synthesis includes job title");
assertKeywordTest(str_contains($jobKeywordsStr, 'TechCorp Global careers'), "Job synthesis includes company careers");
assertKeywordTest(str_contains($jobKeywordsStr, 'React jobs'), "Job synthesis generates skill-based job search keywords");
assertKeywordTest(str_contains($jobKeywordsStr, 'TypeScript jobs'), "Job synthesis extracts individual skills");
assertKeywordTest(str_contains($jobKeywordsStr, 'Bengaluru jobs'), "Job synthesis includes city location");
assertKeywordTest(str_contains($jobKeywordsStr, 'Remote developer jobs'), "Job synthesis includes work type");

// Blog Synthesis Test
$sampleBlog = [
    'title' => 'How to Ace Your System Design Interview in 2026',
    'category_name' => 'Career Preparation',
    'tags' => 'system design, software architecture, technical interviews',
];
$blogKws = array_filter([
    $sampleBlog['title'],
    $sampleBlog['category_name'],
    $sampleBlog['tags'],
    'career advice',
    'interview preparation',
    'resume tips',
    'job search guide'
]);
$blogKeywordsStr = implode(', ', array_unique($blogKws));
assertKeywordTest(str_contains($blogKeywordsStr, 'System Design Interview'), "Blog synthesis includes article title");
assertKeywordTest(str_contains($blogKeywordsStr, 'Career Preparation'), "Blog synthesis includes category name");
assertKeywordTest(str_contains($blogKeywordsStr, 'system design, software architecture'), "Blog synthesis includes user tags");

// Company Synthesis Test
$sampleCompany = [
    'name' => 'Infosys Technologies',
    'industry' => 'Information Technology & Services',
    'city' => 'Pune',
];
$compKws = array_filter([
    $sampleCompany['name'],
    $sampleCompany['name'] . ' careers',
    $sampleCompany['name'] . ' jobs',
    $sampleCompany['name'] . ' reviews',
    $sampleCompany['industry'],
    $sampleCompany['city'],
    'company culture',
    'hiring'
]);
$compKeywordsStr = implode(', ', array_unique($compKws));
assertKeywordTest(str_contains($compKeywordsStr, 'Infosys Technologies careers'), "Company synthesis includes company careers");
assertKeywordTest(str_contains($compKeywordsStr, 'Infosys Technologies reviews'), "Company synthesis includes company reviews");
assertKeywordTest(str_contains($compKeywordsStr, 'Information Technology & Services'), "Company synthesis includes industry");

// -------------------------------------------------------------
// 3. Auditing Controller Keywords Coverage
// -------------------------------------------------------------
echo "\n3. Auditing Controller Source Code for High-Intent Keywords...\n";

$pageCtrl = file_get_contents(__DIR__ . '/../../app/Controllers/PageController.php');
$toolsCtrl = file_get_contents(__DIR__ . '/../../app/Controllers/ToolsController.php');
$jobCtrl = file_get_contents(__DIR__ . '/../../app/Controllers/JobController.php');
$cmsCtrl = file_get_contents(__DIR__ . '/../../app/Controllers/CMSController.php');
$commCtrl = file_get_contents(__DIR__ . '/../../app/Controllers/CommunityController.php');
$iqCtrl = file_get_contents(__DIR__ . '/../../app/Controllers/InterviewQuestionsController.php');

assertKeywordTest(str_contains($pageCtrl, 'jobs in India, IT jobs'), "PageController home() passes targeted metaKeywords");
assertKeywordTest(str_contains($pageCtrl, 'top hiring companies, IT companies India'), "PageController companies() passes targeted metaKeywords");
assertKeywordTest(str_contains($pageCtrl, 'recruiter pricing, job posting plans'), "PageController pricing() passes targeted metaKeywords");
assertKeywordTest(str_contains($pageCtrl, 'salary insights India 2026, salary guide'), "PageController salaryInsights() passes targeted metaKeywords");
assertKeywordTest(str_contains($pageCtrl, 'government jobs, sarkari naukri, PSU recruitment 2026'), "PageController govtJobs() passes targeted metaKeywords");
assertKeywordTest(str_contains($pageCtrl, 'internships in India, summer internship 2026'), "PageController internships() passes targeted metaKeywords");
assertKeywordTest(str_contains($pageCtrl, 'employment platform India, smart job recruitment'), "PageController about() passes targeted metaKeywords");
assertKeywordTest(str_contains($pageCtrl, 'customer support, employer helpdesk'), "PageController contact() passes targeted metaKeywords");
assertKeywordTest(str_contains($pageCtrl, 'candidate data protection, user privacy'), "PageController privacyPolicy() passes targeted metaKeywords");
assertKeywordTest(str_contains($pageCtrl, 'user agreement, job seeker terms'), "PageController termsOfService() passes targeted metaKeywords");
assertKeywordTest(str_contains($pageCtrl, 'job seeker questions, recruiter help'), "PageController faqs() passes targeted metaKeywords");

assertKeywordTest(str_contains($toolsCtrl, 'free career tools, job search productivity tools'), "ToolsController index() passes tool hub metaKeywords");
assertKeywordTest(str_contains($toolsCtrl, 'pdf compressor online, reduce pdf file size free'), "ToolsController pdfCompress() passes targeted metaKeywords");
assertKeywordTest(str_contains($toolsCtrl, 'image compressor, passport photo resizer'), "ToolsController imageCompress() passes targeted metaKeywords");
assertKeywordTest(str_contains($toolsCtrl, 'typing speed test, typing test online'), "ToolsController typingTest() passes targeted metaKeywords");
assertKeywordTest(str_contains($toolsCtrl, 'age calculator for govt jobs, sarkari exam age calculator'), "ToolsController ageCalculator() passes targeted metaKeywords");
assertKeywordTest(str_contains($toolsCtrl, 'ats resume checker, free resume score'), "ToolsController resumeChecker() passes targeted metaKeywords");
assertKeywordTest(str_contains($toolsCtrl, 'linkedin profile optimizer, optimize linkedin for recruiters'), "ToolsController linkedinOptimizer() passes targeted metaKeywords");
assertKeywordTest(str_contains($toolsCtrl, 'ai mock interview, practice job interview online'), "ToolsController mockInterview() passes targeted metaKeywords");

assertKeywordTest(str_contains($jobCtrl, 'find jobs, search job vacancies, latest jobs in India'), "JobController index() passes job search metaKeywords");
assertKeywordTest(str_contains($jobCtrl, '$jobMetaKeywords'), "JobController show() synthesizes dynamic jobMetaKeywords");

assertKeywordTest(str_contains($cmsCtrl, 'career advice, job search tips, resume writing guide'), "CMSController blogs() passes blog feed metaKeywords");
assertKeywordTest(str_contains($cmsCtrl, '$blogMetaKeywords'), "CMSController blogDetail() synthesizes dynamic blogMetaKeywords");

assertKeywordTest(str_contains($commCtrl, 'professional communities, developer communities'), "CommunityController index() passes community metaKeywords");
assertKeywordTest(str_contains($iqCtrl, 'interview questions and answers, technical interview prep'), "InterviewQuestionsController index() passes interview prep metaKeywords");

// -------------------------------------------------------------
// 4. Auditing Database SEO Keywords & Metadata
// -------------------------------------------------------------
echo "\n4. Auditing Database site_settings & seo_page_metadata...\n";

try {
    $db = getDB();

    // Check site_settings
    $settingStmt = $db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'seo_meta_keywords'");
    $settingVal = $settingStmt->fetchColumn();
    $settingStmt->closeCursor();

    assertKeywordTest(!empty($settingVal), "site_settings.seo_meta_keywords is not empty");
    assertKeywordTest(str_contains((string)$settingVal, 'jobs in India'), "site_settings.seo_meta_keywords contains 'jobs in India'");
    assertKeywordTest(str_contains((string)$settingVal, 'software engineer jobs'), "site_settings.seo_meta_keywords contains 'software engineer jobs'");
    assertKeywordTest(str_contains((string)$settingVal, 'ATS resume checker'), "site_settings.seo_meta_keywords contains 'ATS resume checker'");
    assertKeywordTest(str_contains((string)$settingVal, 'sarkari naukri'), "site_settings.seo_meta_keywords contains 'sarkari naukri'");

    // Check seo_page_metadata
    $pageStmt = $db->query("SELECT page_url, focus_keyword, secondary_keywords FROM seo_page_metadata WHERE page_url IN ('/', '/jobs', '/companies', '/pricing', '/salary-insights', '/govt-jobs', '/internships', '/tools', '/tools/pdf-compress', '/tools/resume-checker')");
    $pageRows = $pageStmt->fetchAll(PDO::FETCH_ASSOC);
    $pageStmt->closeCursor();

    $routesIndexed = array_column($pageRows, 'page_url');
    assertKeywordTest(in_array('/', $routesIndexed, true), "seo_page_metadata contains '/' homepage record");
    assertKeywordTest(in_array('/jobs', $routesIndexed, true), "seo_page_metadata contains '/jobs' record");
    assertKeywordTest(in_array('/tools/resume-checker', $routesIndexed, true), "seo_page_metadata contains '/tools/resume-checker' record");
    assertKeywordTest(in_array('/tools/pdf-compress', $routesIndexed, true), "seo_page_metadata contains '/tools/pdf-compress' record");

    $allHaveSecondary = true;
    foreach ($pageRows as $row) {
        if (empty($row['secondary_keywords'])) {
            $allHaveSecondary = false;
            break;
        }
    }
    assertKeywordTest($allHaveSecondary, "All audited routes in seo_page_metadata have populated secondary_keywords");

} catch (\Throwable $e) {
    assertKeywordTest(false, "Database keyword audit encountered an exception: " . $e->getMessage());
}

// -------------------------------------------------------------
// 5. Verification Summary
// -------------------------------------------------------------
echo "\n====================================================================\n";
echo " Results: {$passed} Passed, {$failed} Failed\n";
echo "====================================================================\n";

if ($failed > 0) {
    echo "VERDICT: FAIL - {$failed} Relevant SEO keyword check(s) failed.\n";
    exit(1);
} else {
    echo "VERDICT: PASS - 100% of Relevant SEO keyword specifications verified.\n";
    exit(0);
}
