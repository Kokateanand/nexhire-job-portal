<?php
/**
 * NexHire - Admin Break-Glass CLI Recovery Tool
 *
 * Strictly CLI-only emergency utility for Hostinger SSH/Terminal recovery when an
 * administrator is locked out by a forgotten password, lost 2FA device, broken CAPTCHA
 * configuration, brute-force lockout, or Security Emergency Mode.
 *
 * Usage examples:
 *   php bin/admin_recovery.php --status
 *   php bin/admin_recovery.php --email=admin@yourdomain.com --reset-password --password="StrongPassword!2026"
 *   php bin/admin_recovery.php --email=admin@yourdomain.com --disable-2fa
 *   php bin/admin_recovery.php --reset-captcha --clear-keys
 *   php bin/admin_recovery.php --disable-emergency --unlock
 *   php bin/admin_recovery.php --email=admin@yourdomain.com --all --generate
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: bin/admin_recovery.php can only be executed from CLI.\n");
}

$rootPath = dirname(__DIR__);

// Parse CLI flags safely
$opts = [
    'help'              => false,
    'status'            => false,
    'email'             => '',
    'reset-password'    => false,
    'password'          => '',
    'generate'          => false,
    'disable-2fa'       => false,
    'reset-captcha'     => false,
    'clear-keys'        => false,
    'disable-emergency' => false,
    'unlock'            => false,
    'all'               => false,
];

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--help' || $arg === '-h') {
        $opts['help'] = true;
    } elseif ($arg === '--status') {
        $opts['status'] = true;
    } elseif ($arg === '--reset-password') {
        $opts['reset-password'] = true;
    } elseif ($arg === '--generate') {
        $opts['generate'] = true;
    } elseif ($arg === '--disable-2fa') {
        $opts['disable-2fa'] = true;
    } elseif ($arg === '--reset-captcha') {
        $opts['reset-captcha'] = true;
    } elseif ($arg === '--clear-keys') {
        $opts['clear-keys'] = true;
    } elseif ($arg === '--disable-emergency') {
        $opts['disable-emergency'] = true;
    } elseif ($arg === '--unlock') {
        $opts['unlock'] = true;
    } elseif ($arg === '--all') {
        $opts['all'] = true;
    } elseif (str_contains($arg, '=') && str_starts_with($arg, '--')) {
        [$k, $v] = explode('=', substr($arg, 2), 2);
        if (array_key_exists($k, $opts) && is_string($opts[$k])) {
            $opts[$k] = trim($v);
        }
    }
}

$printUsage = static function (): void {
    echo "NexHire Admin Break-Glass Recovery CLI\n";
    echo "-------------------------------------\n";
    echo "Usage:\n";
    echo "  php bin/admin_recovery.php [OPTIONS]\n\n";
    echo "Options:\n";
    echo "  --status                 Show admin accounts, CAPTCHA, Emergency Mode & lockout state\n";
    echo "  --email=EMAIL            Target admin email address\n";
    echo "  --reset-password         Reset target admin password (use --password=... or --generate)\n";
    echo "  --password=PASS          New password (min 10 chars, upper+lower+digit+special recommended)\n";
    echo "  --generate               Generate a strong random password automatically\n";
    echo "  --disable-2fa            Disable 2FA and clear TOTP secret/recovery codes for target admin\n";
    echo "  --reset-captcha          Disable CAPTCHA & localhost bypass in DB settings (clear cache)\n";
    echo "  --clear-keys             Also wipe DB CAPTCHA site/secret override keys when resetting CAPTCHA\n";
    echo "  --disable-emergency      Disable Security Emergency Mode and clear emergency_mode.flag\n";
    echo "  --unlock                 Clear brute-force login_attempts and RateLimiter lockouts\n";
    echo "  --all                    Perform full recovery (password + 2FA + CAPTCHA + emergency + unlock)\n";
    echo "  -h, --help               Show this help text\n\n";
};

if ($opts['help']) {
    $printUsage();
    exit(0);
}

$anyMutation = $opts['reset-password'] || $opts['disable-2fa'] || $opts['reset-captcha'] || $opts['disable-emergency'] || $opts['unlock'] || $opts['all'];
if (!$opts['status'] && !$anyMutation) {
    $printUsage();
    exit(1);
}

// Force APP_ENV bootstrap consistent with live server .env
require_once $rootPath . '/app/Config/constants.php';
require_once $rootPath . '/app/Config/database.php';
require_once $rootPath . '/app/Core/Crypto.php';
require_once $rootPath . '/app/Core/Cache.php';
require_once $rootPath . '/app/Core/RateLimiter.php';
require_once $rootPath . '/app/Core/Helpers/CoreUtilityHelpers.php';
require_once $rootPath . '/app/Core/Helpers/SettingsSecurityHelpers.php';
require_once $rootPath . '/app/Core/CaptchaService.php';
require_once $rootPath . '/app/Core/SettingsRegistry.php';
require_once $rootPath . '/app/Core/Model.php';
require_once $rootPath . '/app/Core/Validator.php';
require_once $rootPath . '/app/Models/User.php';

try {
    $db = getDB();
} catch (Throwable $e) {
    fwrite(STDERR, "[ERROR] Database connection failed: " . $e->getMessage() . "\n");
    exit(1);
}

$resolveAdminTarget = static function (PDO $db, string $email): ?array {
    if ($email !== '') {
        $stmt = $db->prepare("SELECT id, full_name, email, role, status, admin_tier, two_factor_enabled FROM users WHERE LOWER(email) = LOWER(?) AND role = 'admin' LIMIT 1");
        $stmt->execute([trim($email)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
    $admins = $db->query("SELECT id, full_name, email, role, status, admin_tier, two_factor_enabled FROM users WHERE role = 'admin' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    if (count($admins) === 1) {
        return $admins[0];
    }
    return null;
};

if ($opts['status']) {
    echo "============================================================\n";
    echo " NEXHIRE ADMIN RECOVERY DIAGNOSTIC STATUS\n";
    echo "============================================================\n";
    echo "APP_ENV             : " . (defined('APP_ENV') ? APP_ENV : 'unknown') . "\n";
    echo "Connected DB        : " . (defined('DB_NAME') ? DB_NAME : 'unknown') . "\n";
    echo "Emergency Mode      : " . (RateLimiter::isEmergencyMode() ? 'ACTIVE (1)' : 'OFF (0)') . "\n";
    echo "CAPTCHA Enabled     : " . (CaptchaService::isEnabled() ? 'YES' : 'NO') . "\n";
    echo "CAPTCHA Configured  : " . (CaptchaService::isConfigured() ? 'YES (' . CaptchaService::getProvider() . ')' : 'NO') . "\n";
    echo "Localhost Bypass    : " . (CaptchaService::isLocalhostBypassSettingOn() ? 'ON' : 'OFF') . "\n";
    $attemptsCount = (int)$db->query("SELECT COUNT(*) FROM login_attempts WHERE attempted_at >= NOW() - INTERVAL 1 HOUR")->fetchColumn();
    echo "Recent Lockout Rows : {$attemptsCount} (last 1h)\n\n";

    $admins = $db->query("SELECT id, email, status, admin_tier, two_factor_enabled FROM users WHERE role = 'admin' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    echo "Admin Accounts (" . count($admins) . "):\n";
    foreach ($admins as $adm) {
        echo sprintf(
            "  #%d | %-32s | status=%-10s | tier=%-12s | 2FA=%s\n",
            (int)$adm['id'],
            $adm['email'],
            $adm['status'],
            $adm['admin_tier'] ?: 'standard',
            !empty($adm['two_factor_enabled']) ? 'ON' : 'OFF'
        );
    }
    echo "============================================================\n";
    if (!$anyMutation) {
        exit(0);
    }
}

$doPassword  = $opts['all'] || $opts['reset-password'];
$do2fa       = $opts['all'] || $opts['disable-2fa'];
$doCaptcha   = $opts['all'] || $opts['reset-captcha'];
$doEmergency = $opts['all'] || $opts['disable-emergency'];
$doUnlock    = $opts['all'] || $opts['unlock'];

$adminUser = null;
if ($doPassword || $do2fa || $doUnlock) {
    $adminUser = $resolveAdminTarget($db, (string)$opts['email']);
    if ($doPassword || $do2fa) {
        if (!$adminUser) {
            fwrite(STDERR, "[ERROR] Unable to resolve unique admin account. Specify --email=admin@domain.com (run --status to list admin emails).\n");
            exit(1);
        }
    }
}

$actionsDone = [];

// 1. Reset Admin Password
if ($doPassword && $adminUser) {
    $newPassword = (string)$opts['password'];
    if ($opts['generate']) {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789!@#$%^&*';
        $newPassword = '';
        for ($i = 0; $i < 16; $i++) {
            $newPassword .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
    }
    if (strlen($newPassword) < 10) {
        fwrite(STDERR, "[ERROR] New password must be at least 10 characters (pass --password=\"...\" or --generate).\n");
        exit(1);
    }
    $newHash = User::hashPassword($newPassword);
    $stmt = $db->prepare("UPDATE users SET password_hash = ?, status = 'active', session_version = session_version + 1, updated_at = NOW() WHERE id = ?");
    $stmt->execute([$newHash, (int)$adminUser['id']]);
    $actionsDone[] = "Password reset and account activated for {$adminUser['email']} (User #" . (int)$adminUser['id'] . ")";
    echo "[OK] Password updated for {$adminUser['email']}" . ($opts['generate'] ? " | Generated Password: {$newPassword}" : '') . "\n";
}

// 2. Disable Admin 2FA
if ($do2fa && $adminUser) {
    $stmt = $db->prepare("UPDATE users SET two_factor_enabled = 0, two_factor_secret = NULL, two_factor_recovery_codes = NULL, session_version = session_version + 1, updated_at = NOW() WHERE id = ?");
    $stmt->execute([(int)$adminUser['id']]);
    $actionsDone[] = "2FA disabled and TOTP secret/recovery codes cleared for {$adminUser['email']}";
    echo "[OK] 2FA disabled & cleared for {$adminUser['email']}\n";
}

// 3. Reset CAPTCHA settings
if ($doCaptcha) {
    $upd = $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES (?, ?, 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    $upd->execute(['recaptcha_enabled', '0']);
    $upd->execute(['captcha_localhost_bypass', '0']);
    if ($opts['clear-keys'] || $opts['all']) {
        foreach (['recaptcha_site_key', 'recaptcha_secret_key', 'turnstile_site_key', 'turnstile_secret_key'] as $k) {
            $upd->execute([$k, '']);
        }
        $actionsDone[] = 'Cleared DB CAPTCHA override keys & disabled CAPTCHA in site_settings';
        echo "[OK] Cleared DB CAPTCHA override keys and set recaptcha_enabled=0, captcha_localhost_bypass=0\n";
    } else {
        $actionsDone[] = 'Disabled recaptcha_enabled and captcha_localhost_bypass in site_settings';
        echo "[OK] Set recaptcha_enabled=0, captcha_localhost_bypass=0 in site_settings\n";
    }
    if (CaptchaService::isProductionEnv()) {
        echo "[WARN] APP_ENV is production: production login STILL fails closed until valid CAPTCHA keys are set in .env or DB and recaptcha_enabled=1.\n";
    }
}

// 4. Disable Security Emergency Mode
if ($doEmergency) {
    $upd = $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('security_emergency_mode', '0', 'security', 'boolean') ON DUPLICATE KEY UPDATE setting_value = '0'");
    $upd->execute();
    RateLimiter::setEmergencyModeFlag(false);
    $actionsDone[] = 'Disabled Security Emergency Mode and removed emergency_mode.flag';
    echo "[OK] Security Emergency Mode disabled (flag cleared)\n";
}

// 5. Clear Brute-Force Lockout & Rate Limiter Files
if ($doUnlock) {
    if ($adminUser) {
        $db->prepare("DELETE FROM login_attempts WHERE LOWER(identifier) = LOWER(?)")->execute([$adminUser['email']]);
        RateLimiter::clearLogin($adminUser['email']);
        RateLimiter::clearIdentifier('admin_login_user_' . md5(strtolower(trim((string)$adminUser['email']))));
    } else {
        $db->exec("DELETE FROM login_attempts WHERE attempted_at >= NOW() - INTERVAL 1 DAY");
    }
    // Sweep rate limit counter files so locked IPs recover cleanly
    $rlDir = $rootPath . '/writable/rate_limits';
    $swept = 0;
    if (is_dir($rlDir)) {
        foreach (glob($rlDir . '/*.json') ?: [] as $f) {
            if (nhSafeUnlink($f)) {
                $swept++;
            }
        }
    }
    $actionsDone[] = "Unlocked login_attempts and cleared {$swept} RateLimiter counter file(s)";
    echo "[OK] Cleared login lockouts & {$swept} rate-limit lock file(s)\n";
}

// Invalidate settings & page caches cleanly
SettingsRegistry::invalidateCache();
if (file_exists($rootPath . '/app/Core/PageCache.php')) {
    require_once $rootPath . '/app/Core/PageCache.php';
    PageCache::purgeAll();
}

// Record tamper-evident audit entry
if (!empty($actionsDone)) {
    try {
        $logStmt = $db->prepare("INSERT INTO activity_log (user_id, action, description, category, ip_address, created_at) VALUES (?, 'admin_break_glass_recovery', ?, 'security', 'cli', NOW())");
        $logStmt->execute([
            $adminUser ? (int)$adminUser['id'] : null,
            'CLI Break-Glass Recovery executed: ' . implode('; ', $actionsDone),
        ]);
    } catch (Throwable $e) {
        error_log('[admin_recovery] Audit insert error: ' . $e->getMessage());
    }
}

echo "\nBreak-glass recovery complete. Caches invalidated.\n";
exit(0);
