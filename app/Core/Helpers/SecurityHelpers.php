<?php
/**
 * NexHire - Security & Network Helpers
 * Enforces SSRF defenses, restricted IP range checks, strict cURL requests, CSP nonces, and secret redaction.
 */

if (!function_exists('maskSecret')) {
    /**
     * Mask sensitive secret keys or credentials for safe display in administrative UI.
     * Shows only the last 4 characters if long enough, preceded by dots.
     * E.g. "sk-proj-1234567890abcdef" -> "••••••••••••••••cdef"
     */
    function maskSecret(?string $secret, int $visibleSuffix = 4): string {
        if (empty($secret)) {
            return '';
        }
        $len = strlen($secret);
        if ($len <= $visibleSuffix) {
            return str_repeat('•', max(8, $len));
        }
        return str_repeat('•', 12) . substr($secret, -$visibleSuffix);
    }
}

if (!function_exists('redactSensitiveSecrets')) {
    /**
     * Redact API keys, tokens, and credentials from text before logging or external transmission.
     */
    function redactSensitiveSecrets(string $input): string {
        if (empty($input)) {
            return '';
        }

        $patterns = [
            // JSON, query strings, and key-value pairs (password, secret, token, key, etc.)
            '/(["\']?(?:password|passwd|pwd|pass|confirm_password|secret|salt|api_key|apikey|app_key|token|auth_token|access_token|refresh_token|private_key|remember_token|api_token|token_hash|key|secret_key|cvv|cvc|card_number|credit_card)["\']?\s*[:=]\s*["\']?)([^"\'&,\s\r\n]+)(["\']?)/i' => '$1[REDACTED]$3',

            // HTTP Bearer tokens
            '/\b(Bearer\s+)[A-Za-z0-9\-\._~\+\/]+=*/i' => '$1[REDACTED_TOKEN]',

            // Basic Auth credentials in URLs (e.g. https://user:pass@host)
            '#(://[^:/@]+:)[^@]+(@)#i' => '$1[REDACTED_AUTH]$2',

            // Known API secret key prefixes (Stripe, Razorpay, PhonePe, OpenAI, Google)
            '/\b(sk_live_|pk_live_|rzp_live_|rzp_test_|key_live_|AIzaSy)[A-Za-z0-9_\-]{14,}\b/' => '[REDACTED_KEY]',

            // Credit / Debit Card Numbers (13 to 19 digits formatted with spaces/hyphens or unformatted)
            '/\b(?:\d{4}[ -]?){3}\d{4}\b/' => '[REDACTED_CARD]',

            // OTP / Verification Codes in context (e.g. otp=123456, code: 654321, pin: 1234)
            '/(?i)\b(otp(?:_code)?|verification_code|security_code|pin)[\s:=]+([0-9]{4,8})\b/' => '$1=[REDACTED_OTP]',

            // Password hashes (Bcrypt, Argon2)
            '/\$2[ayb]\$[0-9]{2}\$[A-Za-z0-9\.\/]{53}/' => '[REDACTED_HASH]',
            '/\$argon2(?:id?|d)\$v=\d+\$m=\d+,t=\d+,p=\d+\$[A-Za-z0-9+\/]+\$[A-Za-z0-9+\/]+/' => '[REDACTED_HASH]',

            // Indian PAN format: 5 letters, 4 digits, 1 letter
            '/\b([A-Z]{5}[0-9]{4}[A-Z])\b/' => '[REDACTED_PAN]',
        ];

        $sanitized = $input;
        foreach ($patterns as $pattern => $replacement) {
            $sanitized = preg_replace($pattern, $replacement, $sanitized);
        }

        return $sanitized;
    }
}

// Ensure SsrfProtector engine is loaded
if (!class_exists(\App\Core\SsrfProtector::class) && is_file(__DIR__ . '/../SsrfProtector.php')) {
    require_once __DIR__ . '/../SsrfProtector.php';
}

/**
 * Validate that a URL is safe against SSRF attacks before requesting it.
 * Blocks private IP ranges, loopback, link-local, cloud metadata, and disallowed ports.
 */
if (!function_exists('isSafeUrl')) {
    function isSafeUrl(string $url, bool $requireHttps = false, ?string &$error = null): bool {
        if (class_exists(\App\Core\SsrfProtector::class)) {
            return \App\Core\SsrfProtector::isSafeUrl($url, $requireHttps, $error, \App\Core\SsrfProtector::EXTENDED_ALLOWED_PORTS);
        }
        return isSafeRemoteUrl($url, $requireHttps, $error);
    }
}

if (!function_exists('isSafeRemoteUrl')) {
    function isSafeRemoteUrl(string $url, bool $requireHttps = false, ?string &$error = null): bool {
        if (class_exists(\App\Core\SsrfProtector::class)) {
            return \App\Core\SsrfProtector::isSafeUrl($url, $requireHttps, $error, \App\Core\SsrfProtector::EXTENDED_ALLOWED_PORTS);
        }
        $parsed = parse_url($url);
        if (!$parsed || !isset($parsed['scheme']) || !isset($parsed['host'])) {
            $error = 'Invalid URL format.';
            return false;
        }

        $scheme = strtolower($parsed['scheme']);
        if ($requireHttps && $scheme !== 'https') {
            $error = 'HTTPS is strictly required.';
            return false;
        }
        if (!in_array($scheme, ['http', 'https'], true)) {
            $error = 'Unsupported URL protocol.';
            return false;
        }

        if (!empty($parsed['user']) || !empty($parsed['pass'])) {
            $error = 'Embedded credentials in URL are prohibited.';
            return false;
        }

        $host = trim($parsed['host']);
        if (empty($host) || str_contains($host, "\0")) {
            $error = 'Invalid host.';
            return false;
        }

        $port = $parsed['port'] ?? ($scheme === 'https' ? 443 : 80);
        if (!in_array($port, [80, 443, 8080, 8443], true)) {
            $error = 'Disallowed destination port.';
            return false;
        }

        $cleanHost = trim($host, '[]');
        $forbiddenHosts = ['localhost', '127.0.0.1', '::1', '0.0.0.0', '169.254.169.254', 'instance-data', 'metadata.google.internal'];
        if (in_array(strtolower($cleanHost), $forbiddenHosts, true)) {
            $error = 'Access to loopback or cloud metadata services is restricted.';
            return false;
        }

        $ips = [];
        if (filter_var($cleanHost, FILTER_VALIDATE_IP)) {
            $ips[] = $cleanHost;
        } else {
            $resolved = function_exists('nhResolveHostIps') ? nhResolveHostIps($cleanHost) : gethostbynamel($cleanHost);
            if ($resolved === false || empty($resolved)) {
                $error = 'Could not resolve host domain: ' . htmlspecialchars($cleanHost);
                return false;
            } else {
                $ips = $resolved;
            }
        }

        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                $error = 'Host points to private or reserved IP address: ' . htmlspecialchars($ip);
                return false;
            }
            $lowerIp = strtolower($ip);
            if (str_starts_with($lowerIp, '169.254.') || str_starts_with($lowerIp, '127.') || str_starts_with($lowerIp, '0.') ||
                $lowerIp === '::1' || str_starts_with($lowerIp, 'fe80:') || str_starts_with($lowerIp, 'fc00:') || str_starts_with($lowerIp, 'fd00:')) {
                $error = 'Host points to restricted IP range: ' . htmlspecialchars($ip);
                return false;
            }
        }

        return true;
    }
}

/**
 * Safe, high-performance external HTTP request helper.
 */
if (!function_exists('safeHttpRequest')) {
    function safeHttpRequest(string $url, string $method = 'GET', array $headers = [], ?string $body = null, int $timeoutSeconds = 12, int $connectTimeoutSeconds = 3): ?string {
        if (class_exists(\App\Core\SsrfProtector::class)) {
            return \App\Core\SsrfProtector::safeRequest($url, $method, $headers, $body, [
                'timeout' => $timeoutSeconds,
                'connect_timeout' => $connectTimeoutSeconds,
                'allowed_ports' => \App\Core\SsrfProtector::EXTENDED_ALLOWED_PORTS
            ]);
        }
        $error = null;
        if (!isSafeRemoteUrl($url, false, $error)) {
            error_log("safeHttpRequest blocked SSRF attempt on {$url}: {$error}");
            return null;
        }

        if (extension_loaded('curl')) {
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST => strtoupper($method),
                CURLOPT_CONNECTTIMEOUT => $connectTimeoutSeconds,
                CURLOPT_TIMEOUT => $timeoutSeconds,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_USERAGENT => 'NexHire-App/2.0'
            ]);

            if (!empty($headers)) {
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            }

            if ($body !== null && in_array(strtoupper($method), ['POST', 'PUT', 'PATCH'])) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }

            $response = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);

            if ($response === false || $httpCode >= 400) {
                if ($err) {
                    error_log("safeHttpRequest cURL error to {$url}: {$err} (HTTP {$httpCode})");
                }
                return is_string($response) && !empty($response) ? $response : null;
            }

            return $response;
        }

        $headerStr = "";
        foreach ($headers as $h) {
            $headerStr .= $h . "\r\n";
        }
        $options = [
            'http' => [
                'method' => strtoupper($method),
                'header' => $headerStr,
                'content' => $body,
                'timeout' => $timeoutSeconds,
                'follow_location' => 0,
                'ignore_errors' => true
            ]
        ];
        $context = stream_context_create($options);
        $httpErr = null;
        $res = function_exists('nhStreamCall')
            ? nhStreamCall(static fn () => file_get_contents($url, false, $context), $httpErr)
            : file_get_contents($url, false, $context);
        if ($res === false && $httpErr !== null) {
            error_log("[SecurityHelpers] safeHttpRequest failed for {$url}: {$httpErr}");
        }
        return ($res !== false) ? $res : null;
    }
}

/**
 * Fetch a remote URL safely with SSRF protection, strict TLS verification, and redirect re-validation.
 */
if (!function_exists('safeHttpFetch')) {
    function safeHttpFetch(string $url, array $options = []): ?string {
        if (class_exists(\App\Core\SsrfProtector::class)) {
            $fetchOpts = $options;
            if (!isset($fetchOpts['allowed_ports'])) {
                $fetchOpts['allowed_ports'] = \App\Core\SsrfProtector::EXTENDED_ALLOWED_PORTS;
            }
            return \App\Core\SsrfProtector::safeFetch($url, $fetchOpts);
        }
        $error = null;
        if (!isSafeRemoteUrl($url, false, $error)) {
            error_log("safeHttpFetch blocked SSRF attempt on {$url}: {$error}");
            return null;
        }

        $timeout = $options['timeout'] ?? 10;
        $maxBytes = $options['max_bytes'] ?? 5242880; // 5MB limit
        $userAgent = $options['user_agent'] ?? 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) NexHire/1.0';

        if (function_exists('curl_init')) {
            $currentUrl = $url;
            $maxRedirects = 3;
            $redirectsFollowed = 0;

            while ($redirectsFollowed <= $maxRedirects) {
                $ch = curl_init($currentUrl);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_TIMEOUT => $timeout,
                    CURLOPT_CONNECTTIMEOUT => 5,
                    CURLOPT_USERAGENT => $userAgent,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                    CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                ]);

                $output = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $redirectUrl = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
                curl_close($ch);

                if ($httpCode >= 301 && $httpCode <= 308 && !empty($redirectUrl)) {
                    $redirectsFollowed++;
                    if (!isSafeRemoteUrl($redirectUrl, false, $redirectErr)) {
                        error_log("safeHttpFetch blocked unsafe redirect to {$redirectUrl}: {$redirectErr}");
                        return null;
                    }
                    $currentUrl = $redirectUrl;
                    continue;
                }

                if ($httpCode === 200 && is_string($output)) {
                    return substr($output, 0, $maxBytes);
                }

                return null;
            }

            return null;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => "User-Agent: {$userAgent}\r\n",
                'timeout' => $timeout,
                'follow_location' => 0,
                'ignore_errors' => true,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
            ]
        ]);

        $httpErr = null;
        $res = function_exists('nhStreamCall')
            ? nhStreamCall(static fn () => file_get_contents($url, false, $context, 0, $maxBytes), $httpErr)
            : file_get_contents($url, false, $context, 0, $maxBytes);
        if ($res === false && $httpErr !== null) {
            error_log("[SecurityHelpers] safeHttpFetch failed for {$url}: {$httpErr}");
        }
        return ($res !== false) ? $res : null;
    }
}

/**
 * Get cryptographic CSP nonce for authorized scripts
 */
if (!function_exists('cspNonce')) {
    function cspNonce(): string {
        return defined('CSP_NONCE') ? CSP_NONCE : '';
    }
}

/**
 * Strict DOMDocument-based HTML sanitizer with tag and attribute whitelist
 */
if (!function_exists('sanitizeHtml')) {
    function sanitizeHtml(?string $html, array $allowedTags = []): string {
        if ($html === null || trim($html) === '') {
            return '';
        }

        // Default allowed HTML tags for rich-text content
        if (empty($allowedTags)) {
            $allowedTags = [
                'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li',
                'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre', 'code',
                'hr', 'a', 'img', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'span', 'div'
            ];
        }

        // Allowed attribute whitelist
        $allowedAttrs = [
            'class'  => true,
            'title'  => true,
            'alt'    => true,
            'href'   => true,
            'src'    => true,
            'target' => true,
            'rel'    => true,
            'width'  => true,
            'height' => true,
        ];

        $dom = new DOMDocument();
        $prevInternalErrors = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prevInternalErrors);

        $xpath = new DOMXPath($dom);
        $nodes = $xpath->query('//*');
        $nodesToRemove = [];

        foreach ($nodes as $node) {
            if (!$node instanceof DOMElement || $node->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }

            $tagName = strtolower($node->nodeName);
            if ($tagName === 'div' && $node->parentNode === null) {
                continue;
            }

            if (!in_array($tagName, $allowedTags, true)) {
                $nodesToRemove[] = $node;
                continue;
            }

            if ($node->hasAttributes()) {
                $attrsToRemove = [];
                foreach ($node->attributes as $attr) {
                    $attrName = strtolower($attr->name);
                    $attrVal = trim($attr->value);

                    // Block any inline javascript event handler (onclick, onload, onerror, etc.)
                    if (!isset($allowedAttrs[$attrName]) || str_starts_with($attrName, 'on')) {
                        $attrsToRemove[] = $attr->name;
                        continue;
                    }

                    // Strict protocol verification on URL attributes
                    if ($attrName === 'href' || $attrName === 'src') {
                        $cleanVal = strtolower(preg_replace('/[\x00-\x20\s]+/', '', $attrVal));
                        if (preg_match('/^(javascript|vbscript|data):/i', $cleanVal) || !preg_match('/^(https?:\/\/|mailto:|\/|#)/i', $attrVal)) {
                            $attrsToRemove[] = $attr->name;
                            continue;
                        }
                    }

                    // Enforce rel="noopener noreferrer" on target="_blank"
                    if ($tagName === 'a' && $attrName === 'target' && strtolower($attrVal) === '_blank') {
                        $node->setAttribute('rel', 'noopener noreferrer');
                    }
                }

                foreach ($attrsToRemove as $attrName) {
                    $node->removeAttribute($attrName);
                }
            }
        }

        foreach ($nodesToRemove as $node) {
            if ($node->parentNode) {
                $node->parentNode->removeChild($node);
            }
        }

        $wrapper = $dom->getElementsByTagName('div')->item(0);
        if (!$wrapper) {
            return '';
        }

        $cleanHtml = '';
        foreach ($wrapper->childNodes as $child) {
            $cleanHtml .= $dom->saveHTML($child);
        }

        return $cleanHtml;
    }
}

if (!function_exists('purifyHtml')) {
    function purifyHtml(?string $html, array $allowedTags = []): string {
        return sanitizeHtml($html, $allowedTags);
    }
}

if (!function_exists('safeJson')) {
    function safeJson(mixed $value): string {
        return json_encode($value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES);
    }
}

if (!function_exists('safeUrl')) {
    function safeUrl(?string $url, string $fallback = '#'): string {
        if ($url === null) return $fallback;
        $url = trim($url);
        if ($url === '') return $fallback;
        
        $clean = strtolower(preg_replace('/[\x00-\x20\s]+/', '', $url));
        if (preg_match('/^(javascript|data|vbscript):/i', $clean)) {
            return $fallback;
        }
        if (!preg_match('/^(https?:\/\/|\/|#|mailto:|tel:)/i', $url)) {
            return $fallback;
        }
        return htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    }
}

if (!class_exists('SecurityHelpers', false)) {
    class SecurityHelpers {
        public static function isSafeRemoteUrl(string $url, bool $requireHttps = false, ?string &$error = null): bool {
            return isSafeRemoteUrl($url, $requireHttps, $error);
        }
        public static function isSafeUrl(string $url, bool $requireHttps = false, ?string &$error = null): bool {
            return isSafeUrl($url, $requireHttps, $error);
        }
        public static function safeFetch(string $url, int $timeout = 10, int $maxBytes = 2097152): ?string {
            return safeHttpFetch($url, ['timeout' => $timeout, 'max_bytes' => $maxBytes]);
        }
        public static function cspNonce(): string {
            return cspNonce();
        }
        public static function sanitizeHtml(?string $html, array $allowedTags = []): string {
            return sanitizeHtml($html, $allowedTags);
        }
        public static function safeJson(mixed $value): string {
            return safeJson($value);
        }
        public static function safeUrl(?string $url, string $fallback = '#'): string {
            return safeUrl($url, $fallback);
        }
        public static function sanitizeString(mixed $val, int $maxLength = 10000, bool $allowHtml = false): string {
            if (is_array($val)) {
                $val = reset($val);
            }
            if (!is_scalar($val)) {
                return '';
            }
            $str = str_replace(chr(0), '', trim((string)$val));
            $str = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $str);
            $str = mb_convert_encoding($str, 'UTF-8', 'UTF-8');
            if ($maxLength > 0 && mb_strlen($str) > $maxLength) {
                $str = mb_substr($str, 0, $maxLength);
            }
            // Strip raw script and style blocks completely before tag stripping
            $str = preg_replace('/<(script|style)\b[^>]*>(.*?)<\/\1>/is', '', $str);
            return $allowHtml ? sanitizeHtml($str) : strip_tags($str);
        }
        public static function sanitizeInt(mixed $val, int $default = 0, ?int $min = null, ?int $max = null): int {
            if ($val === null || is_array($val) || filter_var($val, FILTER_VALIDATE_INT) === false) {
                return $default;
            }
            $intVal = (int)$val;
            if ($min !== null && $intVal < $min) return $min;
            if ($max !== null && $intVal > $max) return $max;
            return $intVal;
        }
        public static function sanitizeSlug(mixed $val, int $maxLength = 100): string {
            $str = self::sanitizeString($val, $maxLength);
            $clean = preg_replace('/[^a-z0-9\-]/', '-', strtolower($str));
            return trim(preg_replace('/-+/', '-', $clean), '-');
        }
        public static function sanitizeIdentifier(mixed $val, int $maxLength = 64): string {
            $str = self::sanitizeString($val, $maxLength);
            return preg_replace('/[^a-zA-Z0-9_\-\.]/', '', $str);
        }
        public static function sanitizeName(mixed $val, int $maxLength = 100): string {
            $str = self::sanitizeString($val, $maxLength);
            $clean = preg_replace('/[^\p{L}\s\.\'\-]/u', '', $str);
            return preg_replace('/\s+/', ' ', trim($clean));
        }
    }
}
