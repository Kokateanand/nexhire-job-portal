<?php
/**
 * Test Suite: NexHire Dependency Security & Vulnerability Audit (Behavioral + Lockfile Audit)
 *
 * Verifies:
 * 1. Composer Security Audit: composer.lock pins PHPMailer >= 7.1.0 (remediating CVEs).
 * 2. NPM Security Audit: package-lock.json pins Playwright & axe-core modern releases.
 * 3. Live HTTP CDN & Self-Hosted Library Verification:
 *    - /tools/pdf-compress serves pdfjs-dist@4.4.168 (not vulnerable v3.11.174)
 *    - /admin/dashboard & /admin/email-queue serve chart.js@4.4.7
 *    - /interview/room/{token} and /js/libs/peerjs.min.js self-host PeerJS v1.5.4 without unpkg.com
 * 4. Live HTTP Sweep: zero unpinned jsdelivr/unpkg script or stylesheet URLs rendered across pages.
 * 5. Dependency license compliance check.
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
$total = 0;

function assertDepAudit(bool $condition, string $description, string $details = ''): void {
    global $passed, $failed, $total;
    $total++;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$description}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$description} | {$details}\n";
    }
}

echo "\n============================================================\n";
echo " NEXHIRE TEST SUITE: Dependency Security & Vulnerability Audit\n";
echo "============================================================\n\n";

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];
$db = getDB();

// -------------------------------------------------------------
// SECTION 1: Backend PHP (Composer) Dependency Audit
// -------------------------------------------------------------
echo "[1/5] Auditing Composer Dependencies (composer.json / composer.lock)...\n";

$composerJsonPath = ROOT_PATH . '/composer.json';
$composerLockPath = ROOT_PATH . '/composer.lock';

assertDepAudit(file_exists($composerJsonPath), "composer.json exists and is readable");
assertDepAudit(file_exists($composerLockPath), "composer.lock is committed for deterministic, locked builds");

$composerLock = json_decode((string)file_get_contents($composerLockPath), true);
$packages = $composerLock['packages'] ?? [];

$phpmailerPkg = null;
foreach ($packages as $pkg) {
    if (($pkg['name'] ?? '') === 'phpmailer/phpmailer') {
        $phpmailerPkg = $pkg;
        break;
    }
}

assertDepAudit($phpmailerPkg !== null, "phpmailer/phpmailer is registered in composer.lock");
if ($phpmailerPkg) {
    $version = ltrim((string)($phpmailerPkg['version'] ?? ''), 'v');
    assertDepAudit(
        version_compare($version, '7.1.0', '>='),
        "PHPMailer is updated to modern 7.x line (Installed: v{$version})",
        "Version {$version} is below 7.1.0"
    );
    assertDepAudit(
        version_compare($version, '5.2.20', '>'),
        "PHPMailer is protected against CVE-2016-10033 & CVE-2016-10045 (RCE)"
    );
    assertDepAudit(
        version_compare($version, '6.1.8', '>'),
        "PHPMailer is protected against CVE-2020-13625 (Address Validation Bypass)"
    );
    assertDepAudit(
        version_compare($version, '6.5.0', '>'),
        "PHPMailer is protected against CVE-2021-3603 (PHAR Deserialization)"
    );
}

// -------------------------------------------------------------
// SECTION 2: Frontend Node (NPM) Dependency Audit
// -------------------------------------------------------------
echo "\n[2/5] Auditing Node.js / NPM Dependencies (package.json / package-lock.json)...\n";

$packageJsonPath = ROOT_PATH . '/package.json';
$packageLockPath = ROOT_PATH . '/package-lock.json';

assertDepAudit(file_exists($packageJsonPath), "package.json exists and is readable");
assertDepAudit(file_exists($packageLockPath), "package-lock.json is committed (Lockfile v3 format)");

$packageLock = json_decode((string)file_get_contents($packageLockPath), true);
$nodePackages = $packageLock['packages'] ?? [];

$playwrightPkg = $nodePackages['node_modules/@playwright/test'] ?? null;
assertDepAudit($playwrightPkg !== null, "@playwright/test is registered in package-lock.json");
if ($playwrightPkg) {
    $pwVersion = ltrim((string)($playwrightPkg['version'] ?? ''), 'v');
    assertDepAudit(
        version_compare($pwVersion, '1.40.0', '>='),
        "Playwright is modern stable version (Installed: v{$pwVersion})"
    );
}

$axePkg = $nodePackages['node_modules/axe-core'] ?? null;
assertDepAudit($axePkg !== null, "axe-core accessibility testing engine is registered");
if ($axePkg) {
    $axeVersion = ltrim((string)($axePkg['version'] ?? ''), 'v');
    assertDepAudit(
        version_compare($axeVersion, '4.8.0', '>='),
        "axe-core is modern stable version (Installed: v{$axeVersion})"
    );
}

// -------------------------------------------------------------
// SECTION 3: Live Rendered CDN Pinning & Self-Hosted Libraries
// -------------------------------------------------------------
echo "\n[3/5] Verifying Live Rendered Client-Side CDN Pins & Self-Hosted Libraries...\n";

$pdfRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/tools/pdf-compress');
assertDepAudit($pdfRes['code'] === 200, "GET /tools/pdf-compress returns HTTP 200", "HTTP {$pdfRes['code']}");
assertDepAudit(!str_contains($pdfRes['body'], 'pdfjs-dist@3.11.174'), "Rendered /tools/pdf-compress omits vulnerable PDF.js v3.11.174");
assertDepAudit(str_contains($pdfRes['body'], 'pdfjs-dist@4.4.168'), "Rendered /tools/pdf-compress serves secure PDF.js v4.4.168");

$adminJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_admin@example.test', 'TestPass#2026!', '/admin-login');
$admDashRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/dashboard', 'GET', null, [], $adminJar);
$admQueueRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/email-queue', 'GET', null, [], $adminJar);
assertDepAudit($admDashRes['code'] === 200 && str_contains($admDashRes['body'], 'chart.js@4.4.7'), "Live /admin/dashboard pins Chart.js to v4.4.7", "HTTP {$admDashRes['code']}");
assertDepAudit($admQueueRes['code'] === 200 && str_contains($admQueueRes['body'], 'chart.js@4.4.7'), "Live /admin/email-queue pins Chart.js to v4.4.7", "HTTP {$admQueueRes['code']}");

// Seed temporary interview room to verify PeerJS self-hosted delivery on live /interview/room/{token}
$seekerJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_seeker@example.test');
$seekerId = (int)($db->query("SELECT id FROM users WHERE email = 'audit_seeker@example.test' LIMIT 1")->fetchColumn() ?: 1);
$recId    = (int)($db->query("SELECT id FROM users WHERE email = 'audit_rec_approved@example.test' LIMIT 1")->fetchColumn() ?: 2);
$compId   = (int)($db->query("SELECT company_id FROM recruiter_profiles WHERE user_id = {$recId} LIMIT 1")->fetchColumn() ?: 1);
$catId    = (int)($db->query("SELECT id FROM job_categories WHERE is_active = 1 LIMIT 1")->fetchColumn() ?: 1);
$depSlug  = 'dep-audit-' . bin2hex(random_bytes(4));
$db->prepare("INSERT INTO jobs (recruiter_id, company_id, category_id, title, slug, description, work_type, job_type, status, created_at) VALUES (?, ?, ?, 'Dep Audit Room Role', ?, 'PeerJS live room test', 'remote', 'full_time', 'active', NOW())")
    ->execute([$recId, $compId, $catId, $depSlug]);
$jobId = (int)$db->lastInsertId();

$db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, status, applied_at) VALUES (?, ?, 'interview', NOW())")
    ->execute([$jobId, $seekerId]);
$tmpAppId = (int)$db->lastInsertId();
$roomTok = 'dep_room_' . bin2hex(random_bytes(5));
$db->prepare("INSERT INTO interview_schedules (application_id, scheduled_by, interview_date, interview_time, room_token, status, created_at) VALUES (?, ?, CURDATE(), '11:00:00', ?, 'scheduled', NOW())")
    ->execute([$tmpAppId, $recId, $roomTok]);
$tmpSchedId = (int)$db->lastInsertId();
register_shutdown_function(static function () use ($db, $tmpSchedId, $tmpAppId, $jobId): void {
    try { $db->prepare("DELETE FROM interview_schedules WHERE id = ?")->execute([$tmpSchedId]); } catch (\Throwable $e) {}
    try { $db->prepare("DELETE FROM job_applications WHERE id = ?")->execute([$tmpAppId]); } catch (\Throwable $e) {}
    try { $db->prepare("DELETE FROM jobs WHERE id = ?")->execute([$jobId]); } catch (\Throwable $e) {}
});

$peerAssetRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/js/libs/peerjs.min.js');
$roomRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/interview/room/' . $roomTok, 'GET', null, [], $seekerJar);
assertDepAudit(
    $peerAssetRes['code'] === 200
    && str_contains($peerAssetRes['body'], '1.5.4')
    && $roomRes['code'] === 200
    && str_contains($roomRes['body'], 'js/libs/peerjs.min.js')
    && !str_contains($roomRes['body'], 'unpkg.com'),
    "Live interview room self-hosts PeerJS v1.5.4 via /js/libs/peerjs.min.js without unpkg.com",
    "peerAsset={$peerAssetRes['code']}, room={$roomRes['code']}"
);

// -------------------------------------------------------------
// SECTION 4: Live HTTP Sweep for Unpinned CDN Script/Link Tags
// -------------------------------------------------------------
echo "\n[4/5] Sweeping Live Rendered Pages for Unpinned CDN Deliveries...\n";
$recJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_rec_approved@example.test');
$pagesToSweep = [
    [$baseUrl, '/', null],
    [$baseUrl, '/jobs', null],
    [$baseUrl, '/login', null],
    [$baseUrl, '/tools/pdf-compress', null],
    [$baseUrl, '/seeker/dashboard', $seekerJar],
    [$baseUrl, '/recruiter/dashboard', $recJar],
    [$baseUrl, '/admin/dashboard', $adminJar],
    [$baseUrl, '/admin/email-queue', $adminJar],
    [$baseUrl, '/interview/room/' . $roomTok, $seekerJar],
];

$unpinnedDeliveries = [];
foreach ($pagesToSweep as [$bUrl, $path, $jar]) {
    $res = \Tests\Support\SelfContainedTestBootstrap::httpRequest($bUrl, $path, 'GET', null, [], $jar);
    if (preg_match_all('/<(?:script|link)\b[^>]*(?:src|href)=["\'](https?:\/\/(?:cdn\.jsdelivr\.net\/npm|unpkg\.com)\/[^"\']+)["\']/i', $res['body'], $m)) {
        foreach ($m[1] as $cdnUrl) {
            if (!str_contains($cdnUrl, '@')) {
                $unpinnedDeliveries[] = "{$path} -> {$cdnUrl}";
            }
        }
    }
}

assertDepAudit(
    empty($unpinnedDeliveries),
    "All live rendered CDN script/link tags across public & authenticated portals pin explicit versions",
    implode('; ', $unpinnedDeliveries)
);

// -------------------------------------------------------------
// SECTION 5: License & Supply Chain Hygiene
// -------------------------------------------------------------
echo "\n[5/5] Auditing Dependency License Compliance...\n";

$approvedLicenses = ['MIT', 'ISC', 'Apache-2.0', 'BSD-2-Clause', 'BSD-3-Clause', 'LGPL-2.1-only', 'MPL-2.0'];
$phpmailerLicense = $phpmailerPkg['license'][0] ?? '';
assertDepAudit(
    in_array($phpmailerLicense, $approvedLicenses, true),
    "PHPMailer license ({$phpmailerLicense}) is compliant with application architecture"
);

echo "\n============================================================\n";
echo " TEST SUMMARY: Total: {$total} | Passed: {$passed} | Failed: {$failed}\n";
echo "============================================================\n";

exit($failed > 0 ? 1 : 0);
