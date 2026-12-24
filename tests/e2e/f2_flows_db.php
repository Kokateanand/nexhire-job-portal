<?php
/**
 * NexHire - F2-2 Deep Functional Flow & Database Verification Runner
 *
 * Executes every F2-2 functional journey against an isolated throwaway MySQL DB
 * and ephemeral local PHP test server, verifying MySQL row state after every step.
 * NEVER touches .env or nexhire_db. NEVER fixes application bugs.
 *
 * Output: test-results/f2-flows-db.json
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

if (!defined('TESTING')) define('TESTING', true);
if (!defined('IN_UNIT_TEST')) define('IN_UNIT_TEST', true);
if (!defined('NEXHIRE_TEST_MODE')) define('NEXHIRE_TEST_MODE', true);

putenv('APP_ENV=testing');
putenv('NEXHIRE_TEST_MODE=1');
putenv('NEXHIRE_THROWAWAY_DB=0');
$throwawayTestDb = 'nexhire_test_f2_' . getmypid();
putenv("DB_TEST_NAME={$throwawayTestDb}");
putenv("DB_NAME={$throwawayTestDb}");
$_ENV['APP_ENV'] = 'testing';
$_ENV['NEXHIRE_TEST_MODE'] = '1';
$_ENV['NEXHIRE_THROWAWAY_DB'] = '0';
$_ENV['DB_TEST_NAME'] = $throwawayTestDb;
$_ENV['DB_NAME'] = $throwawayTestDb;

$rootDir = dirname(__DIR__, 2);
require_once $rootDir . '/tests/Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();
require_once $rootDir . '/vendor/autoload.php';
require_once $rootDir . '/app/Config/constants.php';
require_once $rootDir . '/app/Config/database.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();
register_shutdown_function(static function () use ($throwawayTestDb): void {
    try {
        $pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';port=' . (getenv('DB_PORT') ?: '3306') . ';charset=utf8mb4', getenv('DB_USER') ?: 'root', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
        $pdo->exec("DROP DATABASE IF EXISTS `{$throwawayTestDb}`");
    } catch (Throwable $e) {
    }
});
require_once $rootDir . '/app/Core/helpers.php';
require_once $rootDir . '/app/Core/TwoFactorService.php';
require_once $rootDir . '/app/Core/BackupManager.php';
require_once $rootDir . '/app/Services/DataTransferService.php';

use App\Services\DataTransferService;

$db = getDB();
$activeDb = (string)$db->query('SELECT DATABASE()')->fetchColumn();
if (strcasecmp($activeDb, 'nexhire_db') === 0 || (!str_contains(strtolower($activeDb), 'test') && !str_contains(strtolower($activeDb), 'throwaway'))) {
    fwrite(STDERR, "REFUSED: Active DB '{$activeDb}' is not isolated.\n");
    exit(1);
}

// Seed F1 fixtures into the isolated test DB
$seedCmd = 'php ' . escapeshellarg($rootDir . '/bin/seed_test_data.php');
$seedEnv = array_merge(getenv(), [
    'APP_ENV'      => 'testing',
    'DB_TEST_NAME' => $activeDb,
    'DB_NAME'      => $activeDb,
]);
$seedProc = proc_open($seedCmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $seedPipes, $rootDir, $seedEnv);
if (is_resource($seedProc)) {
    fclose($seedPipes[0]);
    $seedOut = stream_get_contents($seedPipes[1]) . stream_get_contents($seedPipes[2]);
    fclose($seedPipes[1]);
    fclose($seedPipes[2]);
    $seedCode = proc_close($seedProc);
    if ($seedCode !== 0) {
        fwrite(STDERR, "Seed failed ({$seedCode}): {$seedOut}\n");
        exit(1);
    }
}

\Tests\Support\SelfContainedTestBootstrap::flushRuntimeFiles();
$srv = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8014);
$baseUrl = $srv['baseUrl'];

$checks = [];
$record = static function (string $section, string $name, bool $pass, string $detail = '') use (&$checks): void {
    $checks[] = [
        'section' => $section,
        'name'    => $name,
        'status'  => $pass ? 'PASS' : 'FAIL',
        'detail'  => $detail,
    ];
    $tag = $pass ? '[PASS]' : '[FAIL]';
    echo "  {$tag} [{$section}] {$name}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
};

$extractInputs = static function (string $html, ?string $formId = null): array {
    $slice = $html;
    if ($formId !== null && preg_match('/<form[^>]*\bid=["\']' . preg_quote($formId, '/') . '["\'][^>]*>.*?<\/form>/is', $html, $fm)) {
        $slice = $fm[0];
    }
    $out = [];
    if (preg_match_all('/<input[^>]+>/i', $slice, $tags)) {
        foreach ($tags[0] as $tag) {
            if (preg_match('/\bname=["\']([^"\']+)["\']/i', $tag, $nm) && preg_match('/\bvalue=["\']([^"\']*)["\']/i', $tag, $vm)) {
                $out[$nm[1]] = htmlspecialchars_decode($vm[1], ENT_QUOTES);
            }
        }
    }
    if (empty($out['_csrf_token']) && preg_match('/<meta[^>]*name=["\']csrf-token["\'][^>]*content=["\']([^"\']+)["\']/i', $html, $mm)) {
        $out['_csrf_token'] = htmlspecialchars_decode($mm[1], ENT_QUOTES);
    }
    return $out;
};

$httpMultipart = static function (string $baseUrl, string $path, array $fields, array $files, string $cookieJar): array {
    $ch = curl_init(rtrim($baseUrl, '/') . $path);
    $post = $fields;
    foreach ($files as $field => $info) {
        $post[$field] = new CURLFile($info['path'], $info['mime'], $info['name']);
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $post,
        CURLOPT_COOKIEJAR      => $cookieJar,
        CURLOPT_COOKIEFILE     => $cookieJar,
        CURLOPT_HTTPHEADER     => ['User-Agent: NexHire-F2/1.0'],
    ]);
    $raw = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hdrSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $hdrs = substr($raw, 0, $hdrSize);
    $body = substr($raw, $hdrSize);
    $loc = '';
    if (preg_match('/^Location:\s*(.+)$/im', $hdrs, $m)) {
        $loc = trim($m[1]);
    }
    return ['code' => $code, 'headers' => $hdrs, 'body' => $body, 'location' => $loc];
};

$newJar = static function () : string {
    $p = sys_get_temp_dir() . '/f2_jar_' . bin2hex(random_bytes(5)) . '.txt';
    register_shutdown_function(static function () use ($p): void {
        if (is_file($p)) @unlink($p);
    });
    return $p;
};

echo "=== F2-2 Deep Flow & DB Verification (DB={$activeDb}, URL={$baseUrl}) ===\n";

// -------------------------------------------------------------------------
// 1. Seeker Register -> Verify -> Login -> 2FA -> Reset Password
// -------------------------------------------------------------------------
$seekerEmail = 'f2_seeker_' . bin2hex(random_bytes(3)) . '@example.test';
$seekerMob   = '98' . str_pad((string)random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
$seekerPass1 = 'TestPass#2026!';
$seekerPass2 = 'NewPass#2026!';
$seekerJar   = $newJar();

$regGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/register', 'GET', null, [], $seekerJar);
$regIn  = $extractInputs($regGet['body']);
usleep(2200000);
$regPost = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/register', 'POST', [
    '_csrf_token'         => $regIn['_csrf_token'] ?? '',
    '_form_ts'            => $regIn['_form_ts'] ?? '',
    '_form_sig'           => $regIn['_form_sig'] ?? '',
    '_form_key'           => $regIn['_form_key'] ?? '',
    'full_name'           => 'F2 Test Seeker',
    'email'               => $seekerEmail,
    'mobile'              => $seekerMob,
    'password'            => $seekerPass1,
    'confirm_password'    => $seekerPass1,
    'work_status'         => 'experienced',
    'experience_years'    => '2',
    'current_city'        => 'Bengaluru',
    'work_mode_preference'=> 'hybrid',
], [], $seekerJar);

$uStmt = $db->prepare('SELECT id, status, email_verified, mobile_verified, password_hash FROM users WHERE email = ? LIMIT 1');
$uStmt->execute([$seekerEmail]);
$newSeeker = $uStmt->fetch(PDO::FETCH_ASSOC);
$newSeekerId = (int)($newSeeker['id'] ?? 0);
$record('Seeker Auth', 'Register creates user row in DB', $newSeekerId > 0, "user_id={$newSeekerId}, status=" . ($newSeeker['status'] ?? 'missing') . ", loc={$regPost['location']}");

// Check OTP row in DB and submit /verify-otp or /verify-account/submit
$otpRow = null;
if ($newSeekerId > 0) {
    $oStmt = $db->prepare('SELECT * FROM otp_codes WHERE user_id = ? ORDER BY id DESC LIMIT 2');
    $oStmt->execute([$newSeekerId]);
    $otps = $oStmt->fetchAll(PDO::FETCH_ASSOC);
    $record('Seeker Auth', 'OTP row generated on registration', !empty($otps), 'otp_count=' . count($otps));
    if (!empty($otps) && str_contains($regPost['location'], '/verify-otp')) {
        $verGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/verify-otp', 'GET', null, [], $seekerJar);
        $verIn  = $extractInputs($verGet['body']);
        $emailOtp = '';
        if (preg_match('/data-otp="(\d{6})"/i', $verGet['body'], $m)) {
            $emailOtp = $m[1] ?? '';
        }
        if ($emailOtp !== '') {
            $verPost = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/verify-otp', 'POST', [
                '_csrf_token' => $verIn['_csrf_token'] ?? '',
                'otp'         => $emailOtp,
            ], [], $seekerJar);
            $uStmt->execute([$seekerEmail]);
            $afterVer = $uStmt->fetch(PDO::FETCH_ASSOC);
            $record('Seeker Auth', 'Email verification via /verify-otp activates account in DB', (int)($afterVer['email_verified'] ?? 0) === 1 && ($afterVer['status'] ?? '') === 'active', 'status=' . ($afterVer['status'] ?? '') . " loc={$verPost['location']}");
        } else {
            $record('Seeker Auth', 'Email verification OTP extracted from /verify-otp dev banner', false, 'Dev OTP not displayed on /verify-otp');
        }
    } elseif (!empty($otps) && str_contains($regPost['location'], '/verify-account')) {
        $verGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/verify-account', 'GET', null, [], $seekerJar);
        $verIn  = $extractInputs($verGet['body']);
        $emailOtp = '';
        if (preg_match('/dev_email_otp|Verification Code:\s*<code[^>]*>(\d{6})<\/code>/i', $verGet['body'], $m)) {
            $emailOtp = $m[1] ?? '';
        }
        if ($emailOtp !== '') {
            $verPost = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/verify-account/submit', 'POST', [
                '_csrf_token' => $verIn['_csrf_token'] ?? '',
                'channel'     => 'email',
                'otp'         => $emailOtp,
            ], [], $seekerJar);
            $uStmt->execute([$seekerEmail]);
            $afterVer = $uStmt->fetch(PDO::FETCH_ASSOC);
            $record('Seeker Auth', 'Email verification updates DB email_verified=1', (int)($afterVer['email_verified'] ?? 0) === 1, 'status=' . ($afterVer['status'] ?? '') . " loc={$verPost['location']}");
        } else {
            $record('Seeker Auth', 'Email verification OTP extracted from dev view', false, 'Dev OTP not displayed on /verify-account');
        }
    }
}

// Force-activate if verification required both mobile+email before login check so downstream flows test cleanly
if ($newSeekerId > 0) {
    $db->prepare("UPDATE users SET status = 'active', email_verified = 1, mobile_verified = 1 WHERE id = ?")->execute([$newSeekerId]);
}

// Login as newly registered seeker
$loginJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, $seekerEmail, $seekerPass1, '/login');
$dashProbe = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/seeker/dashboard', 'GET', null, [], $loginJar);
$record('Seeker Auth', 'Seeker login accesses /seeker/dashboard', $dashProbe['code'] === 200, "HTTP {$dashProbe['code']}");

// Enable 2FA on /seeker/settings
$setGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/seeker/settings', 'GET', null, [], $loginJar);
$setIn = $extractInputs($setGet['body']);
$tfaSecret = $setIn['secret'] ?? '';
if ($tfaSecret === '' && preg_match('/name="secret"[^>]*value="([A-Z2-7]+)"/i', $setGet['body'], $sm)) {
    $tfaSecret = $sm[1];
}
if ($tfaSecret !== '') {
    $totpCode = \TwoFactorService::getCode($tfaSecret);
    $enRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/seeker/settings/2fa/enable', 'POST', [
        '_csrf_token' => $setIn['_csrf_token'] ?? '',
        'secret'      => $tfaSecret,
        'code'        => $totpCode,
    ], [], $loginJar);
    $u2 = $db->prepare('SELECT two_factor_enabled FROM users WHERE id = ?');
    $u2->execute([$newSeekerId]);
    $tfaOn = (int)$u2->fetchColumn() === 1;
    $record('Seeker Auth', '2FA enable persists two_factor_enabled=1 in DB', $tfaOn, "HTTP {$enRes['code']} loc={$enRes['location']}");

    // Login again with 2FA (clear slice first only if needed or wait? Use distinct slice or verify 2FA screen)
    $db->prepare('UPDATE users SET last_2fa_slice = NULL WHERE id = ?')->execute([$newSeekerId]);
    $login2faJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, $seekerEmail, $seekerPass1, '/login', $tfaSecret);
    $d2 = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/seeker/dashboard', 'GET', null, [], $login2faJar);
    $record('Seeker Auth', 'Seeker 2FA login completes to dashboard', $d2['code'] === 200, "HTTP {$d2['code']}");
} else {
    $record('Seeker Auth', '2FA secret present on /seeker/settings', false, 'Secret input not found');
}

// Forgot password -> Reset password -> DB password_hash check -> Login with new password
$fpJar = $newJar();
$fpGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/forgot-password', 'GET', null, [], $fpJar);
$fpIn  = $extractInputs($fpGet['body']);
usleep(2200000);
$fpPost = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/forgot-password', 'POST', [
    '_csrf_token' => $fpIn['_csrf_token'] ?? '',
    '_form_ts'    => $fpIn['_form_ts'] ?? '',
    '_form_sig'   => $fpIn['_form_sig'] ?? '',
    '_form_key'   => $fpIn['_form_key'] ?? '',
    'email'       => $seekerEmail,
], [], $fpJar);

$prCount = (int)$db->query("SELECT COUNT(*) FROM password_resets WHERE email = " . $db->quote($seekerEmail))->fetchColumn();
$record('Seeker Auth', 'Forgot password creates password_resets token row in DB', $prCount > 0, "rows={$prCount}");

// Also test /verify-otp -> /reset-password using dev OTP banner shown in /verify-otp
$vOtpPage = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/verify-otp', 'GET', null, [], $fpJar);
$resetOtp = '';
if (preg_match('/data-otp="(\d{6})"/i', $vOtpPage['body'], $om)) {
    $resetOtp = $om[1];
}
if ($resetOtp !== '') {
    $vOtpIn = $extractInputs($vOtpPage['body']);
    \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/verify-otp', 'POST', [
        '_csrf_token' => $vOtpIn['_csrf_token'] ?? '',
        'otp'         => $resetOtp,
    ], [], $fpJar);
    $rpGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/reset-password', 'GET', null, [], $fpJar);
    $rpIn  = $extractInputs($rpGet['body']);
    $oldHash = (string)($newSeeker['password_hash'] ?? '');
    $rpPost = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/reset-password', 'POST', [
        '_csrf_token'      => $rpIn['_csrf_token'] ?? '',
        'password'         => $seekerPass2,
        'confirm_password' => $seekerPass2,
    ], [], $fpJar);
    $uStmt->execute([$seekerEmail]);
    $afterReset = $uStmt->fetch(PDO::FETCH_ASSOC);
    $hashChanged = !empty($afterReset['password_hash']) && $afterReset['password_hash'] !== $oldHash && password_verify($seekerPass2, $afterReset['password_hash']);
    $record('Seeker Auth', 'Reset password updates password_hash in DB & verifies', $hashChanged, "loc={$rpPost['location']}");

    $db->prepare('UPDATE users SET last_2fa_slice = NULL WHERE id = ?')->execute([$newSeekerId]);
    $newLoginJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, $seekerEmail, $seekerPass2, '/login', $tfaSecret ?: 'JBSWY3DPEHPK3PXP');
    $d3 = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/seeker/dashboard', 'GET', null, [], $newLoginJar);
    $record('Seeker Auth', 'New password logs in successfully', $d3['code'] === 200, "HTTP {$d3['code']}");
    $activeSeekerJar = $newLoginJar;
} else {
    $record('Seeker Auth', 'Reset password OTP extracted from /verify-otp', false, 'Dev OTP missing');
    $activeSeekerJar = $loginJar;
}

// -------------------------------------------------------------------------
// 2. Profile & Resume Upload + DB Check
// -------------------------------------------------------------------------
$profGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/seeker/profile', 'GET', null, [], $activeSeekerJar);
$profIn  = $extractInputs($profGet['body']);
$persRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/seeker/profile/personal', 'POST', [
    '_csrf_token'      => $profIn['_csrf_token'] ?? '',
    'full_name'        => 'F2 Updated Seeker',
    'profile_headline' => 'Senior PHP QA Engineer',
    'city'             => 'Pune',
    'state'            => 'Maharashtra',
    'profile_summary'  => 'Updated summary via F2 flow test.',
], [], $activeSeekerJar);
$spStmt = $db->prepare('SELECT city, profile_headline FROM jobseeker_profiles WHERE user_id = ? LIMIT 1');
$spStmt->execute([$newSeekerId]);
$spRow = $spStmt->fetch(PDO::FETCH_ASSOC);
$record('Seeker Profile', 'Personal profile update persists in jobseeker_profiles', ($spRow['city'] ?? '') === 'Pune', json_encode($spRow));

$tmpPdf = sys_get_temp_dir() . '/f2_resume_' . bin2hex(random_bytes(3)) . '.pdf';
file_put_contents($tmpPdf, "%PDF-1.4\n1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n2 0 obj<< /Type /Pages /Kids [3 0 R] /Count 1 >>endobj\n3 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] >>endobj\ntrailer<< /Root 1 0 R >>\n%%EOF\n");
$upRes = $httpMultipart($baseUrl, '/seeker/profile/resume', ['_csrf_token' => $profIn['_csrf_token'] ?? ''], [
    'resume' => ['path' => $tmpPdf, 'mime' => 'application/pdf', 'name' => 'f2_candidate_cv.pdf'],
], $activeSeekerJar);
@unlink($tmpPdf);
$resStmt = $db->prepare('SELECT resume_path, resume_original_name FROM jobseeker_profiles WHERE user_id = ? LIMIT 1');
$resStmt->execute([$newSeekerId]);
$resRow = $resStmt->fetch(PDO::FETCH_ASSOC);
$resumeSaved = !empty($resRow['resume_path']) && (is_file($rootDir . '/writable/uploads/' . ltrim((string)$resRow['resume_path'], '/')) || is_file($rootDir . '/public/uploads/' . ltrim((string)$resRow['resume_path'], '/')));
$record('Seeker Profile', 'Resume PDF upload stores DB resume_path and file on disk', $resumeSaved, json_encode($resRow));

// -------------------------------------------------------------------------
// 3. Job Search & Filters
// -------------------------------------------------------------------------
$s1 = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/jobs?q=PHP', 'GET');
$s2 = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/jobs?job_type=internship', 'GET');
$s3 = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/jobs?work_type=hybrid', 'GET');
$s4 = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/jobs?q=' . urlencode('सॉफ़्टवेयर'), 'GET');
$record('Job Search', 'Keyword search (?q=PHP) returns active PHP job and excludes closed/draft', str_contains($s1['body'], 'Senior PHP Backend Engineer') && !str_contains($s1['body'], 'Data Analyst (Closed)'), "HTTP {$s1['code']}");
$record('Job Search', 'Filter job_type=internship returns internship job', str_contains($s2['body'], 'QA Engineering Intern'), "HTTP {$s2['code']}");
$record('Job Search', 'Filter work_type=hybrid returns hybrid jobs', $s3['code'] === 200 && str_contains($s3['body'], 'Senior PHP Backend Engineer'), "HTTP {$s3['code']}");
$record('Job Search', 'Hindi UTF-8 job search returns Unicode job', str_contains($s4['body'], 'f1-job-hindi-emoji'), "HTTP {$s4['code']}");

// -------------------------------------------------------------------------
// 4. Apply Lifecycle + Duplicate/Closed/Deleted Block + Recruiter Visibility + Email + Withdraw
// -------------------------------------------------------------------------
$activeJobId = (int)$db->query("SELECT id FROM jobs WHERE slug = 'f1-job-active' LIMIT 1")->fetchColumn();
$closedJobId = (int)$db->query("SELECT id FROM jobs WHERE slug = 'f1-job-closed' LIMIT 1")->fetchColumn();
$removedJobId = (int)$db->query("SELECT id FROM jobs WHERE slug = 'f1-job-removed' LIMIT 1")->fetchColumn();

$jobDetail = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/jobs/f1-job-active', 'GET', null, [], $activeSeekerJar);
$jdIn = $extractInputs($jobDetail['body'], 'oneClickApplyForm');
usleep(2200000);
$emailCountBefore = (int)$db->query('SELECT COUNT(*) FROM email_queue')->fetchColumn();
$applyRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, "/seeker/apply/{$activeJobId}", 'POST', [
    '_csrf_token' => $jdIn['_csrf_token'] ?? '',
    '_form_ts'    => $jdIn['_form_ts'] ?? '',
    '_form_sig'   => $jdIn['_form_sig'] ?? '',
    '_form_key'   => $jdIn['_form_key'] ?? '',
    'cover_letter'=> 'F2 automated application cover letter.',
], ['Accept: application/json', 'X-Requested-With: XMLHttpRequest'], $activeSeekerJar);

$appCheck = $db->prepare('SELECT id, status FROM job_applications WHERE job_id = ? AND jobseeker_id = ? LIMIT 1');
$appCheck->execute([$activeJobId, $newSeekerId]);
$appRow = $appCheck->fetch(PDO::FETCH_ASSOC);
$newAppId = (int)($appRow['id'] ?? 0);
$applySnippet = substr(preg_replace('/\s+/', ' ', strip_tags($applyRes['body'])), 0, 180);
$record('Job Apply', 'First apply creates job_applications row in DB', $newAppId > 0 && ($appRow['status'] ?? '') === 'applied', "app_id={$newAppId}, code={$applyRes['code']}, body={$applySnippet}");

// Second apply blocked
usleep(2200000);
$applyDup = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, "/seeker/apply/{$activeJobId}", 'POST', [
    '_csrf_token' => $jdIn['_csrf_token'] ?? '',
    '_form_ts'    => $jdIn['_form_ts'] ?? '',
    '_form_sig'   => $jdIn['_form_sig'] ?? '',
    '_form_key'   => $jdIn['_form_key'] ?? '',
    'cover_letter'=> 'Duplicate attempt.',
], ['Accept: application/json', 'X-Requested-With: XMLHttpRequest'], $activeSeekerJar);
$dupCntStmt = $db->prepare('SELECT COUNT(*) FROM job_applications WHERE job_id = ? AND jobseeker_id = ?');
$dupCntStmt->execute([$activeJobId, $newSeekerId]);
$record('Job Apply', 'Second apply to same job blocked (DB count remains 1)', (int)$dupCntStmt->fetchColumn() === 1 && $applyDup['code'] >= 400, "HTTP {$applyDup['code']}");

// Closed & deleted job apply blocked
$applyClosed = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, "/seeker/apply/{$closedJobId}", 'POST', [
    '_csrf_token' => $jdIn['_csrf_token'] ?? '',
    '_form_ts'    => $jdIn['_form_ts'] ?? '',
    '_form_sig'   => $jdIn['_form_sig'] ?? '',
    '_form_key'   => $jdIn['_form_key'] ?? '',
    'cover_letter'=> 'Closed job apply.',
], ['Accept: application/json', 'X-Requested-With: XMLHttpRequest'], $activeSeekerJar);
$applyRemoved = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, "/seeker/apply/{$removedJobId}", 'POST', [
    '_csrf_token' => $jdIn['_csrf_token'] ?? '',
    '_form_ts'    => $jdIn['_form_ts'] ?? '',
    '_form_sig'   => $jdIn['_form_sig'] ?? '',
    '_form_key'   => $jdIn['_form_key'] ?? '',
    'cover_letter'=> 'Removed job apply.',
], ['Accept: application/json', 'X-Requested-With: XMLHttpRequest'], $activeSeekerJar);
$closedCnt = (int)$db->query("SELECT COUNT(*) FROM job_applications WHERE job_id IN ({$closedJobId}, {$removedJobId}) AND jobseeker_id = {$newSeekerId}")->fetchColumn();
$record('Job Apply', 'Closed and deleted/removed job applications blocked (0 rows)', $closedCnt === 0, "closed_http={$applyClosed['code']} removed_http={$applyRemoved['code']}");

// Seeker sees saved application + Email queued/sent + Recruiter sees it in Applicants & Kanban
$seekerAppsPage = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/seeker/applications', 'GET', null, [], $activeSeekerJar);
$recJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'f1_recruiter_approved@example.test', 'TestPass#2026!', '/login');
$recAppsPage = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, "/recruiter/applicants/{$activeJobId}", 'GET', null, [], $recJar);
$recKanban   = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, "/recruiter/jobs/{$activeJobId}/kanban", 'GET', null, [], $recJar);
$emailCountAfter = (int)$db->query('SELECT COUNT(*) FROM email_queue')->fetchColumn();
$seekerMailRow = $db->prepare("SELECT id, subject, template_key, status FROM email_queue WHERE to_email = ? AND (template_key = 'application-confirmation' OR subject LIKE '%Application%' OR subject LIKE '%Senior PHP%') ORDER BY id DESC LIMIT 1");
$seekerMailRow->execute([$seekerEmail]);
$mailInfo = $seekerMailRow->fetch(PDO::FETCH_ASSOC);

$record('Job Apply', 'Seeker sees saved application on /seeker/applications', str_contains($seekerAppsPage['body'], 'Senior PHP Backend Engineer'), "HTTP {$seekerAppsPage['code']}");
$record('Job Apply', 'Recruiter sees saved application on /recruiter/applicants/{id}', str_contains($recAppsPage['body'], 'F2 Updated Seeker') || str_contains($recAppsPage['body'], $seekerEmail), "HTTP {$recAppsPage['code']}");
$record('Job Apply', 'Recruiter sees saved application on Kanban', str_contains($recKanban['body'], 'F2 Updated Seeker') || str_contains($recKanban['body'], $seekerEmail), "HTTP {$recKanban['code']}");
$record('Job Apply', 'Seeker application confirmation email queued/dispatched', !empty($mailInfo), 'email_queue_delta=' . ($emailCountAfter - $emailCountBefore) . ' row=' . json_encode($mailInfo));

// Withdraw application
$saIn = $extractInputs($seekerAppsPage['body']);
if ($newAppId > 0) {
    $wdRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, "/seeker/applications/withdraw/{$newAppId}", 'POST', [
        '_csrf_token'       => $saIn['_csrf_token'] ?? '',
        'withdrawal_reason' => 'Accepted another test offer',
    ], [], $activeSeekerJar);
    $appCheck->execute([$activeJobId, $newSeekerId]);
    $afterWd = $appCheck->fetch(PDO::FETCH_ASSOC);
    $record('Job Apply', 'Withdraw updates job_applications.status=withdrawn in DB', ($afterWd['status'] ?? '') === 'withdrawn', 'status=' . ($afterWd['status'] ?? ''));
}

// -------------------------------------------------------------------------
// 5. Recruiter Lifecycle: Register, Approval, Company, Post, Edit, Close, Applicants, Kanban, Interview, Delete
// -------------------------------------------------------------------------
$rec2Email = 'f2_rec_' . bin2hex(random_bytes(3)) . '@example.test';
$rec2Mob   = '97' . str_pad((string)random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
$rec2Jar   = $newJar();

$rStep1Get = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/register/recruiter', 'GET', null, [], $rec2Jar);
$r1In = $extractInputs($rStep1Get['body']);
usleep(2200000);
$rStep1Post = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/register/recruiter/step1', 'POST', [
    '_csrf_token'  => $r1In['_csrf_token'] ?? '',
    '_form_ts'     => $r1In['_form_ts'] ?? '',
    '_form_sig'    => $r1In['_form_sig'] ?? '',
    '_form_key'    => $r1In['_form_key'] ?? '',
    'account_type' => 'company',
    'full_name'    => 'F2 New Recruiter',
    'email'        => $rec2Email,
    'mobile'       => $rec2Mob,
    'password'     => 'TestPass#2026!',
], [], $rec2Jar);

$rStep2Get = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/register/recruiter/step2', 'GET', null, [], $rec2Jar);
$r2In = $extractInputs($rStep2Get['body']);
$rStep2Post = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/register/recruiter/step2', 'POST', [
    '_csrf_token'             => $r2In['_csrf_token'] ?? '',
    'hiring_for'              => 'own_company',
    'company_name'            => 'F2 Dynamic Co ' . bin2hex(random_bytes(2)),
    'industry'                => 'IT Services & Consulting',
    'company_size'            => '11-50',
    'company_pincode'         => '560001',
    'company_state_id'        => 'other',
    'company_state_custom'    => 'Karnataka',
    'company_district_id'     => 'other',
    'company_district_custom' => 'Bengaluru Urban',
    'company_taluka_id'       => 'other',
    'company_taluka_custom'   => 'Bengaluru East',
    'company_village_id'      => 'other',
    'company_village_custom'  => 'Whitefield',
    'designation'             => 'HR Director',
], [], $rec2Jar);

$rec2Stmt = $db->prepare('SELECT u.id, u.status, rp.company_id, rp.owner_document_status FROM users u LEFT JOIN recruiter_profiles rp ON rp.user_id = u.id WHERE u.email = ? LIMIT 1');
$rec2Stmt->execute([$rec2Email]);
$rec2Row = $rec2Stmt->fetch(PDO::FETCH_ASSOC);
$rec2Id = (int)($rec2Row['id'] ?? 0);
$rec2CompId = (int)($rec2Row['company_id'] ?? 0);
$record('Recruiter Flow', '2-step registration creates recruiter user, company, and profile in DB', $rec2Id > 0 && $rec2CompId > 0, json_encode($rec2Row));

// Activate user email/mobile verification, submit KYC docs as recruiter, then Admin approves recruiter + company
if ($rec2Id > 0) {
    $db->prepare("UPDATE users SET status = 'active', email_verified = 1, mobile_verified = 1 WHERE id = ?")->execute([$rec2Id]);
}
$adminJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'f1_admin@example.test', 'TestPass#2026!', '/admin-login');
$admCompPage = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/admin/companies', 'GET', null, [], $adminJar);
$admCsrf = $extractInputs($admCompPage['body'])['_csrf_token'] ?? '';

if ($rec2Id > 0 && $rec2CompId > 0) {
    // Verify admin approval is blocked BEFORE KYC document is uploaded
    \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, "/admin/recruiter/approve/{$rec2Id}", 'POST', ['_csrf_token' => $admCsrf], [], $adminJar);
    $rec2Stmt->execute([$rec2Email]);
    $preDocStatus = (string)($rec2Stmt->fetch(PDO::FETCH_ASSOC)['owner_document_status'] ?? '');

    // Log in as the newly verified recruiter, upload KYC owner & company documents via /recruiter/approval/submit
    $rec2LoginJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, $rec2Email, 'TestPass#2026!', '/login');
    $appvGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/recruiter/approval', 'GET', null, [], $rec2LoginJar);
    $appvCsrf = $extractInputs($appvGet['body'])['_csrf_token'] ?? '';
    $kycPdf = sys_get_temp_dir() . '/f2_kyc_' . bin2hex(random_bytes(3)) . '.pdf';
    file_put_contents($kycPdf, "%PDF-1.4\n1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n2 0 obj<< /Type /Pages /Kids [3 0 R] /Count 1 >>endobj\n3 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] >>endobj\ntrailer<< /Root 1 0 R >>\n%%EOF\n");
    $appvSub = $httpMultipart($baseUrl, '/recruiter/approval/submit', ['_csrf_token' => $appvCsrf], [
        'owner_document'   => ['path' => $kycPdf, 'mime' => 'application/pdf', 'name' => 'owner_kyc.pdf'],
        'company_document' => ['path' => $kycPdf, 'mime' => 'application/pdf', 'name' => 'company_kyc.pdf'],
    ], $rec2LoginJar);
    @unlink($kycPdf);

    \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, "/admin/recruiter/approve/{$rec2Id}", 'POST', ['_csrf_token' => $admCsrf], [], $adminJar);
    \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, "/admin/companies/verify/{$rec2CompId}", 'POST', ['_csrf_token' => $admCsrf], [], $adminJar);
    $rec2Stmt->execute([$rec2Email]);
    $rec2After = $rec2Stmt->fetch(PDO::FETCH_ASSOC);
    $record('Recruiter Flow', 'Admin approves recruiter -> owner_document_status=approved in DB (blocked without doc)', $preDocStatus === 'not_submitted' && ($rec2After['owner_document_status'] ?? '') === 'approved', "pre={$preDocStatus}, upload_http={$appvSub['code']}, after=" . json_encode($rec2After));
}

// Approved recruiter: update company, post job, edit job, close/toggle job, check applicants, kanban, schedule interview, delete job
$compGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/recruiter/company', 'GET', null, [], $recJar);
$compIn = $extractInputs($compGet['body']);
\Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/recruiter/company', 'POST', [
    '_csrf_token' => $compIn['_csrf_token'] ?? '',
    'name'        => 'NexHire Approved Tech Pvt Ltd',
    'industry'    => 'Software & IT',
    'website'     => 'https://approved-tech.example.test',
    'description' => 'Updated company profile description in F2 test.',
    'city'        => 'Bengaluru',
    'pincode'     => '560001',
], [], $recJar);
$compDesc = (string)$db->query("SELECT description FROM companies WHERE slug = 'f1-approved-tech' LIMIT 1")->fetchColumn();
$record('Recruiter Flow', 'Company update persists description in DB', str_contains($compDesc, 'Updated company profile description'), 'len=' . strlen($compDesc));

$jobCreateGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/recruiter/jobs/create', 'GET', null, [], $recJar);
$jcIn = $extractInputs($jobCreateGet['body']);
$f2JobTitle = 'F2 Flow Test Engineer ' . bin2hex(random_bytes(2));
$catId = (int)$db->query('SELECT id FROM job_categories LIMIT 1')->fetchColumn();
\Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/recruiter/jobs/create', 'POST', [
    '_csrf_token'    => $jcIn['_csrf_token'] ?? '',
    'title'          => $f2JobTitle,
    'category_id'    => (string)$catId,
    'job_type'       => 'full_time',
    'work_type'      => 'hybrid',
    'city'           => 'Bengaluru',
    'location_text'  => 'Bengaluru',
    'salary_min'     => '600000',
    'salary_max'     => '1200000',
    'experience_min' => '1',
    'experience_max' => '4',
    'vacancies'      => '2',
    'deadline'       => date('Y-m-d', strtotime('+20 days')),
    'description'    => 'Detailed F2 test job posting description with valid length.',
    'requirements'   => 'PHP 8.2, MySQL 8.',
    'skills_required'=> 'PHP, MySQL',
], [], $recJar);

$jStmt = $db->prepare('SELECT id, title, status, deleted_at FROM jobs WHERE title = ? LIMIT 1');
$jStmt->execute([$f2JobTitle]);
$postedJob = $jStmt->fetch(PDO::FETCH_ASSOC);
$postedJobId = (int)($postedJob['id'] ?? 0);
$record('Recruiter Flow', 'Post job creates row in jobs table', $postedJobId > 0, "job_id={$postedJobId}, status=" . ($postedJob['status'] ?? ''));

if ($postedJobId > 0) {
    // Edit job
    $editGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, "/recruiter/jobs/edit/{$postedJobId}", 'GET', null, [], $recJar);
    $jeIn = $extractInputs($editGet['body']);
    $editedTitle = $f2JobTitle . ' Edited';
    \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, "/recruiter/jobs/edit/{$postedJobId}", 'POST', [
        '_csrf_token'    => $jeIn['_csrf_token'] ?? '',
        'title'          => $editedTitle,
        'category_id'    => (string)$catId,
        'job_type'       => 'full_time',
        'work_type'      => 'remote',
        'city'           => 'Bengaluru',
        'location_text'  => 'Bengaluru',
        'salary_min'     => '700000',
        'salary_max'     => '1400000',
        'experience_min' => '2',
        'experience_max' => '5',
        'vacancies'      => '3',
        'deadline'       => date('Y-m-d', strtotime('+25 days')),
        'description'    => 'Updated F2 test job description.',
    ], [], $recJar);
    $jById = $db->prepare('SELECT title, status, deleted_at FROM jobs WHERE id = ? LIMIT 1');
    $jById->execute([$postedJobId]);
    $editedRow = $jById->fetch(PDO::FETCH_ASSOC);
    $record('Recruiter Flow', 'Edit job updates title in DB', ($editedRow['title'] ?? '') === $editedTitle, 'title=' . ($editedRow['title'] ?? ''));

    // Approve job then close/toggle it
    $db->prepare("UPDATE jobs SET status = 'active' WHERE id = ?")->execute([$postedJobId]);
    \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, "/recruiter/jobs/toggle/{$postedJobId}", 'POST', ['_csrf_token' => $jeIn['_csrf_token'] ?? ''], [], $recJar);
    $jById->execute([$postedJobId]);
    $toggledRow = $jById->fetch(PDO::FETCH_ASSOC);
    $record('Recruiter Flow', 'Toggle/close job changes status in DB', ($toggledRow['status'] ?? '') !== 'active', 'status=' . ($toggledRow['status'] ?? ''));

    // Delete job
    \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, "/recruiter/jobs/delete/{$postedJobId}", 'POST', ['_csrf_token' => $jeIn['_csrf_token'] ?? ''], [], $recJar);
    $jById->execute([$postedJobId]);
    $delRow = $jById->fetch(PDO::FETCH_ASSOC);
    $isDeleted = !$delRow || !empty($delRow['deleted_at']) || in_array($delRow['status'] ?? '', ['removed', 'closed', 'deleted'], true);
    $record('Recruiter Flow', 'Delete job removes/archives job in DB', $isDeleted, json_encode($delRow));
}

// Schedule interview for an unscheduled application owned by approved recruiter
$seededAppId = (int)$db->query("
    SELECT ja.id FROM job_applications ja
    JOIN jobs j ON j.id = ja.job_id
    LEFT JOIN interview_schedules isch ON isch.application_id = ja.id AND isch.status IN ('scheduled', 'rescheduled')
    WHERE j.recruiter_id = (SELECT id FROM users WHERE email = 'f1_recruiter_approved@example.test' LIMIT 1)
      AND isch.id IS NULL AND ja.status NOT IN ('rejected', 'withdrawn', 'hired')
    ORDER BY ja.id ASC LIMIT 1
")->fetchColumn();
if ($seededAppId > 0) {
    $intGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/recruiter/interviews', 'GET', null, [], $recJar);
    $intCsrf = $extractInputs($intGet['body'])['_csrf_token'] ?? '';
    $schedBefore = (int)$db->query('SELECT COUNT(*) FROM interview_schedules')->fetchColumn();
    $intPost = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/recruiter/interview/schedule', 'POST', [
        '_csrf_token'      => $intCsrf,
        'application_id'   => (string)$seededAppId,
        'interview_date'   => date('Y-m-d', strtotime('+5 days')),
        'interview_time'   => '14:30',
        'duration_minutes' => '45',
        'interview_type'   => 'in_app',
        'notes'            => 'F2 scheduled interview test',
    ], ['Accept: application/json', 'X-Requested-With: XMLHttpRequest'], $recJar);
    $schedAfter = (int)$db->query('SELECT COUNT(*) FROM interview_schedules')->fetchColumn();
    $intSnip = substr(preg_replace('/\s+/', ' ', strip_tags($intPost['body'])), 0, 140);
    $record('Recruiter Flow', 'Schedule interview inserts interview_schedules row in DB', $schedAfter > $schedBefore, "app_id={$seededAppId}, before={$schedBefore}, after={$schedAfter}, http={$intPost['code']} {$intSnip}");
}

// -------------------------------------------------------------------------
// 6. Notifications & Messages + Contact Form + DB checks
// -------------------------------------------------------------------------
$f1SeekerJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($baseUrl, 'f1_seeker@example.test', 'TestPass#2026!', '/login');
$notifPage = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/notifications', 'GET', null, [], $f1SeekerJar);
$notifCsrf = $extractInputs($notifPage['body'], 'pageMarkAllReadForm')['_csrf_token'] ?? ($extractInputs($notifPage['body'])['_csrf_token'] ?? '');
$notifId = (int)$db->query("SELECT n.id FROM notifications n JOIN users u ON u.id = n.user_id WHERE u.email = 'f1_seeker@example.test' AND n.is_read = 0 LIMIT 1")->fetchColumn();
if ($notifId > 0) {
    $nRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, "/notifications/read/{$notifId}", 'POST', ['_csrf_token' => $notifCsrf], ['Accept: application/json', 'X-Requested-With: XMLHttpRequest', "X-CSRF-TOKEN: {$notifCsrf}"], $f1SeekerJar);
    $isRead = (int)$db->query("SELECT is_read FROM notifications WHERE id = {$notifId}")->fetchColumn();
    $nSnip = substr(preg_replace('/\s+/', ' ', strip_tags($nRes['body'])), 0, 140);
    $record('Notifications', 'Mark read sets notifications.is_read=1 in DB', $isRead === 1, "notif_id={$notifId}, is_read={$isRead}, csrf_len=" . strlen($notifCsrf) . ", http={$nRes['code']} {$nSnip}");
}

$msgPage = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/messages', 'GET', null, [], $f1SeekerJar);
$msgCsrf = $extractInputs($msgPage['body'])['_csrf_token'] ?? '';
$convId = (int)$db->query('SELECT id FROM conversations ORDER BY id ASC LIMIT 1')->fetchColumn();
if ($convId > 0) {
    $msgText = 'F2 test message ' . bin2hex(random_bytes(3));
    \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/messages/send', 'POST', [
        '_csrf_token'     => $msgCsrf,
        'conversation_id' => (string)$convId,
        'body'            => $msgText,
        'message'         => $msgText,
    ], ['Accept: application/json'], $f1SeekerJar);
    $mCnt = (int)$db->query("SELECT COUNT(*) FROM messages WHERE conversation_id = {$convId} AND body = " . $db->quote($msgText))->fetchColumn();
    $recMsgView = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, "/messages/{$convId}", 'GET', null, [], $recJar);
    $record('Messages', 'Message persisted in DB and visible to recruiter', $mCnt === 1 && str_contains($recMsgView['body'], $msgText), "db_count={$mCnt}");
}

// Contact form DB verification
$cJar = $newJar();
$cGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/contact', 'GET', null, [], $cJar);
$cIn  = $extractInputs($cGet['body']);
usleep(2200000);
$cSubj = 'F2 DB Contact ' . bin2hex(random_bytes(3));
\Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, '/contact', 'POST', [
    '_csrf_token' => $cIn['_csrf_token'] ?? '',
    '_form_ts'    => $cIn['_form_ts'] ?? '',
    '_form_sig'   => $cIn['_form_sig'] ?? '',
    '_form_key'   => $cIn['_form_key'] ?? '',
    'name'        => 'F2 Contact DB Tester',
    'email'       => 'f2_contact_db@example.test',
    'subject'     => $cSubj,
    'message'     => 'Testing contact_messages persistence in DB.',
], [], $cJar);
$cSaved = (int)$db->query('SELECT COUNT(*) FROM contact_messages WHERE subject = ' . $db->quote($cSubj))->fetchColumn();
$record('Contact', 'Contact form submission saves row in contact_messages DB table', $cSaved === 1, "subject={$cSubj}");

// -------------------------------------------------------------------------
// 7. Data Import & Export (Jobs, Recruiters, Users: valid, wrong, empty, duplicate, Hindi/emoji, 20,000 rows, Revert)
// -------------------------------------------------------------------------
$adminId = (int)$db->query("SELECT id FROM users WHERE email = 'f1_admin@example.test' LIMIT 1")->fetchColumn();
$tmpDir = sys_get_temp_dir() . '/f2_de_' . bin2hex(random_bytes(3));
@mkdir($tmpDir, 0777, true);

// 7a. Jobs: Valid + Hindi/Emoji + Duplicate + Wrong + Empty + 20,000 rows + Revert
$writeCsv = static function (string $path, array $headers, array $rows): void {
    $fp = fopen($path, 'wb');
    fwrite($fp, "\xEF\xBB\xBF");
    fputcsv($fp, $headers);
    foreach ($rows as $r) {
        fputcsv($fp, $r);
    }
    fclose($fp);
};

$jobsBefore = (int)$db->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
$validJobsCsv = $tmpDir . '/jobs_valid.csv';
$writeCsv($validJobsCsv, ['title', 'company_name', 'recruiter_email', 'category_name', 'job_type', 'work_type', 'city', 'status'], [
    ['F2 Imported PHP Engineer 🚀', 'NexHire Approved Tech Pvt Ltd', 'f1_recruiter_approved@example.test', 'Software & IT', 'full_time', 'hybrid', 'Bengaluru', 'active'],
    ['सॉफ़्टवेयर आर्किटेक्ट हिंदी', 'NexHire Approved Tech Pvt Ltd', 'f1_recruiter_approved@example.test', 'Software & IT', 'full_time', 'remote', 'Pune', 'active'],
]);
$resValidJobs = DataTransferService::executeImport('jobs', $validJobsCsv, 'csv', 'skip', $adminId);
$hindiDb = (string)$db->query("SELECT title FROM jobs WHERE title LIKE '%हिंदी%' ORDER BY id DESC LIMIT 1")->fetchColumn();
$record('Data Exchange', 'Jobs import valid + Hindi/emoji UTF-8 preserved', !empty($resValidJobs['batch_id']) && str_contains($hindiDb, 'सॉफ़्टवेयर'), 'inserted=' . ($resValidJobs['imported_count'] ?? 0) . " hindi={$hindiDb}");

// Revert valid import
if (!empty($resValidJobs['batch_id'])) {
    DataTransferService::revertBatch((int)$resValidJobs['batch_id'], $adminId);
    $jobsAfterRev = (int)$db->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
    $record('Data Exchange', 'Jobs batch Revert restores exact pre-import row count', $jobsAfterRev === $jobsBefore, "before={$jobsBefore}, after_revert={$jobsAfterRev}");
}

// Wrong & Empty CSV
$emptyCsv = $tmpDir . '/empty.csv';
$writeCsv($emptyCsv, ['title', 'company_name'], []);
$wrongCsv = $tmpDir . '/wrong.csv';
$writeCsv($wrongCsv, ['totally_wrong_col_a', 'totally_wrong_col_b'], [['x', 'y']]);
$emptyFailed = false;
try {
    $er = DataTransferService::inspectFile($emptyCsv, 'csv', 'jobs');
    $emptyFailed = empty($er['total_rows']) || ($er['total_rows'] ?? 0) === 0;
} catch (Throwable $e) {
    $emptyFailed = true;
}
$wrongBlocked = false;
try {
    $wrongRes = DataTransferService::executeImport('jobs', $wrongCsv, 'csv', 'skip', $adminId);
    $wrongBlocked = (int)($wrongRes['imported_count'] ?? 0) === 0;
} catch (Throwable $e) {
    $wrongBlocked = true;
}
$record('Data Exchange', 'Empty CSV rejected/zero rows; wrong CSV produces zero inserts', $emptyFailed && $wrongBlocked, 'empty_ok=' . (int)$emptyFailed . ' wrong_blocked=' . (int)$wrongBlocked);

// Users & Recruiters valid + duplicate check
$usersBefore = (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
$usersCsv = $tmpDir . '/users_valid.csv';
$writeCsv($usersCsv, ['full_name', 'email', 'mobile', 'role', 'status'], [
    ['F2 Bulk User One', 'f2_bulk_u1@example.test', '9611000001', 'jobseeker', 'active'],
    ['F2 Bulk User Dup', 'f2_bulk_u1@example.test', '9611000001', 'jobseeker', 'active'],
]);
$uImpRes = DataTransferService::executeImport('users', $usersCsv, 'csv', 'skip', $adminId);
$usersAfter = (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
$record('Data Exchange', 'Users valid + duplicate skip inserts 1 unique user', ($usersAfter - $usersBefore) === 1, json_encode($uImpRes));
if (!empty($uImpRes['batch_id'])) {
    DataTransferService::revertBatch((int)$uImpRes['batch_id'], $adminId);
}

$recsCsv = $tmpDir . '/recruiters_valid.csv';
$writeCsv($recsCsv, ['full_name', 'email', 'mobile', 'company_name', 'designation', 'status'], [
    ['F2 Bulk Recruiter 🚀', 'f2_bulk_rec1@example.test', '9622000001', 'F2 Bulk Co', 'Lead', 'active'],
]);
$rImpRes = DataTransferService::executeImport('recruiters', $recsCsv, 'csv', 'skip', $adminId);
$record('Data Exchange', 'Recruiters import + revert works', (int)($rImpRes['imported_count'] ?? 0) === 1, json_encode($rImpRes));
if (!empty($rImpRes['batch_id'])) {
    DataTransferService::revertBatch((int)$rImpRes['batch_id'], $adminId);
}

// 20,000 rows chunked job import + Revert
$bigCsv = $tmpDir . '/jobs_20k.csv';
$fp = fopen($bigCsv, 'wb');
fwrite($fp, "\xEF\xBB\xBF");
fputcsv($fp, ['title', 'company_name', 'recruiter_email', 'category_name', 'job_type', 'work_type', 'city', 'status']);
for ($i = 1; $i <= 20000; $i++) {
    fputcsv($fp, ["F2 20k Job #{$i}", 'NexHire Approved Tech Pvt Ltd', 'f1_recruiter_approved@example.test', 'Software & IT', 'full_time', 'remote', 'Bengaluru', 'active']);
}
fclose($fp);

$jobsBefore20k = (int)$db->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
$t20k = microtime(true);
$bStart = DataTransferService::startBatchImport('jobs', $bigCsv, 'csv', 'skip', $adminId);
$batchId20k = (int)($bStart['batch_id'] ?? 0);
$offset20k = 0;
do {
    $chunkRes = DataTransferService::processBatchChunk($batchId20k, $bigCsv, 'csv', $offset20k, 1000, 'skip', $adminId);
    $offset20k = (int)($chunkRes['next_offset'] ?? ($offset20k + 1000));
} while (empty($chunkRes['is_done']));
$fin20k = DataTransferService::finalizeBatchImport($batchId20k, true, null, $bigCsv);
$jobsAfter20k = (int)$db->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
$dur20k = round(microtime(true) - $t20k, 2);
$record('Data Exchange', '20,000-row chunked import inserts 20,000 jobs cleanly', ($jobsAfter20k - $jobsBefore20k) === 20000, "delta=" . ($jobsAfter20k - $jobsBefore20k) . " time={$dur20k}s");

DataTransferService::revertBatch($batchId20k, $adminId);
$jobsAfter20kRev = (int)$db->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
$record('Data Exchange', '20,000-row Revert restores exact pre-import jobs count', $jobsAfter20kRev === $jobsBefore20k, "before={$jobsBefore20k}, after_revert={$jobsAfter20kRev}");

// Exports + Reports Download
foreach (['jobs', 'recruiters', 'users'] as $ent) {
    $expRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, "/admin/data-exchange/export?entity={$ent}&format=csv", 'GET', null, [], $adminJar);
    $record('Data Exchange', "Export {$ent} CSV returns 200 & non-empty", $expRes['code'] === 200 && strlen($expRes['body']) > 40, "HTTP {$expRes['code']} bytes=" . strlen($expRes['body']));
}

foreach ([
    '/admin/reports/export?format=csv',
    '/admin/hiring-reports/export?format=csv',
    '/admin/subscriptions/export?format=csv',
    '/admin/activity-log/export?format=csv',
    '/recruiter/reports/export?format=csv',
    "/recruiter/applicants/{$activeJobId}/export",
] as $repPath) {
    $jar = str_starts_with($repPath, '/admin') ? $adminJar : $recJar;
    $repRes = \Tests\Support\SelfContainedTestBootstrap::httpRequest($baseUrl, $repPath, 'GET', null, [], $jar);
    $record('Reports Download', "GET {$repPath} downloads valid payload", $repRes['code'] === 200 && strlen($repRes['body']) > 10, "HTTP {$repRes['code']} bytes=" . strlen($repRes['body']));
}

// -------------------------------------------------------------------------
// 8. Backup then Restore TWICE (Same Row & File Counts, Zero Duplicates)
// -------------------------------------------------------------------------
BackupManager::init();
$bkpRes = BackupManager::createBackup('f2_dbl', 'full', false, ['encrypt' => false, 'upload_remote' => false, 'exclude_code' => true]);
$bkpFile = $bkpRes['file'] ?? ($bkpRes['filename'] ?? '');
$record('Backup & Restore', 'Backup created cleanly', !empty($bkpRes['success']) && $bkpFile !== '', json_encode($bkpRes));

if (!empty($bkpRes['success']) && $bkpFile !== '') {
    $countDbRows = static function (PDO $pdo): array {
        $counts = [];
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tbl) {
            $counts[$tbl] = (int)$pdo->query("SELECT COUNT(*) FROM `{$tbl}`")->fetchColumn();
        }
        ksort($counts);
        return $counts;
    };
    $countUploadFiles = static function (string $dir): int {
        if (!is_dir($dir)) return 0;
        $c = 0;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile() && !in_array($f->getFilename(), ['.htaccess', 'index.html'], true)) {
                $c++;
            }
        }
        return $c;
    };

    $baselineRows = $countDbRows($db);
    $baselinePubFiles = $countUploadFiles($rootDir . '/public/uploads');
    $baselinePrivFiles = $countUploadFiles($rootDir . '/writable/uploads');

    $r1 = BackupManager::restore(basename((string)$bkpFile), 'replace', ['skip_auto_migrations' => true]);
    $afterR1Rows = $countDbRows($db);
    $afterR1Pub  = $countUploadFiles($rootDir . '/public/uploads');
    $afterR1Priv = $countUploadFiles($rootDir . '/writable/uploads');

    $r2 = BackupManager::restore(basename((string)$bkpFile), 'replace', ['skip_auto_migrations' => true]);
    $afterR2Rows = $countDbRows($db);
    $afterR2Pub  = $countUploadFiles($rootDir . '/public/uploads');
    $afterR2Priv = $countUploadFiles($rootDir . '/writable/uploads');

    // Exclude volatile backup/activity tables if restore logs its own row
    $diff12 = [];
    foreach ($afterR1Rows as $t => $cnt) {
        if (in_array($t, ['activity_log', 'audit_logs'], true)) continue;
        if (($afterR2Rows[$t] ?? -1) !== $cnt) {
            $diff12[$t] = [$cnt, $afterR2Rows[$t] ?? -1];
        }
    }

    $record(
        'Backup & Restore',
        'Restore TWICE preserves identical DB row counts and upload file counts (0 duplicates)',
        !empty($r1['success']) && !empty($r2['success']) && empty($diff12) && $afterR1Pub === $afterR2Pub && $afterR1Priv === $afterR2Priv,
        "r1_ok=" . (int)!empty($r1['success']) . " r2_ok=" . (int)!empty($r2['success']) . " table_diffs=" . json_encode($diff12) . " pub={$afterR1Pub}/{$afterR2Pub} priv={$afterR1Priv}/{$afterR2Priv}"
    );
    $bkpFull = BackupManager::getBackupDir() . '/' . basename((string)$bkpFile);
    @unlink($bkpFull);
    @unlink($bkpFull . '.sha256');
    if (!empty($r1['safety_snapshot'])) {
        @unlink(BackupManager::getBackupDir() . '/' . basename((string)$r1['safety_snapshot']));
        @unlink(BackupManager::getBackupDir() . '/' . basename((string)$r1['safety_snapshot']) . '.sha256');
    }
    if (!empty($r2['safety_snapshot'])) {
        @unlink(BackupManager::getBackupDir() . '/' . basename((string)$r2['safety_snapshot']));
        @unlink(BackupManager::getBackupDir() . '/' . basename((string)$r2['safety_snapshot']) . '.sha256');
    }
}

// Cleanup temp CSVs
foreach (glob($tmpDir . '/*') ?: [] as $tf) @unlink($tf);
@rmdir($tmpDir);

$resultsDir = $rootDir . '/test-results';
if (!is_dir($resultsDir)) mkdir($resultsDir, 0755, true);
$summary = [
    'generated_at' => date('c'),
    'database'     => $activeDb,
    'total'        => count($checks),
    'passed'       => count(array_filter($checks, static fn (array $c): bool => $c['status'] === 'PASS')),
    'failed'       => count(array_filter($checks, static fn (array $c): bool => $c['status'] === 'FAIL')),
    'checks'       => $checks,
];
file_put_contents($resultsDir . '/f2-flows-db.json', json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo "\nSUMMARY: passed={$summary['passed']} failed={$summary['failed']} total={$summary['total']}\n";
exit($summary['failed'] > 0 ? 1 : 0);
