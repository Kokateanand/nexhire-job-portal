<?php
/**
 * NexHire - Early Anonymous Public Full-Page Micro-Cache
 *
 * Serves pure anonymous GET public pages in ~1-4ms before initializing database connections,
 * router pipelines, or loading models/services, while preserving per-request cryptographic
 * CSP nonces, session CSRF tokens, and Cache-Control security policies.
 */
class PageCache {
    public const NONCE_PLACEHOLDER = '__NH_PAGE_NONCE__';
    public const CSRF_PLACEHOLDER  = '__NH_PAGE_CSRF__';

    private const STATIC_TTL_SECONDS = 300;
    private const DYNAMIC_TTL_SECONDS = 60;

    private const STATIC_PATHS = [
        '/about'                  => true,
        '/privacy'                => true,
        '/privacy-policy'         => true,
        '/terms'                  => true,
        '/terms-of-service'       => true,
        '/faqs'                   => true,
        '/faq'                    => true,
        '/pricing'                => true,
        '/salary-insights'        => true,
        '/govt-jobs'              => true,
        '/internships'            => true,
        '/tools'                  => true,
        '/tools/pdf-compress'     => true,
        '/tools/image-compress'   => true,
        '/tools/typing-test'      => true,
        '/tools/age-calculator'   => true,
    ];

    private const DYNAMIC_PATHS = [
        '/'                          => true,
        '/jobs'                      => true,
        '/companies'                 => true,
        '/communities'               => true,
        '/blogs'                     => true,
        '/interview-questions'       => true,
        '/tools/resume-checker'      => true,
        '/tools/linkedin-optimizer'  => true,
        '/tools/mock-interview'      => true,
    ];

    private const SAFE_QUERY_KEYS = [
        'page' => true, 'q' => true, 'search' => true, 'keyword' => true,
        'category' => true, 'category_id' => true, 'location' => true,
        'state' => true, 'state_id' => true, 'district' => true, 'district_id' => true,
        'job_type' => true, 'work_type' => true, 'exp_level' => true, 'experience_max' => true,
        'education' => true, 'is_urgent' => true, 'is_walk_in' => true, 'all_jobs' => true,
        'salary_min' => true, 'salary_max' => true, 'sort' => true,
        'last_id' => true, 'cursor' => true,
        'industry' => true, 'letter' => true, 'tag' => true,
    ];

    public static function cacheDir(): string {
        $root = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
        return $root . '/writable/cache/pages';
    }

    public static function resolvePolicy(?string $path = null): ?array {
        if (php_sapi_name() === 'cli' || defined('NEXHIRE_TEST_MODE') || defined('TESTING')) {
            return null;
        }
        if (function_exists('env') && env('APP_ENV') === 'testing') {
            return null;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            return null;
        }
        if (!empty($_COOKIE['nexhire_remember'])) {
            return null;
        }
        if (!empty($_SERVER['HTTP_X_PJAX']) || !empty($_SERVER['HTTP_X_FRAGMENT']) || !empty($_GET['_fragment'])) {
            return null;
        }

        $root = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
        if (file_exists($root . '/writable/maintenance.flag')) {
            return null;
        }

        if ($path === null) {
            $rawUri = $_SERVER['REQUEST_URI'] ?? '/';
            $path = parse_url($rawUri, PHP_URL_PATH) ?: '/';
            $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
            if ($scriptDir !== '/' && $scriptDir !== '.' && str_starts_with($path, $scriptDir)) {
                $path = substr($path, strlen($scriptDir)) ?: '/';
            }
        }
        $path = '/' . trim($path, '/');
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        $isStatic = isset(self::STATIC_PATHS[$path]);
        $isDynamic = isset(self::DYNAMIC_PATHS[$path]);
        if (!$isStatic && !$isDynamic) {
            // Cache public detail slugs (/jobs/{slug}, /job/{slug}, /companies/{slug}, /blogs/{slug}, /page/{slug}) and /jobs/search
            if (preg_match('#^/(jobs|job|companies|company|blogs|blog|page)/[a-zA-Z0-9\-]+$#', $path)
                && !preg_match('#^/(jobs|companies)/(report|review)(/|$)#i', $path)
                && !str_starts_with($path, '/jobs/id/')
            ) {
                $isDynamic = true;
            } elseif ($path === '/jobs/search') {
                $isDynamic = true;
            } else {
                return null;
            }
        }

        $query = $_GET;
        if (!empty($query)) {
            if ($isStatic) {
                return null;
            }
            foreach ($query as $k => $v) {
                if (!isset(self::SAFE_QUERY_KEYS[$k]) || is_array($v)) {
                    return null;
                }
            }
            ksort($query);
        }

        $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $scheme = (class_exists('\App\Core\SecurityHeaders') && \App\Core\SecurityHeaders::isHttps()) ? 'https' : 'http';
        $canonicalKey = $scheme . '://' . $host . $path . (!empty($query) ? '?' . http_build_query($query) : '');

        return [
            'path'      => $path,
            'is_static' => $isStatic,
            'ttl'       => $isStatic ? self::STATIC_TTL_SECONDS : self::DYNAMIC_TTL_SECONDS,
            'key'       => md5($canonicalKey),
        ];
    }

    private static function sendPolicyHeaders(array $policy): void {
        if (headers_sent()) {
            return;
        }
        if (!empty($policy['is_static'])) {
            header_remove('Pragma');
            header_remove('Expires');
            header('Cache-Control: public, max-age=300, s-maxage=600, stale-while-revalidate=1200');
            header('X-LiteSpeed-Cache-Control: public, max-age=300');
            header('X-LiteSpeed-Tag: public_static');
        } else {
            header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('Expires: 0');
            header('CDN-Cache-Control: no-store');
            header('Cloudflare-CDN-Cache-Control: no-store');
            header('Surrogate-Control: no-store');
            header('X-LiteSpeed-Cache-Control: no-cache');
        }
    }

    public static function tryServeEarly(float $reqStartTime = 0.0): bool {
        $policy = self::resolvePolicy();
        if ($policy === null) {
            return false;
        }

        $file = self::cacheDir() . '/' . $policy['key'] . '.html';
        if (!is_file($file)) {
            return false;
        }

        $mtime = filemtime($file);
        if (!$mtime || (time() - $mtime) >= $policy['ttl']) {
            return false;
        }

        $rawHtml = function_exists('nhReadFile') ? (nhReadFile($file) ?? false) : (is_readable($file) ? file_get_contents($file) : false);
        if (!is_string($rawHtml) || $rawHtml === '') {
            return false;
        }

        $needsCsrf = str_contains($rawHtml, self::CSRF_PLACEHOLDER);
        $sessCookieName = defined('SESSION_NAME') ? SESSION_NAME : (function_exists('session_name') ? session_name() : 'PHPSESSID');
        $hasSessionCookie = !empty($_COOKIE[$sessCookieName]) || !empty($_COOKIE['PHPSESSID']) || !empty($_COOKIE['nexhire_session']);

        $csrf = '';
        // Only load session if client already sent a session cookie (never create sessions on anonymous cached hits)
        if ($hasSessionCookie) {
            if (!class_exists('Session', false)) {
                require_once (defined('APP_PATH') ? APP_PATH : dirname(__DIR__)) . '/Core/Session.php';
            }
            Session::start();
            if (Session::isLoggedIn() || Session::hasFlash()) {
                return false;
            }
            if ($needsCsrf) {
                $csrf = htmlspecialchars(Session::generateCsrfToken(), ENT_QUOTES, 'UTF-8');
            }
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
        }

        $nonce = function_exists('cspNonce') ? cspNonce() : (defined('CSP_NONCE') ? CSP_NONCE : '');
        $html = strtr($rawHtml, [
            self::NONCE_PLACEHOLDER => $nonce,
            self::CSRF_PLACEHOLDER  => $csrf,
        ]);

        if (class_exists('\App\Core\SecurityHeaders')) {
            \App\Core\SecurityHeaders::send();
        }

        if (!headers_sent()) {
            self::sendPolicyHeaders($policy);
            header('Content-Type: text/html; charset=utf-8');
            header('X-Page-Cache: HIT');

            $acceptEnc = (string)($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '');
            $canGzip = !ini_get('zlib.output_compression')
                && extension_loaded('zlib')
                && str_contains($acceptEnc, 'gzip');
            if ($canGzip) {
                $gzErr = null;
                $compressed = function_exists('nhStreamCall')
                    ? nhStreamCall(static fn () => gzencode($html, 6), $gzErr)
                    : gzencode($html, 6);
                if ($compressed !== false) {
                    header('Content-Encoding: gzip');
                    header('Vary: Accept-Encoding');
                    header('Content-Length: ' . strlen($compressed));
                    if ($reqStartTime > 0) {
                        header('X-Response-Time: ' . round((microtime(true) - $reqStartTime) * 1000, 2) . 'ms');
                    }
                    echo $compressed;
                    exit;
                }
            }

            if ($reqStartTime > 0) {
                header('X-Response-Time: ' . round((microtime(true) - $reqStartTime) * 1000, 2) . 'ms');
            }
        }

        echo $html;
        exit;
    }

    public static function shouldCaptureCurrentRequest(): ?array {
        $policy = self::resolvePolicy();
        if ($policy === null) {
            return null;
        }
        if (class_exists('Session', false) && (Session::isLoggedIn() || Session::hasFlash())) {
            return null;
        }
        return $policy;
    }

    public static function storeIfCacheable(array $policy, string $html, string $liveNonce, string $liveCsrf): void {
        if (http_response_code() !== 200) {
            return;
        }
        if (strlen($html) < 2048 || !str_contains($html, '</html>')) {
            return;
        }
        if (class_exists('Session', false) && (Session::isLoggedIn() || Session::hasFlash())) {
            return;
        }

        $dir = self::cacheDir();
        if (function_exists('nhEnsureDir')) {
            if (!nhEnsureDir($dir, 0755)) {
                return;
            }
        } elseif (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        if (!is_dir($dir) || !is_writable($dir)) {
            return;
        }

        $htaccess = $dir . '/.htaccess';
        if (!file_exists($htaccess)) {
            if (function_exists('nhWriteFileAtomic')) {
                nhWriteFileAtomic($htaccess, "Require all denied\n", 0644);
            } else {
                file_put_contents($htaccess, "Require all denied\n");
            }
        }

        $replace = [];
        if ($liveNonce !== '') {
            $replace[$liveNonce] = self::NONCE_PLACEHOLDER;
        }
        if ($liveCsrf !== '') {
            $escapedCsrf = htmlspecialchars($liveCsrf, ENT_QUOTES, 'UTF-8');
            $replace[$escapedCsrf] = self::CSRF_PLACEHOLDER;
            $replace[$liveCsrf] = self::CSRF_PLACEHOLDER;
        }
        $normalized = !empty($replace) ? strtr($html, $replace) : $html;

        $dest = $dir . '/' . $policy['key'] . '.html';
        if (function_exists('nhWriteFileAtomic')) {
            nhWriteFileAtomic($dest, $normalized, 0640);
        } else {
            file_put_contents($dest, $normalized, LOCK_EX);
        }
        if (mt_rand(1, 50) === 1) {
            self::pruneBounded($dir, 1500);
        }
        self::sendPolicyHeaders($policy);
    }

    /**
     * Keep writable/cache/pages bounded under query-string scraping floods.
     */
    public static function pruneBounded(string $dir, int $maxFiles = 1500): void {
        if (!is_dir($dir)) {
            return;
        }
        $files = glob($dir . '/*.html') ?: [];
        if (count($files) <= $maxFiles) {
            return;
        }
        usort($files, static fn (string $a, string $b): int => (is_file($a) ? (int)filemtime($a) : 0) <=> (is_file($b) ? (int)filemtime($b) : 0));
        $excess = count($files) - $maxFiles;
        for ($i = 0; $i < $excess; $i++) {
            if (function_exists('nhSafeUnlink')) {
                nhSafeUnlink($files[$i]);
            } elseif (is_file($files[$i])) {
                unlink($files[$i]);
            }
        }
    }

    public static function purgeAll(): int {
        $dir = self::cacheDir();
        if (!is_dir($dir)) {
            return 0;
        }
        $deleted = 0;
        $files = glob($dir . '/*.html') ?: [];
        foreach ($files as $f) {
            $removed = function_exists('nhSafeUnlink') ? nhSafeUnlink($f) : (is_file($f) && unlink($f));
            if ($removed) {
                $deleted++;
            }
        }
        return $deleted;
    }
}
