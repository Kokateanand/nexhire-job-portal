<?php

namespace App\Core;

/**
 * Server-Side Request Forgery (SSRF) Defense Engine.
 *
 * Implements OWASP A10:2021 & CWE-918 defenses:
 * - Comprehensive IPv4 & IPv6 CIDR subnet matching (private, loopback, link-local, CGNAT, multicast, reserved)
 * - Cloud metadata endpoint blocking (AWS IMDSv1/v2, GCP, Azure, Alibaba Cloud, OpenStack)
 * - Obfuscated IP representation canonicalization (decimal, hex, octal, short-dotted, IPv4-mapped IPv6)
 * - Protocol & port allowlisting (strictly HTTP/HTTPS; standard ports 80/443; dangerous port blocking)
 * - DNS Rebinding (TOCTOU) defense via libcurl CURLOPT_RESOLVE IP-pinning
 * - Strict redirect re-validation (manual hop evaluation, preventing open redirect SSRF bypasses)
 * - Response size capping and timeout enforcement to prevent Denial of Service (DoS)
 * - Strict TLS verification (CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2)
 */
class SsrfProtector
{
    /**
     * Default allowed destination ports for HTTP requests.
     */
    public const DEFAULT_ALLOWED_PORTS = [80, 443];

    /**
     * Extended safe web ports when explicitly requested.
     */
    public const EXTENDED_ALLOWED_PORTS = [80, 443, 8080, 8443];

    /**
     * Forbidden cloud metadata hostnames and well-known internal names.
     */
    public const BLOCKED_HOSTNAMES = [
        'localhost',
        'localhost.',
        'instance-data',
        'metadata.google.internal',
        'metadata.goog',
        '169.254.169.254',
        '169.254.170.2',
        '169.254.169.253',
        '100.100.100.200',
        'fd00:ec2::254',
    ];

    /**
     * Dangerous internal and management ports that must never be targeted by SSRF.
     */
    public const DANGEROUS_PORTS = [
        21,    // FTP
        22,    // SSH
        23,    // Telnet
        25,    // SMTP
        53,    // DNS
        69,    // TFTP
        110,   // POP3
        111,   // RPCBind
        135,   // MSRPC
        137,   // NetBIOS
        138,   // NetBIOS
        139,   // NetBIOS
        143,   // IMAP
        389,   // LDAP
        445,   // SMB
        636,   // LDAPS
        1433,  // MS SQL
        1521,  // Oracle DB
        2049,  // NFS
        2375,  // Docker unencrypted
        2376,  // Docker TLS
        2379,  // etcd
        3306,  // MySQL
        5432,  // PostgreSQL
        5984,  // CouchDB
        6379,  // Redis
        8000,  // Common internal dev server
        9000,  // PHP-FPM / SonarQube
        9200,  // Elasticsearch
        11211, // Memcached
        27017, // MongoDB
        28017, // MongoDB Web
    ];

    /**
     * Blocked IPv4 CIDR ranges.
     */
    public const BLOCKED_IPV4_CIDRS = [
        '0.0.0.0/8',          // Current network (RFC 1122)
        '10.0.0.0/8',         // Private RFC 1918
        '100.64.0.0/10',      // Carrier-Grade NAT (RFC 6598)
        '127.0.0.0/8',        // Loopback (RFC 1122)
        '169.254.0.0/16',     // Link-Local (RFC 3927)
        '172.16.0.0/12',      // Private RFC 1918
        '192.0.0.0/24',       // IETF Protocol Assignments (RFC 6890)
        '192.0.2.0/24',       // TEST-NET-1 (RFC 5737)
        '192.88.99.0/24',     // 6to4 Relay Anycast (RFC 3068)
        '192.168.0.0/16',     // Private RFC 1918
        '198.18.0.0/15',      // Network Interconnect Device Benchmark (RFC 2544)
        '198.51.100.0/24',    // TEST-NET-2 (RFC 5737)
        '203.0.113.0/24',     // TEST-NET-3 (RFC 5737)
        '224.0.0.0/4',        // Multicast (RFC 5771)
        '240.0.0.0/4',        // Reserved / Future use (RFC 1112)
        '255.255.255.255/32', // Limited Broadcast (RFC 919)
    ];

    /**
     * Blocked IPv6 CIDR ranges.
     */
    public const BLOCKED_IPV6_CIDRS = [
        '::/128',             // Unspecified
        '::1/128',            // Loopback
        '::/96',              // Deprecated IPv4-compatible IPv6 (e.g., ::127.0.0.1)
        '::ffff:0:0/96',      // IPv4-mapped IPv6
        '::ffff:0:0:0/96',    // IPv4-translated IPv6 (RFC 2765)
        '64:ff9b::/96',       // IPv4/IPv6 translation (RFC 6052)
        '100::/64',           // Discard-Only Prefix (RFC 6666)
        '2001:db8::/32',      // Documentation (RFC 3849)
        '2002::/16',          // 6to4 (RFC 3056)
        'fc00::/7',           // Unique Local Addresses (RFC 4193)
        'fe80::/10',          // Link-Local Unicast (RFC 4291)
        'ff00::/8',           // Multicast (RFC 4291)
    ];

    /**
     * Canonicalize hostnames and decode non-standard/obfuscated IP representations.
     * Handles:
     * - Decimal representations (e.g., 2130706433 -> 127.0.0.1, 2852039166 -> 169.254.169.254)
     * - Hexadecimal representations (e.g., 0x7f000001 -> 127.0.0.1, 0x7f.0.0.1)
     * - Octal representations (e.g., 0177.0.0.1 -> 127.0.0.1)
     * - Short-form dotted representations (e.g., 127.1 -> 127.0.0.1, 10.1 -> 10.0.0.1)
     * - Bracketed IPv6 notation (e.g., [::1] -> ::1)
     * - IPv4-mapped IPv6 (e.g., ::ffff:127.0.0.1 -> 127.0.0.1, ::ffff:7f00:1)
     */
    public static function canonicalizeHost(string $host): string
    {
        $host = strtolower(trim($host, " []\t\r\n"));
        if (str_ends_with($host, '.')) {
            $host = substr($host, 0, -1);
        }

        // IPv4-mapped/translated IPv6 check: ::ffff:127.0.0.1, ::ffff:7f00:1, ::ffff:0:7f00:1
        if (str_starts_with($host, '::ffff:')) {
            $v4Part = substr($host, 7);
            if (str_starts_with($v4Part, '0:')) {
                $v4Part = substr($v4Part, 2);
            }
            if (filter_var($v4Part, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                return $v4Part;
            }
            $hexParts = explode(':', $v4Part);
            if (count($hexParts) === 2 && ctype_xdigit($hexParts[0]) && ctype_xdigit($hexParts[1])) {
                $ipLong = (hexdec($hexParts[0]) << 16) | hexdec($hexParts[1]);
                return long2ip($ipLong);
            }
        }

        // Single hex value e.g. 0x7f000001
        if (preg_match('/^0x[0-9a-f]+$/i', $host)) {
            $val = hexdec($host);
            if ($val >= 0 && $val <= 4294967295) {
                return long2ip((int)$val);
            }
        }

        // Single decimal integer e.g. 2130706433 or 0
        if (ctype_digit($host)) {
            $val = (float)$host;
            if ($val >= 0 && $val <= 4294967295) {
                return long2ip((int)$val);
            }
        }

        // Dotted representation with possible octal, hex, or short forms (e.g. 127.1, 0177.0.0.1, 0x7f.0.0.1)
        if (str_contains($host, '.')) {
            $parts = explode('.', $host);
            if (count($parts) >= 2 && count($parts) <= 4) {
                $allNumeric = true;
                $numParts = [];
                foreach ($parts as $p) {
                    if (preg_match('/^0x[0-9a-f]+$/i', $p)) {
                        $numParts[] = hexdec($p);
                    } elseif (preg_match('/^0[0-7]+$/', $p)) {
                        $numParts[] = octdec($p);
                    } elseif (ctype_digit($p)) {
                        $numParts[] = (int)$p;
                    } else {
                        $allNumeric = false;
                        break;
                    }
                }
                if ($allNumeric) {
                    if (count($numParts) === 4) {
                        if ($numParts[0] <= 255 && $numParts[1] <= 255 && $numParts[2] <= 255 && $numParts[3] <= 255) {
                            return implode('.', $numParts);
                        }
                    } elseif (count($numParts) === 2) {
                        // a.b -> (a << 24) | b
                        if ($numParts[0] <= 255 && $numParts[1] <= 16777215) {
                            return long2ip(($numParts[0] << 24) | $numParts[1]);
                        }
                    } elseif (count($numParts) === 3) {
                        // a.b.c -> (a << 24) | (b << 16) | c
                        if ($numParts[0] <= 255 && $numParts[1] <= 255 && $numParts[2] <= 65535) {
                            return long2ip(($numParts[0] << 24) | ($numParts[1] << 16) | $numParts[2]);
                        }
                    }
                }
            }
        }

        return $host;
    }

    /**
     * Check if an IPv4 address belongs to a CIDR range.
     */
    public static function ipv4InCidr(string $ip, string $cidr): bool
    {
        [$subnet, $mask] = explode('/', $cidr, 2);
        $ipLong = ip2long($ip);
        $subnetLong = ip2long($subnet);
        if ($ipLong === false || $subnetLong === false) {
            return false;
        }
        $maskInt = (int)$mask;
        if ($maskInt <= 0) {
            return true;
        }
        if ($maskInt >= 32) {
            return $ipLong === $subnetLong;
        }
        $bitmask = (int)(-1 << (32 - $maskInt));
        return ($ipLong & $bitmask) === ($subnetLong & $bitmask);
    }

    /**
     * Check if an IPv6 address belongs to a CIDR range.
     */
    public static function ipv6InCidr(string $ip, string $cidr): bool
    {
        [$subnet, $mask] = explode('/', $cidr, 2);
        $ipBin = inet_pton($ip);
        $subnetBin = inet_pton($subnet);
        if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== 16 || strlen($subnetBin) !== 16) {
            return false;
        }
        $maskInt = (int)$mask;
        if ($maskInt <= 0) {
            return true;
        }
        $bytes = (int)($maskInt / 8);
        $bits = $maskInt % 8;

        if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subnetBin, 0, $bytes)) {
            return false;
        }

        if ($bits > 0) {
            $ipByte = ord($ipBin[$bytes]);
            $subnetByte = ord($subnetBin[$bytes]);
            $bitmask = (0xFF << (8 - $bits)) & 0xFF;
            if (($ipByte & $bitmask) !== ($subnetByte & $bitmask)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Verify whether an IP is in any private, loopback, link-local, or reserved subnet.
     */
    public static function isIpRestricted(string $ip): bool
    {
        $cleanIp = self::canonicalizeHost($ip);

        // IPv4 check
        if (filter_var($cleanIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            // PHP native flags
            if (!filter_var($cleanIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return true;
            }
            // Explicit CIDR ranges
            foreach (self::BLOCKED_IPV4_CIDRS as $cidr) {
                if (self::ipv4InCidr($cleanIp, $cidr)) {
                    return true;
                }
            }
            return false;
        }

        // IPv6 check
        if (filter_var($cleanIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            // Check if mapped IPv4
            if (str_starts_with(strtolower($cleanIp), '::ffff:')) {
                $v4 = substr($cleanIp, 7);
                if (filter_var($v4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    return self::isIpRestricted($v4);
                }
            }
            if (!filter_var($cleanIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return true;
            }
            foreach (self::BLOCKED_IPV6_CIDRS as $cidr) {
                if (self::ipv6InCidr($cleanIp, $cidr)) {
                    return true;
                }
            }
            return false;
        }

        // Neither valid IPv4 nor IPv6
        return true;
    }

    /**
     * Validate whether a URL is completely safe against SSRF attacks.
     *
     * @param string $url The destination URL to validate
     * @param bool $requireHttps When true, strictly requires https://
     * @param string|null $error Output error reason if invalid
     * @param array $allowedPorts Whitelist of permitted destination ports
     * @param string|null $safeIp Output first verified safe IP for DNS-pinning
     * @return bool True if safe, false if restricted
     */
    public static function isSafeUrl(
        string $url,
        bool $requireHttps = false,
        ?string &$error = null,
        array $allowedPorts = self::DEFAULT_ALLOWED_PORTS,
        ?string &$safeIp = null
    ): bool {
        $safeIp = null;
        $error = null;

        if ($url === '') {
            $error = 'URL is empty or missing.';
            return false;
        }

        // Check for control characters, newlines, null bytes, backslashes, or spaces in URL
        if (preg_match('/[\x00-\x1F\x7F\s\\\\]/', $url)) {
            $error = 'URL contains prohibited control characters, backslashes, or whitespace.';
            return false;
        }

        $parsed = parse_url($url);
        if (!$parsed || !isset($parsed['scheme']) || !isset($parsed['host'])) {
            $error = 'Malformed URL format.';
            return false;
        }

        // 1. Protocol allowlist check
        $scheme = strtolower($parsed['scheme']);
        if ($requireHttps && $scheme !== 'https') {
            $error = 'HTTPS protocol is strictly required.';
            return false;
        }
        if (!in_array($scheme, ['http', 'https'], true)) {
            $error = "Prohibited URL protocol: {$scheme}. Only HTTP and HTTPS are permitted.";
            return false;
        }

        // 2. Reject embedded user credentials
        if (!empty($parsed['user']) || !empty($parsed['pass'])) {
            $error = 'Embedded credentials in URL are prohibited.';
            return false;
        }

        // 3. Port restrictions
        $port = $parsed['port'] ?? ($scheme === 'https' ? 443 : 80);
        if (in_array($port, self::DANGEROUS_PORTS, true) && !in_array($port, $allowedPorts, true)) {
            $error = "Prohibited destination port: {$port}.";
            return false;
        }
        if (!in_array($port, $allowedPorts, true)) {
            $error = "Destination port {$port} is not in the allowed ports list.";
            return false;
        }

        // 4. Host canonicalization
        $rawHost = trim($parsed['host']);
        if (empty($rawHost)) {
            $error = 'Host name cannot be empty.';
            return false;
        }

        $canonicalHost = self::canonicalizeHost($rawHost);
        $lowerHost = strtolower($canonicalHost);

        // Explicit blocked hostnames
        if (in_array($lowerHost, self::BLOCKED_HOSTNAMES, true)) {
            $error = "Target host '{$lowerHost}' is a restricted loopback or cloud metadata address.";
            return false;
        }

        // Internal domain suffixes
        if (str_ends_with($lowerHost, '.internal') ||
            str_ends_with($lowerHost, '.local') ||
            str_ends_with($lowerHost, '.localhost') ||
            str_ends_with($lowerHost, '.lan') ||
            str_ends_with($lowerHost, '.home.arpa')) {
            $error = "Host '{$lowerHost}' points to an internal or private domain namespace.";
            return false;
        }

        // 5. IP Validation & DNS Resolution
        $resolvedIps = [];

        if (filter_var($canonicalHost, FILTER_VALIDATE_IP)) {
            $resolvedIps[] = $canonicalHost;
        } else {
            // Resolve IPv4 addresses
            $ipv4List = function_exists('nhStreamCall')
                ? nhStreamCall(static fn () => gethostbynamel($canonicalHost), $_)
                : gethostbynamel($canonicalHost);
            if (!empty($ipv4List) && is_array($ipv4List)) {
                $resolvedIps = array_merge($resolvedIps, $ipv4List);
            } else {
                $single = function_exists('nhStreamCall')
                    ? nhStreamCall(static fn () => gethostbyname($canonicalHost), $_)
                    : gethostbyname($canonicalHost);
                if ($single !== $canonicalHost && filter_var($single, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    $resolvedIps[] = $single;
                }
            }

            // Resolve IPv6 addresses if available
            if (function_exists('dns_get_record')) {
                $aaaa = function_exists('nhStreamCall')
                    ? nhStreamCall(static fn () => dns_get_record($canonicalHost, DNS_AAAA), $_)
                    : dns_get_record($canonicalHost, DNS_AAAA);
                if (!empty($aaaa) && is_array($aaaa)) {
                    foreach ($aaaa as $record) {
                        if (!empty($record['ipv6']) && filter_var($record['ipv6'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                            $v6 = $record['ipv6'];
                            // Skip ISP/router DNS64 NAT64 (RFC 6052 64:ff9b::/96) wrappers ONLY when public IPv4 records already exist and the embedded IPv4 is unrestricted.
                            $packedV6 = inet_pton($v6);
                            if (
                                !empty($resolvedIps)
                                && $packedV6 !== false
                                && strlen($packedV6) === 16
                                && str_starts_with($packedV6, "\x00\x64\xff\x9b\x00\x00\x00\x00\x00\x00\x00\x00")
                            ) {
                                $embeddedV4 = inet_ntop(substr($packedV6, 12, 4));
                                if ($embeddedV4 !== false && !self::isIpRestricted($embeddedV4)) {
                                    continue;
                                }
                            }
                            $resolvedIps[] = $v6;
                        }
                    }
                }
            }

            if (empty($resolvedIps)) {
                $error = "Could not resolve host domain: '{$canonicalHost}'.";
                return false;
            }
        }

        // 6. Verify ALL resolved IPs — Fail closed if any IP is restricted
        foreach ($resolvedIps as $ip) {
            if (self::isIpRestricted($ip)) {
                $error = "Host resolves to restricted or private IP address: {$ip}";
                return false;
            }
        }

        // Set the verified safe IP for DNS-pinning (cURL CURLOPT_RESOLVE)
        $safeIp = $resolvedIps[0];
        return true;
    }

    /**
     * Safely fetch a remote resource via HTTP GET with SSRF protection, DNS rebinding pinning,
     * redirect validation, response size capping, and strict TLS.
     *
     * @param string $url The target URL
     * @param array $options Configuration options (timeout, connect_timeout, max_bytes, user_agent, headers)
     * @return string|null Response body, or null on failure / SSRF block
     */
    public static function safeFetch(string $url, array $options = []): ?string
    {
        $allowedPorts = $options['allowed_ports'] ?? self::DEFAULT_ALLOWED_PORTS;
        $requireHttps = (bool)($options['require_https'] ?? false);
        $timeout = (int)($options['timeout'] ?? 8);
        $connectTimeout = (int)($options['connect_timeout'] ?? 3);
        $maxBytes = (int)($options['max_bytes'] ?? 5242880); // 5MB limit
        $userAgent = (string)($options['user_agent'] ?? 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) NexHire/2.0');
        $maxRedirects = min(5, (int)($options['max_redirects'] ?? 3));

        $currentUrl = $url;
        $redirectsFollowed = 0;

        while ($redirectsFollowed <= $maxRedirects) {
            $error = null;
            $safeIp = null;

            if (!self::isSafeUrl($currentUrl, $requireHttps, $error, $allowedPorts, $safeIp)) {
                error_log("SsrfProtector: Blocked SSRF attempt on {$currentUrl}: {$error}");
                return null;
            }

            if (extension_loaded('curl')) {
                $parsed = parse_url($currentUrl);
                $host = $parsed['host'] ?? '';
                $port = $parsed['port'] ?? (($parsed['scheme'] ?? 'http') === 'https' ? 443 : 80);

                $uaOpt = $userAgent !== '' ? $userAgent : 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) NexHire/2.0';
                if ($currentUrl === '') {
                    return null;
                }
                $ch = curl_init();
                $caBundle = self::resolveCaBundlePath();
                $curlOpts = [
                    CURLOPT_URL => $currentUrl,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => false, // Manual redirect verification
                    CURLOPT_TIMEOUT => $timeout,
                    CURLOPT_CONNECTTIMEOUT => $connectTimeout,
                    CURLOPT_USERAGENT => $uaOpt,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_NOSIGNAL => true,
                    CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                    CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                ];
                if ($caBundle !== null) {
                    $curlOpts[CURLOPT_CAINFO] = $caBundle;
                }

                // DNS Rebinding (TOCTOU) Defense: Pin resolved safe IP
                if (!empty($safeIp) && !empty($host) && !filter_var($host, FILTER_VALIDATE_IP)) {
                    $curlOpts[CURLOPT_RESOLVE] = ["{$host}:{$port}:{$safeIp}"];
                }

                if (!empty($options['headers']) && is_array($options['headers'])) {
                    $curlOpts[CURLOPT_HTTPHEADER] = $options['headers'];
                }

                curl_setopt_array($ch, $curlOpts);
                $output = curl_exec($ch);
                $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $redirectUrl = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
                $curlErr = curl_error($ch);
                curl_close($ch);

                // Handle Redirects safely
                if ($httpCode >= 301 && $httpCode <= 308) {
                    if (empty($redirectUrl)) {
                        // Redirect indicated without valid Location header
                        return null;
                    }
                    $redirectsFollowed++;
                    if ($redirectsFollowed > $maxRedirects) {
                        error_log("SsrfProtector: Exceeded max redirects ({$maxRedirects}) for {$url}");
                        return null;
                    }
                    // Handle relative redirect URLs
                    $currentUrl = self::resolveRelativeUrl($currentUrl, $redirectUrl);
                    continue;
                }

                if ($httpCode >= 200 && $httpCode < 300 && is_string($output)) {
                    return substr($output, 0, $maxBytes);
                }

                if ($curlErr) {
                    error_log("SsrfProtector: cURL error fetching {$currentUrl}: {$curlErr} (HTTP {$httpCode})");
                }
                return null;
            }

            // Fallback: stream context with redirect disabled
            $headerStr = "User-Agent: {$userAgent}\r\n";
            if (!empty($options['headers']) && is_array($options['headers'])) {
                foreach ($options['headers'] as $h) {
                    $headerStr .= $h . "\r\n";
                }
            }

            $context = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'header' => $headerStr,
                    'timeout' => $timeout,
                    'follow_location' => 0, // Disable automatic redirect
                    'ignore_errors' => true,
                    'max_redirects' => 0,
                ],
                'ssl' => [
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                    'allow_self_signed' => false,
                ]
            ]);

            $httpErr = null;
            $res = function_exists('nhStreamCall')
                ? nhStreamCall(static fn () => file_get_contents($currentUrl, false, $context, 0, $maxBytes), $httpErr)
                : file_get_contents($currentUrl, false, $context, 0, $maxBytes);
            if ($res === false && $httpErr !== null) {
                error_log("[SsrfProtector] safeFetch failed for {$currentUrl}: {$httpErr}");
            }
            return ($res !== false) ? $res : null;
        }

        return null;
    }

    /**
     * Safely dispatch an HTTP request (GET, POST, PUT, DELETE, PATCH) with SSRF protection,
     * DNS rebinding pinning, strict TLS verification, and custom headers/payloads.
     *
     * @param string $url The target URL
     * @param string $method HTTP method (GET, POST, PUT, DELETE, PATCH)
     * @param array $headers List of HTTP headers
     * @param string|null $body Request payload body
     * @param array $options Additional options (timeout, connect_timeout, allowed_ports, require_https)
     * @return string|null Response body, or null on failure / SSRF block
     */
    public static function safeRequest(
        string $url,
        string $method = 'GET',
        array $headers = [],
        ?string $body = null,
        array $options = []
    ): ?string {
        $allowedPorts = $options['allowed_ports'] ?? self::DEFAULT_ALLOWED_PORTS;
        $requireHttps = $options['require_https'] ?? false;
        $timeout = $options['timeout'] ?? 10;
        $connectTimeout = $options['connect_timeout'] ?? 3;
        $maxBytes = $options['max_bytes'] ?? 5242880;

        $error = null;
        $safeIp = null;

        if (!self::isSafeUrl($url, $requireHttps, $error, $allowedPorts, $safeIp)) {
            error_log("SsrfProtector: Blocked SSRF request on {$url}: {$error}");
            return null;
        }

        $method = strtoupper(trim($method));
        $reqMethod = $method !== '' ? $method : 'GET';
        $reqUa = trim((string)($options['user_agent'] ?? ''));
        if ($reqUa === '') {
            $reqUa = 'NexHire-App/2.0';
        }
        if ($url === '') {
            return null;
        }

        if (extension_loaded('curl')) {
            $parsed = parse_url($url);
            $host = $parsed['host'] ?? '';
            $port = $parsed['port'] ?? (($parsed['scheme'] ?? 'http') === 'https' ? 443 : 80);

            $caBundle = self::resolveCaBundlePath();
            $ch = curl_init();
            $curlOpts = [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST => $reqMethod,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => (int)$connectTimeout,
                CURLOPT_TIMEOUT => (int)$timeout,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_NOSIGNAL => true,
                CURLOPT_USERAGENT => $reqUa,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            ];
            if ($caBundle !== null) {
                $curlOpts[CURLOPT_CAINFO] = $caBundle;
            }

            // DNS Rebinding Defense: Pin resolved IP
            if (!empty($safeIp) && !empty($host) && !filter_var($host, FILTER_VALIDATE_IP)) {
                $curlOpts[CURLOPT_RESOLVE] = ["{$host}:{$port}:{$safeIp}"];
            }

            if (!empty($headers)) {
                $curlOpts[CURLOPT_HTTPHEADER] = $headers;
            }

            if ($body !== null && in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                $curlOpts[CURLOPT_POSTFIELDS] = $body;
            }

            curl_setopt_array($ch, $curlOpts);
            $response = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);

            if ($response === false || $httpCode >= 400) {
                if ($err) {
                    error_log("SsrfProtector: cURL error to {$url}: {$err} (HTTP {$httpCode})");
                }
                return is_string($response) && !empty($response) ? substr($response, 0, $maxBytes) : null;
            }

            return is_string($response) ? substr($response, 0, $maxBytes) : null;
        }

        // Fallback: stream context
        $headerStr = "";
        foreach ($headers as $h) {
            $headerStr .= $h . "\r\n";
        }
        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => $headerStr,
                'content' => $body,
                'timeout' => $timeout,
                'follow_location' => 0,
                'ignore_errors' => true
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
            error_log("[SsrfProtector] safeRequest failed for {$url}: {$httpErr}");
        }
        return ($res !== false) ? $res : null;
    }

    /**
     * Resolve a relative redirect target against a base URL.
     */
    public static function resolveRelativeUrl(string $baseUrl, string $relativeUrl): string
    {
        if (preg_match('/^https?:\/\//i', $relativeUrl)) {
            return $relativeUrl;
        }

        $base = parse_url($baseUrl);
        $scheme = $base['scheme'] ?? 'http';
        $host = $base['host'] ?? '';
        $port = isset($base['port']) ? ':' . $base['port'] : '';

        if (str_starts_with($relativeUrl, '//')) {
            return $scheme . ':' . $relativeUrl;
        }

        if (str_starts_with($relativeUrl, '/')) {
            $rawPath = $relativeUrl;
        } else {
            $basePath = isset($base['path']) ? dirname($base['path']) : '';
            if ($basePath === '\\' || $basePath === '.') {
                $basePath = '';
            }
            $basePath = rtrim(str_replace('\\', '/', $basePath), '/');
            $rawPath = $basePath . '/' . $relativeUrl;
        }

        // Canonicalize '.' and '..' segments
        $segments = explode('/', $rawPath);
        $canonicalSegments = [];
        foreach ($segments as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                array_pop($canonicalSegments);
            } else {
                $canonicalSegments[] = $seg;
            }
        }

        return $scheme . '://' . $host . $port . '/' . implode('/', $canonicalSegments);
    }

    /**
     * Resolve TLS CA bundle path consistently using CaptchaService::resolveCaBundle when available.
     */
    private static function resolveCaBundlePath(): ?string
    {
        if (!class_exists('CaptchaService', false)) {
            $capFile = __DIR__ . '/CaptchaService.php';
            if (is_file($capFile)) {
                require_once $capFile;
            }
        }
        if (class_exists('CaptchaService', false)) {
            return CaptchaService::resolveCaBundle();
        }
        $local = dirname(__DIR__, 2) . '/writable/cacert.pem';
        return (is_file($local) && filesize($local) > 10000) ? $local : null;
    }
}
