<?php
/**
 * Regression Test for F2-BUG-05: Pending/inactive companies on /recruiter/company must NOT
 * render a clickable "View Public Profile" link that leads to 404 Company Not Found, while
 * active companies keep the working public profile link.
 */
declare(strict_types=1);

require_once __DIR__ . '/../Support/SelfContainedTestBootstrap.php';

use Tests\Support\SelfContainedTestBootstrap;

SelfContainedTestBootstrap::ensureReady();

$passed = 0;
$failed = 0;

function f4Bug05Assert(string $label, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
    }
}

echo "[F4-BUG-05] Regression Test: /recruiter/company pending public profile 404 link\n";

$srv = SelfContainedTestBootstrap::ensureHttpServer();
$baseUrl = $srv['baseUrl'];

// 1. Pending recruiter
$pendJar = SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_rec_pending@example.test');
$pendPage = SelfContainedTestBootstrap::httpRequest($baseUrl, '/recruiter/company', 'GET', null, [], $pendJar);
f4Bug05Assert('Pending recruiter GET /recruiter/company returns 200', $pendPage['code'] === 200, "http={$pendPage['code']}");

$hasPendingPublicLink = (bool)preg_match('#<a\b[^>]*href=["\'][^"\']*/companies/[^"\']+["\'][^>]*>#i', $pendPage['body']);
f4Bug05Assert(
    'Pending recruiter /recruiter/company does NOT emit broken /companies/{slug} link',
    !$hasPendingPublicLink,
    $hasPendingPublicLink ? 'found broken /companies/... anchor' : 'clean'
);

// Public URL for pending company itself remains 404 to public visitors
$pubPend = SelfContainedTestBootstrap::httpRequest($baseUrl, '/companies/test-pending-corp', 'GET');
f4Bug05Assert('Public access to pending /companies/test-pending-corp remains HTTP 404', $pubPend['code'] === 404, "http={$pubPend['code']}");

// 2. Approved active recruiter retains working public profile link
$appJar = SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_rec_approved@example.test');
$appPage = SelfContainedTestBootstrap::httpRequest($baseUrl, '/recruiter/company', 'GET', null, [], $appJar);
f4Bug05Assert('Approved recruiter GET /recruiter/company returns 200', $appPage['code'] === 200, "http={$appPage['code']}");

$appMatch = preg_match('#<a\b[^>]*href=["\']([^"\']*/companies/[^"\']+)["\'][^>]*>.*?View Public Profile#is', $appPage['body'], $m);
f4Bug05Assert('Approved recruiter retains View Public Profile link', $appMatch === 1, $m[1] ?? 'missing');

if ($appMatch === 1) {
    $parsedPath = (string)(parse_url(htmlspecialchars_decode($m[1], ENT_QUOTES), PHP_URL_PATH) ?: '');
    $pubApp = SelfContainedTestBootstrap::httpRequest($baseUrl, $parsedPath, 'GET');
    f4Bug05Assert("Approved public link {$parsedPath} returns HTTP 200", $pubApp['code'] === 200, "http={$pubApp['code']}");
}

echo "SUMMARY: passed={$passed} failed={$failed}\n";
exit($failed > 0 ? 1 : 0);
