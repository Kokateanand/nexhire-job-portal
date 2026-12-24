<?php
/**
 * Regression Test for F2-BUG-13:
 * Cookie-less (and forged-cookie) POST /login floods must NOT allocate empty
 * sess_* files in writable/session/, while normal browser GET /login -> POST /login
 * must continue authenticating cleanly.
 */
declare(strict_types=1);

require_once __DIR__ . '/../Support/SelfContainedTestBootstrap.php';

use Tests\Support\SelfContainedTestBootstrap;

SelfContainedTestBootstrap::flushRuntimeFiles();
SelfContainedTestBootstrap::ensureReady();
$root = dirname(__DIR__, 2);
$sessionDir = $root . '/writable/session';

$passed = 0;
$failed = 0;

function f4Bug13Assert(string $label, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
    }
}

function listSessionFiles(string $dir): array {
    $files = glob($dir . '/sess_*') ?: [];
    sort($files);
    return array_flip($files);
}

echo "[F4-BUG-13] Regression Test: POST /login flood session-file exhaustion\n";

$srv = SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8016);
$baseUrl = $srv['baseUrl'];

// 1. Verify normal GET /login -> POST /login (+2FA) -> /seeker/dashboard still works end-to-end
$cookieJar = SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_seeker@example.test');
try {
    $dashRes = SelfContainedTestBootstrap::httpRequest($baseUrl, '/seeker/dashboard', 'GET', null, ['Accept: text/html'], $cookieJar);
    f4Bug13Assert(
        'Normal browser GET->POST /login authenticates and loads /seeker/dashboard (HTTP 200)',
        $dashRes['code'] === 200 && !str_contains((string)$dashRes['location'], '/login'),
        "http={$dashRes['code']} loc=" . ($dashRes['location'] ?: 'none')
    );
} finally {
    // Log out cleanly so our own test session file is removed before flood measurement
    SelfContainedTestBootstrap::httpRequest($baseUrl, '/logout', 'GET', null, [], $cookieJar);
    if (is_file($cookieJar)) {
        @unlink($cookieJar);
    }
}

// 2. Measure writable/session/sess_* delta across 40 concurrent cookie-less POST /login requests
$before = listSessionFiles($sessionDir);
$beforeCount = count($before);

$codes = [];
$curlErrors = [];
for ($batch = 0; $batch < 4; $batch++) {
    $mh = curl_multi_init();
    $handles = [];
    for ($i = 0; $i < 10; $i++) {
        $ch = curl_init($baseUrl . '/login');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            'identifier' => "flood_{$batch}_{$i}@example.test",
            'password'   => 'WrongPass#123!',
        ]));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: text/html']);
        curl_multi_add_handle($mh, $ch);
        $handles[] = $ch;
    }

    $running = null;
    do {
        $status = curl_multi_exec($mh, $running);
        if ($running > 0) {
            curl_multi_select($mh, 0.2);
        }
    } while ($running > 0 && $status === CURLM_OK);

    foreach ($handles as $ch) {
        $err = curl_error($ch);
        if ($err !== '') {
            $curlErrors[] = $err;
        }
        $codes[] = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);
}

$after = listSessionFiles($sessionDir);
$afterCount = count($after);
$delta = count(array_diff_key($after, $before));

$non419429 = array_values(array_filter($codes, static fn (int $c): bool => $c !== 419 && $c !== 429));
$has5xx = count(array_filter($codes, static fn (int $c): bool => $c >= 500 || $c === 0)) > 0;
$codeSummary = array_count_values($codes);
ksort($codeSummary);

f4Bug13Assert(
    '40 concurrent cookie-less POST /login requests completed with only 419/429 and zero 5xx',
    count($curlErrors) === 0 && count($codes) === 40 && count($non419429) === 0 && !$has5xx,
    'codes=' . json_encode($codeSummary) . ' errors=' . count($curlErrors)
);

f4Bug13Assert(
    '40 concurrent cookie-less POST /login requests create 0 new writable/session/sess_* files',
    $delta === 0,
    "before={$beforeCount} after={$afterCount} delta={$delta}"
);

// 3. Verify 5 forged-cookie POST /login requests also create 0 session files
$beforeForged = listSessionFiles($sessionDir);
$forgedCodes = [];
for ($i = 0; $i < 5; $i++) {
    $res = SelfContainedTestBootstrap::httpRequest(
        $baseUrl,
        '/login',
        'POST',
        ['identifier' => 'forged@example.test', 'password' => 'WrongPass#123!'],
        ['Accept: text/html', 'Cookie: nexhire_session=deadbeefdeadbeef1234567890abcdef']
    );
    $forgedCodes[] = $res['code'];
}
$afterForged = listSessionFiles($sessionDir);
$forgedDelta = count(array_diff_key($afterForged, $beforeForged));
$forgedBad = array_filter($forgedCodes, static fn (int $c): bool => $c !== 419 && $c !== 429);

f4Bug13Assert(
    '5 forged-cookie POST /login requests create 0 session files and return only 419/429',
    $forgedDelta === 0 && count($forgedBad) === 0,
    'codes=' . json_encode($forgedCodes) . " delta={$forgedDelta}"
);

echo "SUMMARY: passed={$passed} failed={$failed}\n";
exit($failed > 0 ? 1 : 0);
