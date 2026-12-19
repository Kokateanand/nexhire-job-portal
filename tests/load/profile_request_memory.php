<?php
/**
 * Isolated single-request PHP memory & latency probe.
 * Executes public/index.php inside a clean CLI child process so memory_get_peak_usage(true)
 * accurately reflects real per-request PHP memory (including Argon2id 64MB allocations).
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only.\n");
    exit(1);
}

$args = [];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--') && str_contains($arg, '=')) {
        [$k, $v] = explode('=', substr($arg, 2), 2);
        $args[$k] = $v;
    }
}

$scenario   = $args['scenario'] ?? 'home';
$remoteAddr = $args['ip'] ?? '127.0.0.1';
$identifier = $args['email'] ?? 'audit_seeker@local.test';
$password   = $args['password'] ?? 'WrongPassword!123';
$jobId      = (int)($args['job_id'] ?? 1);
$jobSlug    = $args['slug'] ?? 'senior-php-backend-engineer-audit';

$root = dirname(__DIR__, 2);
$_SERVER['DOCUMENT_ROOT']   = $root . '/public';
$_SERVER['SCRIPT_FILENAME'] = $root . '/public/index.php';
$_SERVER['argv']            = [$root . '/public/index.php'];
$_SERVER['HTTP_HOST']       = '127.0.0.1:8089';
$_SERVER['SERVER_NAME']     = '127.0.0.1';
$_SERVER['SERVER_PORT']     = '8089';
$_SERVER['REMOTE_ADDR']     = $remoteAddr;
$_SERVER['HTTP_USER_AGENT'] = 'NexHire-LoadProbe/1.0';
$_SERVER['REQUEST_METHOD']  = 'GET';
$_SERVER['REQUEST_URI']     = '/';

require_once $root . '/app/Core/Env.php';
\App\Core\Env::load();
require_once $root . '/app/Config/constants.php';
require_once $root . '/app/Core/CaptchaService.php';
require_once $root . '/app/Core/Session.php';

// Pre-seed valid CSRF + form signature for form POST probes when simulating valid client
$prepCsrfAndTraps = static function (string $formKey) use (&$args): array {
    $sessionCookie = $args['cookie'] ?? null;
    if ($sessionCookie) {
        $_COOKIE[SESSION_NAME] = $sessionCookie;
    }
    Session::start();
    $token = Session::generateCsrfToken();
    $ts    = (string)(time() - 5); // 5s human fill duration
    $sig   = CaptchaService::signFormTimestamp($formKey, $ts);
    session_write_close();
    $_COOKIE[SESSION_NAME] = session_id();
    return [
        '_csrf_token' => $token,
        '_form_ts'    => $ts,
        '_form_sig'   => $sig,
        '_form_key'   => $formKey,
        'website_hp'  => '',
    ];
};

switch ($scenario) {
    case 'home':
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI']    = '/';
        break;
    case 'jobs_search':
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI']    = '/jobs?q=engineer';
        $_GET = ['q' => 'engineer'];
        break;
    case 'job_detail':
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI']    = '/jobs/' . $jobSlug;
        break;
    case 'login_get':
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI']    = '/login';
        break;
    case 'login_post':
        $sec = $prepCsrfAndTraps('login');
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI']    = '/login';
        $_POST = array_merge($sec, [
            'identifier' => $identifier,
            'password'   => $password,
        ]);
        break;
    case 'register_post':
        $sec = $prepCsrfAndTraps('candidate_register');
        $uniq = bin2hex(random_bytes(4));
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI']    = '/register';
        $_POST = array_merge($sec, [
            'full_name'            => 'Load Probe ' . $uniq,
            'email'                => 'probe_' . $uniq . '@loadtest.nexhire.local',
            'mobile'               => '9' . str_pad((string)random_int(100000000, 999999999), 9, '0'),
            'password'             => 'BenchPass!2026#' . $uniq,
            'confirm_password'     => 'BenchPass!2026#' . $uniq,
            'work_status'          => 'fresher',
            'work_mode_preference' => 'any',
            'terms_agreed'         => '1',
        ]);
        break;
    case 'forgot_password':
        $sec = $prepCsrfAndTraps('forgot_password');
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI']    = '/forgot-password';
        $_POST = array_merge($sec, ['email' => $identifier]);
        break;
    case 'contact_post':
        $sec = $prepCsrfAndTraps('contact');
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI']    = '/contact';
        $_POST = array_merge($sec, [
            'name'    => 'Load Probe',
            'email'   => $identifier,
            'phone'   => '9876543210',
            'subject' => 'Load Probe Subject',
            'message' => 'Testing concurrent contact submission handling cleanly.',
        ]);
        break;
    case 'api_jobs':
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI']    = '/api/v1/jobs';
        break;
    case 'api_token':
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI']    = '/api/v1/auth/token';
        $_SERVER['CONTENT_TYPE']   = 'application/json';
        $GLOBALS['__LOAD_PROBE_RAW_BODY'] = json_encode(['email' => $identifier, 'password' => $password]);
        break;
    case 'otp_guess':
        $_COOKIE[SESSION_NAME] = $args['cookie'] ?? 'probe_' . bin2hex(random_bytes(8));
        Session::start();
        $_SESSION['reset_email'] = $identifier;
        $token = Session::generateCsrfToken();
        session_write_close();
        $_COOKIE[SESSION_NAME] = session_id();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI']    = '/verify-otp';
        $_POST = [
            '_csrf_token' => $token,
            'otp_1' => '1', 'otp_2' => '2', 'otp_3' => '3',
            'otp_4' => '4', 'otp_5' => '5', 'otp_6' => '6',
        ];
        break;
    default:
        fwrite(STDERR, "Unknown scenario: {$scenario}\n");
        exit(2);
}

$t0 = microtime(true);
$headersSnapshot = [];
ob_start();

register_shutdown_function(static function () use ($t0, $scenario): void {
    $elapsedMs = round((microtime(true) - $t0) * 1000, 2);
    $peakRealMb = round(memory_get_peak_usage(true) / 1048576, 3);
    $peakUsedMb = round(memory_get_peak_usage(false) / 1048576, 3);
    $code = http_response_code() ?: 200;
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    echo json_encode([
        'scenario'     => $scenario,
        'http_code'    => $code,
        'elapsed_ms'   => $elapsedMs,
        'peak_real_mb' => $peakRealMb,
        'peak_used_mb' => $peakUsedMb,
    ]) . "\n";
});

try {
    require $root . '/public/index.php';
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
}
