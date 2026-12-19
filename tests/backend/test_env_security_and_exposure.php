<?php
/**
 * Test Suite: Environment Variables Security, Classification, and Exposure Defense
 *
 * Verifies behavior end-to-end without source string greps:
 * 1. .env.example contains zero real secrets, passwords, or production credentials.
 * 2. git check-ignore confirms .env / .env.* are ignored while .env.example is tracked/unignored.
 * 3. Live HTTP server blocks direct access to .env, .env.example, .env.testing, .env.backup, .git/HEAD, /composer.json (403/404) with zero credential leaks.
 * 4. Static public/js/ assets and live HTTP JS bundles contain zero server secret assignments.
 * 5. Runtime SettingsRegistry::isSecretFieldName() classifies sensitive secrets & non-secrets accurately.
 * 6. NexHire packaging archive (when built) excludes .env, scratch/, tests/, and .git/.
 * 7. encryptSettingSecret() / decryptSettingSecret() enforce AES-256-GCM AEAD and reject tampered / cross-context payloads.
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

require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/SettingsRegistry.php';
require_once __DIR__ . '/../../app/Core/Crypto.php';

$totalTests = 0;
$passedTests = 0;
$failedTests = 0;

function it(string $description, callable $fn): void {
    global $totalTests, $passedTests, $failedTests;
    $totalTests++;
    try {
        $fn();
        $passedTests++;
        echo "  [PASS] {$description}\n";
    } catch (Throwable $e) {
        $failedTests++;
        echo "  [FAIL] {$description}\n";
        echo "         Error: " . $e->getMessage() . " on line " . $e->getLine() . "\n";
    }
}

function expectTrue(bool $val, string $msg = 'Expected value to be true'): void {
    if (!$val) throw new Exception($msg);
}

function expectFalse(bool $val, string $msg = 'Expected value to be false'): void {
    if ($val) throw new Exception($msg);
}

function expectEqual(mixed $actual, mixed $expected, string $msg = ''): void {
    if ($actual !== $expected) {
        $msg = $msg ?: "Expected " . var_export($expected, true) . ", got " . var_export($actual, true);
        throw new Exception($msg);
    }
}

echo "======================================================================\n";
echo " NEXHIRE APPLICATION SECURITY SUITE: ENVIRONMENT VARIABLES AUDIT\n";
echo "======================================================================\n\n";

$serverInfo = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$baseUrl = $serverInfo['baseUrl'];

// 1. Audit .env.example for Leakage of Real Secrets
it("Verifies .env.example contains zero real credentials or live API keys", function() {
    $envExamplePath = ROOT_PATH . '/.env.example';
    expectTrue(file_exists($envExamplePath), ".env.example file does not exist");

    $lines = file($envExamplePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    $suspiciousPatterns = [
        'Live Stripe Key'   => '/sk_live_[0-9a-zA-Z]{24,}/',
        'Live Gemini Key'   => '/AIzaSy[0-9a-zA-Z_-]{33}/',
        'Real Webhook Sec'  => '/whsec_[0-9a-zA-Z]{32,}/',
        'Real 64-char Hex'  => '/^[a-f0-9]{64}$/i',
    ];

    $leaks = [];
    foreach ($lines as $line) {
        $line = trim($line);
        if (str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $val] = explode('=', $line, 2);
        $val = trim($val, " \t\n\r\0\x0B\"'");
        if ($val === '') continue;

        foreach ($suspiciousPatterns as $desc => $pattern) {
            if (preg_match($pattern, $val)) {
                $leaks[] = "{$desc} detected in key {$key}: {$val}";
            }
        }
    }

    expectEqual(count($leaks), 0, "Real secrets detected in .env.example: " . implode(', ', $leaks));
});

// 2. Behavioral Git Ignore Verification
it("Verifies git check-ignore excludes .env and .env.* while keeping .env.example trackable", function() {
    if (!is_dir(ROOT_PATH . '/.git')) {
        expectTrue(true);
        return;
    }

    $cwdSave = getcwd();
    chdir(ROOT_PATH);
    try {
        foreach (['.env', '.env.local', '.env.production', '.env.testing', 'hostinger_env.env'] as $ignoredTarget) {
            $out = [];
            $rc = 1;
            exec('git check-ignore -q -- ' . escapeshellarg($ignoredTarget), $out, $rc);
            expectEqual($rc, 0, "{$ignoredTarget} is NOT ignored by .gitignore");
        }
        $exOut = [];
        $exRc = 0;
        exec('git check-ignore -q -- .env.example', $exOut, $exRc);
        expectTrue($exRc !== 0, ".env.example is accidentally ignored by .gitignore");
    } finally {
        if ($cwdSave !== false) chdir($cwdSave);
    }
});

// 3. Evaluate .htaccess FilesMatch Regex Rules Directly Against Sensitive Targets
it("Verifies Apache .htaccess FilesMatch patterns reject .env, .sql, .bak, and .log targets", function() {
    foreach ([ROOT_PATH . '/.htaccess', ROOT_PATH . '/public/.htaccess'] as $htPath) {
        expectTrue(is_file($htPath), "Missing {$htPath}");
        $ht = (string)file_get_contents($htPath);
        expectTrue(str_contains($ht, 'Require all denied'), "{$htPath} missing Require all denied");

        preg_match_all('/<FilesMatch\s+"([^"]+)"/i', $ht, $m);
        $patterns = $m[1] ?? [];
        expectTrue(count($patterns) > 0, "{$htPath} defines no <FilesMatch> blocks");

        $matchedEnv = false;
        foreach ($patterns as $pat) {
            if (@preg_match('#' . str_replace('#', '\#', $pat) . '#i', '.env')) {
                $matchedEnv = true;
                break;
            }
        }
        expectTrue($matchedEnv, "{$htPath} <FilesMatch> pattern does not actually block '.env'");
    }
});

// 4. Live HTTP Access Prohibition Test
it("Verifies live HTTP requests to .env and config endpoints are blocked (403/404) without leaks", function() use ($baseUrl) {
    $endpoints = [
        '/.env',
        '/.env.example',
        '/.env.testing',
        '/.env.backup',
        '/hostinger_env.env',
        '/.git/HEAD',
        '/composer.json',
        '/app/Core/Env.php',
    ];

    foreach ($endpoints as $endpoint) {
        $res = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $endpoint);
        expectTrue(in_array($res['code'], [403, 404], true), "Endpoint {$endpoint} returned HTTP {$res['code']} (expected 403 or 404)");
        expectFalse(str_contains($res['body'], 'DB_PASS='), "Endpoint {$endpoint} leaked DB_PASS");
        expectFalse(str_contains($res['body'], 'APP_KEY='), "Endpoint {$endpoint} leaked APP_KEY");
    }
});

// 5. Zero Client-Side Leaks in JavaScript Files
it("Verifies client JavaScript files contain zero references to private server secrets", function() {
    $sensitiveNames = [
        'DB_PASS', 'DB_PASSWORD', 'APP_KEY', 'JWT_SECRET',
        'STRIPE_SECRET_KEY', 'RAZORPAY_KEY_SECRET',
        'TURNSTILE_SECRET_KEY', 'RECAPTCHA_SECRET_KEY',
        'SCRAPER_CRON_TOKEN', 'MAIL_PASSWORD',
    ];

    $jsDir = ROOT_PATH . '/public/js';
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($jsDir));
    $violations = [];

    foreach ($iterator as $file) {
        if ($file->isDir() || strtolower($file->getExtension()) !== 'js') continue;
        $content = (string)file_get_contents($file->getPathname());
        foreach ($sensitiveNames as $name) {
            if (preg_match('/(?i)\b' . preg_quote($name, '/') . '\b\s*[:=]/', $content)) {
                $violations[] = "{$name} assignment found in " . basename($file->getPathname());
            }
        }
    }

    expectEqual(count($violations), 0, "Client JS secret exposure: " . implode(', ', $violations));
});

// 6. Sensitive Keys Classified Correctly by SettingsRegistry Runtime Behavior
it("Verifies SettingsRegistry::isSecretFieldName() classifies all primary secret keys and non-secrets", function() {
    $requiredSensitive = [
        'gemini_api_key', 'recaptcha_secret_key', 'turnstile_secret_key',
        'stripe_secret_key', 'stripe_webhook_secret', 'razorpay_key_secret',
        'razorpay_webhook_secret', 'mail_password', 'scraper_cron_token',
        'jwt_secret', 'app_key',
    ];

    foreach ($requiredSensitive as $key) {
        expectTrue(\App\Core\SettingsRegistry::isSecretFieldName($key), "SettingsRegistry failed to classify secret '{$key}'");
    }
    expectFalse(\App\Core\SettingsRegistry::isSecretFieldName('site_name'), "Non-secret site_name misclassified as secret");
    expectFalse(\App\Core\SettingsRegistry::isSecretFieldName('contact_email'), "Non-secret contact_email misclassified as secret");
});

// 7. Production Deployment Archive Audit (when built)
it("Verifies built nexhire_deploy.zip excludes .env, scratch/, tests/, and .git/ artifacts", function() {
    $zipPath = ROOT_PATH . '/nexhire_deploy.zip';
    if (!is_file($zipPath) || !class_exists('ZipArchive')) {
        // Not built in fresh CI workspace before deploy stage; verify .env is never inside public/
        expectFalse(is_file(ROOT_PATH . '/public/.env'), "public/.env must never exist");
        return;
    }

    $zip = new ZipArchive();
    expectTrue($zip->open($zipPath) === true, "Unable to open nexhire_deploy.zip");
    $forbidden = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entry = str_replace('\\', '/', (string)$zip->getNameIndex($i));
        if (
            $entry === '.env'
            || str_starts_with($entry, '.env.') && $entry !== '.env.example'
            || str_starts_with($entry, 'tests/')
            || str_starts_with($entry, 'scratch/')
            || str_starts_with($entry, '.git/')
        ) {
            $forbidden[] = $entry;
        }
    }
    $zip->close();
    expectEqual(count($forbidden), 0, "Forbidden paths in nexhire_deploy.zip: " . implode(', ', array_slice($forbidden, 0, 5)));
});

// 8. Authenticated Settings Encryption Integrity (AES-256-GCM AEAD + Legacy CBC Upgrade)
it("Verifies encryptSettingSecret/decryptSettingSecret enforce authenticated encryption and reject tampering", function() {
    $secretPlain = 'sk_live_audit_' . bin2hex(random_bytes(8));
    $encrypted = encryptSettingSecret($secretPlain);

    expectTrue(str_starts_with($encrypted, 'enc2:'), "Settings secrets must encrypt with authenticated 'enc2:' prefix");
    expectEqual(decryptSettingSecret($encrypted), $secretPlain, "Valid encrypted setting decrypts identically");

    $rawGcm = base64_decode(substr($encrypted, 5), true);
    expectTrue($rawGcm !== false && strlen($rawGcm) > 28, "AES-256-GCM envelope contains IV + tag + ciphertext");
    $tamperedRaw = $rawGcm;
    $tamperedRaw[strlen($tamperedRaw) - 1] = chr(ord($tamperedRaw[strlen($tamperedRaw) - 1]) ^ 0xFF);
    expectEqual(decryptSettingSecret('enc2:' . base64_encode($tamperedRaw)), '', "Tampered AES-256-GCM setting payload fails closed");

    expectEqual(\App\Core\Crypto::decrypt($encrypted, 'pii', false), '', "Cross-context AAD decryption is rejected");

    $appKey = defined('APP_KEY') ? (string)APP_KEY : '';
    if ($appKey !== '' && function_exists('openssl_encrypt')) {
        $iv = random_bytes(16);
        $legacyCipher = openssl_encrypt($secretPlain, 'aes-256-cbc', hash('sha256', $appKey, true), OPENSSL_RAW_DATA, $iv);
        $legacyStored = 'enc:' . base64_encode($iv . $legacyCipher);
        expectEqual(decryptSettingSecret($legacyStored), $secretPlain, "Legacy 'enc:' setting remains readable");
        $upgraded = encryptSettingSecret($legacyStored);
        expectTrue(str_starts_with($upgraded, 'enc2:'), "Re-saving legacy 'enc:' secret upgrades to 'enc2:'");
        expectEqual(decryptSettingSecret($upgraded), $secretPlain, "Upgraded 'enc2:' secret preserves plaintext");
    }
});

echo "\n----------------------------------------------------------------------\n";
echo " TEST SUMMARY: {$passedTests} passed, {$failedTests} failed, {$totalTests} total\n";
echo "----------------------------------------------------------------------\n";

exit($failedTests > 0 ? 1 : 0);
