<?php
/**
 * Test Suite: Server-Side Role Enforcement & Admin Access Control
 * 
 * Mandate:
 * "Hide admin pages properly. Admin pages check the role on the server,
 *  not only by hiding the link."
 * 
 * Verifies:
 * 1. Static & architectural verification: All routes and controller methods enforced server-side.
 * 2. Unauthenticated (Guest) requests to admin pages return 302 Redirect to login or 401 Unauthorized.
 * 3. Authenticated Jobseeker requests to admin pages strictly return HTTP 403 Forbidden.
 * 4. Authenticated Recruiter requests to admin pages strictly return HTTP 403 Forbidden.
 * 5. Authenticated Admin requests to admin pages succeed with HTTP 200 OK.
 * 6. Direct state-changing POST mutations by non-admins return 403 Forbidden.
 * 7. Client role-spoofing attempts (?role=admin, payload {role: admin}, cookie tampering) are rejected.
 * 8. Sub-admin scoped permissions prevent unauthorized module access.
 * 9. Zero admin data, metrics, or template leakage to unauthorized visitors.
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

require_once __DIR__ . '/../../app/Core/Router.php';
require_once __DIR__ . '/../../app/Core/Session.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/JWTService.php';
require_once __DIR__ . '/../../app/Core/TwoFactorService.php';
require_once __DIR__ . '/../../app/Core/Controller.php';
require_once __DIR__ . '/../../app/Controllers/AdminController.php';
require_once __DIR__ . '/../../app/Services/AdminScopeService.php';

$passed = 0;
$failed = 0;
$total = 0;

function assertAdminRole(bool $condition, string $description, string $details = ''): void {
    global $passed, $failed, $total;
    $total++;
    if ($condition) {
        $passed++;
        echo "  [PASS] #{$total} - {$description}\n";
    } else {
        $failed++;
        echo "  [FAIL] #{$total} - {$description} " . ($details ? "| {$details}" : "") . "\n";
    }
}

function curlAdmin(string $path, string $method = 'GET', array $data = [], array $headers = [], string $cookie = ''): array {
    global $serverBaseUrl;
    $baseUrl = $serverBaseUrl ?: 'http://127.0.0.1:8000';
    $ch = curl_init($baseUrl . $path);
    
    $defaultHeaders = ['User-Agent: NexHire-Role-Audit/1.0'];
    $finalHeaders = array_merge($defaultHeaders, $headers);
    
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => $finalHeaders,
    ]);

    if (!empty($cookie)) {
        curl_setopt($ch, CURLOPT_COOKIE, $cookie);
    }

    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if (!empty($data)) {
            if (isset($headers['Content-Type']) && str_contains($headers['Content-Type'], 'x-www-form-urlencoded')) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
            } else {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
                $finalHeaders[] = 'Content-Type: application/json';
                curl_setopt($ch, CURLOPT_HTTPHEADER, $finalHeaders);
            }
        }
    }

    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    $headerText = substr($response ?: '', 0, $headerSize);
    $body = substr($response ?: '', $headerSize);

    return [
        'code'    => $httpCode,
        'headers' => $headerText,
        'body'    => $body,
        'json'    => json_decode($body, true),
    ];
}

// Ensure ephemeral self-contained HTTP test server is running against the active test/throwaway DB
$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$serverBaseUrl = $serverInfo['baseUrl'];

echo "\n============================================================\n";
echo " NEXHIRE TEST SUITE: Server-Side Admin Role Enforcement\n";
echo " Mandate: 'Hide admin pages properly. Admin pages check the\n";
echo " role on the server, not only by hiding the link.'\n";
echo "============================================================\n\n";

$db = getDB();

// Resolve deterministic self-contained test identities (seeded by SelfContainedTestBootstrap)
$seekerUser = $db->query("SELECT id, email, full_name, role FROM users WHERE email = 'audit_seeker@example.test' AND status = 'active' LIMIT 1")->fetch()
    ?: $db->query("SELECT id, email, full_name, role FROM users WHERE role = 'jobseeker' AND status = 'active' LIMIT 1")->fetch();
$recruiterUser = $db->query("SELECT id, email, full_name, role FROM users WHERE email = 'audit_rec_approved@example.test' AND status = 'active' LIMIT 1")->fetch()
    ?: $db->query("SELECT id, email, full_name, role FROM users WHERE role = 'recruiter' AND status = 'active' LIMIT 1")->fetch();
$adminUser = $db->query("SELECT id, email, full_name, role FROM users WHERE email = 'audit_admin@example.test' AND status = 'active' AND two_factor_enabled = 1 AND two_factor_secret IS NOT NULL LIMIT 1")->fetch()
    ?: $db->query("SELECT id, email, full_name, role FROM users WHERE role = 'admin' AND status = 'active' AND two_factor_enabled = 1 AND two_factor_secret IS NOT NULL LIMIT 1")->fetch();

$tempAdminRoleId = 0;
if (empty($adminUser)) {
    $encSec = TwoFactorService::encryptSecret('KFKBAHLKHYWP3TME', 'users.two_factor_secret');
    $tmpEmail = 'test_role_admin_' . bin2hex(random_bytes(3)) . '@local.test';
    $db->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, two_factor_enabled, two_factor_secret, session_version) VALUES (?, ?, ?, ?, 'admin', 'active', 1, 1, ?, 1)")
        ->execute(['Temp Role Admin', $tmpEmail, '98876' . random_int(10000, 99999), password_hash('AdminTest#2026!', PASSWORD_BCRYPT), $encSec]);
    $tempAdminRoleId = (int)$db->lastInsertId();
    $adminUser = $db->query("SELECT id, email, full_name, role FROM users WHERE id = {$tempAdminRoleId} LIMIT 1")->fetch();
    register_shutdown_function(function () use ($db, $tempAdminRoleId) {
        if ($tempAdminRoleId > 0) {
            try { $db->prepare("DELETE FROM users WHERE id = ?")->execute([$tempAdminRoleId]); } catch (\Throwable $e) {}
            foreach (glob(__DIR__ . '/../../writable/cache/*.cache') ?: [] as $cf) { @unlink($cf); }
        }
    });
}

assertAdminRole(!empty($seekerUser), "Seeker user found in active test database (#" . ($seekerUser['id'] ?? 0) . ")");
assertAdminRole(!empty($recruiterUser), "Recruiter user found in database (#{$recruiterUser['id']})");
assertAdminRole(!empty($adminUser), "Admin user found in database (#{$adminUser['id']})");

// Generate authoritative cryptographic JWT tokens for live HTTP testing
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

$adminJwt = \App\Core\JWTService::generate([
    'sub'       => (int)$adminUser['id'],
    'role'      => 'admin',
    'email'     => $adminUser['email'],
    'full_name' => $adminUser['full_name'],
], 3600);

// ============================================================
// 1. Runtime Router & Controller Enforcement Verification
// ============================================================
echo "\n--- 1. Runtime Router Middleware & Controller Construction ---\n";

// 1.1 Runtime Reflection on composed AdminController class
$adminRefl = new ReflectionClass(AdminController::class);
$constructor = $adminRefl->getConstructor();
$publicAdminMethods = array_values(array_filter(
    $adminRefl->getMethods(ReflectionMethod::IS_PUBLIC),
    static fn(ReflectionMethod $m): bool => $m->getDeclaringClass()->getName() === AdminController::class && $m->getName() !== '__construct'
));
assertAdminRole($constructor !== null, "AdminController defines explicit constructor");
assertAdminRole(count($publicAdminMethods) >= 150, "AdminController composes domain action methods via traits (" . count($publicAdminMethods) . " public actions)");

// 1.2 Runtime Router route registration audit: execute admin.php against live Router object
$testRouter = new Router();
$router = $testRouter;
require __DIR__ . '/../../app/Config/routes/admin.php';
$registeredRoutes = $testRouter->getRoutes();
$adminGetRoutes = [];
$routesMissingMiddleware = [];
$totalAdminRoutes = 0;

foreach ($registeredRoutes as $httpMethod => $routes) {
    foreach ($routes as $route) {
        $totalAdminRoutes++;
        $mw = $route['middleware'] ?? [];
        if (!in_array('auth', $mw, true) || !in_array('role:admin', $mw, true)) {
            $routesMissingMiddleware[] = "{$httpMethod} {$route['path']}";
        }
        if ($httpMethod === 'GET' && str_starts_with($route['path'], '/admin')) {
            $samplePath = preg_replace('/\{[a-zA-Z0-9_]+\}/', '1', $route['path']);
            $adminGetRoutes[$samplePath] = $route['name'] ?: $samplePath;
        }
    }
}

assertAdminRole($totalAdminRoutes >= 100, "Runtime Router registered {$totalAdminRoutes} admin routes");
assertAdminRole(empty($routesMissingMiddleware), "Every registered admin route enforces ['auth', 'role:admin'] at runtime", implode(', ', $routesMissingMiddleware));

// 1.3 Probe ALL registered GET /admin* routes over live HTTP as jobseeker -> must deny with 403
$unprotectedLiveGet = [];
foreach ($adminGetRoutes as $livePath => $routeName) {
    $res = curlAdmin($livePath, 'GET', [], ["Authorization: Bearer {$seekerJwt}"]);
    if ($res['code'] !== 403) {
        $unprotectedLiveGet[] = "{$livePath} (HTTP {$res['code']})";
    }
}
assertAdminRole(
    empty($unprotectedLiveGet),
    "All " . count($adminGetRoutes) . " registered GET /admin* routes reject jobseeker over live HTTP with HTTP 403",
    implode(', ', array_slice($unprotectedLiveGet, 0, 8))
);

// ============================================================
// 2. Unauthenticated Visitor (Guest) Access Verification
// ============================================================
echo "\n--- 2. Unauthenticated Visitor (Guest) Access Blocked ---\n";

$adminTestPaths = [
    '/admin',
    '/admin/dashboard',
    '/admin/users',
    '/admin/settings',
    '/admin/jobs',
    '/admin/subscriptions',
    '/admin/billing',
    '/admin/maintenance',
    '/admin/activity-log',
    '/admin/reports',
    '/admin/fraud-reports',
    '/admin/companies',
    '/admin/customization',
];

foreach ($adminTestPaths as $path) {
    $res = curlAdmin($path);
    assertAdminRole(
        in_array($res['code'], [302, 401, 403], true),
        "Guest directly accessing {$path} is redirected/blocked (HTTP {$res['code']})",
        "Expected 302/401/403, got {$res['code']}"
    );
    // Ensure no admin dashboard or sensitive content is leaked to guest
    assertAdminRole(!str_contains(strtolower($res['body']), 'admin dashboard overview'), "Guest response for {$path} contains no admin dashboard data");
}

// 2.2 Guest requesting with Accept: application/json returns 401 Unauthorized
$guestJsonRes = curlAdmin('/admin/users', 'GET', [], ['Accept: application/json']);
assertAdminRole($guestJsonRes['code'] === 401, "Guest requesting /admin/users with Accept: json returns HTTP 401 Unauthorized", "Got HTTP {$guestJsonRes['code']}");
assertAdminRole(isset($guestJsonRes['json']['error']), "Guest JSON response contains explicit authentication error");

// ============================================================
// 3. Authenticated Jobseeker Access Strictly Blocked (HTTP 403)
// ============================================================
echo "\n--- 3. Authenticated Jobseeker Access Blocked with HTTP 403 ---\n";

foreach ($adminTestPaths as $path) {
    $res = curlAdmin($path, 'GET', [], ["Authorization: Bearer {$seekerJwt}"]);
    assertAdminRole(
        $res['code'] === 403,
        "Jobseeker directly typing {$path} into address bar rejected with HTTP 403 Forbidden",
        "Got HTTP {$res['code']}"
    );
    // Assert no private admin management panels or tables leaked
    assertAdminRole(!str_contains(strtolower($res['body']), 'user management table') && !str_contains($res['body'], 'System Maintenance'), "Jobseeker response for {$path} does not leak admin UI");
}

// ============================================================
// 4. Authenticated Recruiter Access Strictly Blocked (HTTP 403)
// ============================================================
echo "\n--- 4. Authenticated Recruiter Access Blocked with HTTP 403 ---\n";

foreach ($adminTestPaths as $path) {
    $res = curlAdmin($path, 'GET', [], ["Authorization: Bearer {$recruiterJwt}"]);
    assertAdminRole(
        $res['code'] === 403,
        "Recruiter directly typing {$path} into address bar rejected with HTTP 403 Forbidden",
        "Got HTTP {$res['code']}"
    );
    assertAdminRole(!str_contains($res['body'], 'Financial Reports') && !str_contains($res['body'], 'database_backup'), "Recruiter response for {$path} does not leak admin reports/tools");
}

// ============================================================
// 5. Authenticated Admin Legitimate Access Allowed (HTTP 200)
// ============================================================
echo "\n--- 5. Authenticated Admin Legitimate Access Allowed (HTTP 200) ---\n";

$adminAllowedChecks = [
    '/admin'               => 'Dashboard',
    '/admin/dashboard'     => 'Dashboard',
    '/admin/users'         => 'Users',
    '/admin/jobs'          => 'Jobs',
    '/admin/customization' => 'Customization',
    '/admin/activity-log'  => 'Activity Log',
];

foreach ($adminAllowedChecks as $path => $expectedKeyword) {
    $res = curlAdmin($path, 'GET', [], ["Authorization: Bearer {$adminJwt}"]);
    assertAdminRole(
        $res['code'] === 200,
        "Admin user accessing {$path} allowed with HTTP 200 OK",
        "Got HTTP {$res['code']}"
    );
}

// ============================================================
// 6. Direct Mutation Endpoints Protected on the Server
// ============================================================
echo "\n--- 6. Direct State-Changing Mutation Endpoints Protected ---\n";

// 6.1 Jobseeker attempting to update user status via POST /admin/users/status
$resSeekerUserStatus = curlAdmin('/admin/users/status', 'POST', ['user_id' => $seekerUser['id'], 'status' => 'active'], ["Authorization: Bearer {$seekerJwt}"]);
assertAdminRole($resSeekerUserStatus['code'] === 403, "Jobseeker invoking POST /admin/users/status blocked with HTTP 403", "Got HTTP {$resSeekerUserStatus['code']}");

// 6.2 Recruiter attempting to approve a job via POST /admin/jobs/approve/1
$resRecruiterApproveJob = curlAdmin('/admin/jobs/approve/1', 'POST', [], ["Authorization: Bearer {$recruiterJwt}"]);
assertAdminRole($resRecruiterApproveJob['code'] === 403, "Recruiter invoking POST /admin/jobs/approve/1 blocked with HTTP 403", "Got HTTP {$resRecruiterApproveJob['code']}");

// 6.3 Jobseeker attempting to alter system settings via POST /admin/settings
$resSeekerSettings = curlAdmin('/admin/settings', 'POST', ['site_name' => 'Hacked Site'], ["Authorization: Bearer {$seekerJwt}"]);
assertAdminRole($resSeekerSettings['code'] === 403, "Jobseeker invoking POST /admin/settings blocked with HTTP 403", "Got HTTP {$resSeekerSettings['code']}");

// 6.4 Recruiter attempting database export via POST /admin/maintenance/db-export
$resRecruiterDbExport = curlAdmin('/admin/maintenance/db-export', 'POST', [], ["Authorization: Bearer {$recruiterJwt}"]);
assertAdminRole($resRecruiterDbExport['code'] === 403, "Recruiter invoking POST /admin/maintenance/db-export blocked with HTTP 403", "Got HTTP {$resRecruiterDbExport['code']}");

// 6.5 Guest attempting to delete a job via POST /admin/jobs/delete/1
$resGuestDeleteJob = curlAdmin('/admin/jobs/delete/1', 'POST');
assertAdminRole(in_array($resGuestDeleteJob['code'], [302, 401, 403], true), "Guest invoking POST /admin/jobs/delete/1 blocked or redirected", "Got HTTP {$resGuestDeleteJob['code']}");

// ============================================================
// 7. Client Role-Spoofing & Parameter Tampering Resistance
// ============================================================
echo "\n--- 7. Client Role-Spoofing & Parameter Tampering Resistance ---\n";

// 7.1 Query parameter spoofing (?role=admin)
$resQuerySpoof = curlAdmin('/admin/dashboard?role=admin', 'GET', [], ["Authorization: Bearer {$seekerJwt}"]);
assertAdminRole($resQuerySpoof['code'] === 403, "Jobseeker appending ?role=admin is still strictly rejected with HTTP 403", "Got HTTP {$resQuerySpoof['code']}");

// 7.2 Header spoofing (X-User-Role: admin, X-Role: admin)
$resHeaderSpoof = curlAdmin('/admin/dashboard', 'GET', [], [
    "Authorization: Bearer {$seekerJwt}",
    "X-User-Role: admin",
    "X-Role: admin",
    "X-Admin: true"
]);
assertAdminRole($resHeaderSpoof['code'] === 403, "Jobseeker sending fabricated X-User-Role headers rejected with HTTP 403", "Got HTTP {$resHeaderSpoof['code']}");

// 7.3 Cookie role tampering (Cookie: user_role=admin)
$resCookieSpoof = curlAdmin('/admin/dashboard', 'GET', [], [
    "Authorization: Bearer {$seekerJwt}"
], "user_role=admin; role=admin; is_admin=1");
assertAdminRole($resCookieSpoof['code'] === 403, "Jobseeker tampering with user_role cookie rejected with HTTP 403", "Got HTTP {$resCookieSpoof['code']}");

// ============================================================
// 8. Multi-Level Admin Scoping & Sub-Admin Module Restrictions
// ============================================================
echo "\n--- 8. Multi-Level Admin Scoping & Module Gating ---\n";

// Test AdminScopeService module access checks
AdminScopeService::setSessionScope('finance_admin', [
    'allowed_modules' => ['dashboard', 'reports', 'billing', 'subscriptions', 'refunds']
]);

assertAdminRole(AdminScopeService::canAccessModule('billing') === true, "finance_admin can access billing module");
assertAdminRole(AdminScopeService::canAccessModule('reports') === true, "finance_admin can access reports module");
assertAdminRole(AdminScopeService::canAccessModule('maintenance') === false, "finance_admin is BLOCKED from maintenance module");
assertAdminRole(AdminScopeService::canAccessModule('users') === false, "finance_admin is BLOCKED from users module");
assertAdminRole(AdminScopeService::canAccessModule('settings') === false, "finance_admin is BLOCKED from settings module");

AdminScopeService::setSessionScope('support_admin', [
    'allowed_modules' => ['dashboard', 'users', 'contacts', 'chatbot']
]);

assertAdminRole(AdminScopeService::canAccessModule('users') === true, "support_admin can access users module");
assertAdminRole(AdminScopeService::canAccessModule('billing') === false, "support_admin is BLOCKED from billing module");
assertAdminRole(AdminScopeService::canAccessModule('system') === false, "support_admin is BLOCKED from system module");

// Restore super admin scope
AdminScopeService::clearSessionScope();
assertAdminRole(AdminScopeService::canAccessModule('maintenance') === true, "Super admin has unconstrained access to maintenance module");
assertAdminRole(AdminScopeService::canAccessModule('settings') === true, "Super admin has unconstrained access to settings module");

echo "\n============================================================\n";
echo " TEST SUMMARY: Total: {$total} | Passed: {$passed} | Failed: {$failed}\n";
echo "============================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
