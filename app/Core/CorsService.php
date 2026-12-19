<?php
/**
 * NexHire - Secure Cross-Origin Resource Sharing (CORS) Defense Engine
 * Protects APIs and private routes against overly permissive CORS, origin spoofing, and credential theft.
 * Enforces strict whitelist of own domains and prohibits wildcard '*' on private/authenticated data.
 */

namespace App\Core;

class CorsService {
    /**
     * Allowed HTTP request methods for CORS preflight
     */
    public const ALLOWED_METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'HEAD'];

    /**
     * Allowed headers in preflight requests
     */
    public const ALLOWED_HEADERS = [
        'Content-Type',
        'Authorization',
        'X-Requested-With',
        'X-CSRF-Token',
        'X-HTTP-Method-Override',
        'Accept',
        'Origin',
        'Cache-Control',
        'Pragma',
    ];

    /**
     * Exposed response headers accessible to JavaScript
     */
    public const EXPOSED_HEADERS = [
        'Content-Length',
        'Content-Disposition',
        'X-RateLimit-Limit',
        'X-RateLimit-Remaining',
        'X-RateLimit-Reset',
        'Authorization',
    ];

    /**
     * Preflight cache max age (1 hour = 3600 seconds)
     */
    public const PREFLIGHT_MAX_AGE = 3600;

    /**
     * Private & sensitive route URI patterns that must NEVER receive CORS wildcard '*'
     */
    public const PRIVATE_PATTERNS = [
        '#^/api/v1/#i',
        '#^/api/chatbot#i',
        '#^/api/coupons#i',
        '#^/api/recruiter#i',
        '#^/api/seeker#i',
        '#^/api/notifications#i',
        '#^/notifications#i',
        '#^/api/realtime#i',
        '#^/api/messages#i',
        '#^/messages#i',
        '#^/seeker#i',
        '#^/jobseeker#i',
        '#^/recruiter#i',
        '#^/admin#i',
        '#^/dashboard#i',
        '#^/resume#i',
        '#^/document#i',
        '#^/kyc#i',
        '#^/export#i',
        '#^/checkout#i',
        '#^/payment#i',
        '#^/webhook#i',
        '#^/login#i',
        '#^/register#i',
        '#^/verify#i',
        '#^/forgot-password#i',
        '#^/reset-password#i',
        '#^/settings#i',
        '#^/profile#i',
        '#^/account#i',
        '#^/billing#i',
        '#^/subscription#i',
        '#^/interviews#i',
        '#^/applications#i',
    ];

    /**
     * Retrieve the list of allowed own domains from environment/configuration.
     * Wildcards like '*' are explicitly stripped to prevent overly permissive CORS.
     * Strictly restricts access to production domains and local development origins.
     *
     * @return array<string> Normalized array of scheme://host[:port]
     */
    public static function getAllowedOrigins(): array {
        $origins = [];

        // 1. Canonical Production Origins from APP_URL & BASE_URL
        $urlsToParse = [];
        if (defined('APP_URL') && (string)APP_URL !== '') {
            $urlsToParse[] = APP_URL;
        }
        if (defined('BASE_URL')) {
            $urlsToParse[] = BASE_URL;
        }

        foreach ($urlsToParse as $u) {
            $parsed = parse_url($u);
            if (!empty($parsed['scheme']) && !empty($parsed['host'])) {
                $host = strtolower($parsed['host']);
                $scheme = strtolower($parsed['scheme']);
                $port = !empty($parsed['port']) ? ':' . $parsed['port'] : '';
                $origins[] = "{$scheme}://{$host}{$port}";

                // Also whitelist apex/www pair for production domains
                if (str_starts_with($host, 'www.')) {
                    $apex = substr($host, 4);
                    $origins[] = "{$scheme}://{$apex}{$port}";
                } elseif (!in_array($host, ['localhost', '127.0.0.1'], true) && substr_count($host, '.') === 1) {
                    $origins[] = "{$scheme}://www.{$host}{$port}";
                }
            }
        }

        // 2. Local development origins (localhost & 127.0.0.1 across common dev ports)
        $localHosts = ['localhost', '127.0.0.1'];
        $localPorts = ['', ':8000', ':3000', ':5173', ':8080', ':8081', ':4200', ':5000', ':80', ':443'];
        foreach ($localHosts as $lh) {
            foreach (['http', 'https'] as $sch) {
                foreach ($localPorts as $lp) {
                    $origins[] = "{$sch}://{$lh}{$lp}";
                }
            }
        }

        // 3. Custom configured allowed origins from env / config (.env whitelist)
        $configured = '';
        if (function_exists('env')) {
            $configured = (string) (env('ALLOWED_CORS_ORIGINS') ?: env('API_CORS_ALLOWED_ORIGINS') ?: env('API_CORS_ORIGIN') ?: '');
        }
        if (empty($configured)) {
            $configured = (string) (getenv('ALLOWED_CORS_ORIGINS') ?: getenv('API_CORS_ALLOWED_ORIGINS') ?: getenv('API_CORS_ORIGIN') ?: '');
        }

        if (!empty($configured) && $configured !== '*') {
            $items = explode(',', $configured);
            foreach ($items as $item) {
                $trimmed = strtolower(trim($item));
                // Explicitly forbid '*' and 'null'
                if (!empty($trimmed) && $trimmed !== '*' && $trimmed !== 'null') {
                    $parsedConfig = parse_url($trimmed);
                    if (!empty($parsedConfig['scheme']) && !empty($parsedConfig['host'])) {
                        $cPort = !empty($parsedConfig['port']) ? ':' . $parsedConfig['port'] : '';
                        $origins[] = "{$parsedConfig['scheme']}://{$parsedConfig['host']}{$cPort}";
                    }
                }
            }
        }

        // 4. Safely validate incoming HTTP_HOST context ONLY if it matches known production or local domain
        if (!empty($_SERVER['HTTP_HOST'])) {
            $hostHeader = strtolower(trim($_SERVER['HTTP_HOST']));
            $hostOnly = explode(':', $hostHeader)[0];
            $isLocal = in_array($hostOnly, ['localhost', '127.0.0.1'], true);
            $matchesAppUrl = false;
            foreach ($urlsToParse as $u) {
                $appHost = strtolower(parse_url($u, PHP_URL_HOST) ?? '');
                if ($appHost && ($hostOnly === $appHost || $hostOnly === 'www.' . $appHost || 'www.' . $hostOnly === $appHost)) {
                    $matchesAppUrl = true;
                    break;
                }
            }

            // Only trust HTTP_HOST if it explicitly matches our known app domain or localhost (prevents Host Header Injection)
            if ($isLocal || $matchesAppUrl) {
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $origins[] = "{$scheme}://{$hostHeader}";
            }
        }

        return array_values(array_unique($origins));
    }

    /**
     * Validate whether an incoming Origin is authorized.
     * Rejects 'null', wildcard '*', malformed URLs, and unwhitelisted third-party domains.
     *
     * @param string|null $origin The request's HTTP_ORIGIN header
     * @return bool True if origin is whitelisted
     */
    public static function isOriginAllowed(?string $origin): bool {
        if ($origin === null || $origin === '') {
            // Same-origin or non-browser client (mobile app, curl, backend job)
            return true;
        }

        $origin = trim($origin);

        // Reject 'null' origin (sandboxed iframes, file://, data: URIs) and '*'
        if (strtolower($origin) === 'null' || $origin === '*') {
            return false;
        }

        $parsed = parse_url($origin);
        if (!$parsed || empty($parsed['scheme']) || empty($parsed['host'])) {
            return false;
        }

        // Only HTTP and HTTPS schemes are permitted
        $scheme = strtolower($parsed['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        // Reject userinfo in Origin header (e.g. http://user:pass@evil.com)
        if (!empty($parsed['user']) || !empty($parsed['pass'])) {
            return false;
        }

        // Reject path, query, fragment in Origin header
        if (!empty($parsed['path']) && $parsed['path'] !== '/') {
            return false;
        }
        if (!empty($parsed['query']) || !empty($parsed['fragment'])) {
            return false;
        }

        $host = strtolower($parsed['host']);
        $normalizedOrigin = $scheme . '://' . $host;
        if (!empty($parsed['port'])) {
            $normalizedOrigin .= ':' . $parsed['port'];
        }

        $allowedOrigins = self::getAllowedOrigins();

        foreach ($allowedOrigins as $allowed) {
            $allowed = strtolower(trim($allowed));

            // Exact match
            if ($normalizedOrigin === $allowed) {
                return true;
            }

            // Secure subdomain wildcard matching (e.g. https://*.nexhire.in)
            if (str_contains($allowed, '*')) {
                $allowedParsed = parse_url($allowed);
                if (!empty($allowedParsed['scheme']) && !empty($allowedParsed['host'])) {
                    if ($allowedParsed['scheme'] === $scheme) {
                        $allowedHostPattern = preg_quote(str_replace('*.', '', $allowedParsed['host']), '/');
                        // Ensure subdomain has at least 1 character and is separated by dot
                        $regex = '/^[a-z0-9\-]+\.' . $allowedHostPattern . '$/i';
                        if (preg_match($regex, $host)) {
                            $allowedPort = $allowedParsed['port'] ?? null;
                            $actualPort = $parsed['port'] ?? null;
                            if ($allowedPort === $actualPort) {
                                return true;
                            }
                        }
                    }
                }
            }
        }

        return false;
    }

    /**
     * Check whether a given route/URI or current request returns private / authenticated data.
     *
     * @param string|null $uri Route URI path
     * @return bool True if the route or request is authenticated or private
     */
    public static function isPrivateRoute(?string $uri = null): bool {
        if ($uri === null) {
            $uri = $_SERVER['REQUEST_URI'] ?? '/';
        }
        $path = '/' . ltrim(parse_url($uri, PHP_URL_PATH) ?? '', '/');

        // 1. Check against known private URI patterns
        foreach (self::PRIVATE_PATTERNS as $pattern) {
            if (preg_match($pattern, $path)) {
                return true;
            }
        }

        // 2. Active Session authentication
        if (class_exists('Session') && \Session::isLoggedIn()) {
            return true;
        }

        // 3. Authorization Bearer Token
        if (!empty($_SERVER['HTTP_AUTHORIZATION']) || !empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            return true;
        }

        // 4. Session cookie present in request
        $sessionName = defined('SESSION_NAME') ? SESSION_NAME : 'nexhire_session';
        if (!empty($_COOKIE[$sessionName]) || !empty($_COOKIE['nexhire_jwt']) || !empty($_COOKIE['PHPSESSID'])) {
            return true;
        }

        // 5. Basic Auth credentials present
        if (!empty($_SERVER['PHP_AUTH_USER']) || !empty($_SERVER['PHP_AUTH_PW'])) {
            return true;
        }

        return false;
    }

    /**
     * Apply secure CORS headers to an outgoing response.
     * Guarantees:
     * 1. Only verified production and local domains receive Access-Control-Allow-Origin.
     * 2. Wildcard '*' is STRICTLY PROHIBITED on all authenticated or private endpoints.
     * 3. Unauthorized cross-origin requests targeting authenticated routes are rejected with HTTP 403 Forbidden.
     *
     * @param bool $isPreflight Whether handling an OPTIONS preflight request
     * @param string|null $uri Optional route URI for private data check
     * @return bool True if origin is allowed, False if origin is rejected
     */
    public static function applyHeaders(bool $isPreflight = false, ?string $uri = null): bool {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
        $isOriginProvided = !empty($origin);
        $isPrivate = self::isPrivateRoute($uri);

        if (!headers_sent()) {
            // Always include Vary headers so intermediate caches differentiate responses by Origin
            header('Vary: Origin, Access-Control-Request-Method, Access-Control-Request-Headers');

            // Strictly remove any preexisting wildcard on private/authenticated endpoints
            if ($isPrivate) {
                header_remove('Access-Control-Allow-Origin');
            }
        }

        // Case 1: No Origin header provided (same-origin navigation, mobile app, cURL)
        if (!$isOriginProvided) {
            // Same-origin requests do not require CORS headers.
            if ($isPrivate && !headers_sent()) {
                header_remove('Access-Control-Allow-Origin');
            }
            return true;
        }

        // Case 2: An Origin header was provided
        $isAllowed = self::isOriginAllowed($origin);

        if (!$isAllowed) {
            // Untrusted or malicious origin: strictly NEVER set Access-Control-Allow-Origin
            if (!headers_sent()) {
                header_remove('Access-Control-Allow-Origin');
                header_remove('Access-Control-Allow-Credentials');
            }

            if ($isPreflight) {
                if (!headers_sent()) {
                    http_response_code(403);
                    header('Content-Type: application/json; charset=utf-8');
                }
                echo json_encode([
                    'success' => false,
                    'error'   => 'CORS policy: The origin is not authorized to access this resource.',
                    'code'    => 'CORS_ORIGIN_DENIED',
                ]);
            } elseif ($isPrivate) {
                // Reject unauthorized cross-origin requests seeking private/authenticated data
                if (!headers_sent()) {
                    http_response_code(403);
                    header('Content-Type: application/json; charset=utf-8');
                }
                echo json_encode([
                    'success' => false,
                    'error'   => 'CORS policy: Access to private data denied for unauthorized origin.',
                    'code'    => 'CORS_PRIVATE_DATA_DENIED',
                ]);
            }
            return false;
        }

        // Case 3: Origin is strictly whitelisted (production or local domain)
        if (!headers_sent()) {
            // Remove any potential wildcard header before setting verified origin
            header_remove('Access-Control-Allow-Origin');

            header("Access-Control-Allow-Origin: {$origin}");
            header('Access-Control-Allow-Credentials: true');
            header('Access-Control-Allow-Methods: ' . implode(', ', self::ALLOWED_METHODS));
            header('Access-Control-Allow-Headers: ' . implode(', ', self::ALLOWED_HEADERS));
            header('Access-Control-Expose-Headers: ' . implode(', ', self::EXPOSED_HEADERS));
            header('Access-Control-Max-Age: ' . self::PREFLIGHT_MAX_AGE);
        }

        return true;
    }

    /**
     * Handle incoming CORS preflight OPTIONS request.
     * Terminates preflight cleanly with 204 No Content on success or 403 Forbidden on invalid origin.
     */
    public static function handlePreflight(?string $uri = null): void {
        $allowed = self::applyHeaders(true, $uri);
        if ($allowed) {
            http_response_code(204);
        }
        if (!defined('TESTING') || !TESTING) {
            exit;
        }
    }
}
