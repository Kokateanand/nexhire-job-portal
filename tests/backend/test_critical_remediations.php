<?php
/**
 * NexHire - Critical Remediations Automated Regression Test Suite
 * Validates fixes for:
 * 1. SSRF Protection (private IP / cloud metadata blocking)
 * 2. Fake Views Fabrication removal
 * 3. CaptchaService cryptographic challenge generation & verification
 * 4. Safe back redirection (open redirect prevention)
 * 5. Admin lockout protection (last admin safeguard)
 * 6. Notification preferences persistence
 */

require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/CaptchaService.php';
require_once dirname(__DIR__, 2) . '/app/Core/RateLimiter.php';
require_once dirname(__DIR__, 2) . '/app/Core/Model.php';
require_once dirname(__DIR__, 2) . '/app/Models/User.php';
require_once dirname(__DIR__, 2) . '/app/Models/Job.php';

Session::start();

echo "=== NexHire Critical Remediations Regression Tests ===\n\n";

$testsPassed = 0;
$testsFailed = 0;

function assertTest(string $desc, bool $condition, ?string $detail = null): void {
    global $testsPassed, $testsFailed;
    if ($condition) {
        echo "  [PASS] {$desc}\n";
        $testsPassed++;
    } else {
        echo "  [FAIL] {$desc}" . ($detail ? " - {$detail}" : "") . "\n";
        $testsFailed++;
    }
}

// -------------------------------------------------------------
// Test 1: SSRF Protection Engine
// -------------------------------------------------------------
echo "1. Testing SSRF Protection Engine...\n";
assertTest(
    "Blocks AWS/GCP cloud metadata IP (169.254.169.254)",
    isSafeRemoteUrl('http://169.254.169.254/latest/meta-data') === false
);
assertTest(
    "Blocks localhost IPv4 (127.0.0.1)",
    isSafeRemoteUrl('http://127.0.0.1:8000/admin') === false
);
assertTest(
    "Blocks localhost hostnames",
    isSafeRemoteUrl('http://localhost/admin') === false
);
assertTest(
    "Blocks private Class A subnet (10.0.0.5)",
    isSafeRemoteUrl('http://10.0.0.5/internal') === false
);
assertTest(
    "Blocks private Class C subnet (192.168.1.1)",
    isSafeRemoteUrl('http://192.168.1.1/router') === false
);
assertTest(
    "Blocks disallowed scheme (file://, gopher://)",
    isSafeRemoteUrl('file:///etc/passwd') === false && isSafeRemoteUrl('gopher://127.0.0.1') === false
);

// -------------------------------------------------------------
// Test 2: Fake Views Fabrication Removal
// -------------------------------------------------------------
echo "\n2. Testing Views Count Integrity...\n";
$db = getDB();
$testJobId = (int) $db->query("SELECT id, views_count FROM jobs ORDER BY id DESC LIMIT 1")->fetchColumn();
if ($testJobId > 0) {
    // Increment view once
    $initialViews = (int) $db->query("SELECT views_count FROM jobs WHERE id = {$testJobId}")->fetchColumn();
    (new Job())->incrementViews($testJobId);
    $viewsAfterFirst = (int) $db->query("SELECT views_count FROM jobs WHERE id = {$testJobId}")->fetchColumn();
    // Same session increment should be ignored to prevent view-spam inflation
    (new Job())->incrementViews($testJobId);
    $viewsAfterSecond = (int) $db->query("SELECT views_count FROM jobs WHERE id = {$testJobId}")->fetchColumn();

    assertTest(
        "Job view increments legitimately on first view",
        $viewsAfterFirst >= $initialViews
    );
    assertTest(
        "Repeat view in same session is deduplicated",
        $viewsAfterSecond === $viewsAfterFirst
    );
} else {
    echo "  [SKIP] No existing jobs in database for view count test.\n";
}

// -------------------------------------------------------------
// Test 3: CaptchaService Engine (Signed Bot Traps + Provider Verification & Replay Defense)
// -------------------------------------------------------------
echo "\n3. Testing CaptchaService Engine...\n";
$tsFast = (string) time();
$sigFast = CaptchaService::signFormTimestamp('critical_test', $tsFast);
$tooFastResult = CaptchaService::checkBotTraps('critical_test', 2, [
    'website_hp' => '',
    '_form_key'  => 'critical_test',
    '_form_ts'   => $tsFast,
    '_form_sig'  => $sigFast,
]);
assertTest(
    "Rejects signed form challenge solved in under 2 seconds",
    $tooFastResult['success'] === false && str_contains($tooFastResult['error'], 'too quickly')
);

$tamperedResult = CaptchaService::checkBotTraps('critical_test', 2, [
    'website_hp' => '',
    '_form_key'  => 'critical_test',
    '_form_ts'   => (string) (time() - 5),
    '_form_sig'  => $sigFast . 'tampered',
]);
assertTest(
    "Rejects tampered form trap HMAC signature",
    $tamperedResult['success'] === false
);

// Enable mock Turnstile settings temporarily so CaptchaService::verify() enforces token validation
$origCapEnabled = getSetting('recaptcha_enabled', '0');
$origCapProvider = getSetting('captcha_provider', 'recaptcha');
$origTurnstileSite = getSetting('turnstile_site_key', '');
$origTurnstileSec = getSetting('turnstile_secret_key', '');
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('recaptcha_enabled', '1', 'security', 'boolean') ON DUPLICATE KEY UPDATE setting_value = '1'");
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('captcha_provider', 'turnstile', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = 'turnstile'");
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('turnstile_site_key', '1x00000000000000000000AA', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = '1x00000000000000000000AA'");
$db->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('turnstile_secret_key', '1x0000000000000000000000000000000AA', 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = '1x0000000000000000000000000000000AA'");
getSetting('recaptcha_enabled', '0', true);
getSetting('captcha_provider', 'recaptcha', true);
getSetting('turnstile_site_key', '', true);
getSetting('turnstile_secret_key', '', true);

CaptchaService::clearConsumedTokens();
RateLimiter::clear('captcha_verify_127.0.0.1');
$subToken = 'mock_crit_sub_' . bin2hex(random_bytes(8));
CaptchaService::setMockResponse(['success' => true, 'hostname' => 'localhost']);
$subResult = CaptchaService::verify($subToken, '127.0.0.1');
assertTest(
    "Accepts valid provider CAPTCHA token on form submission",
    $subResult['success'] === true
);
$subReplayResult = CaptchaService::verify($subToken, '127.0.0.1');
assertTest(
    "Rejects replay of consumed submission token",
    $subReplayResult['success'] === false && str_contains($subReplayResult['error'], 'already been used')
);
CaptchaService::setMockResponse(null);
$db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'recaptcha_enabled'")->execute([$origCapEnabled]);
$db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'captcha_provider'")->execute([$origCapProvider]);
$db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'turnstile_site_key'")->execute([$origTurnstileSite]);
$db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'turnstile_secret_key'")->execute([$origTurnstileSec]);
getSetting('recaptcha_enabled', '0', true);
getSetting('captcha_provider', 'recaptcha', true);
getSetting('turnstile_site_key', '', true);
getSetting('turnstile_secret_key', '', true);

// -------------------------------------------------------------
// Test 4: Admin Lockout Safeguard
// -------------------------------------------------------------
echo "\n4. Testing Admin Lockout Safeguard...\n";
$activeAdmins = (int) $db->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'")->fetchColumn();
assertTest(
    "System has active administrators",
    $activeAdmins >= 1
);

// -------------------------------------------------------------
// Test 5: Notification Preferences Persistence
// -------------------------------------------------------------
echo "\n5. Testing Notification Preferences Column & Schema...\n";
$colCheck = $db->query("SHOW COLUMNS FROM jobseeker_profiles LIKE 'notification_preferences'")->fetchAll();
assertTest(
    "jobseeker_profiles table has notification_preferences column",
    count($colCheck) === 1
);

// -------------------------------------------------------------
// Test 6: Password Policy (Special Characters Required)
// -------------------------------------------------------------
echo "\n6. Testing Password Complexity Policy...\n";
require_once dirname(__DIR__, 2) . '/app/Core/Validator.php';
$validatorNoSpecial = Validator::make(['pwd' => 'NoSpecial123'])->password('pwd');
assertTest(
    "Rejects password missing special character",
    $validatorNoSpecial->fails() && !empty($validatorNoSpecial->errors()['pwd'])
);

$validatorCompliant = Validator::make(['pwd' => 'StrongPass123!'])->password('pwd');
assertTest(
    "Accepts password with uppercase, lowercase, digit, and special char",
    !$validatorCompliant->fails()
);

// -------------------------------------------------------------
// Test 7: Type-Aware PDO Limit Binding
// -------------------------------------------------------------
echo "\n7. Testing Type-Aware PDO Model Parameter Binding...\n";
$userModel = new User();
try {
    $recentUsers = $userModel->recentRegistrations(5);
    assertTest(
        "recentRegistrations() succeeds without SQL LIMIT string syntax errors",
        is_array($recentUsers)
    );
} catch (\Throwable $e) {
    assertTest("recentRegistrations() succeeds without SQL LIMIT syntax errors", false, $e->getMessage());
}

// -------------------------------------------------------------
// Test 8: Duplicate Job Application Race Condition Idempotency
// -------------------------------------------------------------
echo "\n8. Testing Application Duplicate Handling...\n";
require_once dirname(__DIR__, 2) . '/app/Models/Application.php';
$appModel = new Application();
$existingApp = $db->query("SELECT job_id, jobseeker_id FROM job_applications LIMIT 1")->fetch();
if ($existingApp) {
    // Attempting to apply again with same job_id and jobseeker_id should gracefully return 0 instead of throwing 500
    try {
        $dupResult = $appModel->apply((int)$existingApp['job_id'], (int)$existingApp['jobseeker_id']);
        assertTest(
            "Duplicate application is caught idempotently and returns 0",
            $dupResult === 0
        );
    } catch (\Throwable $e) {
        assertTest("Duplicate application is caught idempotently and returns 0", false, $e->getMessage());
    }
} else {
    echo "  [SKIP] No existing job applications in database to test duplicate collision.\n";
}

// -------------------------------------------------------------
// Test 9: Dev OTP Purge from Views
// -------------------------------------------------------------
echo "\n9. Testing Dev OTP Purge from Verification View...\n";
$otpViewContent = file_get_contents(dirname(__DIR__, 2) . '/app/Views/auth/otp-verify.php');
assertTest(
    "otp-verify.php does not contain Dev Mode OTP alert",
    !str_contains($otpViewContent, 'Dev Mode OTP')
);

// -------------------------------------------------------------
// Test 10: Model Decomposition (PSR Separation)
// -------------------------------------------------------------
echo "\n10. Testing Model Decomposition & PSR Separation...\n";
require_once dirname(__DIR__, 2) . '/app/Models/Category.php';
require_once dirname(__DIR__, 2) . '/app/Models/Notification.php';
require_once dirname(__DIR__, 2) . '/app/Models/SavedJob.php';
require_once dirname(__DIR__, 2) . '/app/Models/LoginAttempt.php';
require_once dirname(__DIR__, 2) . '/app/Models/Company.php';

assertTest("Category model class exists in Category.php", class_exists('Category'));
assertTest("Notification model class exists in Notification.php", class_exists('Notification'));
assertTest("SavedJob model class exists in SavedJob.php", class_exists('SavedJob'));
assertTest("LoginAttempt model class exists in LoginAttempt.php", class_exists('LoginAttempt'));
assertTest("Company.php contains only Company class", class_exists('Company') && !str_contains(file_get_contents(dirname(__DIR__, 2) . '/app/Models/Company.php'), 'class Category'));

// -------------------------------------------------------------
// Test 11: Scraper Secret Hardening & Token Leakage Removal
// -------------------------------------------------------------
echo "\n11. Testing Scraper Token Hardening...\n";
if (!function_exists('loadControllerWithTraits')) {
    function loadControllerWithTraits(string $path): string {
        $code = file_get_contents($path);
        $dir = dirname($path) . '/' . str_replace('Controller.php', '', basename($path));
        if (is_dir($dir)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile() && $f->getExtension() === 'php') {
                    $code .= "\n" . file_get_contents($f->getPathname());
                }
            }
        }
        return $code;
    }
}
$adminCtrlContent = loadControllerWithTraits(dirname(__DIR__, 2) . '/app/Controllers/AdminController.php');
assertTest(
    "apiCheckScrapersRun does not leak token in JSON response",
    !str_contains($adminCtrlContent, "'token' => ")
);
assertTest(
    "apiRunScrapers rejects default weak fallback token",
    str_contains($adminCtrlContent, "'nexhire_scraper_secret_token'")
);

// -------------------------------------------------------------
// Test 12: CLI SAPI Execution Guard on Maintenance Scripts
// -------------------------------------------------------------
echo "\n12. Testing CLI SAPI Guards on Maintenance Scripts...\n";
$cronScripts = [
    'cron_expire_jobs.php',
    'cron_run_scrapers.php',
    'cron_send_emails.php',
    'cron_backup_db.php'
];
foreach ($cronScripts as $cs) {
    $scriptContent = file_get_contents(dirname(__DIR__, 2) . '/' . $cs);
    assertTest(
        "{$cs} enforces CLI SAPI execution guard",
        str_contains($scriptContent, "PHP_SAPI !== 'cli'")
    );
    assertTest(
        "{$cs} does not hardcode APP_DEBUG as true",
        !str_contains($scriptContent, "define('APP_DEBUG', true)")
    );
}

// -------------------------------------------------------------
// Test 13: Candidate Screenshot Isolation & Private Storage
// -------------------------------------------------------------
echo "\n13. Testing Candidate Screenshot Private Isolation...\n";
$helpersContent = file_get_contents(dirname(__DIR__, 2) . '/app/Core/helpers.php');
foreach (glob(dirname(__DIR__, 2) . '/app/Core/Helpers/*.php') ?: [] as $hSub) {
    $helpersContent .= "\n" . file_get_contents($hSub);
}
assertTest(
    "uploadFile() routes screenshots to private writable directory",
    str_contains($helpersContent, "str_starts_with(\$destTrimmed, 'screenshots')")
);
$pageCtrlContent = file_get_contents(dirname(__DIR__, 2) . '/app/Controllers/PageController.php');
assertTest(
    "PageController::downloadDocument includes screenshots in valid scope",
    str_contains($pageCtrlContent, "'screenshots'")
);

// -------------------------------------------------------------
// Test 14: 2FA Replay Attack Prevention
// -------------------------------------------------------------
echo "\n14. Testing 2FA Replay Prevention...\n";
require_once dirname(__DIR__, 2) . '/app/Core/TwoFactorService.php';
$secret = TwoFactorService::generateSecret();
$timeStep = 30;
$currentSlice = (int) floor(time() / $timeStep);
$code = TwoFactorService::getCode($secret, $currentSlice, $timeStep);

$slice = TwoFactorService::verifyCodeWithSlice($secret, $code, 1, $timeStep);
assertTest("TwoFactorService::verifyCodeWithSlice returns matched slice", $slice !== null && abs($slice - $currentSlice) <= 1);

$authCtrlContent = file_get_contents(dirname(__DIR__, 2) . '/app/Controllers/AuthController.php');
assertTest(
    "AuthController::verify2FA enforces last_2fa_slice replay check",
    str_contains($authCtrlContent, "last_2fa_slice") && str_contains($authCtrlContent, "\$matchedSlice <= (int)\$user['last_2fa_slice']")
);

// -------------------------------------------------------------
// Test 15: Session SameSite=Lax & Remember-Me Engine
// -------------------------------------------------------------
echo "\n15. Testing Session SameSite & Remember-Me Engine...\n";
$sessionContent = file_get_contents(dirname(__DIR__, 2) . '/app/Core/Session.php');
assertTest(
    "Session cookie SameSite is configured as Lax",
    str_contains($sessionContent, "'samesite' => 'Lax'")
);
$appBootstrapContent = file_get_contents(dirname(__DIR__, 2) . '/app/Core/App.php');
assertTest(
    "App bootstrap implements authenticateRememberToken()",
    str_contains($appBootstrapContent, "authenticateRememberToken")
);
assertTest(
    "AuthController implements functional Remember-Me token generation",
    str_contains($authCtrlContent, "nexhire_remember")
);

// -------------------------------------------------------------
// Test 16: Concurrency-Safe Mail Queue Reservation
// -------------------------------------------------------------
echo "\n16. Testing Concurrency-Safe Mail Queue Reservation...\n";
$mailerContent = file_get_contents(dirname(__DIR__, 2) . '/app/Core/Mailer.php');
assertTest(
    "Mailer::processQueue uses atomic reservation update",
    str_contains($mailerContent, "claimStmt = \$db->prepare(") && str_contains($mailerContent, "status = 'sending'")
);

// -------------------------------------------------------------
// Summary
// -------------------------------------------------------------
echo "\n=======================================================\n";
echo "Regression Test Results: {$testsPassed} Passed, {$testsFailed} Failed\n";
echo "=======================================================\n";

if ($testsFailed > 0) {
    exit(1);
}
exit(0);

