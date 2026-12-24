<?php
/**
 * NexHire - DoS, Load Hardening, Lazy Sessions, Bounded Cleanup, Emergency Mode
 * and Admin Break-Glass CLI Verification Suite
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only.\n");
    exit(1);
}

$root = dirname(__DIR__, 2);
require_once $root . '/app/Config/constants.php';
require_once $root . '/app/Config/database.php';
require_once $root . '/app/Core/Crypto.php';
require_once $root . '/app/Core/Cache.php';
require_once $root . '/app/Core/Session.php';
require_once $root . '/app/Core/RateLimiter.php';
require_once $root . '/app/Core/Helpers/CoreUtilityHelpers.php';
require_once $root . '/app/Core/Helpers/SettingsSecurityHelpers.php';
require_once $root . '/app/Core/CaptchaService.php';
require_once $root . '/app/Core/SettingsRegistry.php';
require_once $root . '/app/Core/PageCache.php';
require_once $root . '/app/Core/Model.php';
require_once $root . '/app/Core/Validator.php';
require_once $root . '/app/Models/User.php';

$passed = 0;
$failed = 0;
function checkAssert(string $name, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$name}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$name}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    }
}

echo "====================================================================\n";
echo " NEXHIRE LOAD / DOS / EMERGENCY / RECOVERY VERIFICATION SUITE\n";
echo "====================================================================\n\n";

// -----------------------------------------------------------------------------
// 1. Progressive Slow-Down, Global Limit & Concurrency Worker Slots
// -----------------------------------------------------------------------------
echo "[1/5] Progressive Slow-Down, Global Limit & Concurrency Slot Guard...\n";

RateLimiter::$allowTestSlowdown = true;
$delayLow  = RateLimiter::applyProgressiveDelay(2, 10, 200); // 20% -> 0ms
$delayMid  = RateLimiter::applyProgressiveDelay(6, 10, 200); // 60% -> 80ms
$tHigh0    = microtime(true);
$delayHigh = RateLimiter::applyProgressiveDelay(9, 10, 120); // 90% -> 120ms
$elapsedHi = (microtime(true) - $tHigh0) * 1000;
RateLimiter::$allowTestSlowdown = false;

checkAssert("Progressive slow-down returns 0ms below 60% quota", $delayLow === 0);
checkAssert("Progressive slow-down triggers 80ms delay at 60% quota", $delayMid === 80);
checkAssert("Progressive slow-down sleeps up to cap near quota (>=90%)", $delayHigh === 120 && $elapsedHi >= 100.0, "elapsed={$elapsedHi}ms");

$gScope = 'test_global_' . uniqid();
checkAssert("Global limit allows requests under global ceiling", RateLimiter::checkGlobal($gScope, 2, 60) && RateLimiter::checkGlobal($gScope, 2, 60));
checkAssert("Global limit blocks 3rd request across all IPs", !RateLimiter::checkGlobal($gScope, 2, 60));
RateLimiter::clearIdentifier('global_' . $gScope);

// Cross-process concurrency slot saturation test
$slotScope = 'test_slot_' . uniqid();
$holderCode = sprintf(<<<'PHP'
<?php
require_once %s;
$scope = $argv[1];
$ok1 = RateLimiter::acquireConcurrencySlot($scope, 1);
echo $ok1 ? "HELD\n" : "DENIED\n";
flush();
sleep(2);
PHP, var_export($root . '/app/Core/RateLimiter.php', true));
$holderFile = sys_get_temp_dir() . '/_slot_holder_' . bin2hex(random_bytes(4)) . '.php';
file_put_contents($holderFile, $holderCode);
$pipes = [];
$proc = proc_open('php ' . escapeshellarg($holderFile) . ' ' . escapeshellarg($slotScope), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
$line = trim((string)fgets($pipes[1]));
checkAssert("Child process acquired concurrency slot=1", $line === 'HELD', "got={$line}");
checkAssert("Parent blocked from acquiring exhausted concurrency slot (would trigger 503)", !RateLimiter::acquireConcurrencySlot($slotScope, 1));
proc_wait_or_close:
fclose($pipes[1]);
fclose($pipes[2]);
proc_close($proc);
@unlink($holderFile);
checkAssert("Slot becomes immediately available after child exits cleanly", RateLimiter::acquireConcurrencySlot($slotScope, 1));
RateLimiter::releaseConcurrencySlot($slotScope);
foreach (glob($root . '/writable/rate_limits/slots/slot_' . $slotScope . '*.lock') ?: [] as $lf) {
    @unlink($lf);
}

// -----------------------------------------------------------------------------
// 2. Bounded Cleanup Proof for writable/rate_limits & writable/session
// -----------------------------------------------------------------------------
echo "\n[2/5] Bounded Folder Cleanup Proof...\n";
$rlDir   = $root . '/writable/rate_limits';
$sessDir = $root . '/writable/session';
if (!is_dir($rlDir)) mkdir($rlDir, 0755, true);
if (!is_dir($sessDir)) mkdir($sessDir, 0755, true);

// Clear any leftovers first cleanly
foreach (glob($rlDir . '/rl_bounded_test_*.json') ?: [] as $f) @unlink($f);
foreach (glob($sessDir . '/sess_bounded_test_*') ?: [] as $f) @unlink($f);

for ($i = 0; $i < 220; $i++) {
    $fpRl = $rlDir . "/rl_bounded_test_{$i}.json";
    file_put_contents($fpRl, json_encode(['count' => 1, 'expire' => time() + 600]));
    @touch($fpRl, time() - 300 + $i);

    $fpSess = $sessDir . "/sess_bounded_test_{$i}";
    file_put_contents($fpSess, 'dummy|s:1:"x";');
    @touch($fpSess, time() - 300 + $i);
}

$rlRes = RateLimiter::cleanup(500, 120, 86400);
$sessRes = Session::cleanupDirectory(500, 120, 86400);
$rlLeft = count(glob($rlDir . '/*.json') ?: []);
$sessLeft = count(glob($sessDir . '/sess_*') ?: []);

checkAssert("RateLimiter::cleanup bounded remaining files <= 120 (actual={$rlLeft})", $rlLeft <= 120 && ($rlRes['deleted_overflow'] ?? 0) > 0);
checkAssert("Session::cleanupDirectory bounded remaining files <= 120 (actual={$sessLeft})", $sessLeft <= 120 && ($sessRes['deleted_overflow'] ?? 0) > 0);

// Clean up bounded test dummies
foreach (glob($rlDir . '/rl_bounded_test_*.json') ?: [] as $f) @unlink($f);
foreach (glob($sessDir . '/sess_bounded_test_*') ?: [] as $f) @unlink($f);

// -----------------------------------------------------------------------------
// 3. Emergency Mode Strict Enforcement (Rate Limits + Reg Pause + Strict CAPTCHA)
// -----------------------------------------------------------------------------
echo "\n[3/5] Security Emergency Mode & Fail-Closed OTP CAPTCHA...\n";
try {
    RateLimiter::setEmergencyModeFlag(true);
    checkAssert("RateLimiter::isEmergencyMode() activates immediately via flag", RateLimiter::isEmergencyMode());
    checkAssert("CaptchaService::isEnabled() forced ON during Emergency Mode", CaptchaService::isEnabled());

    $emCap = CaptchaService::verify('', '198.51.100.5');
    checkAssert("CaptchaService::verify() fails closed on empty token during Emergency Mode", ($emCap['success'] ?? true) === false);

    // Check login tightening in Emergency Mode: user max=10 becomes intdiv(10,2)=5
    $emUser = 'em_user_' . uniqid() . '@example.com';
    $_SERVER['REMOTE_ADDR'] = '198.51.100.144';
    $allowedCount = 0;
    for ($a = 0; $a < 8; $a++) {
        if (RateLimiter::checkLogin($emUser, 10, 900, 30, 900)) {
            $allowedCount++;
        }
    }
    checkAssert("Emergency Mode halves login user limit from 10 to 5 (allowed={$allowedCount})", $allowedCount === 5);
    RateLimiter::clearLogin($emUser);
} finally {
    RateLimiter::setEmergencyModeFlag(false);
}
checkAssert("RateLimiter::isEmergencyMode() cleared cleanly", !RateLimiter::isEmergencyMode());

// Verify APP_ENV=production fail-closed CAPTCHA on OTP verify/resend endpoints
$otpProdWorker = sprintf(<<<'PHP'
<?php
define('APP_ENV', 'production');
putenv('APP_ENV=production');
$_ENV['APP_ENV'] = 'production';
$_SERVER['APP_ENV'] = 'production';
require_once %s;
require_once %s;
require_once %s;
require_once %s;
$r = CaptchaService::verify('');
echo json_encode($r);
PHP,
    var_export($root . '/app/Config/constants.php', true),
    var_export($root . '/app/Core/Helpers/SettingsSecurityHelpers.php', true),
    var_export($root . '/app/Core/RateLimiter.php', true),
    var_export($root . '/app/Core/CaptchaService.php', true)
);
$otpWFile = sys_get_temp_dir() . '/_otp_prod_check_' . bin2hex(random_bytes(4)) . '.php';
file_put_contents($otpWFile, $otpProdWorker);
$prodJson = json_decode((string)shell_exec('php ' . escapeshellarg($otpWFile)), true) ?: [];
@unlink($otpWFile);
checkAssert("APP_ENV=production CaptchaService::verify('') fails closed", ($prodJson['success'] ?? true) === false);

// -----------------------------------------------------------------------------
// 4. Live Apache Lazy Session + Full PageCache Verification (if localhost:8089 up)
// -----------------------------------------------------------------------------
echo "\n[4/5] Live HTTP Lazy Session & PageCache Verification...\n";
$pingCh = curl_init('http://127.0.0.1:8089/api/v1/ping');
curl_setopt_array($pingCh, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 3]);
curl_exec($pingCh);
$pingCode = (int)curl_getinfo($pingCh, CURLINFO_HTTP_CODE);
curl_close($pingCh);

if ($pingCode === 200) {
    PageCache::purgeAll();
    foreach (glob($sessDir . '/sess_*') ?: [] as $sf) @unlink($sf);

    $urls = ['/', '/jobs?q=engineer', '/jobs/senior-php-backend-engineer-audit', '/api/v1/jobs'];
    $hitStatuses = [];
    $cookiesSeen = 0;
    foreach ($urls as $u) {
        // 1st hit + 2nd hit
        for ($pass = 1; $pass <= 2; $pass++) {
            $ch = curl_init('http://127.0.0.1:8089' . $u);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 5]);
            $raw = (string)curl_exec($ch);
            $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
            curl_close($ch);
            $hdr = substr($raw, 0, $hs);
            if (preg_match('/^Set-Cookie:/mi', $hdr)) {
                $cookiesSeen++;
            }
            if ($pass === 2 && preg_match('/^X-Page-Cache:\s*(.+)$/mi', $hdr, $m)) {
                $hitStatuses[$u] = trim($m[1]);
            }
        }
    }
    $sessCreated = count(glob($sessDir . '/sess_*') ?: []);
    checkAssert("Zero Set-Cookie headers sent across public/job-detail/API requests", $cookiesSeen === 0, "cookies={$cookiesSeen}");
    checkAssert("Zero session files created in writable/session across public/API hits", $sessCreated === 0, "sess={$sessCreated}");
    checkAssert("Home / served from PageCache HIT on repeat visit", ($hitStatuses['/'] ?? '') === 'HIT', json_encode($hitStatuses));
    checkAssert("/jobs?q=engineer served from PageCache HIT on repeat visit", ($hitStatuses['/jobs?q=engineer'] ?? '') === 'HIT', json_encode($hitStatuses));
    checkAssert("Job detail /jobs/{slug} served from PageCache HIT on repeat visit", ($hitStatuses['/jobs/senior-php-backend-engineer-audit'] ?? '') === 'HIT', json_encode($hitStatuses));
} else {
    echo "  [INFO] Live Apache :8089 not active; skipping HTTP portion.\n";
}

// -----------------------------------------------------------------------------
// 5. Admin Break-Glass CLI Script (bin/admin_recovery.php) End-to-End Test
// -----------------------------------------------------------------------------
echo "\n[5/5] Admin Break-Glass CLI (bin/admin_recovery.php) Recovery Test...\n";
$pdoRec = getDB();
$testAdminEmail = 'breakglass_' . bin2hex(random_bytes(3)) . '@loadtest.nexhire.local';
$oldHash = password_hash('OldLockedPass!123', PASSWORD_BCRYPT, ['cost' => 10]);
$pdoRec->prepare("
    INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified_at, mobile_verified_at, two_factor_enabled, two_factor_secret, admin_tier)
    VALUES ('Breakglass Test', ?, '9811122233', ?, 'admin', 'suspended', NOW(), NOW(), 1, 'TESTSECRET123456', 'super_admin')
")->execute([$testAdminEmail, $oldHash]);
$testAdminId = (int)$pdoRec->lastInsertId();
$pdoRec->prepare("INSERT INTO login_attempts (identifier, ip_address, attempted_at) VALUES (?, '198.51.100.77', NOW())")->execute([$testAdminEmail]);

// Save original settings to restore after test
$origSettings = $pdoRec->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ('security_emergency_mode','recaptcha_enabled','captcha_localhost_bypass')")->fetchAll(PDO::FETCH_KEY_PAIR);

try {
    RateLimiter::setEmergencyModeFlag(true);
    $pdoRec->exec("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('security_emergency_mode','1','security','boolean') ON DUPLICATE KEY UPDATE setting_value='1'");

    $newRecoveryPass = 'RecoveredBreakGlass_2026_99';
    $cmd = 'php ' . escapeshellarg($root . '/bin/admin_recovery.php')
        . ' --email=' . escapeshellarg($testAdminEmail)
        . ' --reset-password --password=' . escapeshellarg($newRecoveryPass)
        . ' --disable-2fa --disable-emergency --unlock';
    exec($cmd, $recOut, $recExit);

    checkAssert("bin/admin_recovery.php exited cleanly (code=0)", $recExit === 0, implode("\n", $recOut));
    $afterAdm = $pdoRec->prepare("SELECT password_hash, status, two_factor_enabled, two_factor_secret, session_version FROM users WHERE id = ?");
    $afterAdm->execute([$testAdminId]);
    $row = $afterAdm->fetch(PDO::FETCH_ASSOC) ?: [];

    checkAssert("Break-glass password updated & verifies cleanly", !empty($row['password_hash']) && password_verify($newRecoveryPass, (string)$row['password_hash']));
    checkAssert("Break-glass activated suspended admin account", ($row['status'] ?? '') === 'active');
    checkAssert("Break-glass disabled 2FA and wiped TOTP secret", (int)($row['two_factor_enabled'] ?? 1) === 0 && array_key_exists('two_factor_secret', $row) && $row['two_factor_secret'] === null);
    checkAssert("Break-glass disabled Security Emergency Mode flag", !RateLimiter::isEmergencyMode());
    $attLeft = (int)$pdoRec->query("SELECT COUNT(*) FROM login_attempts WHERE identifier = " . $pdoRec->quote($testAdminEmail))->fetchColumn();
    checkAssert("Break-glass cleared brute-force login_attempts rows", $attLeft === 0);
} finally {
    foreach ($origSettings as $sk => $sv) {
        $pdoRec->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = ?")->execute([$sv, $sk]);
    }
    RateLimiter::setEmergencyModeFlag(($origSettings['security_emergency_mode'] ?? '0') === '1');
    $pdoRec->prepare("DELETE FROM activity_log WHERE user_id = ? AND action = 'admin_break_glass_recovery'")->execute([$testAdminId]);
    $pdoRec->prepare("DELETE FROM login_attempts WHERE identifier = ?")->execute([$testAdminEmail]);
    $pdoRec->prepare("DELETE FROM users WHERE id = ?")->execute([$testAdminId]);
    SettingsRegistry::invalidateCache();
}

echo "\n====================================================================\n";
echo " SUMMARY: {$passed} PASSED, {$failed} FAILED\n";
echo "====================================================================\n";
exit($failed === 0 ? 0 : 1);
