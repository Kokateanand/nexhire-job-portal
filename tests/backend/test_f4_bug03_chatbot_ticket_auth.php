<?php
/**
 * Regression Test for F2-BUG-03 / F2-BUG-09 (chatbot ticket authz):
 * GET /api/chatbot/ticket/{id} and GET /api/v1/chatbot/ticket/{id} must declare auth:api
 * middleware and honor both web session cookies and Bearer JWT authentication.
 */
declare(strict_types=1);

require_once __DIR__ . '/../Support/SelfContainedTestBootstrap.php';

use Tests\Support\SelfContainedTestBootstrap;

SelfContainedTestBootstrap::ensureReady();
$root = dirname(__DIR__, 2);

require_once $root . '/app/Config/constants.php';
require_once $root . '/app/Config/database.php';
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

function f4Bug03Assert(string $label, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
    }
}

echo "[F4-BUG-03] Regression Test: chatbot ticket routes auth:api middleware & Bearer support\n";

$targets = ['/api/chatbot/ticket/{id}', '/api/v1/chatbot/ticket/{id}'];
foreach ($targets as $tp) {
    $found = null;
    foreach ($routes['GET'] ?? [] as $r) {
        if (($r['path'] ?? '') === $tp) {
            $found = $r;
            break;
        }
    }
    $mw = is_array($found) ? ($found['middleware'] ?? []) : [];
    f4Bug03Assert(
        "Route GET {$tp} declares auth:api middleware",
        $found !== null && in_array('auth:api', $mw, true),
        'middleware=' . json_encode($mw)
    );
}

// Seed a ticket owned by audit_seeker@example.test in active DB
$pdo = getDB();
$stmtIns = $pdo->prepare("
    INSERT INTO contact_messages (name, email, subject, message, ticket_type, priority, status, ip_address)
    VALUES ('Test Job Seeker', 'audit_seeker@example.test', 'F4 Bug03 Ticket', 'Need status check.', 'ticket', 'medium', 'new', '127.0.0.1')
");
$stmtIns->execute();
$ticketId = (int)$pdo->lastInsertId();

try {
    $srv = SelfContainedTestBootstrap::ensureHttpServer();
    $baseUrl = $srv['baseUrl'];

    // 1. Unauthenticated caller gets 401
    $anon = SelfContainedTestBootstrap::httpRequest($baseUrl, "/api/v1/chatbot/ticket/{$ticketId}", 'GET', null, ['Accept: application/json']);
    f4Bug03Assert('Anonymous GET /api/v1/chatbot/ticket/{id} blocked with 401', $anon['code'] === 401, "http={$anon['code']}");

    // 2. Bearer JWT for ticket owner gets 200 and sees ticket_code
    $tokRes = SelfContainedTestBootstrap::httpRequest(
        $baseUrl,
        '/api/v1/auth/token',
        'POST',
        json_encode(['email' => 'audit_seeker@example.test', 'password' => 'TestPass#2026!']),
        ['Content-Type: application/json', 'Accept: application/json']
    );
    $tokJson = json_decode($tokRes['body'], true);
    $jwt = (string)($tokJson['data']['access_token'] ?? '');
    f4Bug03Assert('Issued Bearer JWT for seeker', $tokRes['code'] === 201 && $jwt !== '', "http={$tokRes['code']}");

    $bearerRes = SelfContainedTestBootstrap::httpRequest(
        $baseUrl,
        "/api/v1/chatbot/ticket/{$ticketId}",
        'GET',
        null,
        ['Accept: application/json', "Authorization: Bearer {$jwt}"]
    );
    $bearerData = json_decode($bearerRes['body'], true);
    f4Bug03Assert(
        'Bearer JWT ticket owner GET /api/v1/chatbot/ticket/{id} succeeds (HTTP 200)',
        $bearerRes['code'] === 200 && !empty($bearerData['success']) && !empty($bearerData['ticket']['ticket_code']),
        "http={$bearerRes['code']} body=" . substr($bearerRes['body'], 0, 120)
    );

    // 3. Another user (recruiter) cannot read seeker's ticket (IDOR 403)
    $recJar = SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_rec_approved@example.test');
    $idorRes = SelfContainedTestBootstrap::httpRequest(
        $baseUrl,
        "/api/chatbot/ticket/{$ticketId}",
        'GET',
        null,
        ['Accept: application/json'],
        $recJar
    );
    f4Bug03Assert(
        'Recruiter session IDOR GET /api/chatbot/ticket/{id} blocked (HTTP 403)',
        $idorRes['code'] === 403,
        "http={$idorRes['code']}"
    );
} finally {
    if ($ticketId > 0) {
        $pdo->prepare('DELETE FROM contact_messages WHERE id = ?')->execute([$ticketId]);
    }
}

echo "SUMMARY: passed={$passed} failed={$failed}\n";
exit($failed > 0 ? 1 : 0);
