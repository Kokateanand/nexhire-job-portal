<?php
/**
 * NexHire - Relevant SEO Keywords Live HTTP & Database Test Suite
 *
 * Verifies SEO keyword rendering and database metadata across live HTTP endpoints:
 * 1. Rendered <meta name="keywords"> across Public, Career Tools, Jobs, Blogs, Communities, Interview Questions
 * 2. Dynamic entity-level synthesis on rendered /jobs/{slug}, /blogs/{slug}, /companies/{slug}
 * 3. XSS-safe escaping of keyword metadata in live HTML
 * 4. Database site_settings.seo_meta_keywords and seo_page_metadata coverage
 */

declare(strict_types=1);

if (!defined('TESTING')) {
    define('TESTING', true);
}
if (!defined('IN_UNIT_TEST')) {
    define('IN_UNIT_TEST', true);
}

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();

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

function extractMetaKeywords(string $html): string {
    if (preg_match('/<meta\s+name=["\']keywords["\']\s+content=["\']([^"\']*)["\']/i', $html, $m)) {
        return htmlspecialchars_decode($m[1], ENT_QUOTES);
    }
    return '';
}

echo "====================================================================\n";
echo " NexHire Relevant SEO Keywords Live Behavioral Test Suite\n";
echo "====================================================================\n\n";

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];
$db = getDB();

// Seed disposable job + blog for dynamic entity synthesis checks (including XSS quote guard)
$recId = (int)($db->query("SELECT id FROM users WHERE role = 'recruiter' LIMIT 1")->fetchColumn() ?: 1);
$adminId = (int)($db->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn() ?: 1);
$compRow = $db->query("SELECT id, slug, name FROM companies WHERE deleted_at IS NULL AND status = 'active' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$compId = (int)($compRow['id'] ?? 1);
$compSlug = (string)($compRow['slug'] ?? 'test-approved-corp');
$catId = (int)($db->query("SELECT id FROM job_categories LIMIT 1")->fetchColumn() ?: 1);
$blogCatId = (int)($db->query("SELECT id FROM blog_categories LIMIT 1")->fetchColumn() ?: 1);

$uniq = bin2hex(random_bytes(4));
$jobSlug = 'kw-react-engineer-' . $uniq;
$db->prepare("INSERT INTO jobs (company_id, recruiter_id, title, slug, description, skills_required, category_id, city, work_type, job_type, salary_min, salary_max, status, approved_at, created_at, updated_at) VALUES (?, ?, ?, ?, 'Keyword test job.', '[\"React\",\"TypeScript\"]', ?, 'Bengaluru', 'remote', 'full_time', 600000, 1200000, 'active', NOW(), NOW(), NOW())")
    ->execute([$compId, $recId, 'Senior React "XSS" Developer', $jobSlug, $catId]);
$tmpJobId = (int)$db->lastInsertId();

$blogSlug = 'kw-career-guide-' . $uniq;
$db->prepare("INSERT INTO blogs (author_id, category_id, title, slug, excerpt, content, tags, status, created_at, updated_at) VALUES (?, ?, 'System Design Interview Guide', ?, 'Prep guide.', '<p>Prep content.</p>', 'system design, software architecture', 'published', NOW(), NOW())")
    ->execute([$adminId, $blogCatId, $blogSlug]);
$tmpBlogId = (int)$db->lastInsertId();

register_shutdown_function(static function () use ($db, $tmpJobId, $tmpBlogId): void {
    try { $db->prepare("DELETE FROM jobs WHERE id = ?")->execute([$tmpJobId]); } catch (\Throwable $e) {}
    try { $db->prepare("DELETE FROM blogs WHERE id = ?")->execute([$tmpBlogId]); } catch (\Throwable $e) {}
});

// -------------------------------------------------------------
// 1. Live HTTP Public & Career Tools Pages Keyword Verification
// -------------------------------------------------------------
echo "1. Testing Live Rendered <meta name='keywords'> Across Public & Tool Routes...\n";
$routeExpectations = [
    '/'                         => ['jobs in India', 'IT jobs'],
    '/companies'                => ['top hiring companies', 'IT companies India'],
    '/pricing'                  => ['recruiter pricing', 'job posting plans'],
    '/salary-insights'          => ['salary insights India'],
    '/govt-jobs'                => ['government jobs', 'sarkari naukri'],
    '/internships'              => ['internships in India'],
    '/about'                    => ['employment platform India'],
    '/contact'                  => ['customer support', 'employer helpdesk'],
    '/privacy-policy'           => ['candidate data protection', 'user privacy'],
    '/terms-of-service'         => ['user agreement', 'job seeker terms'],
    '/faqs'                     => ['job portal FAQ', 'employer FAQ'],
    '/tools'                    => ['free career tools', 'job search productivity tools'],
    '/tools/pdf-compress'       => ['pdf compressor online', 'reduce pdf file size free'],
    '/tools/image-compress'     => ['image compressor', 'passport photo resizer'],
    '/tools/typing-test'        => ['typing speed test'],
    '/tools/age-calculator'     => ['age calculator for govt jobs'],
    '/tools/resume-checker'     => ['ats resume checker', 'free resume score'],
    '/tools/linkedin-optimizer' => ['linkedin profile optimizer'],
    '/tools/mock-interview'     => ['ai mock interview'],
    '/jobs'                     => ['find jobs', 'search job vacancies'],
    '/blogs'                    => ['career advice', 'job search tips'],
    '/communities'              => ['professional communities', 'developer communities'],
    '/interview-questions'      => ['interview questions and answers', 'technical interview prep'],
];

foreach ($routeExpectations as $path => $expectedTerms) {
    $res = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $path);
    $kw = extractMetaKeywords($res['body']);
    $allMatched = ($res['code'] === 200 && $kw !== '');
    foreach ($expectedTerms as $term) {
        if (stripos($kw, $term) === false) {
            $allMatched = false;
            break;
        }
    }
    assertKeywordTest(
        $allMatched,
        "Live {$path} returns HTTP 200 with high-intent <meta name='keywords'>",
        "HTTP {$res['code']}, keywords=" . substr($kw, 0, 80)
    );
}

// -------------------------------------------------------------
// 2. Dynamic Entity-Level Synthesis & Escaping Over Live HTTP
// -------------------------------------------------------------
echo "\n2. Testing Live Dynamic Entity Synthesis on Job, Blog & Company Pages...\n";
$jobRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/jobs/' . $jobSlug);
$jobKw = extractMetaKeywords($jobRes['body']);
assertKeywordTest(
    $jobRes['code'] === 200
    && stripos($jobKw, 'Senior React') !== false
    && stripos($jobKw, 'remote') !== false
    && stripos($jobKw, 'jobs in India') !== false
    && !str_contains($jobRes['body'], '<meta name="keywords" content="Senior React "XSS"'),
    "Live /jobs/{slug} synthesizes title/work_type keywords and entity-escapes quotes",
    "HTTP {$jobRes['code']}, kw={$jobKw}"
);

$blogRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/blogs/' . $blogSlug);
$blogKw = extractMetaKeywords($blogRes['body']);
assertKeywordTest(
    $blogRes['code'] === 200 && stripos($blogKw, 'System Design Interview Guide') !== false && stripos($blogKw, 'system design') !== false,
    "Live /blogs/{slug} synthesizes title and tag keywords",
    "HTTP {$blogRes['code']}, kw={$blogKw}"
);

$compRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/companies/' . $compSlug);
$compKw = extractMetaKeywords($compRes['body']);
assertKeywordTest(
    $compRes['code'] === 200 && stripos($compKw, (string)($compRow['name'] ?? '')) !== false,
    "Live /companies/{slug} synthesizes company career/industry keywords",
    "HTTP {$compRes['code']}, kw={$compKw}"
);

// -------------------------------------------------------------
// 3. Auditing Database site_settings & seo_page_metadata
// -------------------------------------------------------------
echo "\n3. Auditing Database site_settings & seo_page_metadata...\n";
$settingStmt = $db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'seo_meta_keywords'");
$settingVal = (string)$settingStmt->fetchColumn();
$settingStmt->closeCursor();

assertKeywordTest($settingVal !== '', "site_settings.seo_meta_keywords is populated");
assertKeywordTest(str_contains($settingVal, 'jobs in India'), "site_settings.seo_meta_keywords contains 'jobs in India'");
assertKeywordTest(str_contains($settingVal, 'software engineer jobs'), "site_settings.seo_meta_keywords contains 'software engineer jobs'");
assertKeywordTest(str_contains($settingVal, 'ATS resume checker'), "site_settings.seo_meta_keywords contains 'ATS resume checker'");
assertKeywordTest(str_contains($settingVal, 'sarkari naukri'), "site_settings.seo_meta_keywords contains 'sarkari naukri'");

$pageStmt = $db->query("SELECT page_url, focus_keyword, secondary_keywords FROM seo_page_metadata WHERE page_url IN ('/', '/jobs', '/companies', '/pricing', '/salary-insights', '/govt-jobs', '/internships', '/tools', '/tools/pdf-compress', '/tools/resume-checker')");
$pageRows = $pageStmt->fetchAll(PDO::FETCH_ASSOC);
$pageStmt->closeCursor();

$routesIndexed = array_column($pageRows, 'page_url');
assertKeywordTest(in_array('/', $routesIndexed, true), "seo_page_metadata contains '/' homepage record");
assertKeywordTest(in_array('/jobs', $routesIndexed, true), "seo_page_metadata contains '/jobs' record");
assertKeywordTest(in_array('/tools/resume-checker', $routesIndexed, true), "seo_page_metadata contains '/tools/resume-checker' record");
assertKeywordTest(in_array('/tools/pdf-compress', $routesIndexed, true), "seo_page_metadata contains '/tools/pdf-compress' record");

$allHaveSecondary = !empty($pageRows);
foreach ($pageRows as $row) {
    if (empty($row['secondary_keywords'])) {
        $allHaveSecondary = false;
        break;
    }
}
assertKeywordTest($allHaveSecondary, "All audited routes in seo_page_metadata have populated secondary_keywords");

echo "\n====================================================================\n";
echo " Results: {$passed} Passed, {$failed} Failed\n";
echo "====================================================================\n";

if ($failed > 0) {
    echo "VERDICT: FAIL - {$failed} Relevant SEO keyword check(s) failed.\n";
    exit(1);
}
echo "VERDICT: PASS - 100% of Relevant SEO keyword specifications verified.\n";
exit(0);
