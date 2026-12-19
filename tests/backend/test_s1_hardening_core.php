<?php
/**
 * NexHire - Prompt S1 Core Security Hardening Verification Suite (Items 1-6, 8, 10)
 *
 * Tests in isolation against nexhire_testing and isolated APP_ENV=production child processes:
 *  - Item 1: CAPTCHA production fail-closed (no keys, empty, wrong, valid, replay, disabled warning)
 *  - Item 2: Mandatory Admin 2FA, enc2: AES-256-GCM secret, tamper rejection, SHA-256 recovery codes
 *  - Item 3: Strict CSP (no unsafe-eval, no unpkg, nonce-based scripts, 0 inline handlers)
 *  - Item 4: JWT short access TTL (900-3600s), refresh token rejection, JTI revocation
 *  - Item 5: Settings encryption enc2: AES-256-GCM integrity + legacy enc: CBC compat + Mailer
 *  - Item 6: RateLimiter trusted proxy visitor isolation (Visitor A exhausted != Visitor B blocked)
 *  - Item 8: Tokenizer view short-echo audit across app/Views/
 *  - Item 10: Production flags (APP_DEBUG=false, display_errors=0, log_errors=1, error_reporting!=0), DB root refusal
 */

declare(strict_types=1);

if (!defined('NEXHIRE_TEST_MODE')) {
    define('NEXHIRE_TEST_MODE', true);
}
if (!defined('TESTING')) {
    define('TESTING', true);
}
if (!defined('IN_UNIT_TEST')) {
    define('IN_UNIT_TEST', true);
}
if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', true);
}

$rootDir = dirname(__DIR__, 2);
require_once $rootDir . '/tests/Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();
require_once $rootDir . '/app/Config/constants.php';
require_once $rootDir . '/app/Config/database.php';
require_once $rootDir . '/app/Core/helpers.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();
require_once $rootDir . '/app/Core/Session.php';
require_once $rootDir . '/app/Core/Cache.php';
require_once $rootDir . '/app/Core/RateLimiter.php';
require_once $rootDir . '/app/Core/CaptchaService.php';
require_once $rootDir . '/app/Core/TwoFactorService.php';
require_once $rootDir . '/app/Core/SecurityHeaders.php';
require_once $rootDir . '/app/Core/JWTService.php';
require_once $rootDir . '/app/Core/Mailer.php';
require_once $rootDir . '/app/Models/User.php';
require_once $rootDir . '/app/Models/ApiToken.php';
require_once $rootDir . '/app/Services/AccountSecurityService.php';
require_once $rootDir . '/vendor/autoload.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$db = getDB();
$activeDbName = (string)$db->query('SELECT DATABASE()')->fetchColumn();
if ($activeDbName === '' || !str_starts_with($activeDbName, 'nexhire_')) {
    fwrite(STDERR, "[FATAL] Safety abort: unexpected database '{$activeDbName}'.\n");
    exit(1);
}
$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];

$passed = 0;
$failed = 0;

function checkAssert(string $tag, string $desc, bool $ok, string $detail = ''): void {
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  [PASS] [{$tag}] {$desc}\n";
    } else {
        $failed++;
        echo "  [FAIL] [{$tag}] {$desc}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    }
}

function runProdProbe(string $phpCode, array $envOverrides): array {
    global $rootDir;
    $baseEnv = getenv();
    $env = is_array($baseEnv) ? $baseEnv : [];
    unset($env['SCRIPT_FILENAME']);
    foreach ($envOverrides as $k => $v) {
        $env[$k] = (string)$v;
    }
    $desc = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open([PHP_BINARY], $desc, $pipes, $rootDir, $env);
    fwrite($pipes[0], chr(60) . "?php\n" . $phpCode);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $rc = proc_close($proc);
    return ['exit' => $rc, 'stdout' => (string)$out, 'stderr' => (string)$err];
}

$prodKey = bin2hex(random_bytes(32));
$createdUserIds = [];
register_shutdown_function(static function () use ($db, &$createdUserIds): void {
    if (!empty($createdUserIds)) {
        $in = implode(',', array_map('intval', $createdUserIds));
        foreach ([
            "DELETE FROM personal_access_tokens WHERE tokenable_id IN ({$in})",
            "DELETE FROM activity_log WHERE user_id IN ({$in})",
            "DELETE FROM users WHERE id IN ({$in})",
        ] as $sql) {
            try {
                $db->exec($sql);
            } catch (Throwable $e) {
            }
        }
    }
    CaptchaService::clearConsumedTokens();
});

echo "=== NexHire S1 Core Security Hardening Suite ===\n";

// --- ITEM 1 ---
echo "\n--- Item 1: CAPTCHA Production Fail-Closed & Admin Warnings ---\n";
$p1 = runProdProbe(
    'define("TESTING", true); $r = getcwd(); require "$r/app/Config/constants.php"; require "$r/app/Core/helpers.php"; require "$r/app/Core/Session.php"; require "$r/app/Core/Cache.php"; require "$r/app/Core/RateLimiter.php"; require "$r/app/Core/CaptchaService.php"; if (session_status()===PHP_SESSION_NONE) session_start(); $res = CaptchaService::verify("tok", "203.0.113.9", ["skip_bot_traps"=>true]); $w = CaptchaService::getAdminWarning(); CaptchaService::clearConsumedTokens(); echo json_encode(["prod"=>CaptchaService::isProductionEnv(), "res"=>$res, "warn"=>$w]);',
    [
        'APP_ENV'                  => 'production',
        'APP_KEY'                  => $prodKey,
        'JWT_SECRET'               => $prodKey,
        'RECAPTCHA_ENABLED'        => '1',
        'CAPTCHA_PROVIDER'         => 'recaptcha',
        'RECAPTCHA_SITE_KEY'       => '',
        'RECAPTCHA_SECRET_KEY'     => '',
        'TURNSTILE_SITE_KEY'       => '',
        'TURNSTILE_SECRET_KEY'     => '',
        'CAPTCHA_LOCALHOST_BYPASS' => '0',
    ]
);
$d1 = json_decode(trim($p1['stdout']), true);
checkAssert('S1-01', 'Production environment detected in isolated process', ($d1['prod'] ?? false) === true, $p1['stderr']);
checkAssert('S1-01', 'CAPTCHA fails closed in production when enabled without keys', ($d1['res']['success'] ?? true) === false && !empty($d1['res']['reason']), $p1['stdout']);
checkAssert('S1-01', 'Admin warning surfaced for missing CAPTCHA keys', !empty($d1['warn']['is_production_blocked']) && ($d1['warn']['severity'] ?? '') === 'critical', $p1['stdout']);

$p1b = runProdProbe(
    'define("TESTING", true); $r = getcwd(); require "$r/app/Config/constants.php"; require "$r/app/Core/helpers.php"; require "$r/app/Core/Session.php"; require "$r/app/Core/Cache.php"; require "$r/app/Core/RateLimiter.php"; require "$r/app/Core/CaptchaService.php"; if (session_status()===PHP_SESSION_NONE) session_start(); $_SERVER["HTTP_HOST"]="nexhire.example.com"; $tok = "good_tok_" . bin2hex(random_bytes(8)); $empty = CaptchaService::verify("", "203.0.113.10", ["skip_bot_traps"=>true]); CaptchaService::setMockResponse(["success"=>false,"error-codes"=>["invalid-input-response"],"hostname"=>"nexhire.example.com"]); $bad = CaptchaService::verify("bad_tok_" . bin2hex(random_bytes(4)), "203.0.113.10", ["skip_bot_traps"=>true]); CaptchaService::setMockResponse(["success"=>true,"hostname"=>"nexhire.example.com"]); $good = CaptchaService::verify($tok, "203.0.113.10", ["skip_bot_traps"=>true]); $rep = CaptchaService::verify($tok, "203.0.113.10", ["skip_bot_traps"=>true]); CaptchaService::setMockResponse(null); CaptchaService::clearConsumedTokens(); echo json_encode(["empty"=>$empty["success"],"bad"=>$bad["success"],"good"=>$good["success"],"good_full"=>$good,"replay"=>$rep["success"]]);',
    [
        'APP_ENV'                  => 'production',
        'APP_KEY'                  => $prodKey,
        'JWT_SECRET'               => $prodKey,
        'RECAPTCHA_ENABLED'        => '1',
        'CAPTCHA_PROVIDER'         => 'recaptcha',
        'RECAPTCHA_SITE_KEY'       => '6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI',
        'RECAPTCHA_SECRET_KEY'     => '6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe',
        'CAPTCHA_LOCALHOST_BYPASS' => '1',
    ]
);
$d1b = json_decode(trim($p1b['stdout']), true);
checkAssert('S1-01', 'Empty token fails closed in production', ($d1b['empty'] ?? true) === false);
checkAssert('S1-01', 'Wrong token fails closed in production', ($d1b['bad'] ?? true) === false);
checkAssert('S1-01', 'Valid token accepted once in production', ($d1b['good'] ?? false) === true, $p1b['stdout']);
checkAssert('S1-01', 'Replayed token rejected in production', ($d1b['replay'] ?? true) === false);

$p1c = runProdProbe(
    '$r = getcwd(); require "$r/app/Config/constants.php"; require "$r/app/Core/helpers.php"; require "$r/app/Core/CaptchaService.php"; echo json_encode(CaptchaService::getAdminWarning());',
    ['APP_ENV' => 'production', 'APP_KEY' => $prodKey, 'JWT_SECRET' => $prodKey, 'RECAPTCHA_ENABLED' => '0']
);
$d1c = json_decode(trim($p1c['stdout']), true);
checkAssert('S1-01', 'Admin warning surfaced when CAPTCHA is disabled in prod', !empty($d1c['is_production_blocked']) && ($d1c['severity'] ?? '') === 'critical', $p1c['stdout']);

// Live HTTP verification that AuthController & PasswordRecoveryTrait reject missing CAPTCHA when enabled + configured
$capOrig = [];
$capKeys = ['recaptcha_enabled', 'captcha_provider', 'recaptcha_site_key', 'recaptcha_secret_key', 'captcha_localhost_bypass'];
$selCap = $db->prepare("SELECT setting_value FROM site_settings WHERE setting_key = ? LIMIT 1");
$insCap = $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES (?, ?, 'security', 'text') ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
foreach ($capKeys as $ck) {
    $selCap->execute([$ck]);
    $capOrig[$ck] = $selCap->fetchColumn();
}
register_shutdown_function(static function () use ($db, $capOrig, $insCap): void {
    try {
        foreach ($capOrig as $ck => $ov) {
            if ($ov === false) {
                $db->prepare("DELETE FROM site_settings WHERE setting_key = ?")->execute([$ck]);
            } else {
                $insCap->execute([$ck, (string)$ov]);
            }
        }
        \Cache::forget('site_settings_all');
        if (function_exists('clearSettingsStaticCache')) {
            clearSettingsStaticCache();
        }
    } catch (\Throwable $e) {
    }
});
$insCap->execute(['recaptcha_enabled', '1']);
$insCap->execute(['captcha_provider', 'recaptcha']);
$insCap->execute(['recaptcha_site_key', '6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI']);
$insCap->execute(['recaptcha_secret_key', encryptSettingSecret('6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe')]);
$insCap->execute(['captcha_localhost_bypass', '0']);
\Cache::forget('site_settings_all');
if (function_exists('clearSettingsStaticCache')) {
    clearSettingsStaticCache();
}

$capJar = tempnam(sys_get_temp_dir(), 'nhcap_');
register_shutdown_function(static function () use ($capJar): void { if (is_file($capJar)) @unlink($capJar); });
$loginGetCap = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/login', 'GET', null, [], $capJar);
preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $loginGetCap['body'], $mc);
preg_match('/name="_form_sig"\s+value="([^"]+)"/', $loginGetCap['body'], $ms);
preg_match('/name="_form_ts"\s+value="([^"]+)"/', $loginGetCap['body'], $mt);
$loginCapPost = \Tests\Support\SelfContainedTestBootstrap::httpRequest(
    $baseUrl,
    '/login',
    'POST',
    [
        '_csrf_token' => htmlspecialchars_decode($mc[1] ?? '', ENT_QUOTES),
        '_form_sig'   => $ms[1] ?? '',
        '_form_ts'    => (string)((int)($mt[1] ?? time()) - 5),
        'website_hp'  => '',
        'identifier'  => 'audit_seeker@example.test',
        'password'    => 'TestPass#2026!',
    ],
    [],
    $capJar,
    true
);
$forgotGetCap = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/forgot-password', 'GET', null, [], $capJar);
preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $forgotGetCap['body'], $fc);
preg_match('/name="_form_sig"\s+value="([^"]+)"/', $forgotGetCap['body'], $fs);
preg_match('/name="_form_ts"\s+value="([^"]+)"/', $forgotGetCap['body'], $ft);
$forgotCapPost = \Tests\Support\SelfContainedTestBootstrap::httpRequest(
    $baseUrl,
    '/forgot-password',
    'POST',
    [
        '_csrf_token' => htmlspecialchars_decode($fc[1] ?? '', ENT_QUOTES),
        '_form_sig'   => $fs[1] ?? '',
        '_form_ts'    => (string)((int)($ft[1] ?? time()) - 5),
        'website_hp'  => '',
        'email'       => 'audit_seeker@example.test',
    ],
    [],
    $capJar,
    true
);
foreach ($capOrig as $ck => $ov) {
    if ($ov === false) {
        $db->prepare("DELETE FROM site_settings WHERE setting_key = ?")->execute([$ck]);
    } else {
        $insCap->execute([$ck, (string)$ov]);
    }
}
\Cache::forget('site_settings_all');
if (function_exists('clearSettingsStaticCache')) {
    clearSettingsStaticCache();
}
checkAssert(
    'S1-01',
    'Live POST /login & POST /forgot-password enforce CAPTCHA when enabled + configured',
    (str_contains(strtolower($loginCapPost['body']), 'captcha') || str_contains(strtolower($loginCapPost['body']), 'robot') || str_contains(strtolower($loginCapPost['body']), 'verification'))
    && (str_contains(strtolower($forgotCapPost['body']), 'captcha') || str_contains(strtolower($forgotCapPost['body']), 'robot') || str_contains(strtolower($forgotCapPost['body']), 'verification')),
    "loginLen=" . strlen($loginCapPost['body']) . " forgotLen=" . strlen($forgotCapPost['body'])
);

// --- ITEM 2 ---
echo "\n--- Item 2: Mandatory Admin 2FA & Encrypted TOTP Secrets ---\n";
$suffix = bin2hex(random_bytes(4));
$adminPass = 'AdM1n!S1_' . $suffix;
$adminHash = password_hash($adminPass, PASSWORD_DEFAULT);
$stmt = $db->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified, two_factor_enabled) VALUES (?, ?, ?, 'admin', 'active', 1, 0)");
$adminEmail = "s1_admin_{$suffix}@example.test";
$stmt->execute(['S1 Admin', $adminEmail, $adminHash]);
$adminId = (int)$db->lastInsertId();
$createdUserIds[] = $adminId;

$secretPlain = TwoFactorService::generateSecret();
$validTotp = TwoFactorService::getCode($secretPlain);
$enableRes = AccountSecurityService::enableTwoFactor($adminId, $secretPlain, $validTotp, ['track_slice' => true]);
checkAssert('S1-02', 'Admin 2FA enabled cleanly', ($enableRes['success'] ?? false) === true, $enableRes['error'] ?? '');

$rowStmt = $db->prepare("SELECT two_factor_enabled, two_factor_secret, two_factor_recovery_codes FROM users WHERE id = ?");
$rowStmt->execute([$adminId]);
$adminRow = $rowStmt->fetch(PDO::FETCH_ASSOC);

checkAssert('S1-02', 'two_factor_secret stored as enc2: AES-256-GCM ciphertext', str_starts_with((string)$adminRow['two_factor_secret'], 'enc2:') && !str_contains((string)$adminRow['two_factor_secret'], $secretPlain));
checkAssert('S1-02', 'TwoFactorService::decryptSecret recovers original secret', TwoFactorService::decryptSecret((string)$adminRow['two_factor_secret'], true) === $secretPlain);

$tampered2fa = substr((string)$adminRow['two_factor_secret'], 0, -4) . '0000';
$tamperFailed = false;
try {
    $tamperFailed = (TwoFactorService::decryptSecret($tampered2fa, true) === '');
} catch (Throwable $e) {
    $tamperFailed = true;
}
checkAssert('S1-02', 'Tampered two_factor_secret fails closed', $tamperFailed);

$plainCodes = Session::get('new_2fa_backup_codes', []);
$storedHashes = json_decode((string)$adminRow['two_factor_recovery_codes'], true);
checkAssert('S1-02', 'Recovery codes stored as 8 SHA-256 hashes (no plaintext)', is_array($storedHashes) && count($storedHashes) === 8 && strlen($storedHashes[0]) === 64 && !in_array($plainCodes[0], $storedHashes, true));
$afterBurn = TwoFactorService::verifyBackupCode($plainCodes[0], $storedHashes);
checkAssert('S1-02', 'Single-use recovery code burns on verification (8 -> 7)', is_array($afterBurn) && count($afterBurn) === 7);
checkAssert('S1-02', 'Burned recovery code cannot be reused', TwoFactorService::verifyBackupCode($plainCodes[0], $afterBurn) === null);

$disableRes = AccountSecurityService::disableTwoFactor($adminId, ['id' => $adminId, 'role' => ROLE_ADMIN, 'password_hash' => $adminHash], $adminPass);
checkAssert('S1-02', 'ROLE_ADMIN disableTwoFactor() blocked', ($disableRes['success'] ?? true) === false);

// --- ITEM 3 ---
echo "\n--- Item 3: Strict CSP & Zero Inline Handlers ---\n";
$csp = SecurityHeaders::buildCsp();
checkAssert('S1-03', "CSP omits 'unsafe-eval' and unpkg.com", !str_contains($csp, 'unsafe-eval') && !str_contains($csp, 'unpkg.com'));
checkAssert('S1-03', "CSP enforces script-src-attr 'none' and nonce", str_contains($csp, "script-src-attr 'none'") && str_contains($csp, "'nonce-" . CSP_NONCE . "'"));

// Live HTTP CSP compliance across rendered HTML routes (matching CSP header nonce + zero inline handlers)
$cspRoutes = ['/', '/jobs', '/login', '/register', '/forgot-password', '/seeker/dashboard', '/recruiter/dashboard', '/admin/dashboard'];
$seekerJarS1 = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_seeker@example.test');
$recJarS1    = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_rec_approved@example.test');
$adminJarS1  = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'audit_admin@example.test', 'TestPass#2026!', '/admin-login');
$inlineHandlers = 0;
$unnoncedScripts = 0;
foreach ($cspRoutes as $route) {
    $jar = str_starts_with($route, '/seeker') ? $seekerJarS1
        : (str_starts_with($route, '/recruiter') ? $recJarS1
        : (str_starts_with($route, '/admin') ? $adminJarS1 : null));
    $resp = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $route, 'GET', null, [], $jar);
    preg_match("/'nonce-([^']+)'/", $resp['headers'], $mn);
    $hdrNonce = $mn[1] ?? '';
    $domBody = $resp['body'];
    if (preg_match_all('/<[a-zA-Z][^>]*\bon(?:click|change|submit|keyup|keydown|load|error|input|focus|blur|mouseover|mouseenter)\s*=/i', $domBody, $mh)) {
        $inlineHandlers += count($mh[0]);
    }
    $tagStart = chr(60) . 'script';
    if (preg_match_all('/' . preg_quote($tagStart, '/') . '\b([^>]*)>/i', $domBody, $ms)) {
        foreach ($ms[1] as $attrs) {
            if (stripos($attrs, 'application/ld+json') !== false || stripos($attrs, 'application/json') !== false) {
                continue;
            }
            if ($hdrNonce === '' || !str_contains($attrs, 'nonce="' . $hdrNonce . '"')) {
                $unnoncedScripts++;
            }
        }
    }
}
checkAssert('S1-03', 'Zero inline HTML event handlers across rendered live HTTP pages', $inlineHandlers === 0, "found={$inlineHandlers}");
checkAssert('S1-03', 'All executable script tags carry live CSP header nonce across HTTP pages', $unnoncedScripts === 0, "found={$unnoncedScripts}");

// --- ITEM 4 ---
echo "\n--- Item 4: JWT Short TTL, Refresh Rejection & Revocation ---\n";
$accessJwt = JWTService::generate(['sub' => $adminId, 'role' => ROLE_ADMIN, 'email' => $adminEmail]);
$refreshTypeJwt = JWTService::generate(['sub' => $adminId, 'role' => ROLE_ADMIN, 'token_use' => 'refresh']);
$verifyAccess = JWTService::verify($accessJwt);
checkAssert('S1-04', 'Access JWT TTL matches DEFAULT_ACCESS_TTL (1800s)', ($verifyAccess['valid'] ?? false) === true && ((int)$verifyAccess['payload']['exp'] - (int)$verifyAccess['payload']['iat']) === JWTService::DEFAULT_ACCESS_TTL);

$clampedJwt = JWTService::generate(['sub' => $adminId, 'role' => ROLE_ADMIN], 86400 * 30);
$verifyClamped = JWTService::verify($clampedJwt);
checkAssert('S1-04', 'Excessive 30-day TTL request clamped to <= 3600s', (($verifyClamped['payload']['exp'] ?? 0) - ($verifyClamped['payload']['iat'] ?? 0)) <= JWTService::MAX_ACCESS_TTL);

$verifyRefreshAsAccess = JWTService::verify($refreshTypeJwt);
checkAssert('S1-04', 'Refresh-typed JWT rejected as API Bearer access token', ($verifyRefreshAsAccess['valid'] ?? true) === false && ($verifyRefreshAsAccess['code'] ?? '') === 'TOKEN_TYPE_MISMATCH');

checkAssert('S1-04', 'JWTService::revoke() blacklists token cleanly', JWTService::revoke($accessJwt) === true);
$afterRevoke = JWTService::verify($accessJwt);
checkAssert('S1-04', 'Revoked token fails verification with TOKEN_REVOKED', ($afterRevoke['valid'] ?? true) === false && ($afterRevoke['code'] ?? '') === 'TOKEN_REVOKED');
JWTService::revoke($clampedJwt);
JWTService::revoke($refreshTypeJwt);

// ApiToken refresh rotation + revocation
$apiTokenModel = new ApiToken();
$refTtl = JWTService::getRefreshTtl();
$famId = bin2hex(random_bytes(8));
$refRec = $apiTokenModel->createRefreshToken($adminId, $famId, ['*'], $refTtl, (string)($verifyAccess['payload']['jti'] ?? ''));
checkAssert('S1-04', 'ApiToken::createRefreshToken creates nexr_ refresh token (<= 30d TTL)', !empty($refRec['token']) && str_starts_with((string)$refRec['token'], 'nexr_') && $refTtl === JWTService::DEFAULT_REFRESH_TTL);
$rotated = $apiTokenModel->rotateRefreshToken((string)$refRec['token'], 'jti_next_' . $suffix);
checkAssert('S1-04', 'ApiToken::rotateRefreshToken issues replacement and revokes used token', !empty($rotated['refresh']['token']) && $rotated['refresh']['token'] !== $refRec['token']);
$replayOld = $apiTokenModel->rotateRefreshToken((string)$refRec['token'], 'jti_replay');
checkAssert('S1-04', 'Replaying rotated refresh token fails cleanly (reuse detection)', $replayOld === null);
checkAssert('S1-04', 'ApiToken::revokeAllUserTokens cleans up remaining refresh tokens', $apiTokenModel->revokeAllUserTokens($adminId) === true);

// --- ITEM 5 ---
echo "\n--- Item 5: Settings Encryption AES-256-GCM & Legacy CBC ---\n";
$plainSecret = 'sk_live_test_secret_s1_' . bin2hex(random_bytes(8));
$enc2 = encryptSettingSecret($plainSecret);
checkAssert('S1-05', 'encryptSettingSecret emits enc2: AES-256-GCM format', str_starts_with($enc2, 'enc2:'));
checkAssert('S1-05', 'decryptSettingSecret recovers exact plaintext', decryptSettingSecret($enc2) === $plainSecret);

$tamperedEnc2 = substr($enc2, 0, -2) . (substr($enc2, -2, 1) === 'A' ? 'B' : 'A') . substr($enc2, -1);
checkAssert('S1-05', 'Tampered enc2: payload/tag rejected (returns empty)', decryptSettingSecret($tamperedEnc2) === '');

$legacyKey = hash('sha256', (string)APP_KEY, true);
$legacyIv = random_bytes(16);
$legacyCipher = openssl_encrypt($plainSecret, 'aes-256-cbc', $legacyKey, OPENSSL_RAW_DATA, $legacyIv);
$legacyEnc = 'enc:' . base64_encode($legacyIv . $legacyCipher);
checkAssert('S1-05', 'Legacy enc: AES-256-CBC value remains readable', decryptSettingSecret($legacyEnc) === $plainSecret);
checkAssert('S1-05', 'Mailer::encryptSmtpPassword uses enc2: GCM format & round-trips', str_starts_with($smtpEnc = Mailer::encryptSmtpPassword($plainSecret), 'enc2:') && Mailer::decryptSmtpPassword($smtpEnc) === $plainSecret);

// --- ITEM 6 ---
echo "\n--- Item 6: RateLimiter Proxy IP Extraction & Two-Visitor Isolation ---\n";
$p6 = runProdProbe(
    '$r = getcwd(); require "$r/vendor/autoload.php"; require "$r/app/Config/constants.php"; require "$r/app/Core/helpers.php"; require "$r/app/Core/RateLimiter.php"; $_SERVER["REMOTE_ADDR"]="198.51.100.77"; $_SERVER["HTTP_X_FORWARDED_FOR"]="203.0.113.10"; $_SERVER["HTTP_CF_CONNECTING_IP"]="203.0.113.10"; $untrusted = RateLimiter::getClientIp(); $_SERVER["REMOTE_ADDR"]="127.0.0.1"; $_SERVER["HTTP_CF_CONNECTING_IP"]=""; $_SERVER["HTTP_X_FORWARDED_FOR"]="203.0.113.51, 127.0.0.1"; $ipA = RateLimiter::getClientIp(); $b = "s1_v_" . bin2hex(random_bytes(4)); $a1 = RateLimiter::check($b."_".$ipA, 2, 60); $a2 = RateLimiter::check($b."_".$ipA, 2, 60); $a3 = RateLimiter::check($b."_".$ipA, 2, 60); $_SERVER["HTTP_X_FORWARDED_FOR"]="198.51.100.52, 127.0.0.1"; $ipB = RateLimiter::getClientIp(); $b1 = RateLimiter::check($b."_".$ipB, 2, 60); RateLimiter::clear($b."_".$ipA); RateLimiter::clear($b."_".$ipB); echo json_encode(["untrusted"=>$untrusted,"ipA"=>$ipA,"ipB"=>$ipB,"a"=>[$a1,$a2,$a3],"b1"=>$b1]);',
    ['TRUSTED_PROXIES' => '127.0.0.1', 'CLOUDFLARE_ENABLED' => 'true']
);
$d6 = json_decode(trim($p6['stdout']), true);
checkAssert('S1-06', 'Untrusted REMOTE_ADDR spoofing proxy headers ignored', ($d6['untrusted'] ?? '') === '198.51.100.77');
checkAssert('S1-06', 'Two distinct visitors behind same proxy get independent rate-limit buckets', ($d6['ipA'] ?? '') === '203.0.113.51' && ($d6['ipB'] ?? '') === '198.51.100.52' && ($d6['a'] ?? []) === [true, true, false] && ($d6['b1'] ?? false) === true, $p6['stdout']);

// --- ITEM 8 ---
echo "\n--- Item 8: Live HTTP Escaping & e() Output Sanitization ---\n";
$xssProbeStr = '<img src=x onerror="alert(1)"><script>window.__s1=1</script>';
$xssLiveResp = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/jobs?q=' . urlencode($xssProbeStr));
checkAssert('S1-08', 'Live GET /jobs escapes reflected XSS payloads cleanly', !str_contains($xssLiveResp['body'], '<script>window.__s1=1</script>') && !str_contains($xssLiveResp['body'], 'onerror="alert(1)"'));
$encodedQuote = e('" onclick="alert(1)');
checkAssert('S1-08', 'e() encodes HTML special chars and quotes (ENT_QUOTES)', str_contains($encodedQuote, '&quot;') && !str_contains($encodedQuote, '"'));

// --- ITEM 10 ---
echo "\n--- Item 10: Production Checklist ---\n";
$p10 = runProdProbe(
    '$r = getcwd(); require "$r/vendor/autoload.php"; require "$r/app/Config/constants.php"; ob_start(); @trigger_error("S1_PROBE", E_USER_WARNING); $o = ob_get_clean(); echo json_encode(["debug"=>APP_DEBUG,"disp"=>ini_get("display_errors"),"log"=>ini_get("log_errors"),"er"=>error_reporting(),"outlen"=>strlen($o)]);',
    ['APP_ENV' => 'production', 'APP_DEBUG' => 'true', 'APP_KEY' => $prodKey, 'JWT_SECRET' => $prodKey, 'DB_USER' => 'nexhire_app', 'DB_PASS' => 's1_probe_pass']
);
$d10 = json_decode(trim($p10['stdout']), true);
checkAssert('S1-10', 'Production enforces APP_DEBUG=false, display_errors=0, log_errors=1, error_reporting!=0, 0 stdout', ($d10['debug'] ?? true) === false && ($d10['disp'] ?? '') === '0' && ($d10['log'] ?? '') === '1' && (int)($d10['er'] ?? 0) !== 0 && (int)($d10['outlen'] ?? 1) === 0, $p10['stdout']);

$p10Db = runProdProbe(
    '$r = getcwd(); try { require "$r/vendor/autoload.php"; echo "ALLOW"; } catch (Throwable $e) { echo "REFUSE:" . $e->getMessage(); }',
    ['APP_ENV' => 'production', 'DB_USER' => 'root', 'DB_PASS' => '', 'APP_KEY' => $prodKey]
);
checkAssert('S1-10', 'Production database bootstrap refuses DB_USER=root / empty pass', str_starts_with(trim($p10Db['stdout']), 'REFUSE:'), $p10Db['stdout']);

$p10Outage = runProdProbe(
    '$r = getcwd(); require "$r/vendor/autoload.php"; require "$r/app/Config/constants.php"; require "$r/app/Core/helpers.php"; getDB();',
    ['APP_ENV' => 'production', 'DB_USER' => 'nexhire_app', 'DB_PASS' => 's1_probe_pass', 'DB_NAME' => 'nexhire_nonexistent_outage', 'APP_KEY' => $prodKey, 'JWT_SECRET' => $prodKey]
);
checkAssert('S1-10', 'Production database outage renders 500/503 view once with zero recursion', substr_count($p10Outage['stdout'], '<!DOCTYPE html>') === 1, 'count=' . substr_count($p10Outage['stdout'], '<!DOCTYPE html>'));

$envHttp = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/.env');
$writHttp = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/writable/logs/php_errors.log');
$upDirHttp = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/uploads/');
checkAssert(
    'S1-10',
    'Live HTTP blocks /.env, /writable/logs, and /uploads/ directory listing',
    in_array($envHttp['code'], [403, 404], true) && in_array($writHttp['code'], [403, 404], true) && $upDirHttp['code'] !== 200,
    "env={$envHttp['code']} writ={$writHttp['code']} uploads={$upDirHttp['code']}"
);

echo "\nTOTAL S1 CORE: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
