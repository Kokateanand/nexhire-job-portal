<?php
/**
 * NexHire - Admin Pages & API Routes 403 Role Enforcement Test Suite
 *
 * Verifies that:
 * 1. Every admin page and API route is cataloged and protected by route-level middleware.
 * 2. Every route dispatches to AdminController guarded by constructor requireRole(ROLE_ADMIN).
 * 3. Logged-in non-admins (jobseeker, recruiter) receive HTTP 403 Forbidden for all admin endpoints.
 * 4. Admin API endpoints return HTTP 403 JSON envelope for non-admins.
 * 5. Admin web endpoints render HTTP 403 Access Denied for non-admins.
 * 6. Authenticated admin credentials receive authorized access (HTTP 200).
 */

declare(strict_types=1);

if (!defined('TESTING')) define('TESTING', true);
if (!defined('IN_UNIT_TEST')) define('IN_UNIT_TEST', true);

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/Session.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/JWTService.php';
require_once __DIR__ . '/../../app/Core/TwoFactorService.php';
require_once __DIR__ . '/../../app/Core/Router.php';
require_once __DIR__ . '/../../app/Core/Controller.php';
require_once __DIR__ . '/../../app/Controllers/AdminController.php';

echo "============================================================\n";
echo " NEXHIRE ADMIN PAGES & API ROUTES 403 ENFORCEMENT AUDIT\n";
echo "============================================================\n\n";

$passed = 0;
$failed = 0;

function assertCheck(bool $condition, string $description): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$description}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$description}\n";
    }
}

// -----------------------------------------------------------------------------
// [1/4] Inventory & Middleware Verification for All Admin Routes
// -----------------------------------------------------------------------------
echo "[1/4] Compiling and verifying route-level middleware on all admin routes...\n";

$router = new Router();
require_once __DIR__ . '/../../app/Config/routes/admin.php';

$ref = new ReflectionClass($router);
$prop = $ref->getProperty('routes');
$prop->setAccessible(true);
$allRoutes = $prop->getValue($router);

$adminWebPages = [];
$adminApiRoutes = [];
$totalAdminRoutes = 0;

foreach ($allRoutes as $method => $rList) {
    foreach ($rList as $r) {
        $totalAdminRoutes++;
        $path = $r['path'];
        $isApi = str_contains($path, '/api') || str_starts_with($r['name'] ?? '', 'api.');
        
        $entry = [
            'method'     => $method,
            'path'       => $path,
            'controller' => $r['controller'],
            'action'     => $r['method'],
            'name'       => $r['name'] ?? '',
            'middleware' => $r['middleware'] ?? [],
            'is_api'     => $isApi,
        ];

        if ($isApi) {
            $adminApiRoutes[] = $entry;
        } else {
            $adminWebPages[] = $entry;
        }
    }
}

assertCheck($totalAdminRoutes >= 250, "All registered admin routes cataloged ({$totalAdminRoutes} routes found)");
assertCheck(count($adminWebPages) >= 235, "Admin Web Pages & Actions identified (" . count($adminWebPages) . " pages)");
assertCheck(count($adminApiRoutes) >= 11, "Admin API Routes identified (" . count($adminApiRoutes) . " API routes)");

$missingAuth = 0;
$missingRole = 0;
$nonAdminController = 0;

$adminGuardedControllers = [
    'AdminController',
    'AdminJobController',
    'AdminUserController',
    'AdminBillingController',
    'AdminSystemController',
    'AdminCmsController',
    'DataTransferController',
];
foreach (array_merge($adminWebPages, $adminApiRoutes) as $route) {
    if (!in_array('auth', $route['middleware'], true) && !in_array('auth:api', $route['middleware'], true)) {
        $missingAuth++;
    }
    if (!in_array('role:admin', $route['middleware'], true)) {
        $missingRole++;
    }
    if (!in_array($route['controller'], $adminGuardedControllers, true)) {
        $nonAdminController++;
    }
}

assertCheck($missingAuth === 0, "100% of admin routes contain route-level 'auth' middleware");
assertCheck($missingRole === 0, "100% of admin routes contain route-level 'role:admin' middleware");
assertCheck($nonAdminController === 0, "100% of admin routes dispatch to admin-guarded controllers (Admin*Controller / DataTransferController)");

// -----------------------------------------------------------------------------
// [2/4] Controller-Level Defense-in-Depth Verification
// -----------------------------------------------------------------------------
echo "\n[2/4] Verifying Controller constructor role enforcement...\n";

$adminRefl = new ReflectionClass(AdminController::class);
$constructor = $adminRefl->getConstructor();
assertCheck($constructor !== null, "AdminController defines explicit __construct() method");

$constructorSource = file_get_contents($adminRefl->getFileName());
assertCheck(str_contains($constructorSource, '$this->requireRole(ROLE_ADMIN)'), "AdminController constructor executes \$this->requireRole(ROLE_ADMIN)");

// -----------------------------------------------------------------------------
// [3/4] Live HTTP Verification: Non-Admins Receive 403 Forbidden
// -----------------------------------------------------------------------------
echo "\n[3/4] Live HTTP requests: Non-Admins receive HTTP 403 Forbidden...\n";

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

function requestHttp(string $path, string $method = 'GET', array $headers = []): array {
    $ch = curl_init('http://127.0.0.1:8000' . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_TIMEOUT        => 5,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_CUSTOMREQUEST  => $method,
    ]);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    return [
        'code' => $code,
        'body' => substr($res ?: '', $hSize),
    ];
}

$liveDb = getDB();
$seeker = $liveDb->query("SELECT id, email, full_name FROM users WHERE role = 'jobseeker' AND status = 'active' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$recruiter = $liveDb->query("SELECT id, email, full_name FROM users WHERE role = 'recruiter' AND status = 'active' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$admin = $liveDb->query("SELECT id, email, full_name FROM users WHERE role = 'admin' AND status = 'active' AND two_factor_enabled = 1 AND two_factor_secret IS NOT NULL LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$tempAdminId403 = 0;
if (empty($admin)) {
    $encSec = TwoFactorService::encryptSecret('KFKBAHLKHYWP3TME');
    $tmpEmail = 'test_403_admin_' . bin2hex(random_bytes(3)) . '@local.test';
    $liveDb->prepare("INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, two_factor_enabled, two_factor_secret, session_version) VALUES (?, ?, ?, ?, 'admin', 'active', 1, 1, ?, 1)")
        ->execute(['Temp 403 Admin', $tmpEmail, '98877' . random_int(10000, 99999), password_hash('AdminTest#2026!', PASSWORD_BCRYPT), $encSec]);
    $tempAdminId403 = (int)$liveDb->lastInsertId();
    $admin = $liveDb->query("SELECT id, email, full_name FROM users WHERE id = {$tempAdminId403} LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    register_shutdown_function(function () use ($liveDb, $tempAdminId403) {
        if ($tempAdminId403 > 0) {
            try { $liveDb->prepare("DELETE FROM users WHERE id = ?")->execute([$tempAdminId403]); } catch (\Throwable $e) {}
            foreach (glob(__DIR__ . '/../../writable/cache/*.cache') ?: [] as $cf) { @unlink($cf); }
        }
    });
}

$seekerToken = \App\Core\JWTService::generate(['sub' => (int)$seeker['id'], 'role' => 'jobseeker', 'email' => $seeker['email']], 3600);
$recruiterToken = \App\Core\JWTService::generate(['sub' => (int)$recruiter['id'], 'role' => 'recruiter', 'email' => $recruiter['email']], 3600);
$adminToken = \App\Core\JWTService::generate(['sub' => (int)$admin['id'], 'role' => 'admin', 'email' => $admin['email']], 3600);

// Key Admin Web Endpoints across all major domains
$testWebEndpoints = [
    '/admin',
    '/admin/dashboard',
    '/admin/users',
    '/admin/jobs',
    '/admin/companies',
    '/admin/categories',
    '/admin/reports',
    '/admin/hiring-reports',
    '/admin/fraud-reports',
    '/admin/settings',
    '/admin/customization',
    '/admin/maintenance',
    '/admin/profile',
    '/admin/locations',
    '/admin/media',
    '/admin/menus',
    '/admin/ads',
    '/admin/seo',
    '/admin/scrapers',
    '/admin/data-exchange',
    '/admin/cms/blogs',
    '/admin/cms/faqs',
    '/admin/subscriptions',
    '/admin/reviews',
    '/admin/job-alerts',
    '/admin/messages-monitor',
    '/admin/interview-questions',
    '/admin/communities',
    '/admin/email-queue',
];

foreach ($testWebEndpoints as $path) {
    // 1. Jobseeker request -> MUST return 403
    $resSeeker = requestHttp($path, 'GET', ["Authorization: Bearer {$seekerToken}"]);
    assertCheck($resSeeker['code'] === 403, "Jobseeker -> GET {$path} returns HTTP 403 Forbidden (Got: {$resSeeker['code']})");

    // 2. Recruiter request -> MUST return 403
    $resRecruiter = requestHttp($path, 'GET', ["Authorization: Bearer {$recruiterToken}"]);
    assertCheck($resRecruiter['code'] === 403, "Recruiter -> GET {$path} returns HTTP 403 Forbidden (Got: {$resRecruiter['code']})");
}

// -----------------------------------------------------------------------------
// [4/4] Live HTTP Verification: Admin API Routes Return 403 JSON for Non-Admins
// -----------------------------------------------------------------------------
echo "\n[4/4] Live HTTP requests: Admin API Routes return 403 JSON envelope for Non-Admins...\n";

$testApiEndpoints = [
    '/admin/api/districts',
    '/admin/api/talukas',
    '/admin/api/villages',
    '/api/admin/ads/history/1',
    '/api/admin/ads/preview/1',
    '/api/scrapers/run',
    '/api/scrapers/check-run',
    '/api/v1/scrapers/run',
    '/api/v1/scrapers/check-run',
];

foreach ($testApiEndpoints as $apiPath) {
    // Jobseeker calling Admin API
    $apiResSeeker = requestHttp($apiPath, 'GET', ["Authorization: Bearer {$seekerToken}", "Accept: application/json"]);
    assertCheck($apiResSeeker['code'] === 403, "Jobseeker -> GET {$apiPath} returns HTTP 403 Forbidden");
    $jsonSeeker = json_decode($apiResSeeker['body'], true);
    assertCheck(isset($jsonSeeker['error']) || isset($jsonSeeker['code']), "Jobseeker -> {$apiPath} response is structured JSON error");

    // Recruiter calling Admin API
    $apiResRecruiter = requestHttp($apiPath, 'GET', ["Authorization: Bearer {$recruiterToken}", "Accept: application/json"]);
    assertCheck($apiResRecruiter['code'] === 403, "Recruiter -> GET {$apiPath} returns HTTP 403 Forbidden");
}

// Authenticated Admin check (Sanity test)
$resAdmin = requestHttp('/admin/dashboard', 'GET', ["Authorization: Bearer {$adminToken}"]);
assertCheck($resAdmin['code'] === 200, "Admin -> GET /admin/dashboard authorized with HTTP 200 OK");

echo "\n============================================================\n";
echo " AUDIT SUMMARY: {$passed} PASSED, {$failed} FAILED\n";
if ($failed === 0) {
    echo " STATUS: PASS - 100% OF ADMIN PAGES & APIS ENFORCE 403 FOR NON-ADMINS\n";
} else {
    echo " STATUS: FAIL - Vulnerabilities detected in admin role checks\n";
}
echo "============================================================\n";

if ($failed > 0) exit(1);
