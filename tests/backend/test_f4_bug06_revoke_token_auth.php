<?php
/**
 * Regression Test for F2-BUG-06:
 * DELETE /api/v1/auth/token (middleware auth:api) must:
 *  1. Return 401 Unauthorized to unauthenticated callers.
 *  2. Return 200 OK when revoking a valid Bearer JWT or Bearer token cookie.
 *  3. Return 400 Bad Request (NOT spurious 401 Unauthorized) when a session-authenticated
 *     user calls DELETE /api/v1/auth/token without any Bearer/API token.
 */
declare(strict_types=1);

require_once __DIR__ . '/../Support/SelfContainedTestBootstrap.php';

use Tests\Support\SelfContainedTestBootstrap;

SelfContainedTestBootstrap::ensureReady();

$passed = 0;
$failed = 0;

function f4Bug06Assert(string $label, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
    }
}

echo "[F4-BUG-06] Regression Test: DELETE /api/v1/auth/token session vs Bearer status codes\n";

$srv = SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8015);
$baseUrl = $srv['baseUrl'];

// 1. Unauthenticated caller -> 401 Unauthorized
$anonRes = SelfContainedTestBootstrap::httpRequest(
    $baseUrl,
    '/api/v1/auth/token',
    'DELETE',
    null,
    ['Accept: application/json']
);
f4Bug06Assert(
    'Unauthenticated DELETE /api/v1/auth/token returns 401',
    $anonRes['code'] === 401,
    "http={$anonRes['code']} body=" . substr($anonRes['body'], 0, 120)
);

// 2. Valid Bearer JWT -> 200 OK and revokes token
$tokRes = SelfContainedTestBootstrap::httpRequest(
    $baseUrl,
    '/api/v1/auth/token',
    'POST',
    json_encode(['email' => 'audit_seeker@example.test', 'password' => 'TestPass#2026!']),
    ['Content-Type: application/json', 'Accept: application/json']
);
$tokJson = json_decode($tokRes['body'], true);
$jwt = (string)($tokJson['data']['access_token'] ?? '');
f4Bug06Assert('Issued Bearer JWT for seeker', $tokRes['code'] === 201 && $jwt !== '', "http={$tokRes['code']}");

$revokeJwtRes = SelfContainedTestBootstrap::httpRequest(
    $baseUrl,
    '/api/v1/auth/token',
    'DELETE',
    null,
    ['Accept: application/json', "Authorization: Bearer {$jwt}"]
);
f4Bug06Assert(
    'Valid Bearer JWT DELETE /api/v1/auth/token returns 200 OK',
    $revokeJwtRes['code'] === 200,
    "http={$revokeJwtRes['code']} body=" . substr($revokeJwtRes['body'], 0, 120)
);

// Confirm revoked Bearer JWT is subsequently rejected on /api/v1/auth/me
$afterRevokeMe = SelfContainedTestBootstrap::httpRequest(
    $baseUrl,
    '/api/v1/auth/me',
    'GET',
    null,
    ['Accept: application/json', "Authorization: Bearer {$jwt}"]
);
f4Bug06Assert(
    'Revoked Bearer JWT rejected on GET /api/v1/auth/me with 401',
    $afterRevokeMe['code'] === 401,
    "http={$afterRevokeMe['code']}"
);

// 3. Session-authenticated user without Bearer token -> 400 Bad Request (not 401)
$seekerJar = SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_seeker@example.test');
$sessionRes = SelfContainedTestBootstrap::httpRequest(
    $baseUrl,
    '/api/v1/auth/token',
    'DELETE',
    null,
    ['Accept: application/json'],
    $seekerJar
);
$sessionJson = json_decode($sessionRes['body'], true);
f4Bug06Assert(
    'Session-authenticated DELETE /api/v1/auth/token without Bearer token returns 400 (not spurious 401)',
    $sessionRes['code'] === 400 && (($sessionJson['success'] ?? true) === false),
    "http={$sessionRes['code']} body=" . substr($sessionRes['body'], 0, 160)
);

echo "SUMMARY: passed={$passed} failed={$failed}\n";
exit($failed > 0 ? 1 : 0);
