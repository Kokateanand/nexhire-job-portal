<?php
/**
 * Regression Test for F2-BUG-02: GET /resume-builder must declare auth + role:jobseeker
 * middleware matching AIController::resumeBuilder(), preventing router/controller mismatch.
 */
declare(strict_types=1);

require_once __DIR__ . '/../Support/SelfContainedTestBootstrap.php';

use Tests\Support\SelfContainedTestBootstrap;

SelfContainedTestBootstrap::ensureReady();
$root = dirname(__DIR__, 2);

require_once $root . '/app/Config/constants.php';
require_once $root . '/app/Core/Router.php';
if (!function_exists('getSetting')) {
    function getSetting(string $key, mixed $default = null): mixed {
        return $default;
    }
}

$router = new Router();
require $root . '/app/Config/routes.php';
$routes = $router->getRoutes();

$passed = 0;
$failed = 0;

function f4Bug02Assert(string $label, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
    }
}

echo "[F4-BUG-02] Regression Test: GET /resume-builder route middleware parity\n";

$resumeBuilderRoute = null;
foreach ($routes['GET'] ?? [] as $r) {
    if (($r['path'] ?? '') === '/resume-builder') {
        $resumeBuilderRoute = $r;
        break;
    }
}

$mw = is_array($resumeBuilderRoute) ? ($resumeBuilderRoute['middleware'] ?? []) : [];
f4Bug02Assert(
    'Route GET /resume-builder exists and declares role:jobseeker middleware',
    $resumeBuilderRoute !== null && in_array('role:jobseeker', $mw, true),
    'middleware=' . json_encode($mw)
);
f4Bug02Assert(
    'Route GET /resume-builder declares auth middleware (matching seeker group)',
    $resumeBuilderRoute !== null && in_array('auth', $mw, true),
    'middleware=' . json_encode($mw)
);

// Live HTTP enforcement verification across roles
$srv = SelfContainedTestBootstrap::ensureHttpServer();
$baseUrl = $srv['baseUrl'];

$anon = SelfContainedTestBootstrap::httpRequest($baseUrl, '/resume-builder', 'GET');
f4Bug02Assert(
    'Anonymous GET /resume-builder redirects to /login (HTTP 302)',
    $anon['code'] === 302 && str_contains(strtolower($anon['location']), '/login'),
    "http={$anon['code']} loc={$anon['location']}"
);

$recJar = SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_rec_approved@example.test');
$recRes = SelfContainedTestBootstrap::httpRequest($baseUrl, '/resume-builder', 'GET', null, [], $recJar);
f4Bug02Assert(
    'Recruiter GET /resume-builder blocked with HTTP 403',
    $recRes['code'] === 403,
    "http={$recRes['code']}"
);

$admJar = SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_admin@example.test', 'TestPass#2026!', '/admin-login');
$admRes = SelfContainedTestBootstrap::httpRequest($baseUrl, '/resume-builder', 'GET', null, [], $admJar);
f4Bug02Assert(
    'Admin GET /resume-builder blocked with HTTP 403',
    $admRes['code'] === 403,
    "http={$admRes['code']}"
);

$seekJar = SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_seeker@example.test');
$seekRes = SelfContainedTestBootstrap::httpRequest($baseUrl, '/resume-builder', 'GET', null, [], $seekJar);
f4Bug02Assert(
    'Jobseeker GET /resume-builder allowed cleanly (HTTP 200 or 302 profile redirect)',
    $seekRes['code'] === 200 || ($seekRes['code'] === 302 && str_contains($seekRes['location'], '/seeker/profile')),
    "http={$seekRes['code']} loc={$seekRes['location']}"
);

echo "SUMMARY: passed={$passed} failed={$failed}\n";
exit($failed > 0 ? 1 : 0);
