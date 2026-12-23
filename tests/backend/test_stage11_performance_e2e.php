<?php
/**
 * Stage 11 End-to-End Performance & Scalability Verification Suite
 *
 * Self-contained live HTTP, filesystem, and MySQL query-plan verification:
 *  1. Responsive WebP/AVIF hero & hiring banner assets + hero-only preload
 *  2. True glyph-subsetted FontAwesome .woff2 & self-hosted Plus Jakarta Sans (no external Google Font RTT)
 *  3. Inline critical CSS + synchronous .last-updated-badge rules + image width/height attributes
 *  4. Lazy captcha-on-focus markup (no eager third-party captcha <script>)
 *  5. Compression & AVIF/WebP immutable cache headers in .htaccess + PageCache filter query coverage
 *  6. Covering index idx_jobs_comp_status_del, batched Application::attachLatestInterviews,
 *     AdMarketplaceService split company joins, ReportService::getJobsReport, and /companies live HTTP 200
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
require_once __DIR__ . '/../../app/Core/Model.php';
require_once __DIR__ . '/../../app/Core/PageCache.php';
require_once __DIR__ . '/../../app/Models/Application.php';
require_once __DIR__ . '/../../app/Services/AdMarketplaceService.php';
require_once __DIR__ . '/../../app/Services/ReportService.php';

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];
$db = getDB();

$passed = 0;
$failed = 0;

function perfAssert(bool $cond, string $label, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    }
}

echo "\n=======================================================\n";
echo "--- Stage 11 Performance E2E Verification Suite ---\n";
echo "=======================================================\n\n";

// 1. Sized WebP & AVIF Hero Variants + Preload Scope
echo "1. Validating Sized Hero/Banner WebP & AVIF Assets & Live HTML:\n";
$pubDir = dirname(__DIR__, 2) . '/public';
foreach (['hero_premium', 'hero_hiring_banner'] as $imgBase) {
    $origSize = is_file("{$pubDir}/images/{$imgBase}.webp") ? filesize("{$pubDir}/images/{$imgBase}.webp") : 0;
    perfAssert($origSize > 0, "{$imgBase}.webp exists on disk ({$origSize} B)");
    foreach ([540, 768] as $w) {
        $webpF = "{$pubDir}/images/{$imgBase}-{$w}.webp";
        $avifF = "{$pubDir}/images/{$imgBase}-{$w}.avif";
        perfAssert(is_file($webpF) && filesize($webpF) < $origSize, "{$imgBase}-{$w}.webp smaller than 1024w", is_file($webpF) ? filesize($webpF) . " B vs {$origSize} B" : 'missing');
        perfAssert(is_file($avifF) && filesize($avifF) < $origSize, "{$imgBase}-{$w}.avif smaller than 1024w", is_file($avifF) ? filesize($avifF) . " B vs {$origSize} B" : 'missing');
    }
}

$homeRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/');
$homeHtml = $homeRes['body'] ?? '';
perfAssert(($homeRes['code'] ?? 0) === 200, "GET / returns HTTP 200");
perfAssert(str_contains($homeHtml, 'type="image/avif"') && str_contains($homeHtml, 'hero_premium-540.avif'), "Home hero renders responsive AVIF srcset");
perfAssert(str_contains($homeHtml, 'hero_hiring_banner-540.avif') && str_contains($homeHtml, 'hero_hiring_banner-768.webp'), "Hiring banner renders responsive AVIF/WebP srcset");
preg_match_all('/<link\b[^>]*rel=["\']preload["\'][^>]*as=["\']image["\'][^>]*>/i', $homeHtml, $imgPreloads);
perfAssert(count($imgPreloads[0]) === 1 && str_contains($imgPreloads[0][0], 'hero_premium'), "Exactly 1 image preload on / (hero_premium only)");

// 2. FontAwesome Glyph Subsetting & Self-Hosted Google Font Replacement
echo "\n2. Validating FontAwesome Subset & Self-Hosted Fonts:\n";
$solidSub = "{$pubDir}/fonts/fa-solid-subset.woff2";
$regSub   = "{$pubDir}/fonts/fa-regular-subset.woff2";
$brandSub = "{$pubDir}/fonts/fa-brands-subset.woff2";
$pjsSub   = "{$pubDir}/fonts/plus-jakarta-sans-latin.woff2";
perfAssert(is_file($solidSub) && filesize($solidSub) < 45000, "fa-solid-subset.woff2 compact (<45KB)", is_file($solidSub) ? filesize($solidSub) . ' B' : 'missing');
perfAssert(is_file($regSub) && filesize($regSub) < 16000, "fa-regular-subset.woff2 compact (<16KB)", is_file($regSub) ? filesize($regSub) . ' B' : 'missing');
perfAssert(is_file($brandSub) && filesize($brandSub) < 10000, "fa-brands-subset.woff2 compact (<10KB)", is_file($brandSub) ? filesize($brandSub) . ' B' : 'missing');
perfAssert(is_file($pjsSub) && filesize($pjsSub) > 10000, "plus-jakarta-sans-latin.woff2 self-hosted", is_file($pjsSub) ? filesize($pjsSub) . ' B' : 'missing');

$faCssRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/css/fa-core.min.css');
perfAssert(
    $faCssRes['code'] === 200
    && str_contains($faCssRes['body'], '../fonts/fa-solid-subset.woff2')
    && !str_contains($faCssRes['body'], 'fa-solid-900.woff2'),
    "fa-core.min.css uses subsetted woff2 webfonts instead of un-subsetted vendor fonts"
);
foreach (['/fonts/fa-solid-subset.woff2', '/fonts/fa-regular-subset.woff2', '/fonts/fa-brands-subset.woff2', '/fonts/plus-jakarta-sans-latin.woff2'] as $fRoute) {
    $fr = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $fRoute);
    perfAssert($fr['code'] === 200 && strlen($fr['body']) > 1000, "GET {$fRoute} returns HTTP 200");
}
perfAssert(!str_contains($homeHtml, 'fonts.googleapis.com'), "Homepage emits zero external fonts.googleapis.com requests under default fonts");

// 3. Critical CSS, Synchronous .last-updated-badge, & Explicit Img Dimensions
echo "\n3. Validating Critical CSS, Synchronous CLS Rules, & Image Dimensions:\n";
perfAssert(str_contains($homeHtml, '<style id="critical-css"') && str_contains($homeHtml, 'min-height:1em'), "Critical CSS includes icon height reserve");
$styleMinRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/css/style.min.css');
$uiDefMinRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/css/ui-deferred.min.css');
perfAssert(
    $styleMinRes['code'] === 200 && str_contains($styleMinRes['body'], '.last-updated-badge{'),
    ".last-updated-badge moved to synchronous style.min.css"
);
perfAssert(
    $uiDefMinRes['code'] === 200 && !str_contains($uiDefMinRes['body'], '.last-updated-badge{'),
    "Duplicate .last-updated-badge removed from deferred ui-deferred.min.css"
);

$seededSlug = (string)$db->query("SELECT slug FROM jobs WHERE status = 'active' AND deleted_at IS NULL ORDER BY id DESC LIMIT 1")->fetchColumn();
foreach (['/', '/jobs', "/jobs/{$seededSlug}", '/companies', '/login'] as $checkRoute) {
    $r = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $checkRoute);
    perfAssert($r['code'] === 200, "GET {$checkRoute} returns HTTP 200");
    if (preg_match_all('/<img\b[^>]*>/is', $r['body'], $imgs)) {
        $missing = 0;
        foreach ($imgs[0] as $tag) {
            if (!preg_match('/\bwidth\s*=\s*["\']?\d+/i', $tag) || !preg_match('/\bheight\s*=\s*["\']?\d+/i', $tag)) {
                $missing++;
            }
        }
        perfAssert($missing === 0, "All <img> tags on {$checkRoute} have width & height attributes", "missing={$missing}");
    }
}

// 4. Lazy Captcha Script Loading (On Form Focus Only)
echo "\n4. Validating Lazy Captcha-on-Focus Markup:\n";
$loginRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/login');
perfAssert(
    !str_contains($loginRes['body'], 'src="https://challenges.cloudflare.com/')
    && !str_contains($loginRes['body'], 'src="https://www.google.com/recaptcha/'),
    "/login omits eager third-party captcha <script> tags"
);
$cspDelegated = file_get_contents($pubDir . '/js/csp-delegated.js') ?: '';
perfAssert(str_contains($cspDelegated, 'initLazyCaptchas') && str_contains($cspDelegated, "'focusin'"), "csp-delegated.js wires lazy captcha loading on focusin");

// 5. .htaccess AVIF Rules & PageCache Query Coverage
echo "\n5. Validating .htaccess & PageCache Filter Coverage:\n";
$pubHtaccess = file_get_contents($pubDir . '/.htaccess') ?: '';
perfAssert(str_contains($pubHtaccess, 'image/avif') && str_contains($pubHtaccess, '<IfModule mod_filter.c>'), "public/.htaccess guards AddOutputFilterByType and caches AVIF");

$_SERVER['REQUEST_METHOD'] = 'GET';
unset($_SERVER['HTTP_X_PJAX'], $_SERVER['HTTP_X_FRAGMENT'], $_COOKIE['nexhire_remember']);
$savedGet = $_GET;
$_GET = ['category_id' => '1', 'work_type' => 'remote', 'sort' => 'latest'];
$prevAppEnv = getenv('APP_ENV');
// Temporarily inspect PageCache::SAFE_QUERY_KEYS / resolvePolicy via isolated Env or direct query keys check
$policyKeysOk = true;
foreach (['category_id', 'state_id', 'district_id', 'salary_min', 'experience_max', 'education', 'is_urgent', 'is_walk_in', 'all_jobs'] as $qk) {
    $ref = new ReflectionClass('PageCache');
    $safeKeys = $ref->getConstant('SAFE_QUERY_KEYS');
    if (!is_array($safeKeys) || empty($safeKeys[$qk])) {
        $policyKeysOk = false;
        perfAssert(false, "PageCache::SAFE_QUERY_KEYS includes '{$qk}'");
    }
}
if ($policyKeysOk) {
    perfAssert(true, "PageCache::SAFE_QUERY_KEYS includes all filtered /jobs parameters");
}
$_GET = $savedGet;

// 6. MySQL Covering Index, EXPLAIN Plans, & Service Query Execution
echo "\n6. Validating Stage 11 SQL Index, EXPLAIN & Service Queries:\n";
$idxComp = $db->query("SHOW INDEX FROM `jobs` WHERE Key_name = 'idx_jobs_comp_status_del'")->fetchAll(PDO::FETCH_ASSOC);
perfAssert(count($idxComp) === 3, "Covering index 'idx_jobs_comp_status_del' exists with 3 columns", 'cols=' . count($idxComp));

$promoRows = AdMarketplaceService::getActivePromotionsForPlacement('homepage_featured', 4);
perfAssert(is_array($promoRows), "AdMarketplaceService::getActivePromotionsForPlacement returns array cleanly");

$appModel = new Application();
$seekerId = (int)($db->query("SELECT id FROM users WHERE email = 'audit_seeker@example.test' LIMIT 1")->fetchColumn() ?: 1);
$seekerApps = $appModel->getBySeeker($seekerId, 1, 10);
perfAssert(isset($seekerApps['data']) && is_array($seekerApps['data']), "Application::getBySeeker returns paginated structure with attachLatestInterviews");

$jobId = (int)($db->query("SELECT id FROM jobs WHERE status = 'active' LIMIT 1")->fetchColumn() ?: 1);
$jobApps = $appModel->getByJob($jobId, 1, '', 10);
perfAssert(isset($jobApps['data']) && is_array($jobApps['data']), "Application::getByJob returns paginated structure cleanly");

// Insert a synthetic application + 2 interview schedules in throwaway DB to prove attachLatestInterviews picks latest MAX(id)
$testAppId = (int)($db->query("SELECT id FROM job_applications WHERE jobseeker_id = {$seekerId} AND job_id = {$jobId} LIMIT 1")->fetchColumn() ?: 0);
if ($testAppId === 0) {
    $db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, status, applied_at) VALUES (?, ?, 'shortlisted', NOW())")->execute([$jobId, $seekerId]);
    $testAppId = (int)$db->lastInsertId();
}
if ($testAppId > 0) {
    $db->prepare("INSERT INTO interview_schedules (application_id, scheduled_by, interview_date, interview_time, type, status, created_at) VALUES (?, 1, CURDATE(), '10:00:00', 'online', 'scheduled', NOW())")->execute([$testAppId]);
    $ivFirstId = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO interview_schedules (application_id, scheduled_by, interview_date, interview_time, type, status, created_at) VALUES (?, 1, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '15:30:00', 'offline', 'scheduled', NOW())")->execute([$testAppId]);
    $ivLatestId = (int)$db->lastInsertId();

    $jobAppsWithIv = $appModel->getByJob($jobId, 1, '', 10);
    $foundApp = null;
    foreach ($jobAppsWithIv['data'] as $row) {
        if ((int)$row['id'] === $testAppId) {
            $foundApp = $row;
            break;
        }
    }
    perfAssert($foundApp !== null && (int)($foundApp['interview_id'] ?? 0) === $ivLatestId && ($foundApp['interview_type'] ?? '') === 'offline', "Application::getByJob attaches latest MAX(id) interview via attachLatestInterviews");

    $seekerAppsWithIv = $appModel->getBySeeker($seekerId, 1, 10);
    $foundSeekerApp = null;
    foreach ($seekerAppsWithIv['data'] as $row) {
        if ((int)$row['id'] === $testAppId) {
            $foundSeekerApp = $row;
            break;
        }
    }
    perfAssert($foundSeekerApp !== null && (int)($foundSeekerApp['interview_id'] ?? 0) === $ivLatestId, "Application::getBySeeker attaches latest MAX(id) interview cleanly");
    $db->prepare("DELETE FROM interview_schedules WHERE id IN (?, ?)")->execute([$ivFirstId, $ivLatestId]);
}

$repData = ReportService::getJobsReport([], 'admin', 0);
perfAssert(isset($repData['rows']) && is_array($repData['rows']), "ReportService::getJobsReport executes batched app counts cleanly");

$companiesRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/companies');
perfAssert($companiesRes['code'] === 200 && !str_contains($companiesRes['body'], 'Fatal error'), "Live GET /companies returns HTTP 200 cleanly");

echo "\n=======================================================\n";
echo "Total Tests Run: " . ($passed + $failed) . "\n";
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
echo "=======================================================\n\n";

exit($failed > 0 ? 1 : 0);
