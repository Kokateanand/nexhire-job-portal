<?php
/**
 * NexHire - API Routes Authentication & Private Data Protection Audit Suite
 *
 * Verifies that:
 * 1. Every API route reading or modifying private data checks authentication first (fails-closed with 401/403/redirect).
 * 2. Unauthenticated callers are strictly blocked from accessing private user, candidate, or recruiter data.
 * 3. Role boundaries are enforced on role-restricted endpoints (e.g. Recruiter vs Seeker vs Admin).
 * 4. Public catalog endpoints return only sanitized, non-sensitive public reference data.
 */

declare(strict_types=1);

if (!defined('TESTING')) {
    define('TESTING', true);
}
if (!defined('IN_UNIT_TEST')) {
    define('IN_UNIT_TEST', true);
}

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/Session.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/JWTService.php';

$passed = 0;
$failed = 0;
$testNum = 0;

function assertTest(string $description, bool $condition, string $detail = ''): void {
    global $passed, $failed, $testNum;
    $testNum++;
    if ($condition) {
        $passed++;
        echo "  [PASS] #{$testNum} - {$description}\n";
    } else {
        $failed++;
        echo "  [FAIL] #{$testNum} - {$description} " . ($detail ? "({$detail})" : "") . "\n";
    }
}

// Ensure ephemeral test server is running
$serverProcess = null;
$fp = @fsockopen('127.0.0.1', 8000, $errno, $errstr, 1);
if ($fp) {
    fclose($fp);
} else {
    $logFile = dirname(__DIR__, 2) . '/writable/logs/test_server.log';
    $desc = [0 => ['pipe', 'r'], 1 => ['file', $logFile, 'a'], 2 => ['file', $logFile, 'a']];
    $serverProcess = proc_open('php -S 127.0.0.1:8000 -t public public/index.php', $desc, $pipes, dirname(__DIR__, 2));
    for ($i = 0; $i < 20; $i++) {
        usleep(150000); // 150ms
        $testFp = @fsockopen('127.0.0.1', 8000, $errno, $errstr, 0.5);
        if ($testFp) {
            fclose($testFp);
            break;
        }
    }
    register_shutdown_function(function() use (&$serverProcess) {
        if ($serverProcess) {
            $status = proc_get_status($serverProcess);
            if (!empty($status['pid'])) {
                if (stripos(PHP_OS, 'WIN') === 0) {
                    shell_exec("taskkill /F /T /PID {$status['pid']} 2>&1");
                } else {
                    posix_kill($status['pid'], SIGKILL);
                }
            }
            proc_close($serverProcess);
        }
    });
}

function apiRequest(string $path, string $method = 'GET', array $data = [], array $headers = []): array {
    $baseUrl = 'http://127.0.0.1:8000';
    $url = $baseUrl . $path;
    $ch = curl_init($url);
    
    $defaultHeaders = ['Accept: application/json', 'User-Agent: NexHire-Api-Security-Audit/1.0'];
    $finalHeaders = array_merge($defaultHeaders, $headers);
    
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 4,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => $finalHeaders,
    ]);

    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        $finalHeaders[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_HTTPHEADER, $finalHeaders);
    } elseif ($method === 'PUT' || $method === 'DELETE') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        $finalHeaders[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_HTTPHEADER, $finalHeaders);
    }

    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $headerStr = substr($response ?: '', 0, $headerSize);
    $body = substr($response ?: '', $headerSize);
    curl_close($ch);

    $json = json_decode($body, true);

    return [
        'code'    => $httpCode,
        'headers' => $headerStr,
        'body'    => $body,
        'json'    => $json,
    ];
}

echo "====================================================================\n";
echo " NexHire API Route Authentication & Private Data Protection Audit\n";
echo " Verifying Zero Unauthenticated Access to Private Endpoints\n";
echo "====================================================================\n\n";

$db = getDB();

// -------------------------------------------------------------------------
// SECTION 1: RESTful v1 Private Endpoints (Unauthenticated Access Blocks)
// -------------------------------------------------------------------------
echo "--- Section 1: RESTful v1 Private API Endpoints (Guest Access) ---\n";

$v1ProtectedEndpoints = [
    ['method' => 'GET',    'path' => '/api/v1/auth/me',                  'name' => 'Current User Profile'],
    ['method' => 'DELETE', 'path' => '/api/v1/auth/token',               'name' => 'Revoke Auth Token'],
    ['method' => 'GET',    'path' => '/api/v1/auth/tokens',              'name' => 'List Active Tokens'],
    ['method' => 'POST',   'path' => '/api/v1/jobs',                     'name' => 'Create Job Listing'],
    ['method' => 'PUT',    'path' => '/api/v1/jobs/1',                   'name' => 'Update Job Listing'],
    ['method' => 'DELETE', 'path' => '/api/v1/jobs/1',                   'name' => 'Delete Job Listing'],
    ['method' => 'GET',    'path' => '/api/v1/applications',             'name' => 'List Applications'],
    ['method' => 'GET',    'path' => '/api/v1/applications/1',           'name' => 'View Application Details'],
    ['method' => 'POST',   'path' => '/api/v1/jobs/1/apply',             'name' => 'Submit Job Application'],
];

foreach ($v1ProtectedEndpoints as $ep) {
    $res = apiRequest($ep['path'], $ep['method'], ['title' => 'Test']);
    $isBlocked = ($res['code'] === 401 || $res['code'] === 403 || $res['code'] === 302);
    $noLeak = !isset($res['json']['data']['password_hash']) && !isset($res['json']['data']['email']);
    assertTest("Unauthenticated {$ep['method']} {$ep['path']} blocked (HTTP {$res['code']})", $isBlocked && $noLeak);
}

// -------------------------------------------------------------------------
// SECTION 2: Notifications, Realtime & Messaging APIs (Guest Access)
// -------------------------------------------------------------------------
echo "\n--- Section 2: Notifications & Messaging APIs (Guest Access) ---\n";

$notificationEndpoints = [
    ['method' => 'GET',  'path' => '/api/notifications',         'name' => 'Get Recent Notifications'],
    ['method' => 'GET',  'path' => '/notifications/count',        'name' => 'Unread Notification Count'],
    ['method' => 'POST', 'path' => '/notifications/read/1',       'name' => 'Mark Notification Read'],
    ['method' => 'POST', 'path' => '/notifications/read-all',     'name' => 'Mark All Notifications Read'],
    ['method' => 'POST', 'path' => '/notifications/dismiss/1',    'name' => 'Dismiss Notification'],
    ['method' => 'POST', 'path' => '/api/realtime/sync',          'name' => 'Realtime SSE Sync (POST)'],
    ['method' => 'GET',  'path' => '/api/realtime/sync',          'name' => 'Realtime SSE Sync (GET)'],
    ['method' => 'GET',  'path' => '/api/realtime/stream',        'name' => 'Realtime Event Stream'],
    ['method' => 'GET',  'path' => '/api/messages/1',             'name' => 'Get Conversation Messages'],
    ['method' => 'POST', 'path' => '/messages/send',              'name' => 'Send Direct Message'],
    ['method' => 'POST', 'path' => '/messages/start',             'name' => 'Start Direct Conversation'],
    ['method' => 'POST', 'path' => '/messages/archive/1',         'name' => 'Archive Conversation'],
    ['method' => 'POST', 'path' => '/messages/delete/1',          'name' => 'Delete Conversation'],
    ['method' => 'POST', 'path' => '/messages/report/1',          'name' => 'Report Conversation'],
];

foreach ($notificationEndpoints as $ep) {
    $res = apiRequest($ep['path'], $ep['method'], ['message' => 'Test']);
    $isBlocked = ($res['code'] === 401 || $res['code'] === 403 || $res['code'] === 302);
    assertTest("Unauthenticated {$ep['method']} {$ep['path']} blocked (HTTP {$res['code']})", $isBlocked);
}

// -------------------------------------------------------------------------
// SECTION 3: Job Seeker & Recruiter Private APIs (Guest Access)
// -------------------------------------------------------------------------
echo "\n--- Section 3: Job Seeker & Recruiter Private APIs (Guest Access) ---\n";

$seekerRecruiterEndpoints = [
    ['method' => 'GET',  'path' => '/api/seeker/profile-views',                   'name' => 'Seeker Profile Views Analytics'],
    ['method' => 'GET',  'path' => '/api/v1/seeker/profile-views',                'name' => 'Seeker Profile Views Analytics v1'],
    ['method' => 'GET',  'path' => '/api/v1/seeker/resumes/list',                 'name' => 'Seeker Resumes List'],
    ['method' => 'GET',  'path' => '/api/v1/seeker/resumes/get/1',                'name' => 'Seeker Get Resume'],
    ['method' => 'POST', 'path' => '/api/v1/seeker/resumes/save',                 'name' => 'Seeker Save Resume'],
    ['method' => 'POST', 'path' => '/api/v1/seeker/resumes/delete/1',             'name' => 'Seeker Delete Resume'],
    ['method' => 'POST', 'path' => '/api/v1/seeker/save-gemini-key',              'name' => 'Seeker Save AI Key'],
    ['method' => 'POST', 'path' => '/api/v1/recruiter/applicants/status',         'name' => 'Recruiter Update Applicant Status'],
    ['method' => 'GET',  'path' => '/api/v1/recruiter/applicants/details/1',      'name' => 'Recruiter Get Applicant Details'],
    ['method' => 'POST', 'path' => '/api/v1/recruiter/applicants/save-notes',     'name' => 'Recruiter Save Applicant Notes'],
    ['method' => 'POST', 'path' => '/api/v1/recruiter/applicants/batch-action',    'name' => 'Recruiter Batch Applicant Action'],
    ['method' => 'GET',  'path' => '/api/v1/recruiter/analytics',                 'name' => 'Recruiter Analytics v1'],
    ['method' => 'GET',  'path' => '/api/recruiter/analytics',                    'name' => 'Recruiter Analytics'],
    ['method' => 'GET',  'path' => '/api/chatbot/ticket/1',                       'name' => 'Private Support Ticket Status'],
];

foreach ($seekerRecruiterEndpoints as $ep) {
    $res = apiRequest($ep['path'], $ep['method'], ['status' => 'shortlisted']);
    $isBlocked = ($res['code'] === 401 || $res['code'] === 403 || $res['code'] === 302);
    assertTest("Unauthenticated {$ep['method']} {$ep['path']} blocked (HTTP {$res['code']})", $isBlocked);
}

// -------------------------------------------------------------------------
// SECTION 4: Administrative & Scraping APIs (Guest Access)
// -------------------------------------------------------------------------
echo "\n--- Section 4: Administrative & Scraping APIs (Guest Access) ---\n";

$adminEndpoints = [
    ['method' => 'GET',  'path' => '/admin/api/districts?state_id=1',             'name' => 'Admin Scoped Districts'],
    ['method' => 'GET',  'path' => '/api/admin/ads/history/1',                    'name' => 'Admin Ad Booking History'],
    ['method' => 'GET',  'path' => '/api/admin/ads/preview/1',                    'name' => 'Admin Ad Preview'],
    ['method' => 'POST', 'path' => '/api/scrapers/run',                           'name' => 'Trigger Scrapers'],
    ['method' => 'GET',  'path' => '/api/scrapers/check-run',                     'name' => 'Check Scraper Run'],
    ['method' => 'GET',  'path' => '/api/cron/run',                               'name' => 'Execute Hostinger Cron'],
];

foreach ($adminEndpoints as $ep) {
    $res = apiRequest($ep['path'], $ep['method']);
    $isBlocked = ($res['code'] === 401 || $res['code'] === 403 || $res['code'] === 302);
    assertTest("Unauthenticated {$ep['method']} {$ep['path']} blocked (HTTP {$res['code']})", $isBlocked);
}

// -------------------------------------------------------------------------
// SECTION 5: Authenticated Bearer Token & Role Authorization Checks
// -------------------------------------------------------------------------
echo "\n--- Section 5: Authenticated Bearer Token & Role Isolation ---\n";

// Target the application database to resolve active user identities
$serverDb = getDB();

// Generate a valid JWT token for a Job Seeker test user
$seekerUser = $serverDb->query("SELECT id, email, full_name, role FROM users WHERE role = 'jobseeker' AND status = 'active' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$recruiterUser = $serverDb->query("SELECT id, email, full_name, role FROM users WHERE role = 'recruiter' AND status = 'active' LIMIT 1")->fetch(PDO::FETCH_ASSOC);

if (!empty($seekerUser) && !empty($recruiterUser)) {
    $seekerJwt = \App\Core\JWTService::generate([
        'sub'       => (int)$seekerUser['id'],
        'role'      => 'jobseeker',
        'email'     => $seekerUser['email'],
        'full_name' => $seekerUser['full_name'],
    ], 3600);

    $recruiterJwt = \App\Core\JWTService::generate([
        'sub'       => (int)$recruiterUser['id'],
        'role'      => 'recruiter',
        'email'     => $recruiterUser['email'],
        'full_name' => $recruiterUser['full_name'],
    ], 3600);

    // 1. Seeker GET /api/v1/auth/me -> HTTP 200
    $resSeekerMe = apiRequest('/api/v1/auth/me', 'GET', [], ["Authorization: Bearer {$seekerJwt}"]);
    $seekerOk = $resSeekerMe['code'] === 200 && ($resSeekerMe['json']['data']['id'] ?? 0) === (int)$seekerUser['id'];
    if (!$seekerOk) {
        $detail = "HTTP {$resSeekerMe['code']}, body: " . substr($resSeekerMe['body'], 0, 100);
    } else {
        $detail = '';
    }
    assertTest("Authenticated Seeker GET /api/v1/auth/me succeeds (HTTP 200)", $seekerOk, $detail);

    // 2. Seeker POST /api/v1/jobs -> HTTP 403 Forbidden (requires recruiter/admin role)
    $resSeekerCreateJob = apiRequest('/api/v1/jobs', 'POST', ['title' => 'Unauthorized Job'], ["Authorization: Bearer {$seekerJwt}"]);
    assertTest("Seeker attempting POST /api/v1/jobs rejected with HTTP 403 Forbidden", $resSeekerCreateJob['code'] === 403, "HTTP {$resSeekerCreateJob['code']}");

    // 3. Recruiter GET /api/v1/auth/me -> HTTP 200
    $resRecruiterMe = apiRequest('/api/v1/auth/me', 'GET', [], ["Authorization: Bearer {$recruiterJwt}"]);
    $recruiterOk = $resRecruiterMe['code'] === 200 && ($resRecruiterMe['json']['data']['id'] ?? 0) === (int)$recruiterUser['id'];
    if (!$recruiterOk) {
        $detail = "HTTP {$resRecruiterMe['code']}, body: " . substr($resRecruiterMe['body'], 0, 100);
    } else {
        $detail = '';
    }
    assertTest("Authenticated Recruiter GET /api/v1/auth/me succeeds (HTTP 200)", $recruiterOk, $detail);

    // 4. Invalid Token rejection -> HTTP 401
    $resInvalidToken = apiRequest('/api/v1/auth/me', 'GET', [], ["Authorization: Bearer invalid.token.payload"]);
    assertTest("Forged / Invalid Bearer token rejected with HTTP 401 Unauthorized", $resInvalidToken['code'] === 401);

    // 5. Short-lived Token Issuance Default (no 30-day tokens) & Refresh Rotation
    $tempEmail = 'api_token_test_' . bin2hex(random_bytes(4)) . '@example.com';
    $tempPass = 'Str0ngT3st!Pass_' . bin2hex(random_bytes(4));
    $tempHash = password_hash($tempPass, PASSWORD_BCRYPT, ['cost' => 10]);
    $tempUserId = 0;
    try {
        $insStmt = $serverDb->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified, created_at) VALUES (?, ?, ?, 'jobseeker', 'active', 1, NOW())");
        $insStmt->execute(['API Token Probe', $tempEmail, $tempHash]);
        $tempUserId = (int)$serverDb->lastInsertId();

        // 5a. Default POST /api/v1/auth/token must return short-lived JWT (<= 3600s) + refresh token
        $resDefaultTok = apiRequest('/api/v1/auth/token', 'POST', ['email' => $tempEmail, 'password' => $tempPass]);
        $defData = $resDefaultTok['json']['data'] ?? [];
        assertTest(
            "Default POST /api/v1/auth/token issues short-lived JWT + refresh_token (not 30-day token)",
            $resDefaultTok['code'] === 201
                && ($defData['token_format'] ?? '') === 'jwt'
                && (int)($defData['expires_in'] ?? 0) === 1800
                && str_starts_with((string)($defData['refresh_token'] ?? ''), 'nexr_'),
            "HTTP {$resDefaultTok['code']}, format=" . ($defData['token_format'] ?? 'none') . ", ttl=" . ($defData['expires_in'] ?? 'none')
        );

        // 5b. Attempting to request a 30-day token is clamped to max 3600s
        $res30d = apiRequest('/api/v1/auth/token', 'POST', [
            'email'      => $tempEmail,
            'password'   => $tempPass,
            'expires_in' => 30 * 86400,
        ]);
        $data30d = $res30d['json']['data'] ?? [];
        assertTest(
            "30-day expires_in request is clamped to max 3600s (1 hour)",
            $res30d['code'] === 201 && (int)($data30d['expires_in'] ?? 0) <= 3600,
            "HTTP {$res30d['code']}, ttl=" . ($data30d['expires_in'] ?? 'none')
        );

        // 5c. Explicit legacy opaque format is also clamped <= 3600s and returns a paired refresh_token
        $resOpaque = apiRequest('/api/v1/auth/token', 'POST', [
            'email'        => $tempEmail,
            'password'     => $tempPass,
            'token_format' => 'opaque',
            'expires_in'   => 30 * 86400,
        ]);
        $opData = $resOpaque['json']['data'] ?? [];
        assertTest(
            "Explicit opaque token request is also clamped <= 3600s with refresh_token",
            $resOpaque['code'] === 201
                && ($opData['token_format'] ?? '') === 'opaque'
                && (int)($opData['expires_in'] ?? 0) <= 3600
                && str_starts_with((string)($opData['refresh_token'] ?? ''), 'nexr_'),
            "HTTP {$resOpaque['code']}, ttl=" . ($opData['expires_in'] ?? 'none')
        );

        // 5d. POST /api/v1/auth/refresh rotates refresh_token and grants a usable new short access JWT
        $firstRefresh = (string)($defData['refresh_token'] ?? '');
        $resRefresh = apiRequest('/api/v1/auth/refresh', 'POST', ['refresh_token' => $firstRefresh]);
        $refData = $resRefresh['json']['data'] ?? [];
        assertTest(
            "POST /api/v1/auth/refresh returns new short JWT + rotated refresh_token",
            $resRefresh['code'] === 200
                && !empty($refData['access_token'])
                && (int)($refData['expires_in'] ?? 0) <= 3600
                && !empty($refData['refresh_token'])
                && $refData['refresh_token'] !== $firstRefresh,
            "HTTP {$resRefresh['code']}"
        );

        // 5e. Reusing already-rotated refresh_token is rejected with HTTP 401
        $resReplayRefresh = apiRequest('/api/v1/auth/refresh', 'POST', ['refresh_token' => $firstRefresh]);
        assertTest(
            "Consumed refresh_token replay is rejected with HTTP 401",
            $resReplayRefresh['code'] === 401,
            "HTTP {$resReplayRefresh['code']}"
        );
    } finally {
        if ($tempUserId > 0) {
            $serverDb->prepare("DELETE FROM personal_access_tokens WHERE tokenable_id = ?")->execute([$tempUserId]);
            $serverDb->prepare("DELETE FROM users WHERE id = ?")->execute([$tempUserId]);
        }
    }
}

// -------------------------------------------------------------------------
// SECTION 6: Public Endpoints Return Only Sanitized Catalog Data
// -------------------------------------------------------------------------
echo "\n--- Section 6: Public Endpoints Return Only Sanitized Catalog Data ---\n";

$resPublicJobs = apiRequest('/api/v1/jobs', 'GET');
assertTest("Public GET /api/v1/jobs returns HTTP 200", $resPublicJobs['code'] === 200);
$sampleJob = $resPublicJobs['json']['data'][0] ?? [];
$safeJob = !empty($sampleJob) && isset($sampleJob['title']) && !isset($sampleJob['recruiter_notes']) && !isset($sampleJob['internal_notes']);
assertTest("Public job payload excludes private/internal recruiter notes", $safeJob);

$resPublicStats = apiRequest('/api/v1/stats', 'GET');
assertTest("Public GET /api/v1/stats returns aggregate metrics without private data", $resPublicStats['code'] === 200 && isset($resPublicStats['json']['data']['active_jobs']));

echo "\n====================================================================\n";
echo " API Route Authentication Audit Results: {$passed} Passed, {$failed} Failed\n";
echo "====================================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
