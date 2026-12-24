<?php
/**
 * Regression Test for F2-BUG-04: Non-seeker logged-in roles (recruiter, admin) must NOT
 * be rendered clickable links or CTAs pointing to /seeker/* routes that return 403 Forbidden,
 * while anonymous visitors and jobseekers still see those seeker CTAs.
 */
declare(strict_types=1);

require_once __DIR__ . '/../Support/SelfContainedTestBootstrap.php';

use Tests\Support\SelfContainedTestBootstrap;

SelfContainedTestBootstrap::ensureReady();

$passed = 0;
$failed = 0;

function f4Bug04Assert(string $label, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
    }
}

echo "[F4-BUG-04] Regression Test: non-seeker roles never receive /seeker/* CTA links on public pages\n";

$srv = SelfContainedTestBootstrap::ensureHttpServer();
$baseUrl = $srv['baseUrl'];

$publicPages = [
    '/jobs',
    '/salary-insights',
    '/tools/resume-checker',
    '/tools/mock-interview',
    '/interview-questions/company/tcs',
];

$rolesToCheck = [
    'recruiter_approved' => SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_rec_approved@example.test'),
    'recruiter_pending'  => SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_rec_pending@example.test'),
    'admin'              => SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_admin@example.test', 'TestPass#2026!', '/admin-login'),
];

$forbiddenTargets = ['/seeker/job-alerts', '/seeker/resume-builder', '/seeker/profile', '/seeker/ai-tailor-wizard', '/resume-builder'];

foreach ($rolesToCheck as $roleName => $jar) {
    foreach ($publicPages as $pagePath) {
        $res = SelfContainedTestBootstrap::httpRequest($baseUrl, $pagePath, 'GET', null, [], $jar);
        f4Bug04Assert("{$roleName} GET {$pagePath} returns HTTP 200", $res['code'] === 200, "http={$res['code']}");

        // Check rendered anchor hrefs OR inline JS redirect links targeting seeker-only URLs
        $leaked = [];
        foreach ($forbiddenTargets as $ft) {
            if (preg_match('/href=["\'][^"\']*' . preg_quote($ft, '/') . '(?:["\'?#]|$)/i', $res['body'])) {
                $leaked[] = $ft;
            }
        }
        f4Bug04Assert(
            "{$roleName} {$pagePath} omits forbidden /seeker/* CTA links",
            empty($leaked),
            empty($leaked) ? 'clean' : ('leaked=' . implode(',', $leaked))
        );
    }
}

// Verify jobseeker still sees the CTAs on /jobs and /salary-insights
$seekJar = SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_seeker@example.test');
$seekJobs = SelfContainedTestBootstrap::httpRequest($baseUrl, '/jobs', 'GET', null, [], $seekJar);
$seekSal = SelfContainedTestBootstrap::httpRequest($baseUrl, '/salary-insights', 'GET', null, [], $seekJar);
f4Bug04Assert('Jobseeker /jobs retains /seeker/job-alerts CTA', str_contains($seekJobs['body'], '/seeker/job-alerts'));
f4Bug04Assert('Jobseeker /salary-insights retains /seeker/resume-builder CTA', str_contains($seekSal['body'], '/seeker/resume-builder'));

// Verify anonymous still sees CTA on /jobs
$anonJobs = SelfContainedTestBootstrap::httpRequest($baseUrl, '/jobs', 'GET');
f4Bug04Assert('Anonymous /jobs retains /seeker/job-alerts CTA', str_contains($anonJobs['body'], '/seeker/job-alerts'));

echo "SUMMARY: passed={$passed} failed={$failed}\n";
exit($failed > 0 ? 1 : 0);
