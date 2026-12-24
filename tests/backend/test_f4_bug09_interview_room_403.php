<?php
/**
 * Regression Test for F2-BUG-09 / Interview Room Authz:
 * Logged-in non-participants (e.g., another recruiter/candidate) accessing someone else's
 * /interview/room/{token} must receive HTTP 403 Forbidden (matching calendar.ics and ice-servers),
 * NOT a 302 redirect back to /login.
 */
declare(strict_types=1);

require_once __DIR__ . '/../Support/SelfContainedTestBootstrap.php';

use Tests\Support\SelfContainedTestBootstrap;

SelfContainedTestBootstrap::ensureReady();
$root = dirname(__DIR__, 2);
require_once $root . '/app/Config/constants.php';
require_once $root . '/app/Config/database.php';

$passed = 0;
$failed = 0;

function f4Bug09Assert(string $label, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
    }
}

echo "[F4-BUG-09] Regression Test: logged-in non-participant HTTP 403 on /interview/room/{token}\n";

$pdo = getDB();
$seekerId = (int)$pdo->query("SELECT id FROM users WHERE email = 'audit_seeker@example.test' LIMIT 1")->fetchColumn();
$recAppId = (int)$pdo->query("SELECT id FROM users WHERE email = 'audit_rec_approved@example.test' LIMIT 1")->fetchColumn();
$jobId = (int)$pdo->query("SELECT id FROM jobs WHERE recruiter_id = {$recAppId} AND deleted_at IS NULL LIMIT 1")->fetchColumn();
$roomToken = 'f4bug09aabbccddeeff001122334455';

$insertedAppId = 0;
$insertedSchedId = 0;

try {
    $appStmt = $pdo->prepare('SELECT id FROM job_applications WHERE job_id = ? AND jobseeker_id = ? LIMIT 1');
    $appStmt->execute([$jobId, $seekerId]);
    $appId = (int)($appStmt->fetchColumn() ?: 0);
    if ($appId <= 0) {
        $pdo->prepare("
            INSERT INTO job_applications (job_id, jobseeker_id, status, applied_at, updated_at)
            VALUES (?, ?, 'shortlisted', NOW(), NOW())
        ")->execute([$jobId, $seekerId]);
        $appId = (int)$pdo->lastInsertId();
        $insertedAppId = $appId;
    }

    $pdo->prepare("
        INSERT INTO interview_schedules (application_id, scheduled_by, interview_date, interview_time, duration_minutes, type, meeting_link, room_token, notes, status)
        VALUES (?, ?, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '14:00:00', 30, 'in_app', ?, ?, 'F4 BUG09 authz test', 'scheduled')
    ")->execute([$appId, $recAppId, '/interview/room/' . $roomToken, $roomToken]);
    $insertedSchedId = (int)$pdo->lastInsertId();

    $srv = SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8018);
    $baseUrl = $srv['baseUrl'];

    // 1. Unauthenticated caller without panel_token -> 302 /login
    $anon = SelfContainedTestBootstrap::httpRequest($baseUrl, "/interview/room/{$roomToken}", 'GET', null, ['Accept: text/html']);
    f4Bug09Assert(
        'Unauthenticated caller without panel_token redirects to /login (302)',
        $anon['code'] === 302 && str_contains((string)$anon['location'], '/login'),
        "http={$anon['code']} loc=" . $anon['location']
    );

    // 2. Authorized seeker participant -> 200 OK
    $seekerJar = SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_seeker@example.test');
    $seekerRes = SelfContainedTestBootstrap::httpRequest($baseUrl, "/interview/room/{$roomToken}", 'GET', null, ['Accept: text/html'], $seekerJar);
    f4Bug09Assert(
        'Authorized candidate participant loads /interview/room/{token} (HTTP 200)',
        $seekerRes['code'] === 200,
        "http={$seekerRes['code']} loc=" . ($seekerRes['location'] ?: 'none')
    );

    // 3. Logged-in non-participant (recruiter_pending) -> MUST receive HTTP 403 (not 302 /login)
    $pendJar = SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_rec_pending@example.test');
    $pendRes = SelfContainedTestBootstrap::httpRequest($baseUrl, "/interview/room/{$roomToken}", 'GET', null, ['Accept: text/html'], $pendJar);
    f4Bug09Assert(
        'Logged-in non-participant receives HTTP 403 on /interview/room/{token} (not 302 /login)',
        $pendRes['code'] === 403,
        "http={$pendRes['code']} loc=" . ($pendRes['location'] ?: 'none')
    );

    // 4. Consistency: same non-participant gets 403 on calendar.ics
    $calRes = SelfContainedTestBootstrap::httpRequest($baseUrl, "/interview/room/{$roomToken}/calendar.ics", 'GET', null, [], $pendJar);
    f4Bug09Assert(
        'Logged-in non-participant also receives HTTP 403 on calendar.ics',
        $calRes['code'] === 403,
        "http={$calRes['code']}"
    );
} finally {
    if ($insertedSchedId > 0) {
        $pdo->prepare('DELETE FROM interview_schedules WHERE id = ?')->execute([$insertedSchedId]);
    }
    if ($insertedAppId > 0) {
        $pdo->prepare('DELETE FROM job_applications WHERE id = ?')->execute([$insertedAppId]);
    }
}

echo "SUMMARY: passed={$passed} failed={$failed}\n";
exit($failed > 0 ? 1 : 0);
