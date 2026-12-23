<?php
/**
 * Stage 10 End-to-End SEO Verification Suite
 *
 * Verifies live domain sitemaps/robots/llms, canonical & filter noindex rules,
 * private/dashboard/auth/404 noindex + X-Robots-Tag, JSON-LD JobPosting/BreadcrumbList,
 * single-hop 301 www/HTTPS redirects, unique titles/descriptions/H1/OG/img alt/links,
 * and Admin Google/Bing verification + GA4/Clarity integration.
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

$passed = 0;
$failed = 0;

function seoAssert(bool $cond, string $label, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    }
}

function seoRawFetch(string $baseUrl, string $path, array $headers = [], ?string $cookieJar = null, ?array $postData = null): array {
    $ch = curl_init(rtrim($baseUrl, '/') . $path);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_HTTPHEADER => $headers,
    ];
    if ($cookieJar !== null) {
        $opts[CURLOPT_COOKIEFILE] = $cookieJar;
        $opts[CURLOPT_COOKIEJAR] = $cookieJar;
    }
    if ($postData !== null) {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = http_build_query($postData);
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $redirectUrl = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    curl_close($ch);
    $hdrs = $raw !== false ? substr($raw, 0, $hSize) : '';
    $body = $raw !== false ? substr($raw, $hSize) : '';
    $location = '';
    if (preg_match('/^Location:\s*(.+)$/im', $hdrs, $m)) {
        $location = trim($m[1]);
    }
    $xRobots = '';
    if (preg_match('/^X-Robots-Tag:\s*(.+)$/im', $hdrs, $xm)) {
        $xRobots = trim($xm[1]);
    }
    return ['code' => $code, 'headers' => $hdrs, 'location' => $location ?: $redirectUrl, 'xRobots' => $xRobots, 'body' => $body];
}

echo "====================================================================\n";
echo " NexHire Stage 10 End-to-End SEO Behavioral Verification Suite\n";
echo "====================================================================\n\n";

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$localUrl = $serverInfo['baseUrl'];
$db = getDB();

$jobSlug = (string)($db->query("SELECT slug FROM jobs WHERE status='active' AND deleted_at IS NULL ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 'senior-backend-php-engineer');
$compSlug = (string)($db->query("SELECT slug FROM companies WHERE is_active=1 AND status='active' AND deleted_at IS NULL ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 'tcs');
$blogSlug = (string)($db->query("SELECT slug FROM blogs WHERE status='published' ORDER BY id ASC LIMIT 1")->fetchColumn() ?: '');
$commSlug = (string)($db->query("SELECT slug FROM communities ORDER BY id ASC LIMIT 1")->fetchColumn() ?: '');

// Start an isolated domain-configured PHP server simulating live host with APP_URL=https://careers.nexhire.test
$rootDir = dirname(__DIR__, 2);
$prodPort = 18025;
$activeDb = (string)(getenv('DB_TEST_NAME') ?: getenv('DB_NAME') ?: 'nexhire_testing');
$prodEnv = [
    'APP_ENV' => 'testing',
    'APP_DEBUG' => 'false',
    'NEXHIRE_TEST_MODE' => '1',
    'NEXHIRE_THROWAWAY_DB' => '0',
    'DB_HOST' => (string)(getenv('DB_HOST') ?: '127.0.0.1'),
    'DB_PORT' => (string)(getenv('DB_PORT') ?: '3306'),
    'DB_USER' => (string)(getenv('DB_USER') ?: 'root'),
    'DB_PASS' => (string)(getenv('DB_PASS') !== false ? getenv('DB_PASS') : ''),
    'DB_NAME' => $activeDb,
    'DB_TEST_NAME' => $activeDb,
    'CAPTCHA_LOCALHOST_BYPASS' => 'true',
    'APP_URL' => 'https://careers.nexhire.test',
    'APP_KEY' => (string)(getenv('APP_KEY') ?: hash('sha256', 'stage10-app-key')),
    'JWT_SECRET' => (string)(getenv('JWT_SECRET') ?: hash('sha256', 'stage10-jwt-secret')),
    'PATH' => getenv('PATH') ?: '',
    'SYSTEMROOT' => getenv('SYSTEMROOT') ?: 'C:\\Windows',
];
$prodProc = proc_open(
    ['php', '-S', "127.0.0.1:{$prodPort}", '-t', $rootDir . '/public', $rootDir . '/public/index.php'],
    [0 => ['file', 'NUL', 'r'], 1 => ['file', 'NUL', 'a'], 2 => ['file', 'NUL', 'a']],
    $pipes,
    $rootDir,
    $prodEnv
);
register_shutdown_function(static function () use (&$prodProc): void {
    if (is_resource($prodProc)) {
        $st = proc_get_status($prodProc);
        if (!empty($st['pid'])) {
            if (DIRECTORY_SEPARATOR === '\\') {
                exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' 2>NUL');
            } else {
                @posix_kill((int)$st['pid'], 9);
            }
        }
        proc_close($prodProc);
    }
});

$prodBase = "http://127.0.0.1:{$prodPort}";
$prodReady = false;
for ($i = 0; $i < 40; $i++) {
    $probe = seoRawFetch($prodBase, '/robots.txt');
    if ($probe['code'] === 200) {
        $prodReady = true;
        break;
    }
    usleep(150000);
}
seoAssert($prodReady, 'Isolated APP_URL domain HTTP worker started');

$prodHeaders = ['Host: careers.nexhire.test', 'X-Forwarded-Proto: https'];

// ------------------------------------------------------------------
// 1. Dynamic Sitemap, robots.txt & llms.txt Domain Accuracy & Cache Keying
// ------------------------------------------------------------------
echo "\n1. Dynamic Sitemap, robots.txt & llms.txt (APP_URL=https://careers.nexhire.test)...\n";
// First warm localhost sitemap cache on local server to ensure origin-keyed cache isolation
$warmLocal = seoRawFetch($prodBase, '/sitemap.xml');
seoAssert($warmLocal['code'] === 200 && str_contains($warmLocal['body'], '127.0.0.1:' . $prodPort), 'Localhost request warms local origin cache without affecting live domain');

$robotsRes = seoRawFetch($prodBase, '/robots.txt', $prodHeaders);
seoAssert($robotsRes['code'] === 200, '/robots.txt returns HTTP 200');
seoAssert(str_contains($robotsRes['body'], 'Sitemap: https://careers.nexhire.test/sitemap.xml'), '/robots.txt points Sitemap to live APP_URL');
seoAssert(!preg_match('/localhost|127\.0\.0\.1|yourdomain\.com/i', $robotsRes['body']), '/robots.txt contains zero localhost or placeholder domains');

foreach (['/llms.txt', '/.well-known/llms.txt'] as $llmsPath) {
    $lr = seoRawFetch($prodBase, $llmsPath, $prodHeaders);
    seoAssert($lr['code'] === 200 && str_contains($lr['body'], 'https://careers.nexhire.test'), "{$llmsPath} reflects live APP_URL");
    seoAssert(!preg_match('/localhost|127\.0\.0\.1|yourdomain\.com/i', $lr['body']), "{$llmsPath} contains zero localhost/placeholder URLs");
}

$sitemapRes = seoRawFetch($prodBase, '/sitemap.xml', $prodHeaders);
seoAssert($sitemapRes['code'] === 200 && str_contains($sitemapRes['body'], 'https://careers.nexhire.test'), '/sitemap.xml returns HTTP 200 with live APP_URL');
seoAssert(!preg_match('/localhost|127\.0\.0\.1|yourdomain\.com/i', $sitemapRes['body']), '/sitemap.xml contains zero localhost/placeholder URLs');
seoAssert(!str_contains($sitemapRes['body'], '/resume-builder'), '/sitemap.xml omits auth-gated /resume-builder redirect');

preg_match_all('/<loc>([^<]+)<\/loc>/', $sitemapRes['body'], $smLocs);
$all200 = true;
$non200Detail = '';
foreach ($smLocs[1] as $loc) {
    $p = parse_url($loc, PHP_URL_PATH) ?: '/';
    $chk = seoRawFetch($prodBase, $p, $prodHeaders);
    if ($chk['code'] !== 200) {
        $all200 = false;
        $non200Detail = "{$loc} -> HTTP {$chk['code']}";
        break;
    }
}
seoAssert($all200 && count($smLocs[1]) > 0, 'Every <loc> URL inside /sitemap.xml returns HTTP 200 (' . count($smLocs[1]) . ' URLs)', $non200Detail);

foreach (['/sitemap-jobs.xml', '/sitemap-pages.xml', '/sitemap-tools.xml'] as $subSm) {
    $sr = seoRawFetch($prodBase, $subSm, $prodHeaders);
    seoAssert($sr['code'] === 200 && str_contains($sr['body'], 'https://careers.nexhire.test') && !preg_match('/localhost|127\.0\.0\.1/', $sr['body']), "{$subSm} serves valid live-domain XML");
}

// ------------------------------------------------------------------
// 2. Single-Hop 301 Redirects (http->https & www->non-www)
// ------------------------------------------------------------------
echo "\n2. Single-Hop 301 Redirects (www & HTTP -> HTTPS non-www)...\n";
$r1 = seoRawFetch($prodBase, '/jobs?utm_keep=1', ['Host: www.careers.nexhire.test']);
seoAssert($r1['code'] === 301 && $r1['location'] === 'https://careers.nexhire.test/jobs?utm_keep=1', 'http://www.careers.nexhire.test/jobs?utm_keep=1 -> single-hop 301 to https://careers.nexhire.test/jobs?utm_keep=1', "code={$r1['code']} loc={$r1['location']}");

$r2 = seoRawFetch($prodBase, '/jobs?a=2', ['Host: www.careers.nexhire.test', 'X-Forwarded-Proto: https']);
seoAssert($r2['code'] === 301 && $r2['location'] === 'https://careers.nexhire.test/jobs?a=2', 'https://www.careers.nexhire.test/jobs?a=2 -> 301 to https://careers.nexhire.test/jobs?a=2', "code={$r2['code']} loc={$r2['location']}");

$r3 = seoRawFetch($prodBase, '/about', ['Host: careers.nexhire.test']);
seoAssert($r3['code'] === 301 && $r3['location'] === 'https://careers.nexhire.test/about', 'http://careers.nexhire.test/about -> 301 to https://careers.nexhire.test/about', "code={$r3['code']} loc={$r3['location']}");

$pubHt = (string)file_get_contents($rootDir . '/public/.htaccess');
$rootHt = (string)file_get_contents($rootDir . '/.htaccess');
$pubWwwPos = strpos($pubHt, 'RewriteCond %{HTTP_HOST} ^www\.(.+)$');
$pubHttpsPos = strpos($pubHt, 'RewriteCond %{HTTPS} off');
$rootWwwPos = strpos($rootHt, 'RewriteCond %{HTTP_HOST} ^www\.(.+)$');
$rootHttpsPos = strpos($rootHt, 'RewriteCond %{HTTPS} off');
seoAssert($pubWwwPos !== false && $pubHttpsPos !== false && $pubWwwPos < $pubHttpsPos, 'public/.htaccess places www->non-www 301 before HTTPS check for single-hop redirect');
seoAssert($rootWwwPos !== false && $rootHttpsPos !== false && $rootWwwPos < $rootHttpsPos, 'Root .htaccess includes single-hop www->non-www 301 before HTTPS check');

// ------------------------------------------------------------------
// 3. Unique Title, Meta Desc, H1=1, Canonical, OG/Twitter, Alt, Internal Links & JSON-LD
// ------------------------------------------------------------------
echo "\n3. Public Pages Tags, H1, Canonical, JSON-LD & Internal Links...\n";
$publicRoutes = array_values(array_filter([
    '/', '/jobs', "/jobs/{$jobSlug}", '/companies', "/companies/{$compSlug}",
    '/blogs', $blogSlug ? "/blogs/{$blogSlug}" : null,
    '/how-it-works', '/pricing', '/about', '/contact', '/privacy-policy', '/cookie-policy', '/terms-of-service', '/faqs',
    '/govt-jobs', '/internships', '/interview-questions', '/communities', $commSlug ? "/communities/{$commSlug}" : null,
    '/salary-insights', '/tools', '/tools/pdf-compress', '/tools/image-compress', '/tools/typing-test', '/tools/age-calculator',
    '/tools/resume-checker', '/tools/linkedin-optimizer', '/tools/mock-interview',
]));

$seenTitles = [];
$seenDescs = [];
$crawlLinks = [];
$foundJobPosting = false;

foreach ($publicRoutes as $rt) {
    $res = seoRawFetch($prodBase, $rt, $prodHeaders);
    seoAssert($res['code'] === 200, "Public route {$rt} returns HTTP 200", "HTTP {$res['code']}");

    $doc = new DOMDocument();
    @$doc->loadHTML('<?xml encoding="utf-8" ?>' . $res['body']);
    $xp = new DOMXPath($doc);

    $title = trim((string)($xp->query('//title')->item(0)?->textContent ?? ''));
    $desc = '';
    foreach ($xp->query('//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="description"]') as $m) {
        $desc = trim($m->getAttribute('content'));
    }
    $canonical = '';
    foreach ($xp->query('//link[translate(@rel,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="canonical"]') as $l) {
        $canonical = trim($l->getAttribute('href'));
    }
    $h1Count = $xp->query('//h1')->length;
    $ogCount = $xp->query('//meta[starts-with(@property,"og:")]')->length;
    $twCount = $xp->query('//meta[starts-with(@name,"twitter:")]')->length;

    seoAssert($title !== '', "{$rt} has non-empty <title>");
    seoAssert($desc !== '', "{$rt} has non-empty meta description");
    seoAssert($h1Count === 1, "{$rt} has exactly 1 <h1> (got {$h1Count})");
    seoAssert(str_starts_with($canonical, 'https://careers.nexhire.test'), "{$rt} canonical matches live APP_URL ({$canonical})");
    seoAssert($ogCount >= 6 && $twCount >= 4, "{$rt} emits full Open Graph & Twitter tags (og={$ogCount}, tw={$twCount})");

    $seenTitles[$title][] = $rt;
    $seenDescs[$desc][] = $rt;

    $missingAlt = 0;
    foreach ($xp->query('//img') as $img) {
        if (!$img->hasAttribute('alt')) $missingAlt++;
    }
    seoAssert($missingAlt === 0, "{$rt} has 0 images missing alt attribute");

    foreach ($xp->query('//script[@type="application/ld+json"]') as $sc) {
        $decoded = json_decode(trim($sc->textContent), true);
        seoAssert(is_array($decoded), "Valid JSON-LD block on {$rt}");
        if (is_array($decoded) && ($decoded['@type'] ?? '') === 'BreadcrumbList') {
            $enc = json_encode($decoded);
            seoAssert(!str_contains((string)$enc, '&amp;'), "BreadcrumbList on {$rt} has no HTML-escaped entities");
        }
        if ($rt === "/jobs/{$jobSlug}" && is_array($decoded) && ($decoded['@type'] ?? '') === 'JobPosting') {
            $foundJobPosting = true;
            foreach (['@context', '@type', 'title', 'description', 'datePosted', 'validThrough', 'employmentType', 'hiringOrganization', 'jobLocation'] as $rk) {
                seoAssert(!empty($decoded[$rk]), "JobPosting JSON-LD includes required '{$rk}'");
            }
            seoAssert(strtotime((string)$decoded['datePosted']) !== false && strtotime((string)$decoded['validThrough']) !== false, 'JobPosting datePosted & validThrough are valid ISO-8601 timestamps');
            seoAssert(!empty($decoded['hiringOrganization']['name']) && !empty($decoded['jobLocation']['address']['addressCountry']), 'JobPosting hiringOrganization & jobLocation PostalAddress valid');
        }
    }

    if (in_array($rt, ['/', '/jobs', '/tools'], true)) {
        foreach ($xp->query('//a[@href]') as $a) {
            $href = trim($a->getAttribute('href'));
            if ($href === '' || str_starts_with($href, '#') || str_starts_with($href, 'mailto:') || str_starts_with($href, 'tel:') || str_starts_with($href, 'javascript:')) continue;
            $pu = parse_url($href);
            $h = $pu['host'] ?? '';
            if ($h !== '' && !in_array($h, ['careers.nexhire.test', '127.0.0.1', 'localhost'], true)) continue;
            $p = ($pu['path'] ?? '/') . (!empty($pu['query']) ? '?' . $pu['query'] : '');
            if (str_starts_with($p, '/')) $crawlLinks[$p] = true;
        }
    }
}
seoAssert($foundJobPosting, "Single active job /jobs/{$jobSlug} renders JobPosting JSON-LD");
seoAssert(max(array_map('count', $seenTitles)) === 1, 'All public indexable routes have unique <title> tags');
seoAssert(max(array_map('count', $seenDescs)) === 1, 'All public indexable routes have unique meta descriptions');

$brokenInternal = [];
foreach (array_keys($crawlLinks) as $lk) {
    $lr = seoRawFetch($prodBase, $lk, $prodHeaders);
    if ($lr['code'] >= 400) $brokenInternal[] = "{$lk} -> HTTP {$lr['code']}";
}
seoAssert($brokenInternal === [], 'Internal links crawled from /, /jobs, /tools return < 400 (' . count($crawlLinks) . ' links)', implode('; ', $brokenInternal));

// ------------------------------------------------------------------
// 4. Filter Canonical Deduplication & noindex Enforcement
// ------------------------------------------------------------------
echo "\n4. Filter Canonicals, /jobs/search & Noindex on Private/404 Routes...\n";
foreach ([
    '/jobs/search' => 'https://careers.nexhire.test/jobs',
    '/jobs?q=php' => 'https://careers.nexhire.test/jobs',
    '/jobs?category=it&work_type=remote' => 'https://careers.nexhire.test/jobs',
    '/jobs?state_id=1' => 'https://careers.nexhire.test/jobs',
    '/jobs?category=it&page=2' => 'https://careers.nexhire.test/jobs',
    '/companies?industry=IT' => 'https://careers.nexhire.test/companies',
    '/blogs?category=career' => 'https://careers.nexhire.test/blogs',
] as $fPath => $expCanonical) {
    $fr = seoRawFetch($prodBase, $fPath, $prodHeaders);
    preg_match('/<meta[^>]+name="robots"[^>]+content="([^"]+)"/i', $fr['body'], $rm);
    preg_match('/<link[^>]+rel="canonical"[^>]+href="([^"]+)"/i', $fr['body'], $cm);
    $metaRobots = $rm[1] ?? '';
    $canHref = $cm[1] ?? '';
    seoAssert($fr['code'] === 200 && str_contains($metaRobots, 'noindex') && str_contains($fr['xRobots'], 'noindex') && $canHref === $expCanonical, "Filtered {$fPath} enforces noindex,follow + base canonical {$expCanonical}", "robots=[{$metaRobots}] xRobots=[{$fr['xRobots']}] can=[{$canHref}]");
}
$pg2 = seoRawFetch($prodBase, '/jobs?page=2', $prodHeaders);
preg_match('/<meta[^>]+name="robots"[^>]+content="([^"]+)"/i', $pg2['body'], $pm2);
preg_match('/<link[^>]+rel="canonical"[^>]+href="([^"]+)"/i', $pg2['body'], $cm2);
seoAssert(str_contains($pm2[1] ?? '', 'index') && ($cm2[1] ?? '') === 'https://careers.nexhire.test/jobs?page=2', 'Unfiltered pagination /jobs?page=2 stays indexable with self canonical');

foreach (['/nonexistent-stage10-404', '/jobs/missing-stage10-job', '/companies/missing-stage10-comp', '/blogs/missing-stage10-blog', '/page/missing-stage10-page'] as $mPath) {
    $mr = seoRawFetch($prodBase, $mPath, $prodHeaders);
    preg_match('/<meta[^>]+name="robots"[^>]+content="([^"]+)"/i', $mr['body'], $mrm);
    seoAssert($mr['code'] === 404 && str_contains($mrm[1] ?? '', 'noindex') && str_contains($mr['xRobots'], 'noindex'), "Missing entity {$mPath} returns real HTTP 404 + noindex");
}

foreach (['/login', '/register', '/admin-login'] as $authRt) {
    $ar = seoRawFetch($prodBase, $authRt, $prodHeaders);
    seoAssert($ar['code'] === 200 && str_contains($ar['body'], 'noindex, nofollow') && str_contains($ar['xRobots'], 'noindex'), "Auth route {$authRt} emits noindex meta + X-Robots-Tag");
}

// ------------------------------------------------------------------
// 5. Dashboards noindex & Admin Google/Bing Verification + Analytics
// ------------------------------------------------------------------
echo "\n5. Dashboards Noindex, Placeholder Suppression & Admin SEO Settings E2E...\n";
$homeClean = seoRawFetch($prodBase, '/', $prodHeaders);
seoAssert(!str_contains($homeClean['body'], 'G-XXXXXXXXXX'), 'Seeded G-XXXXXXXXXX placeholder is suppressed from rendered HTML');

$seekerJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($localUrl, 'audit_seeker@example.test');
$seekerDash = seoRawFetch($localUrl, '/seeker/dashboard', [], $seekerJar);
seoAssert($seekerDash['code'] === 200 && str_contains($seekerDash['body'], 'noindex, nofollow') && str_contains($seekerDash['xRobots'], 'noindex'), 'Seeker dashboard emits noindex meta + X-Robots-Tag');

$recJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($localUrl, 'audit_rec_approved@example.test');
$recDash = seoRawFetch($localUrl, '/recruiter/dashboard', [], $recJar);
seoAssert($recDash['code'] === 200 && str_contains($recDash['body'], 'noindex, nofollow') && str_contains($recDash['xRobots'], 'noindex'), 'Recruiter dashboard emits noindex meta + X-Robots-Tag');

$adminJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($localUrl, 'audit_admin@example.test', 'TestPass#2026!', '/admin-login');
$admDash = seoRawFetch($localUrl, '/admin/dashboard', [], $adminJar);
seoAssert($admDash['code'] === 200 && str_contains($admDash['body'], 'noindex, nofollow') && str_contains($admDash['xRobots'], 'noindex'), 'Admin dashboard emits noindex meta + X-Robots-Tag');
seoAssert(!str_contains($admDash['body'], 'googletagmanager.com') && !str_contains($admDash['body'], 'window.nexhireGaId'), 'Admin dashboard omits public analytics tracking scripts');

// Admin saves Google Verification, Bing Verification, GA4 ID, and Clarity ID via live HTTP controller
$intGet = seoRawFetch($localUrl, '/admin/seo/integrations', [], $adminJar);
preg_match('/<meta\s+name="csrf-token"\s+content="([^"]+)"/i', $intGet['body'], $csrfM);
$csrf = $csrfM[1] ?? '';
seoAssert($csrf !== '', 'Fetched admin CSRF token on /admin/seo/integrations');

$postAdminSetting = static function (string $provider, string $tag) use ($localUrl, $adminJar, $csrf): array {
    return seoRawFetch($localUrl, '/admin/seo/integrations/save', [], $adminJar, [
        '_csrf_token' => $csrf,
        'provider' => $provider,
        'verification_tag' => $tag,
        'api_key' => '',
        'site_url' => 'https://careers.nexhire.test',
    ]);
};

$pGsc = $postAdminSetting('google_search_console', 'gsc_stage10_token_abc');
$pBing = $postAdminSetting('bing_webmaster', 'BINGSTAGE10TOKEN999');
$pGa = $postAdminSetting('google_analytics', 'G-STG10REAL99');
$pClar = $postAdminSetting('microsoft_clarity', 'clrstage10x');
seoAssert($pGsc['code'] === 302 && $pBing['code'] === 302 && $pGa['code'] === 302 && $pClar['code'] === 302, 'Admin SEO integration posts saved successfully via HTTP');

$homeAfter = seoRawFetch($prodBase, '/', array_merge($prodHeaders, ['Cookie: cookie_consent_accepted=all']));
seoAssert(str_contains($homeAfter['body'], '<meta name="google-site-verification" content="gsc_stage10_token_abc">'), 'Public page renders Admin-saved google-site-verification meta tag');
seoAssert(str_contains($homeAfter['body'], '<meta name="msvalidate.01" content="BINGSTAGE10TOKEN999">'), 'Public page renders Admin-saved Bing msvalidate.01 meta tag');
seoAssert(str_contains($homeAfter['body'], 'googletagmanager.com/gtag/js?id=G-STG10REAL99') && str_contains($homeAfter['body'], "window.nexhireGaId = 'G-STG10REAL99'"), 'Public page renders Admin-saved GA4 tracking tag');
seoAssert(str_contains($homeAfter['body'], 'https://www.clarity.ms/tag/') && str_contains($homeAfter['body'], '"clrstage10x"') && str_contains($homeAfter['body'], "window.nexhireClarityId = 'clrstage10x'"), 'Public page renders Admin-saved Microsoft Clarity tracking tag');

$bingXml = seoRawFetch($prodBase, '/BingSiteAuth.xml', $prodHeaders);
seoAssert($bingXml['code'] === 200 && str_contains($bingXml['body'], '<user>BINGSTAGE10TOKEN999</user>') && str_contains($bingXml['xRobots'], 'noindex'), '/BingSiteAuth.xml serves configured Bing verification XML with X-Robots-Tag: noindex');

$googleFile = seoRawFetch($prodBase, '/google0123456789abcdef.html', $prodHeaders);
seoAssert($googleFile['code'] === 200 && str_contains($googleFile['body'], 'google-site-verification: google0123456789abcdef.html') && str_contains($googleFile['xRobots'], 'noindex'), '/google{hash}.html verification file serves valid token with noindex');

echo "\n====================================================================\n";
echo " STAGE 10 SEO SUITE COMPLETE: {$passed} Passed, {$failed} Failed\n";
echo "====================================================================\n";
exit($failed > 0 ? 1 : 0);
