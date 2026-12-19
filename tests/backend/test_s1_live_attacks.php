<?php
/**
 * NexHire - Prompt S1 Live HTTP & Attack Verification Suite (Items 2, 3, 7, 9, 10 live HTTP)
 *
 * Launches an ephemeral built-in HTTP server on 127.0.0.1:8089 backed strictly
 * by `nexhire_testing` and empirically probes:
 *  - Item 2 (live): Admin without 2FA forced to /login/2fa/setup; /admin/dashboard blocked before setup
 *  - Item 3 (live): Content-Security-Policy header enforced (no unsafe-eval, no unpkg, no Report-Only)
 *  - Item 7 (live): Ad click image-pixel block (403), missing CSRF + evil Origin (403), bot filter, duplicate suppress
 *  - Item 9 (live & service): SQLi, Reflected & Stored XSS, Schema JSON-LD escaping, RBAC bypass, IDOR
 *            (Seeker-vs-Seeker, Recruiter-vs-Recruiter), Open Redirects, SSRF (WebPush save & deliver,
 *            SecurityAlertService webhook, JobIngestionService, SsrfProtector), Forged Payment Webhooks
 *            (Razorpay/Stripe/PhonePe), Brute Force (LoginAttempt + OTP), Malicious Upload Bypass
 *  - Item 10 (live): /.env, /database/schema.sql, /writable/logs/php_errors.log blocked (non-200)
 */

declare(strict_types=1);

if (!defined('NEXHIRE_TEST_MODE')) {
    define('NEXHIRE_TEST_MODE', true);
}
if (!defined('TESTING')) {
    define('TESTING', true);
}
if (!defined('IN_UNIT_TEST')) {
    define('IN_UNIT_TEST', true);
}
if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', true);
}

$rootDir = dirname(__DIR__, 2);
require_once $rootDir . '/tests/Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();
require_once $rootDir . '/app/Config/constants.php';
require_once $rootDir . '/app/Config/database.php';
require_once $rootDir . '/app/Core/helpers.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();
require_once $rootDir . '/app/Core/Session.php';
require_once $rootDir . '/app/Core/Cache.php';
require_once $rootDir . '/app/Core/RateLimiter.php';
require_once $rootDir . '/app/Core/SchemaService.php';
require_once $rootDir . '/app/Core/SsrfProtector.php';
require_once $rootDir . '/app/Core/Controller.php';
require_once $rootDir . '/app/Models/LoginAttempt.php';
require_once $rootDir . '/app/Models/OTP.php';
require_once $rootDir . '/app/Services/WebPushService.php';
require_once $rootDir . '/app/Services/SecurityAlertService.php';
require_once $rootDir . '/app/Services/JobIngestionService.php';
require_once $rootDir . '/app/Services/FileManager.php';
require_once $rootDir . '/vendor/autoload.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$db = getDB();
$activeDb = (string)$db->query('SELECT DATABASE()')->fetchColumn();
if ($activeDb === '' || !str_starts_with($activeDb, 'nexhire_')) {
    fwrite(STDERR, "[FATAL] Safety abort: expected isolated nexhire_* database, got '{$activeDb}'.\n");
    exit(1);
}

$passed = 0;
$failed = 0;
$sectionCounts = [];

function liveAssert(string $section, string $label, bool $cond, string $detail = ''): void {
    global $passed, $failed, $sectionCounts;
    if (!isset($sectionCounts[$section])) {
        $sectionCounts[$section] = ['pass' => 0, 'fail' => 0];
    }
    if ($cond) {
        $passed++;
        $sectionCounts[$section]['pass']++;
        echo "  [PASS] [{$section}] {$label}\n";
    } else {
        $failed++;
        $sectionCounts[$section]['fail']++;
        echo "  [FAIL] [{$section}] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    }
}

$port = 8089;
$baseUrl = "http://127.0.0.1:{$port}";
$serverProc = null;
$serverLog = $rootDir . '/writable/logs/s1_http_server.log';
@unlink($serverLog);

$baseEnv = getenv();
$serverEnv = is_array($baseEnv) ? $baseEnv : [];
$serverEnv['APP_ENV'] = 'testing';
$serverEnv['APP_DEBUG'] = 'false';
$serverEnv['DB_HOST'] = (string)env('DB_HOST', '127.0.0.1');
$serverEnv['DB_PORT'] = (string)env('DB_PORT', '3306');
$serverEnv['DB_NAME'] = DB_NAME;
$serverEnv['DB_DATABASE'] = DB_NAME;
$serverEnv['DB_TEST_NAME'] = DB_NAME;
$serverEnv['DB_USER'] = (string)env('DB_USER', 'root');
$serverEnv['DB_PASS'] = (string)env('DB_PASS', '');

$serverDesc = [0 => ['pipe', 'r'], 1 => ['file', $serverLog, 'a'], 2 => ['file', $serverLog, 'a']];
$serverCmd = 'php -S 127.0.0.1:' . $port . ' -t public public/index.php';
$serverProc = proc_open($serverCmd, $serverDesc, $serverPipes, $rootDir, $serverEnv);

$serverUp = false;
for ($i = 0; $i < 30; $i++) {
    usleep(150000);
    $fp = @fsockopen('127.0.0.1', $port, $e, $s, 0.5);
    if ($fp) {
        fclose($fp);
        $serverUp = true;
        break;
    }
}

$createdUserIds = [];
$createdJobIds = [];
$createdAdIds = [];
$createdAppIds = [];
$createdCompanyIds = [];
$createdUploadedFiles = [];
$cookieJars = [];

register_shutdown_function(static function () use (
    $db, &$createdUserIds, &$createdJobIds, &$createdAdIds,
    &$createdAppIds, &$createdCompanyIds, &$createdUploadedFiles, &$cookieJars, &$serverProc
): void {
    foreach ($createdUploadedFiles as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
    foreach ($cookieJars as $jar) {
        if (is_file($jar)) {
            @unlink($jar);
        }
    }
    $cleanupSql = [];
    if (!empty($createdAppIds)) {
        $in = implode(',', array_map('intval', $createdAppIds));
        $cleanupSql[] = "DELETE FROM job_applications WHERE id IN ({$in})";
    }
    if (!empty($createdAdIds)) {
        $in = implode(',', array_map('intval', $createdAdIds));
        $cleanupSql[] = "DELETE FROM ads WHERE id IN ({$in})";
    }
    if (!empty($createdJobIds)) {
        $in = implode(',', array_map('intval', $createdJobIds));
        $cleanupSql[] = "DELETE FROM job_applications WHERE job_id IN ({$in})";
        $cleanupSql[] = "DELETE FROM jobs WHERE id IN ({$in})";
    }
    if (!empty($createdUserIds)) {
        $in = implode(',', array_map('intval', $createdUserIds));
        $cleanupSql[] = "DELETE FROM recruiter_profiles WHERE user_id IN ({$in})";
        $cleanupSql[] = "DELETE FROM jobseeker_profiles WHERE user_id IN ({$in})";
        $cleanupSql[] = "DELETE FROM activity_log WHERE user_id IN ({$in})";
        $cleanupSql[] = "DELETE FROM users WHERE id IN ({$in})";
    }
    if (!empty($createdCompanyIds)) {
        $in = implode(',', array_map('intval', $createdCompanyIds));
        $cleanupSql[] = "DELETE FROM companies WHERE id IN ({$in})";
    }
    foreach ($cleanupSql as $sql) {
        try {
            $db->exec($sql);
        } catch (Throwable $e) {
        }
    }

    if ($serverProc) {
        $status = proc_get_status($serverProc);
        if (!empty($status['pid'])) {
            if (stripos(PHP_OS, 'WIN') === 0) {
                shell_exec("taskkill /F /T /PID {$status['pid']} 2>&1");
            } else {
                posix_kill($status['pid'], SIGKILL);
            }
        }
        proc_close($serverProc);
    }
});

function liveReq(string $path, string $method = 'GET', array|string $data = [], array $headers = [], ?string $cookieJar = null): array {
    global $baseUrl;
    $ch = curl_init($baseUrl . $path);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER     => $headers,
    ];
    if ($cookieJar !== null) {
        $opts[CURLOPT_COOKIEJAR] = $cookieJar;
        $opts[CURLOPT_COOKIEFILE] = $cookieJar;
    }
    if (strtoupper($method) !== 'GET') {
        $opts[CURLOPT_CUSTOMREQUEST] = strtoupper($method);
        $opts[CURLOPT_POSTFIELDS] = is_array($data) ? http_build_query($data) : $data;
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $errno = curl_errno($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);

    if ($raw === false || $errno !== 0) {
        return ['status' => 0, 'headers' => [], 'body' => ''];
    }
    $hSize = (int)($info['header_size'] ?? 0);
    $rawHeaders = substr($raw, 0, $hSize);
    $body = substr($raw, $hSize);

    $parsedHeaders = [];
    foreach (preg_split("/\r\n|\n|\r/", trim($rawHeaders)) as $line) {
        if (str_contains($line, ':')) {
            [$k, $v] = explode(':', $line, 2);
            $parsedHeaders[strtolower(trim($k))][] = trim($v);
        }
    }
    return ['status' => (int)($info['http_code'] ?? 0), 'headers' => $parsedHeaders, 'body' => $body];
}

function extractHiddenInputs(string $html): array {
    $out = [];
    if (preg_match_all('/<input\b[^>]*type=["\']hidden["\'][^>]*>/i', $html, $tags)) {
        foreach ($tags[0] as $tag) {
            if (preg_match('/name=["\']([^"\']+)["\']/i', $tag, $mn) && preg_match('/value=["\']([^"\']*)["\']/i', $tag, $mv)) {
                $out[$mn[1]] = htmlspecialchars_decode($mv[1], ENT_QUOTES);
            }
        }
    }
    return $out;
}

function loginSessionCookie(string $email, string $password): string {
    global $baseUrl, $cookieJars;
    $jar = tempnam(sys_get_temp_dir(), 'nhl_');
    $cookieJars[] = $jar;
    $get = liveReq('/login', 'GET', [], [], $jar);
    $fields = extractHiddenInputs($get['body']);
    usleep(2200000);
    $fields['identifier'] = $email;
    $fields['password'] = $password;
    $fields['website_hp'] = '';
    liveReq('/login', 'POST', $fields, ['Origin: ' . $baseUrl], $jar);
    return $jar;
}

echo "=== NexHire S1 Live HTTP & Attack Verification Suite ===\n";
liveAssert('BOOT', 'Ephemeral HTTP test server started on 127.0.0.1:' . $port, $serverUp);

// =========================================================================
// ITEM 2 & 3 LIVE: Admin Mandatory 2FA Login Gate & Strict Live CSP Header
// =========================================================================
echo "\n--- Item 2 & 3 Live HTTP Checks ---\n";
$liveHome = liveReq('/', 'GET');
$liveCsp = $liveHome['headers']['content-security-policy'][0] ?? '';
$liveReportOnly = $liveHome['headers']['content-security-policy-report-only'][0] ?? '';
liveAssert('S1-03', 'Live HTTP Content-Security-Policy enforced without unsafe-eval, unpkg, or Report-Only', $liveCsp !== '' && !str_contains($liveCsp, 'unsafe-eval') && !str_contains($liveCsp, 'unpkg.com') && $liveReportOnly === '', $liveCsp);

$suffix = bin2hex(random_bytes(4));
$adminPass = 'AdM1n!Live_' . $suffix;
$adminHash = password_hash($adminPass, PASSWORD_DEFAULT);
$adminEmail = "s1_live_admin_{$suffix}@example.test";
$db->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified, two_factor_enabled) VALUES (?, ?, ?, 'admin', 'active', 1, 0)")->execute(['S1 Live Admin', $adminEmail, $adminHash]);
$adminId = (int)$db->lastInsertId();
$createdUserIds[] = $adminId;

$adminLoginPath = trim((string)getSetting('admin_login_slug', 'admin/login'), '/');
$adminJar = tempnam(sys_get_temp_dir(), 'nhadm_');
$cookieJars[] = $adminJar;
$getAdminLogin = liveReq('/' . $adminLoginPath, 'GET', [], [], $adminJar);
if ($getAdminLogin['status'] === 404) {
    $adminLoginPath = 'admin-login';
    $getAdminLogin = liveReq('/' . $adminLoginPath, 'GET', [], [], $adminJar);
}
$adminFields = extractHiddenInputs($getAdminLogin['body']);
$adminCsrf = (string)($adminFields['_csrf_token'] ?? '');
liveAssert('S1-02', 'Admin login page responds 200 with CSRF token & signed bot-trap fields', $getAdminLogin['status'] === 200 && $adminCsrf !== '' && !empty($adminFields['_form_sig']), "status={$getAdminLogin['status']} path=/{$adminLoginPath}");

usleep(2200000);
$adminFields['identifier'] = $adminEmail;
$adminFields['password'] = $adminPass;
$adminFields['website_hp'] = '';
$postAdmin = liveReq('/' . $adminLoginPath, 'POST', $adminFields, ['Origin: ' . $baseUrl], $adminJar);
$adminLoc = $postAdmin['headers']['location'][0] ?? '';
liveAssert('S1-02', 'Admin without 2FA forced to /login/2fa/setup', $postAdmin['status'] === 302 && str_contains($adminLoc, '/login/2fa/setup'), "status={$postAdmin['status']} loc={$adminLoc}");

$bypassAdminDash = liveReq('/admin/dashboard', 'GET', [], [], $adminJar);
liveAssert('S1-02', '/admin/dashboard blocked before mandatory 2FA setup completes', $bypassAdminDash['status'] === 302 || $bypassAdminDash['status'] === 403, "status={$bypassAdminDash['status']}");

// =========================================================================
// ITEM 7: Ad Routes CSRF, Origin, Sec-Fetch-Dest, Bot & Dedup Protection
// =========================================================================
echo "\n--- Item 7: Ad Routes Live Anti-Abuse & CSRF/Origin ---\n";
$db->prepare("INSERT INTO ads (title, placement, link_url, is_active) VALUES (?, 'homepage', ?, 1)")->execute(['S1 Test Ad ' . $suffix, 'https://example.com/ad-' . $suffix]);
$adId = (int)$db->lastInsertId();
$createdAdIds[] = $adId;

$imgPixelClick = liveReq("/ads/click/{$adId}", 'GET', [], ['Sec-Fetch-Dest: image']);
liveAssert('S1-07', 'GET /ads/click/{id} with Sec-Fetch-Dest: image returns 403', $imgPixelClick['status'] === 403, "status={$imgPixelClick['status']}");

$badOriginClick = liveReq("/api/ads/click/{$adId}", 'POST', [], ['Origin: https://evil.test']);
liveAssert('S1-07', 'POST /api/ads/click/{id} without CSRF / bad Origin rejected (403)', $badOriginClick['status'] === 403, "status={$badOriginClick['status']}");

$badOriginImp = liveReq("/api/ads/impression/{$adId}", 'POST', [], ['Origin: https://evil.test']);
liveAssert('S1-07', 'POST /api/ads/impression/{id} without CSRF / bad Origin rejected (403)', $badOriginImp['status'] === 403, "status={$badOriginImp['status']}");

$adJar = tempnam(sys_get_temp_dir(), 'nhad_');
$cookieJars[] = $adJar;
$sessionBootstrap = liveReq('/login', 'GET', [], [], $adJar);
$adHidden = extractHiddenInputs($sessionBootstrap['body']);
$adCsrf = (string)($adHidden['_csrf_token'] ?? '');

if ($adCsrf !== '') {
    $botImp = liveReq("/api/ads/impression/{$adId}", 'POST', ['_csrf_token' => $adCsrf], [
        'User-Agent: Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
        'Origin: ' . $baseUrl,
        'X-CSRF-Token: ' . $adCsrf,
    ], $adJar);
    liveAssert('S1-07', 'Googlebot User-Agent impression filtered cleanly (success=false)', str_contains($botImp['body'], '"success":false') && str_contains($botImp['body'], 'Automated agent detected'), $botImp['body']);

    $humanHeaders = ['User-Agent: Mozilla/5.0 S1-Browser/1.0', 'Origin: ' . $baseUrl, 'X-CSRF-Token: ' . $adCsrf];
    $imp1 = liveReq("/api/ads/impression/{$adId}", 'POST', ['_csrf_token' => $adCsrf], $humanHeaders, $adJar);
    $imp2 = liveReq("/api/ads/impression/{$adId}", 'POST', ['_csrf_token' => $adCsrf], $humanHeaders, $adJar);
    $dImp1 = json_decode($imp1['body'], true);
    $dImp2 = json_decode($imp2['body'], true);
    $impCountDb = (int)$db->query("SELECT impressions_count FROM ads WHERE id = {$adId}")->fetchColumn();
    liveAssert('S1-07', 'Duplicate rapid human ad impression suppressed (1 counted)', ($dImp1['success'] ?? false) === true && ($dImp2['duplicate'] ?? false) === true && $impCountDb === 1, "imp1={$imp1['body']} imp2={$imp2['body']} count={$impCountDb}");
} else {
    liveAssert('S1-07', 'Extracted meta csrf-token from /jobs', false);
}

// =========================================================================
// ITEM 9: Live & Service Attack Probes
// =========================================================================
echo "\n--- Item 9: Attack Probes (SQLi, XSS, RBAC, IDOR, Redirect, SSRF, Webhooks, BF, Uploads) ---\n";

// 9a. SQLi
$sqliUrls = [
    '/jobs?q=' . urlencode("' OR '1'='1"),
    '/jobs?sort=' . urlencode('title;SELECT 1;--'),
    '/jobs/search?q=' . urlencode("test' UNION SELECT NULL,version(),NULL-- -"),
    '/api/jobs/search?category=' . urlencode("1' AND 1=1-- -"),
];
$sqliClean = true;
$sqliDetail = '';
foreach ($sqliUrls as $u) {
    $res = liveReq($u);
    if ($res['status'] >= 500 || preg_match('/SQLSTATE\[|PDOException|SQL syntax|Fatal error:/i', $res['body'])) {
        $sqliClean = false;
        $sqliDetail = "{$u} -> {$res['status']}";
        break;
    }
}
liveAssert('S1-09-SQLi', 'SQLi payloads across search/filter/sort/API leak zero SQL errors', $sqliClean, $sqliDetail);

// 9b. Reflected & Stored XSS + Schema JSON-LD escaping
$lt = chr(60);
$gt = chr(62);
$xssNeedle = "{$lt}script{$gt}window.__s1_xss=1{$lt}/script{$gt}";
$refXss = liveReq('/jobs?q=' . urlencode($xssNeedle));
liveAssert('S1-09-XSS', 'Reflected XSS escaped on /jobs?q=', !str_contains($refXss['body'], $xssNeedle));

$richAttack = "{$lt}p{$gt}Clean{$lt}/p{$gt}{$lt}script{$gt}x=1{$lt}/script{$gt}{$lt}svg onload=x=1{$gt}{$lt}a href=\"javascript:x=1\"{$gt}k{$lt}/a{$gt}{$lt}img src=x onerror=x=1{$gt}";
$cleanRichJob = JobIngestionService::sanitizeJobDescription($richAttack);
$cleanRichCms = sanitizeHtml($richAttack);
$cleanLdJson = SchemaService::renderHtml(['@type' => 'JobPosting', 'title' => "{$lt}/script{$gt}{$lt}script{$gt}x=1{$lt}/script{$gt}"]);
liveAssert('S1-09-XSS', 'Rich-text sanitizers strip script/svg/onerror/javascript: URIs', !preg_match('/' . preg_quote($lt, '/') . 'script|' . preg_quote($lt, '/') . 'svg|onerror|onload|javascript:/i', $cleanRichJob . ' ' . $cleanRichCms));
liveAssert('S1-09-XSS', 'SchemaService::renderHtml escapes script closing sequence', !str_contains($cleanLdJson, "{$lt}/script{$gt}{$lt}script{$gt}"));

// 9c. RBAC & IDOR
$pwPlain = 'S1Attack!Pass123';
$pwHash = password_hash($pwPlain, PASSWORD_DEFAULT);
$db->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified) VALUES (?, ?, ?, 'jobseeker', 'active', 1)")->execute(['Seeker A', "s1_seekA_{$suffix}@example.test", $pwHash]);
$seekerA = (int)$db->lastInsertId();
$createdUserIds[] = $seekerA;

$db->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified) VALUES (?, ?, ?, 'jobseeker', 'active', 1)")->execute(['Seeker B', "s1_seekB_{$suffix}@example.test", $pwHash]);
$seekerB = (int)$db->lastInsertId();
$createdUserIds[] = $seekerB;

$db->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified) VALUES (?, ?, ?, 'recruiter', 'active', 1)")->execute(['Recruiter A', "s1_recA_{$suffix}@example.test", $pwHash]);
$recA = (int)$db->lastInsertId();
$createdUserIds[] = $recA;

$db->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified) VALUES (?, ?, ?, 'recruiter', 'active', 1)")->execute(['Recruiter B', "s1_recB_{$suffix}@example.test", $pwHash]);
$recB = (int)$db->lastInsertId();
$createdUserIds[] = $recB;

$db->prepare("INSERT INTO companies (name, slug, is_verified, is_active, status) VALUES (?, ?, 1, 1, 'active')")->execute(['S1 Co A', 's1-co-a-' . $suffix]);
$coA = (int)$db->lastInsertId();
$createdCompanyIds[] = $coA;
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id) VALUES (?, ?)")->execute([$recA, $coA]);

$db->prepare("INSERT INTO companies (name, slug, is_verified, is_active, status) VALUES (?, ?, 1, 1, 'active')")->execute(['S1 Co B', 's1-co-b-' . $suffix]);
$coB = (int)$db->lastInsertId();
$createdCompanyIds[] = $coB;
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id) VALUES (?, ?)")->execute([$recB, $coB]);

$db->prepare("INSERT INTO jobs (recruiter_id, company_id, title, slug, description, location_text, status) VALUES (?, ?, ?, ?, '<p>Job Desc</p>', 'Remote', 'active')")->execute([$recA, $coA, 'S1 Protected Role', 's1-prot-role-' . $suffix]);
$jobA = (int)$db->lastInsertId();
$createdJobIds[] = $jobA;

$db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, status) VALUES (?, ?, 'applied')")->execute([$jobA, $seekerB]);
$appB = (int)$db->lastInsertId();
$createdAppIds[] = $appB;

$unauthAdmin = liveReq('/admin/users');
$unauthRec = liveReq('/recruiter/applicants');
$unauthSeek = liveReq('/seeker/applications');
liveAssert('S1-09-RBAC', 'Unauthenticated guests blocked from /admin/users, /recruiter/applicants, /seeker/applications', $unauthAdmin['status'] === 302 && $unauthRec['status'] === 302 && $unauthSeek['status'] === 302);

$seekerAJar = loginSessionCookie("s1_seekA_{$suffix}@example.test", $pwPlain);
$seekerDash = liveReq('/seeker/dashboard', 'GET', [], [], $seekerAJar);
liveAssert('S1-09-RBAC', 'Seeker A logged into /seeker/dashboard (200)', $seekerDash['status'] === 200, "status={$seekerDash['status']}");

$seekerHitAdmin = liveReq('/admin/users', 'GET', [], [], $seekerAJar);
$seekerHitRec = liveReq('/recruiter/applicants', 'GET', [], [], $seekerAJar);
liveAssert('S1-09-RBAC', 'Seeker role blocked from /admin/users and /recruiter/applicants', in_array($seekerHitAdmin['status'], [302, 403], true) && in_array($seekerHitRec['status'], [302, 403], true), "admin={$seekerHitAdmin['status']} rec={$seekerHitRec['status']}");

preg_match('/<meta\s+name="csrf-token"\s+content="([^"]+)"/i', $seekerDash['body'], $mSeekerCsrf);
$seekerCsrf = $mSeekerCsrf[1] ?? '';
$seekerIdorWithdraw = liveReq("/seeker/applications/withdraw/{$appB}", 'POST', ['_csrf_token' => $seekerCsrf], ['Origin: ' . $baseUrl], $seekerAJar);
$appStatusAfter = (string)$db->query("SELECT status FROM job_applications WHERE id = {$appB}")->fetchColumn();
liveAssert('S1-09-IDOR', 'Seeker A cannot withdraw Seeker B application via IDOR', $appStatusAfter === 'applied', "status={$appStatusAfter} http={$seekerIdorWithdraw['status']}");

$recBJar = loginSessionCookie("s1_recB_{$suffix}@example.test", $pwPlain);
$recBEditJobA = liveReq("/recruiter/jobs/edit/{$jobA}", 'GET', [], [], $recBJar);
$recBAppB = liveReq("/recruiter/applicants/details/{$appB}", 'GET', [], ['Accept: application/json'], $recBJar);
liveAssert('S1-09-IDOR', 'Recruiter B blocked from Recruiter A job edit & applicant details', $recBEditJobA['status'] !== 200 && in_array($recBAppB['status'], [403, 404, 302], true), "editJob={$recBEditJobA['status']} appDetails={$recBAppB['status']}");

// 9d. Open Redirects
$refererProbe = liveReq("/recruiter/jobs/edit/{$jobA}", 'GET', [], ['Referer: https://evil.test/phish'], $recBJar);
$locHeader = $refererProbe['headers']['location'][0] ?? '';
liveAssert('S1-09-Redirect', 'External Referer header does not trigger off-site Location redirect', !str_contains($locHeader, 'evil.test'), $locHeader);

// Test Controller::back() & live HTTP redirect sanitization behavior against CRLF, protocol-relative, and backslash open redirects
$redirProbe = new class extends Controller {
    public array $captured = [];
    public function __construct() {}
    protected function redirect(string $url): void {
        $this->captured[] = $url;
    }
    public function probeBack(string $ref): string {
        $orig = $_SERVER['HTTP_REFERER'] ?? null;
        $_SERVER['HTTP_REFERER'] = $ref;
        $this->captured = [];
        $this->back();
        if ($orig === null) unset($_SERVER['HTTP_REFERER']);
        else $_SERVER['HTTP_REFERER'] = $orig;
        return $this->captured[0] ?? '';
    }
};
$badRefs = ['//evil.test/phish', '/\\evil.test/phish', 'https://evil.test/p', "/jobs\r\nSet-Cookie: pwn=1"];
$redirBlockedAll = true;
$redirDetail = '';
foreach ($badRefs as $br) {
    $resUrl = $redirProbe->probeBack($br);
    if (str_contains($resUrl, 'evil.test') || str_contains($resUrl, 'Set-Cookie')) {
        $redirBlockedAll = false;
        $redirDetail = "leaked for {$br} -> {$resUrl}";
        break;
    }
}
$slashHttpProbe = liveReq("/recruiter/jobs/edit/{$jobA}", 'GET', [], ['Referer: //evil.test/phish'], $recBJar);
$bsHttpProbe    = liveReq("/recruiter/jobs/edit/{$jobA}", 'GET', [], ['Referer: /\\evil.test/phish'], $recBJar);
$slashLoc = $slashHttpProbe['headers']['location'][0] ?? '';
$bsLoc    = $bsHttpProbe['headers']['location'][0] ?? '';
liveAssert(
    'S1-09-Redirect',
    'Controller & live HTTP block protocol-relative, backslash, CRLF, and off-site open redirects',
    $redirBlockedAll && !str_contains($slashLoc, 'evil.test') && !str_contains($bsLoc, 'evil.test'),
    $redirDetail ?: "slashLoc={$slashLoc} bsLoc={$bsLoc}"
);

// 9e. SSRF
$ssrfUrls = [
    'http://127.0.0.1/admin',
    'http://localhost:3306/',
    'http://169.254.169.254/latest/meta-data/',
    'http://[::1]/server-status',
    'http://10.0.0.1/internal',
    'http://0.0.0.0/',
    'file:///C:/Windows/win.ini',
];
$ssrfBlockedAll = true;
$ssrfFailDetail = '';
foreach ($ssrfUrls as $badUrl) {
    if (SsrfProtector::isSafeUrl($badUrl)) {
        $ssrfBlockedAll = false;
        $ssrfFailDetail = "SsrfProtector allowed {$badUrl}";
        break;
    }
    $wpSave = WebPushService::saveSubscription($seekerA, ['endpoint' => $badUrl, 'keys' => ['p256dh' => 'a', 'auth' => 'b']]);
    if (($wpSave['success'] ?? false) === true) {
        $ssrfBlockedAll = false;
        $ssrfFailDetail = "WebPushService::saveSubscription allowed {$badUrl}";
        break;
    }
    $wpDeliver = WebPushService::deliverSingle(['endpoint' => $badUrl, 'p256dh_key' => 'a', 'auth_token' => 'b'], 'test', 'pub', 'priv');
    if (empty($wpDeliver['error']) || !str_contains(strtolower((string)$wpDeliver['error']), 'ssrf')) {
        $ssrfBlockedAll = false;
        $ssrfFailDetail = "WebPushService::deliverSingle missed SSRF on {$badUrl}";
        break;
    }
    if (JobIngestionService::fetchUrlSafely($badUrl) !== null) {
        $ssrfBlockedAll = false;
        $ssrfFailDetail = "JobIngestionService::fetchUrlSafely allowed {$badUrl}";
        break;
    }
}
liveAssert('S1-09-SSRF', 'SSRF targets blocked across SsrfProtector, WebPushService (save & deliver), JobIngestionService', $ssrfBlockedAll, $ssrfFailDetail);
$errDummy = null;
$tmpAlertLog = tempnam(sys_get_temp_dir(), 'nhal_');
$createdUploadedFiles[] = $tmpAlertLog;
$prevErrLog = ini_get('error_log');
$prevWebhookEnv = getenv('SECURITY_ALERT_WEBHOOK');
$origWebhookDb = $db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'security_alert_webhook' LIMIT 1")->fetchColumn();
$db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('security_alert_webhook', 'http://127.0.0.1:9/hook', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")->execute();
Cache::forget('site_settings_all');
if (function_exists('clearSettingsStaticCache')) clearSettingsStaticCache();
ini_set('error_log', $tmpAlertLog);
putenv('SECURITY_ALERT_WEBHOOK=http://127.0.0.1:9/hook');
$alertProbe = new class extends \App\Services\SecurityAlertService {
    public static function invokeWebhook(): void {
        self::dispatchWebhookAlert('brute_force', 10, 5, '198.51.100.1', 'test', []);
    }
};
$alertProbe::invokeWebhook();
ini_set('error_log', $prevErrLog !== false ? (string)$prevErrLog : '');
if ($prevWebhookEnv === false) putenv('SECURITY_ALERT_WEBHOOK'); else putenv('SECURITY_ALERT_WEBHOOK=' . $prevWebhookEnv);
if ($origWebhookDb === false) {
    $db->prepare("DELETE FROM site_settings WHERE setting_key = 'security_alert_webhook'")->execute();
} else {
    $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'security_alert_webhook'")->execute([(string)$origWebhookDb]);
}
Cache::forget('site_settings_all');
if (function_exists('clearSettingsStaticCache')) clearSettingsStaticCache();
$alertLogContent = (string)@file_get_contents($tmpAlertLog);
liveAssert('S1-09-SSRF', 'SecurityAlertService::dispatchWebhookAlert blocks loopback webhook via isSafeRemoteUrl at runtime', !isSafeRemoteUrl('http://127.0.0.1/hook', false, $errDummy) && str_contains($alertLogContent, 'Blocked unsafe alert webhook URL'));

// 9f. Forged Webhooks (seed non-placeholder test secrets temporarily so signature rejection runs instead of 500 unconfigured)
$whKeysToEnsure = [
    'razorpay_webhook_secret' => 's1_live_rzp_wh_secret_' . $suffix,
    'stripe_webhook_secret'   => 'whsec_s1_live_' . $suffix,
    'phonepe_salt_key'        => 's1_live_phonepe_salt_' . $suffix,
    'phonepe_salt_index'      => '1',
];
$origWhSettings = [];
$selWh = $db->prepare("SELECT setting_value FROM site_settings WHERE setting_key = ? LIMIT 1");
$insWh = $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES (?, ?, 'payments', 'text') ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
foreach ($whKeysToEnsure as $wk => $wv) {
    $selWh->execute([$wk]);
    $origWhSettings[$wk] = $selWh->fetchColumn();
    $stored = function_exists('encryptSettingSecret') && in_array($wk, ['razorpay_webhook_secret', 'stripe_webhook_secret', 'phonepe_salt_key'], true)
        ? encryptSettingSecret($wv)
        : $wv;
    $insWh->execute([$wk, $stored]);
}
Cache::forget('site_settings_all');
if (function_exists('clearSettingsStaticCache')) {
    clearSettingsStaticCache();
}

$forgedPay = '{"event":"payment.captured","payload":{"payment":{"entity":{"id":"pay_fake","order_id":"order_fake","amount":99900}}}}';
$whRazor = liveReq('/webhook/razorpay', 'POST', $forgedPay, ['Content-Type: application/json', 'X-Razorpay-Signature: forged_hmac_0000']);
$whStripe = liveReq('/webhook/stripe', 'POST', '{"id":"evt_fake","type":"checkout.session.completed"}', ['Content-Type: application/json', 'Stripe-Signature: t=1700000000,v1=forged']);
$whPhonePe = liveReq('/webhook/phonepe', 'POST', '{"response":"eyJmb3JnZWQiOnRydWV9"}', ['Content-Type: application/json', 'X-VERIFY: forged###1']);

foreach ($origWhSettings as $wk => $ov) {
    if ($ov === false) {
        $db->prepare("DELETE FROM site_settings WHERE setting_key = ?")->execute([$wk]);
    } else {
        $insWh->execute([$wk, (string)$ov]);
    }
}
Cache::forget('site_settings_all');
if (function_exists('clearSettingsStaticCache')) {
    clearSettingsStaticCache();
}

liveAssert(
    'S1-09-Webhook',
    'Forged Razorpay, Stripe, and PhonePe webhooks rejected (400/401/403)',
    in_array($whRazor['status'], [400, 401, 403], true) && in_array($whStripe['status'], [400, 401, 403], true) && in_array($whPhonePe['status'], [400, 401, 403], true),
    "rzp={$whRazor['status']} stripe={$whStripe['status']} phonepe={$whPhonePe['status']}"
);

// 9g. Brute Force Lockout & OTP Exhaustion
$loginAttempt = new LoginAttempt();
$bfEmail = "s1_bf_{$suffix}@example.test";
$bfIp = '198.51.100.200';
$loginAttempt->clearAttempts($bfEmail, $bfIp);
for ($i = 0; $i < 6; $i++) {
    $loginAttempt->recordAttempt($bfEmail, $bfIp);
}
liveAssert('S1-09-BruteForce', 'LoginAttempt locks out after repeated failures', $loginAttempt->isLocked($bfEmail, $bfIp) === true);
$loginAttempt->clearAttempts($bfEmail, $bfIp);

$otpModel = new OTP();
$otpEmail = "s1_otp_bf_{$suffix}@example.test";
$realOtp = $otpModel->generateOTP($otpEmail, 'login');
$wrongOtp = ($realOtp === '000000') ? '999999' : '000000';
$otpExhausted = false;
for ($i = 0; $i < 7; $i++) {
    if ($otpModel->verifyOTP($otpEmail, $wrongOtp, 'login')) {
        $otpExhausted = false;
        break;
    }
    if ($i >= 5) {
        $otpExhausted = !$otpModel->verifyOTP($otpEmail, $realOtp, 'login');
    }
}
liveAssert('S1-09-BruteForce', 'OTP verification burns after repeated wrong guesses', $otpExhausted === true);
$db->prepare("DELETE FROM otp_codes WHERE identifier = ?")->execute([$otpEmail]);

// 9h. File Upload Bypass Checks (plus standalone test_file_upload_type_and_storage_security.php)
$tmpDoubleExt = tempnam(sys_get_temp_dir(), 'nhup_');
file_put_contents($tmpDoubleExt, "\x89PNG\r\n\x1a\n" . str_repeat("\x00", 16));
$createdUploadedFiles[] = $tmpDoubleExt;
$resDouble = FileManager::upload(['name' => 'shell.php.png', 'tmp_name' => $tmpDoubleExt, 'size' => filesize($tmpDoubleExt), 'error' => UPLOAD_ERR_OK], 'avatars', ALLOWED_IMAGE_TYPES, 1024 * 1024);
liveAssert('S1-09-Upload', 'Double extension shell.php.png rejected', ($resDouble['success'] ?? true) === false, $resDouble['error'] ?? '');

$tmpSvg = tempnam(sys_get_temp_dir(), 'nhup_');
file_put_contents($tmpSvg, '<svg xmlns="http://www.w3.org/2000/svg"><text>xss</text></svg>');
$createdUploadedFiles[] = $tmpSvg;
$resSvg = FileManager::upload(['name' => 'vector.svg', 'tmp_name' => $tmpSvg, 'size' => filesize($tmpSvg), 'error' => UPLOAD_ERR_OK], 'avatars', ALLOWED_IMAGE_TYPES, 1024 * 1024);
liveAssert('S1-09-Upload', 'SVG image upload rejected by MIME allowlist', ($resSvg['success'] ?? true) === false, $resSvg['error'] ?? '');

$tmpMz = tempnam(sys_get_temp_dir(), 'nhup_');
file_put_contents($tmpMz, "MZ\x90\x00\x03\x00\x00\x00" . str_repeat("\x00", 16));
$createdUploadedFiles[] = $tmpMz;
$resMz = FileManager::upload(['name' => 'fake.png', 'tmp_name' => $tmpMz, 'size' => filesize($tmpMz), 'error' => UPLOAD_ERR_OK], 'avatars', ALLOWED_IMAGE_TYPES, 1024 * 1024);
liveAssert('S1-09-Upload', 'Disguised PE MZ binary named fake.png rejected', ($resMz['success'] ?? true) === false, $resMz['error'] ?? '');

// =========================================================================
// ITEM 10 LIVE HTTP: Sensitive Files Exposure Check
// =========================================================================
echo "\n--- Item 10: Sensitive Paths HTTP Exposure Check ---\n";
$envProbe = liveReq('/.env');
$sqlProbe = liveReq('/database/schema.sql');
$logProbe = liveReq('/writable/logs/php_errors.log');
liveAssert('S1-10', 'Live HTTP router denies /.env, /database/schema.sql, /writable/logs/php_errors.log (non-200)', $envProbe['status'] !== 200 && $sqlProbe['status'] !== 200 && $logProbe['status'] !== 200, "env={$envProbe['status']} sql={$sqlProbe['status']} log={$logProbe['status']}");

echo "\n========================================================================\n";
echo "Summary by Section:\n";
foreach ($sectionCounts as $sec => $cnt) {
    echo sprintf("  %-18s : %d passed, %d failed\n", $sec, $cnt['pass'], $cnt['fail']);
}
echo "TOTAL S1 LIVE: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
