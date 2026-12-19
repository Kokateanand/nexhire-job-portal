<?php
/**
 * NexHire - Lightweight & Highly Optimized Rate Limiter
 * Protects critical application endpoints (Login, Signup, OTP, AI endpoints)
 * with robust per-user, per-identifier, and per-IP request limiting.
 * Fully compatible with Hostinger shared hosting environments (file-lock, APCu, Redis).
 */

class RateLimiter {
    private static string $storageDir = '';
    public static bool $allowTestSlowdown = false;
    private static array $heldSlots = [];
    private static bool $slotShutdownRegistered = false;
    private const DEFAULT_MAX_FILES = 2500;

    /**
     * Initialize rate limiter storage and trigger bounded opportunistic cleanup.
     */
    private static function init(): void {
        if (self::$storageDir === '') {
            self::$storageDir = dirname(__DIR__, 2) . '/writable/rate_limits';
            if (function_exists('nhEnsureDir')) {
                nhEnsureDir(self::$storageDir, 0755);
                nhEnsureDir(self::$storageDir . '/slots', 0755);
            } else {
                if (!is_dir(self::$storageDir)) {
                    mkdir(self::$storageDir, 0755, true);
                }
                if (!is_dir(self::$storageDir . '/slots')) {
                    mkdir(self::$storageDir . '/slots', 0755, true);
                }
            }
        }
        if (mt_rand(1, 40) === 1) {
            self::maybeAutoCleanup();
        }
    }

    /**
     * Check whether Admin Security Emergency Mode is currently enabled.
     */
    public static function isEmergencyMode(): bool {
        $root = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
        if (is_file($root . '/writable/cache/emergency_mode.flag')) {
            return true;
        }
        if (self::readBoolConfig('SECURITY_EMERGENCY_MODE', false)) {
            return true;
        }
        if (function_exists('getSetting') && (function_exists('hasActiveDB') ? hasActiveDB() : isset($GLOBALS['db']))) {
            return (string)getSetting('security_emergency_mode', '0') === '1';
        }
        return false;
    }

    /**
     * Persist or clear the fast file-backed emergency mode flag.
     */
    public static function setEmergencyModeFlag(bool $enabled): void {
        $root = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
        $cacheDir = $root . '/writable/cache';
        set_error_handler(static fn (): bool => true);
        try {
            if (!is_dir($cacheDir)) {
                mkdir($cacheDir, 0755, true);
            }
            $flagPath = $cacheDir . '/emergency_mode.flag';
            if ($enabled) {
                file_put_contents($flagPath, (string)time(), LOCK_EX);
            } elseif (is_file($flagPath)) {
                unlink($flagPath);
            }
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Lightweight non-blocking bounded directory cleanup guard.
     */
    private static function maybeAutoCleanup(): void {
        $lockPath = self::$storageDir . '/cleanup.lock';
        set_error_handler(static fn (): bool => true);
        try {
            $lf = fopen($lockPath, 'c+');
            if (!$lf) {
                return;
            }
            if (!flock($lf, LOCK_EX | LOCK_NB)) {
                fclose($lf);
                return;
            }
            try {
                self::cleanup(400, self::DEFAULT_MAX_FILES, 86400);
            } finally {
                flock($lf, LOCK_UN);
                fclose($lf);
            }
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Published Cloudflare Anycast IPv4 and IPv6 proxy CIDRs.
     */
    private const CLOUDFLARE_CIDRS = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    /**
     * Determine whether an IP address matches an exact IP or CIDR range (IPv4 or IPv6).
     */
    private static function ipMatchesRange(string $ip, string $range): bool {
        $range = trim($range);
        if ($range === '') {
            return false;
        }
        if (!str_contains($range, '/')) {
            $binIp = inet_pton($ip);
            $binRange = inet_pton($range);
            return $binIp !== false && $binRange !== false && $binIp === $binRange;
        }

        [$subnet, $prefixStr] = explode('/', $range, 2);
        if (!ctype_digit($prefixStr)) {
            return false;
        }
        $prefix = (int)$prefixStr;
        $binIp = inet_pton($ip);
        $binSubnet = inet_pton($subnet);
        if ($binIp === false || $binSubnet === false || strlen($binIp) !== strlen($binSubnet)) {
            return false;
        }
        $maxBits = strlen($binIp) * 8;
        if ($prefix < 0 || $prefix > $maxBits) {
            return false;
        }

        $fullBytes = intdiv($prefix, 8);
        $remBits = $prefix % 8;
        if ($fullBytes > 0 && substr($binIp, 0, $fullBytes) !== substr($binSubnet, 0, $fullBytes)) {
            return false;
        }
        if ($remBits > 0) {
            $mask = (0xFF << (8 - $remBits)) & 0xFF;
            if ((ord($binIp[$fullBytes]) & $mask) !== (ord($binSubnet[$fullBytes]) & $mask)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Expand configured TRUSTED_PROXIES tokens into concrete IPs/CIDRs.
     */
    private static function expandTrustedProxyRules(string $raw): array {
        $rules = [];
        foreach (explode(',', $raw) as $entry) {
            $item = trim($entry);
            if ($item === '' || strtolower($item) === 'none') {
                continue;
            }
            $lower = strtolower($item);
            if ($lower === 'loopback') {
                $rules[] = '127.0.0.0/8';
                $rules[] = '::1/128';
            } elseif ($lower === 'private') {
                array_push($rules, '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '127.0.0.0/8', '::1/128', 'fc00::/7');
            } else {
                $rules[] = $item;
            }
        }
        return $rules;
    }

    /**
     * Parse strict boolean env/constant flag without treating string 'false' as truthy.
     */
    private static function readBoolConfig(string $key, bool $default = false): bool {
        $raw = function_exists('env') ? env($key, null) : (getenv($key) !== false ? getenv($key) : null);
        if ($raw === null && defined($key)) {
            $raw = constant($key);
        }
        if ($raw === null || $raw === '') {
            return $default;
        }
        if (is_bool($raw)) {
            return $raw;
        }
        return filter_var((string)$raw, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Check whether an IP belongs to configured trusted proxies or Cloudflare edge ranges.
     */
    private static function isIpInTrustedSet(string $ip, array $trustedRules, bool $cfEnabled): bool {
        foreach ($trustedRules as $rule) {
            if ($rule === '*' || self::ipMatchesRange($ip, $rule)) {
                return true;
            }
        }
        if ($cfEnabled) {
            foreach (self::CLOUDFLARE_CIDRS as $cfCidr) {
                if (self::ipMatchesRange($ip, $cfCidr)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Resolve the client's real IP address, safely handling reverse proxies (Cloudflare, Hostinger LiteSpeed/CDN).
     * Never trusts forwarded headers unless REMOTE_ADDR matches a configured trusted proxy or Cloudflare CIDR.
     */
    public static function getClientIp(): string {
        $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        $remoteClean = filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '127.0.0.1';

        $rawTrusted = (string)((function_exists('env') ? env('TRUSTED_PROXIES', '') : getenv('TRUSTED_PROXIES')) ?: (defined('TRUSTED_PROXIES') ? TRUSTED_PROXIES : ''));
        $isCfEnabled = self::readBoolConfig('CLOUDFLARE_ENABLED', false);
        $trustedRules = self::expandTrustedProxyRules($rawTrusted);

        $isTrustedUpstream = self::isIpInTrustedSet($remoteClean, $trustedRules, $isCfEnabled);
        if (!$isTrustedUpstream) {
            return $remoteClean;
        }

        // 1. Cloudflare authoritative visitor header when traffic came through Cloudflare or trusted proxy chain
        if ($isCfEnabled && !empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $cfIp = trim((string)$_SERVER['HTTP_CF_CONNECTING_IP']);
            if (filter_var($cfIp, FILTER_VALIDATE_IP)) {
                return $cfIp;
            }
        }

        // 2. Hostinger / Nginx / LiteSpeed reverse proxy X-Real-IP header (when upstream verified)
        if (!empty($_SERVER['HTTP_X_REAL_IP'])) {
            $realIp = trim((string)$_SERVER['HTTP_X_REAL_IP']);
            if (filter_var($realIp, FILTER_VALIDATE_IP) && !self::isIpInTrustedSet($realIp, $trustedRules, $isCfEnabled)) {
                return $realIp;
            }
        }

        // 3. Standard X-Forwarded-For chain parsed RIGHT-TO-LEFT, peeling off trusted proxies only
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $parts = array_reverse(explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']));
            $fallbackCandidate = null;
            foreach ($parts as $part) {
                $candidate = trim($part);
                if (!filter_var($candidate, FILTER_VALIDATE_IP)) {
                    continue;
                }
                if (self::isIpInTrustedSet($candidate, $trustedRules, $isCfEnabled)) {
                    continue;
                }
                if (filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $candidate;
                }
                if ($fallbackCandidate === null) {
                    $fallbackCandidate = $candidate;
                }
            }
            if ($fallbackCandidate !== null) {
                return $fallbackCandidate;
            }
        }

        return $remoteClean;
    }

    /**
     * Internal execution driver for checking an exact atomic cache key
     */
    private static function executeCheck(string $cacheKey, int $maxRequests, int $windowSeconds, bool $withSlowdown = false): bool {
        $res = self::executeCheckWithCount($cacheKey, $maxRequests, $windowSeconds);
        if ($withSlowdown && $res['allowed'] && $maxRequests >= 4) {
            self::applyProgressiveDelay((int)$res['count'], $maxRequests);
        }
        return $res['allowed'];
    }

    /**
     * Internal execution driver returning allowed state AND current window count.
     * @return array{allowed: bool, count: int}
     */
    private static function executeCheckWithCount(string $cacheKey, int $maxRequests, int $windowSeconds): array {
        // 1. Try Redis first (fast, atomic, centralized key-value store)
        if (class_exists('RedisClient')) {
            try {
                if (RedisClient::connect()) {
                    $newVal = RedisClient::incr($cacheKey);
                    if ($newVal === 1) {
                        RedisClient::expire($cacheKey, $windowSeconds);
                    }
                    if ($newVal !== false) {
                        $cnt = (int)$newVal;
                        return ['allowed' => $cnt <= $maxRequests, 'count' => $cnt];
                    }
                }
            } catch (\Throwable $e) {
                error_log("RateLimiter: Redis connection fallback: " . $e->getMessage());
            }
        }
        
        // 2. Try APCu if available (in-memory atomic increments)
        if (function_exists('apcu_inc') && function_exists('apcu_add')) {
            $success = false;
            $newVal = apcu_inc($cacheKey, 1, $success);
            if (!$success) {
                apcu_add($cacheKey, 1, $windowSeconds);
                $newVal = 1;
            }
            $cnt = (int)$newVal;
            return ['allowed' => $cnt <= $maxRequests, 'count' => $cnt];
        }

        // 3. Fall back to thread-safe locked file-based tracking
        self::init();
        $file = self::$storageDir . '/' . $cacheKey . '.json';
        $now = time();

        $fp = function_exists('nhStreamCall')
            ? nhStreamCall(static fn () => fopen($file, 'c+'), $_)
            : fopen($file, 'c+');
        if ($fp) {
            if (flock($fp, LOCK_EX)) {
                $raw = '';
                while (!feof($fp)) {
                    $raw .= fread($fp, 1024);
                }
                $data = $raw ? json_decode($raw, true) : null;
                $allowed = true;

                if (is_array($data) && isset($data['expire'], $data['count'])) {
                    if ($now > $data['expire']) {
                        $data = ['count' => 1, 'expire' => $now + $windowSeconds];
                    } elseif ((int)$data['count'] >= $maxRequests) {
                        $allowed = false;
                    } else {
                        $data['count'] = (int)$data['count'] + 1;
                    }
                } else {
                    $data = ['count' => 1, 'expire' => $now + $windowSeconds];
                }

                $cnt = (int)($data['count'] ?? 1);
                if ($allowed) {
                    ftruncate($fp, 0);
                    rewind($fp);
                    fwrite($fp, json_encode($data));
                }
                flock($fp, LOCK_UN);
                fclose($fp);
                return ['allowed' => $allowed, 'count' => $cnt];
            }
            fclose($fp);
        }

        return ['allowed' => true, 'count' => 1];
    }

    /**
     * Progressive bounded slow-down before hard HTTP 429 block (>= 60% of quota).
     */
    public static function applyProgressiveDelay(int $currentCount, int $maxRequests, int $maxDelayMs = 280): int {
        if ($maxRequests < 4 || $currentCount <= 0) {
            return 0;
        }
        $ratio = $currentCount / $maxRequests;
        if ($ratio < 0.60) {
            return 0;
        }
        $delayMs = ($ratio >= 0.85) ? $maxDelayMs : 80;
        if (PHP_SAPI !== 'cli' || self::$allowTestSlowdown) {
            usleep($delayMs * 1000);
        }
        return $delayMs;
    }

    /**
     * Internal execution driver for retrieving exact atomic cache key status metadata
     */
    private static function executeStatus(string $cacheKey, int $maxRequests, int $windowSeconds): array {
        $now = time();
        $resetTime = $now + $windowSeconds;
        $currentCount = 0;
        $allowed = true;

        // 1. Check Redis if available
        if (class_exists('RedisClient')) {
            try {
                if (RedisClient::connect()) {
                    $newVal = RedisClient::incr($cacheKey);
                    if ($newVal === 1) {
                        RedisClient::expire($cacheKey, $windowSeconds);
                    }
                    $ttl = RedisClient::ttl($cacheKey);
                    $resetTime = $now + max(0, $ttl ?: $windowSeconds);
                    $currentCount = (int)$newVal;
                    $allowed = $currentCount <= $maxRequests;
                    $remaining = max(0, $maxRequests - $currentCount);
                    return [
                        'allowed'   => $allowed,
                        'limit'     => $maxRequests,
                        'remaining' => $remaining,
                        'reset'     => $resetTime,
                        'retry_in'  => max(0, $resetTime - $now),
                    ];
                }
            } catch (\Throwable $e) {
                error_log("RateLimiter status: Redis fallback: " . $e->getMessage());
            }
        }

        // 2. Check APCu if available
        if (function_exists('apcu_inc') && function_exists('apcu_add')) {
            $success = false;
            $newVal = apcu_inc($cacheKey, 1, $success);
            if (!$success) {
                apcu_add($cacheKey, 1, $windowSeconds);
                $newVal = 1;
            }
            $currentCount = (int)$newVal;
            $allowed = $currentCount <= $maxRequests;
            $remaining = max(0, $maxRequests - $currentCount);
            return [
                'allowed'   => $allowed,
                'limit'     => $maxRequests,
                'remaining' => $remaining,
                'reset'     => $resetTime,
                'retry_in'  => max(0, $resetTime - $now),
            ];
        }

        // 3. Fall back to locked file-based tracking
        self::init();
        $file = self::$storageDir . '/' . $cacheKey . '.json';

        $fp = function_exists('nhStreamCall')
            ? nhStreamCall(static fn () => fopen($file, 'c+'), $_)
            : fopen($file, 'c+');
        if ($fp) {
            if (flock($fp, LOCK_EX)) {
                $raw = '';
                while (!feof($fp)) {
                    $raw .= fread($fp, 1024);
                }
                $data = $raw ? json_decode($raw, true) : null;

                if (is_array($data) && isset($data['expire'], $data['count'])) {
                    if ($now > $data['expire']) {
                        $currentCount = 1;
                        $resetTime = $now + $windowSeconds;
                        $data = ['count' => 1, 'expire' => $resetTime];
                    } elseif ((int)$data['count'] >= $maxRequests) {
                        $allowed = false;
                        $currentCount = (int)$data['count'];
                        $resetTime = (int)$data['expire'];
                    } else {
                        $currentCount = (int)$data['count'] + 1;
                        $resetTime = (int)$data['expire'];
                        $data['count'] = $currentCount;
                    }
                } else {
                    $currentCount = 1;
                    $data = ['count' => 1, 'expire' => $resetTime];
                }

                if ($allowed) {
                    ftruncate($fp, 0);
                    rewind($fp);
                    fwrite($fp, json_encode($data));
                }
                flock($fp, LOCK_UN);
                fclose($fp);
            } else {
                fclose($fp);
            }
        }

        $remaining = max(0, $maxRequests - $currentCount);

        return [
            'allowed'   => $allowed,
            'limit'     => $maxRequests,
            'remaining' => $remaining,
            'reset'     => $resetTime,
            'retry_in'  => max(0, $resetTime - $now),
        ];
    }

    /**
     * Internal execution driver for clearing an exact atomic cache key
     */
    private static function executeClear(string $cacheKey): void {
        if (class_exists('RedisClient')) {
            try {
                if (RedisClient::connect()) {
                    RedisClient::del($cacheKey);
                }
            } catch (\Throwable $e) {
                error_log("RateLimiter: Failed to clear Redis key '{$cacheKey}': " . $e->getMessage());
            }
        }
        if (function_exists('apcu_delete')) {
            apcu_delete($cacheKey);
        }
        self::init();
        $file = self::$storageDir . '/' . $cacheKey . '.json';
        if (file_exists($file)) {
            function_exists('nhSafeUnlink') ? nhSafeUnlink($file) : unlink($file);
        }
    }

    /**
     * Check if the current IP client exceeds the request limit for a given key.
     * (Backward-compatible IP-scoped rate check)
     * 
     * @param string $key Unique identifier for the rate limit action
     * @param int $maxRequests Maximum number of requests allowed in the window
     * @param int $windowSeconds Time window in seconds
     * @return bool True if the request is allowed, false if limit exceeded
     */
    public static function check(string $key, int $maxRequests, int $windowSeconds): bool {
        $ip = self::getClientIp();
        $cacheKey = "rl_" . md5($key . "_" . $ip);
        return self::executeCheck($cacheKey, $maxRequests, $windowSeconds);
    }

    /**
     * Check rate limit and return detailed status headers metadata for IP client.
     */
    public static function status(string $key, int $maxRequests, int $windowSeconds): array {
        $ip = self::getClientIp();
        $cacheKey = "rl_" . md5($key . "_" . $ip);
        return self::executeStatus($cacheKey, $maxRequests, $windowSeconds);
    }

    /**
     * Clear IP-scoped rate limit for given key
     */
    public static function clear(string $key): void {
        $ip = self::getClientIp();
        $cacheKey = "rl_" . md5($key . "_" . $ip);
        self::executeClear($cacheKey);
    }

    /**
     * Check rate limit strictly by pure identifier (e.g. user ID, email hash, phone hash)
     * without appending client IP. Cannot be bypassed by rotating IP addresses.
     */
    public static function checkIdentifier(string $identifier, int $maxRequests, int $windowSeconds): bool {
        $cacheKey = "rl_id_" . md5($identifier);
        return self::executeCheck($cacheKey, $maxRequests, $windowSeconds);
    }

    /**
     * Check rate limit status strictly by pure identifier.
     */
    public static function statusIdentifier(string $identifier, int $maxRequests, int $windowSeconds): array {
        $cacheKey = "rl_id_" . md5($identifier);
        return self::executeStatus($cacheKey, $maxRequests, $windowSeconds);
    }

    /**
     * Clear rate limit for a pure identifier.
     */
    public static function clearIdentifier(string $identifier): void {
        $cacheKey = "rl_id_" . md5($identifier);
        self::executeClear($cacheKey);
    }

    /**
     * Core User OR IP Rate Limiting Engine:
     * - If $userId is provided (> 0): enforces per-user request limits, while also enforcing
     *   an IP ceiling limit (to prevent multi-account bot floods from a single IP).
     * - If $userId is null/0 (guest/anonymous): enforces request limits strictly per client IP.
     *
     * @param string $action Action or feature identifier (e.g. 'ai_cover_letter', 'chatbot_message')
     * @param int|null $userId User ID if logged in, or null for guests
     * @param int $maxRequests Max allowed requests in time window
     * @param int $windowSeconds Window duration in seconds
     * @param string|null $ip Optional explicit IP, defaults to getClientIp()
     * @return bool True if allowed, false if limit exceeded
     */
    public static function checkUserOrIp(string $action, ?int $userId, int $maxRequests, int $windowSeconds, ?string $ip = null): bool {
        $clientIp = $ip ?: self::getClientIp();

        if ($userId !== null && (int)$userId > 0) {
            // 1. Strict per-user limit
            $userKey = "user_" . ((int)$userId) . "_" . $action;
            if (!self::checkIdentifier($userKey, $maxRequests, $windowSeconds)) {
                return false;
            }

            // 2. IP ceiling limit (allows concurrent users behind corporate NAT while blocking abuse)
            $ipCeiling = max($maxRequests * 3, 30);
            $ipKey = "ip_" . $clientIp . "_" . $action;
            return self::checkIdentifier($ipKey, $ipCeiling, $windowSeconds);
        }

        // Anonymous / Guest limit strictly by IP
        $ipKey = "ip_" . $clientIp . "_" . $action;
        return self::checkIdentifier($ipKey, $maxRequests, $windowSeconds);
    }

    /**
     * Get detailed rate limit status for User OR IP request.
     */
    public static function statusUserOrIp(string $action, ?int $userId, int $maxRequests, int $windowSeconds, ?string $ip = null): array {
        $clientIp = $ip ?: self::getClientIp();

        if ($userId !== null && (int)$userId > 0) {
            $userKey = "user_" . ((int)$userId) . "_" . $action;
            $userStatus = self::statusIdentifier($userKey, $maxRequests, $windowSeconds);
            if (!$userStatus['allowed']) {
                return $userStatus;
            }

            $ipCeiling = max($maxRequests * 3, 30);
            $ipKey = "ip_" . $clientIp . "_" . $action;
            $ipStatus = self::statusIdentifier($ipKey, $ipCeiling, $windowSeconds);
            if (!$ipStatus['allowed']) {
                return $ipStatus;
            }

            return $userStatus;
        }

        $ipKey = "ip_" . $clientIp . "_" . $action;
        return self::statusIdentifier($ipKey, $maxRequests, $windowSeconds);
    }

    /**
     * Clear user-specific rate limits for an action
     */
    public static function clearUser(string $action, int $userId): void {
        self::clearIdentifier("user_" . $userId . "_" . $action);
    }

    // =========================================================================
    // DEDICATED DOMAIN-SPECIFIC RATE LIMITING HELPERS
    // =========================================================================

    /**
     * Check a global site-wide rate ceiling across all IPs & accounts.
     */
    public static function checkGlobal(string $scope, int $maxRequests, int $windowSeconds): bool {
        $cacheKey = 'rl_global_' . md5($scope);
        return self::executeCheck($cacheKey, $maxRequests, $windowSeconds);
    }

    /**
     * Inspect status of a global site-wide rate ceiling.
     */
    public static function statusGlobal(string $scope, int $maxRequests, int $windowSeconds): array {
        return self::executeStatus('rl_global_' . md5($scope), $maxRequests, $windowSeconds);
    }

    /**
     * Acquire a bounded global concurrency worker slot via non-blocking OS flock().
     * Caps simultaneous PHP workers running Argon2id/uploads/registrations so floods
     * cannot exhaust shared-hosting memory or PHP workers.
     */
    public static function acquireConcurrencySlot(string $scope = 'auth', int $maxConcurrent = 8): bool {
        if (isset(self::$heldSlots[$scope])) {
            return true;
        }
        self::init();
        $effectiveMax = self::isEmergencyMode() ? max(2, intdiv($maxConcurrent, 2)) : max(1, $maxConcurrent);
        $slotsDir = self::$storageDir . '/slots';
        set_error_handler(static fn (): bool => true);
        try {
            if (!is_dir($slotsDir)) {
                mkdir($slotsDir, 0755, true);
            }

            $startIdx = mt_rand(0, $effectiveMax - 1);
            for ($attempt = 0; $attempt < $effectiveMax; $attempt++) {
                $slotIdx = ($startIdx + $attempt) % $effectiveMax;
                $slotFile = $slotsDir . '/slot_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $scope) . '_' . $slotIdx . '.lock';
                $fp = fopen($slotFile, 'c+');
                if (!$fp) {
                    continue;
                }
                if (flock($fp, LOCK_EX | LOCK_NB)) {
                    ftruncate($fp, 0);
                    fwrite($fp, (string)getmypid() . ':' . time());
                    self::$heldSlots[$scope] = $fp;
                    if (!self::$slotShutdownRegistered) {
                        register_shutdown_function([self::class, 'releaseConcurrencySlot']);
                        self::$slotShutdownRegistered = true;
                    }
                    return true;
                }
                fclose($fp);
            }
        } finally {
            restore_error_handler();
        }

        return false;
    }

    /**
     * Release one or all held concurrency worker slots.
     */
    public static function releaseConcurrencySlot(?string $scope = null): void {
        if ($scope !== null) {
            if (isset(self::$heldSlots[$scope])) {
                $fp = self::$heldSlots[$scope];
                unset(self::$heldSlots[$scope]);
                if (is_resource($fp)) {
                    set_error_handler(static fn (): bool => true);
                    try {
                        flock($fp, LOCK_UN);
                        fclose($fp);
                    } finally {
                        restore_error_handler();
                    }
                }
            }
            return;
        }
        foreach (array_keys(self::$heldSlots) as $s) {
            self::releaseConcurrencySlot($s);
        }
    }

    /**
     * Emit fast HTTP 503 Service Unavailable when global concurrency guard triggers.
     */
    public static function respond503(int $retryAfter = 3, ?string $customMessage = null): void {
        $retryAfter = max(1, $retryAfter);
        if (!headers_sent()) {
            http_response_code(503);
            header("Retry-After: {$retryAfter}");
            header('Cache-Control: no-store, no-cache, must-revalidate');
        }
        $message = $customMessage ?: 'Server is experiencing high traffic. Please retry in a few seconds.';
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $isJson = (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))
               || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
               || str_starts_with($uri, '/api/')
               || str_contains($uri, '/api/v1/');
        if ($isJson) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'success'     => false,
                'code'        => 503,
                'error'       => $message,
                'error_code'  => 'SERVER_BUSY',
                'retry_after' => $retryAfter,
            ], JSON_UNESCAPED_SLASHES);
            exit;
        }
        echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><title>503 - Service Busy</title></head><body style='font-family:system-ui,sans-serif;text-align:center;padding:3rem;'><h1>Temporarily Busy (503)</h1><p>" . htmlspecialchars($message) . "</p><p>Please retry in {$retryAfter} seconds.</p></body></html>";
        exit;
    }

    /**
     * 1. LOGIN RATE LIMITING (Per-Account + Per-IP + Global + Progressive Slowdown):
     * Enforces dual-layer security on authentication plus site-wide emergency/global ceiling.
     */
    public static function checkLogin(string $identifier, int $maxUserAttempts = 10, int $userWindow = 900, int $maxIpAttempts = 30, int $ipWindow = 900): bool {
        $emergency = self::isEmergencyMode();
        if ($emergency) {
            $maxUserAttempts = max(3, intdiv($maxUserAttempts, 2));
            $maxIpAttempts   = max(5, intdiv($maxIpAttempts, 3));
        }

        $cleanId = strtolower(trim($identifier));
        $userKey = 'rl_id_' . md5('login_user_' . md5($cleanId));
        $ip      = self::getClientIp();
        $ipKey   = 'rl_id_' . md5('login_ip_' . md5($ip));

        if (!self::executeCheck($userKey, $maxUserAttempts, $userWindow, true)) {
            return false;
        }
        if (!self::executeCheck($ipKey, $maxIpAttempts, $ipWindow, true)) {
            return false;
        }

        $envGlobal = function_exists('env') ? (int)env('RATE_LIMIT_GLOBAL_LOGIN_PER_MIN', 180) : 180;
        $globalCap = $emergency ? max(30, intdiv($envGlobal ?: 180, 4)) : max(60, $envGlobal ?: 180);
        return self::checkGlobal('login_all', $globalCap, 60);
    }

    /**
     * Clear login rate limits upon successful authentication
     */
    public static function clearLogin(string $identifier, ?string $ip = null): void {
        $cleanId = strtolower(trim($identifier));
        self::clearIdentifier("login_user_" . md5($cleanId));
        $targetIp = $ip ?? self::getClientIp();
        self::clearIdentifier("login_ip_" . md5($targetIp));
    }

    /**
     * Get detailed status for Login rate limits (checks identifier and IP)
     */
    public static function statusLogin(string $identifier, int $maxUserAttempts = 10, int $userWindow = 900, int $maxIpAttempts = 30, int $ipWindow = 900): array {
        $cleanId = strtolower(trim($identifier));
        $userKey = "login_user_" . md5($cleanId);
        $userStatus = self::statusIdentifier($userKey, $maxUserAttempts, $userWindow);
        if (!$userStatus['allowed']) {
            return $userStatus;
        }

        $ip = self::getClientIp();
        $ipKey = "login_ip_" . md5($ip);
        $ipStatus = self::statusIdentifier($ipKey, $maxIpAttempts, $ipWindow);
        if (!$ipStatus['allowed']) {
            return $ipStatus;
        }

        return $userStatus;
    }

    /**
     * 2. SIGNUP / REGISTRATION RATE LIMITING:
     * Enforces multi-vector limits on account creation:
     * - Per-IP: Max requests per hour (blocks bot registration waves)
     * - Per-Mobile (optional): Max 3 accounts per phone per day
     * - Per-Email (optional): Max 5 registration attempts per email per day
     */
    public static function checkSignup(string $email, ?string $mobile = null, int $maxIp = 15, int $ipWindow = 3600): bool {
        $emergency = self::isEmergencyMode();
        if ($emergency) {
            $maxIp = max(2, intdiv($maxIp, 3));
        }

        $ip = self::getClientIp();
        if (!self::checkIdentifier("reg_ip_" . $ip, $maxIp, $ipWindow)) {
            return false;
        }

        if (!empty($email)) {
            $cleanEmail = strtolower(trim($email));
            if (!self::checkIdentifier("reg_email_" . md5($cleanEmail), 5, 86400)) {
                return false;
            }
        }

        if (!empty($mobile)) {
            $cleanMobile = preg_replace('/\D/', '', $mobile);
            if (strlen($cleanMobile) >= 10) {
                if (!self::checkIdentifier("reg_mob_" . substr($cleanMobile, -10), 3, 86400)) {
                    return false;
                }
            }
        }

        $globalSignupCap = $emergency ? 15 : 80;
        return self::checkGlobal('signup_all', $globalSignupCap, 60);
    }

    /**
     * Get detailed status for Signup rate limits
     */
    public static function statusSignup(string $email, ?string $mobile = null, int $maxIp = 15, int $ipWindow = 3600): array {
        $ip = self::getClientIp();
        $ipStatus = self::statusIdentifier("reg_ip_" . $ip, $maxIp, $ipWindow);
        if (!$ipStatus['allowed']) {
            return $ipStatus;
        }

        if (!empty($email)) {
            $cleanEmail = strtolower(trim($email));
            $emailStatus = self::statusIdentifier("reg_email_" . md5($cleanEmail), 5, 86400);
            if (!$emailStatus['allowed']) {
                return $emailStatus;
            }
        }

        if (!empty($mobile)) {
            $cleanMobile = preg_replace('/\D/', '', $mobile);
            if (strlen($cleanMobile) >= 10) {
                $mobStatus = self::statusIdentifier("reg_mob_" . substr($cleanMobile, -10), 3, 86400);
                if (!$mobStatus['allowed']) {
                    return $mobStatus;
                }
            }
        }

        return $ipStatus;
    }

    /**
     * 3. OTP RATE LIMITING (Generate, Verify, Resend, Reset):
     * Limits OTP requests and verification attempts per target (email/phone/user) AND per IP.
     * Prevents SMS/email toll-fraud, carrier cost spikes, and OTP brute-forcing.
     */
    public static function checkOtp(string $action, string $target, int $maxTarget = 5, int $targetWindow = 300, int $maxIp = 15, int $ipWindow = 300): bool {
        $emergency = self::isEmergencyMode();
        if ($emergency) {
            $maxTarget = max(2, intdiv($maxTarget, 2));
            $maxIp     = max(4, intdiv($maxIp, 3));
        }

        $cleanTarget = strtolower(trim($target));
        $targetKey = 'rl_id_' . md5("otp_target_{$action}_" . md5($cleanTarget));
        $ip = self::getClientIp();
        $ipKey = 'rl_id_' . md5("otp_ip_{$action}_" . md5($ip));

        if (!self::executeCheck($targetKey, $maxTarget, $targetWindow, true)) {
            return false;
        }
        if (!self::executeCheck($ipKey, $maxIp, $ipWindow, true)) {
            return false;
        }

        $globalOtpCap = $emergency ? 30 : 120;
        return self::checkGlobal("otp_{$action}_all", $globalOtpCap, 60);
    }

    /**
     * Detailed status for OTP rate limits
     */
    public static function statusOtp(string $action, string $target, int $maxTarget = 5, int $targetWindow = 300, int $maxIp = 15, int $ipWindow = 300): array {
        $cleanTarget = strtolower(trim($target));
        $targetKey = "otp_target_{$action}_" . md5($cleanTarget);
        $targetStatus = self::statusIdentifier($targetKey, $maxTarget, $targetWindow);
        if (!$targetStatus['allowed']) {
            return $targetStatus;
        }

        $ip = self::getClientIp();
        $ipKey = "otp_ip_{$action}_" . md5($ip);
        $ipStatus = self::statusIdentifier($ipKey, $maxIp, $ipWindow);
        if (!$ipStatus['allowed']) {
            return $ipStatus;
        }

        return $targetStatus;
    }

    /**
     * Clear OTP rate limit for target
     */
    public static function clearOtp(string $action, string $target): void {
        $cleanTarget = strtolower(trim($target));
        self::clearIdentifier("otp_target_{$action}_" . md5($cleanTarget));
    }

    /**
     * 4. PASSWORD RESET RATE LIMITING:
     * Limits password reset requests (forgot-password, token verification, password updates)
     * per user/email AND per client IP. Prevents enumeration, email bombing, and token brute force.
     */
    public static function checkPasswordReset(string $identifier, int $maxAttempts = 5, int $window = 300): bool {
        $emergency = self::isEmergencyMode();
        if ($emergency) {
            $maxAttempts = max(2, intdiv($maxAttempts, 2));
        }

        $cleanId = strtolower(trim($identifier));
        $userKey = 'rl_id_' . md5("pwd_reset_id_" . md5($cleanId));
        $ip = self::getClientIp();
        $ipKey = 'rl_id_' . md5("pwd_reset_ip_" . md5($ip));

        if (!self::executeCheck($userKey, $maxAttempts, $window, true)) {
            return false;
        }
        $ipCap = $emergency ? max(4, $maxAttempts * 2) : max($maxAttempts * 3, 15);
        if (!self::executeCheck($ipKey, $ipCap, $window, true)) {
            return false;
        }

        $globalResetCap = $emergency ? 25 : 80;
        return self::checkGlobal('pwreset_all', $globalResetCap, 60);
    }

    /**
     * Detailed status for Password Reset rate limits
     */
    public static function statusPasswordReset(string $identifier, int $maxAttempts = 5, int $window = 300): array {
        $cleanId = strtolower(trim($identifier));
        $userKey = "pwd_reset_id_" . md5($cleanId);
        $userStatus = self::statusIdentifier($userKey, $maxAttempts, $window);
        if (!$userStatus['allowed']) {
            return $userStatus;
        }

        $ip = self::getClientIp();
        $ipKey = "pwd_reset_ip_" . md5($ip);
        $ipStatus = self::statusIdentifier($ipKey, max($maxAttempts * 3, 15), $window);
        if (!$ipStatus['allowed']) {
            return $ipStatus;
        }

        return $userStatus;
    }

    /**
     * 5. PAID / CHECKOUT / BILLING ENDPOINTS RATE LIMITING:
     * Enforces tight restrictions on payment initiation, checkout confirms, and subscription changes.
     * Prevents order flooding, inventory locking, coupon brute-forcing, and card testing attacks.
     */
    public static function checkPaid(string $action, ?int $userId = null, int $maxRequests = 10, int $windowSeconds = 60): bool {
        return self::checkUserOrIp("paid_{$action}", $userId, $maxRequests, $windowSeconds);
    }

    /**
     * Detailed status for Paid endpoints
     */
    public static function statusPaid(string $action, ?int $userId = null, int $maxRequests = 10, int $windowSeconds = 60): array {
        return self::statusUserOrIp("paid_{$action}", $userId, $maxRequests, $windowSeconds);
    }

    /**
     * 6. AI ENDPOINTS RATE LIMITING:
     * Enforces consumption quotas on AI models (Gemini API, OpenAI, heuristics):
     * - Logged-in user: Limited per user ID (e.g. 10 requests / minute)
     * - Guest / Anonymous: Limited per IP (e.g. 10 requests / minute)
     * - Global IP ceiling prevents automated API token depletion.
     */
    public static function checkAi(string $feature, ?int $userId = null, int $maxRequests = 10, int $windowSeconds = 60): bool {
        return self::checkUserOrIp("ai_{$feature}", $userId, $maxRequests, $windowSeconds);
    }

    /**
     * Detailed status for AI endpoints
     */
    public static function statusAi(string $feature, ?int $userId = null, int $maxRequests = 10, int $windowSeconds = 60): array {
        return self::statusUserOrIp("ai_{$feature}", $userId, $maxRequests, $windowSeconds);
    }

    /**
     * Terminate the request with an HTTP 429 Too Many Requests response
     * sending full RateLimit headers (Retry-After, X-RateLimit-*) and content-negotiated payload.
     */
    public static function respond429(array $status = [], ?string $customMessage = null): void {
        $retryAfter = max(1, (int)($status['retry_in'] ?? 60));
        $limit = max(1, (int)($status['limit'] ?? 10));
        $reset = (int)($status['reset'] ?? (time() + $retryAfter));

        if (!headers_sent()) {
            http_response_code(429);
            header("Retry-After: {$retryAfter}");
            header("X-RateLimit-Limit: {$limit}");
            header("X-RateLimit-Remaining: 0");
            header("X-RateLimit-Reset: {$reset}");
        }

        $message = $customMessage ?: "Too many requests. Rate limit exceeded. Please wait {$retryAfter} seconds before trying again.";

        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $isJson = (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))
               || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
               || str_starts_with($uri, '/api/')
               || str_contains($uri, '/api/v1/');

        if ($isJson) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'success'     => false,
                'code'        => 429,
                'error'       => $message,
                'error_code'  => 'RATE_LIMIT_EXCEEDED',
                'retry_after' => $retryAfter,
            ], JSON_UNESCAPED_SLASHES);
            exit;
        }

        // View rendering if Controller view exists
        $viewFile = dirname(__DIR__, 2) . '/app/Views/errors/429.php';
        if (file_exists($viewFile)) {
            $pageTitle = '429 - Too Many Requests';
            $errorMessage = $message;
            $retrySeconds = $retryAfter;
            require $viewFile;
            exit;
        }

        $brandTitle = htmlspecialchars(function_exists('siteBrandName') ? siteBrandName() : 'Job Portal', ENT_QUOTES, 'UTF-8');
        $nonceAttr = class_exists(\App\Core\SecurityHeaders::class) ? \App\Core\SecurityHeaders::nonceAttr() : '';
        echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width, initial-scale=1.0'><title>429 - Too Many Requests | {$brandTitle}</title><style{$nonceAttr}>body{margin:0;font-family:system-ui,-apple-system,sans-serif;background:#0f172a;color:#f8fafc;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:1rem;box-sizing:border-box}.box{background:#1e293b;border:1px solid #334155;border-radius:1rem;padding:2.5rem;max-width:480px;text-align:center;box-shadow:0 25px 50px -12px rgba(0,0,0,0.5)}h1{color:#f87171;font-size:2rem;margin:0 0 1rem}p{color:#94a3b8;line-height:1.6;margin-bottom:1.5rem}.badge{display:inline-block;padding:0.25rem 0.75rem;background:#334155;color:#38bdf8;border-radius:9999px;font-size:0.875rem;font-weight:600;margin-bottom:1.5rem}.btn{display:inline-block;padding:0.75rem 1.5rem;background:#3b82f6;color:#fff;text-decoration:none;border-radius:0.5rem;font-weight:600;transition:background 0.2s}.btn:hover{background:#2563eb}</style></head><body><div class='box'><div class='badge'>HTTP 429</div><h1>Too Many Requests</h1><p>" . htmlspecialchars($message) . "</p><p>Please wait <strong>" . (int)$retryAfter . " seconds</strong> before trying again.</p><a href='/' class='btn'>Return to Home</a></div></body></html>";
        exit;
    }

    /**
     * Clean up expired rate limiting files and enforce bounded folder capacity ($maxFiles).
     *
     * @return array{scanned: int, deleted_expired: int, deleted_overflow: int, remaining: int}
     */
    public static function cleanup(int $limit = 400, int $maxFiles = self::DEFAULT_MAX_FILES, int $maxAgeSeconds = 86400): array {
        if (self::$storageDir === '') {
            self::$storageDir = dirname(__DIR__, 2) . '/writable/rate_limits';
        }
        if (!is_dir(self::$storageDir)) {
            return ['scanned' => 0, 'deleted_expired' => 0, 'deleted_overflow' => 0, 'remaining' => 0];
        }
        $files = glob(self::$storageDir . '/*.json');
        if (!$files) {
            return ['scanned' => 0, 'deleted_expired' => 0, 'deleted_overflow' => 0, 'remaining' => 0];
        }
        $now = time();
        $scanned = 0;
        $deletedExpired = 0;
        $deletedOverflow = 0;
        $survivors = [];

        set_error_handler(static fn (): bool => true);
        try {
            foreach ($files as $file) {
                if ($scanned >= $limit && count($files) <= $maxFiles) {
                    $survivors[] = $file;
                    continue;
                }
                $scanned++;
                $raw = function_exists('nhReadFile') ? (nhReadFile($file) ?? false) : (is_readable($file) ? file_get_contents($file) : false);
                $mtime = is_file($file) ? (filemtime($file) ?: 0) : 0;
                $shouldDelete = false;
                if ($raw) {
                    $data = json_decode($raw, true);
                    if (is_array($data) && isset($data['expire']) && $now > (int)$data['expire']) {
                        $shouldDelete = true;
                    }
                }
                if (!$shouldDelete && $mtime > 0 && ($now - $mtime) > $maxAgeSeconds) {
                    $shouldDelete = true;
                }
                if ($shouldDelete) {
                    if (function_exists('nhSafeUnlink') ? nhSafeUnlink($file) : (is_file($file) && unlink($file))) {
                        $deletedExpired++;
                    }
                } else {
                    $survivors[] = $file;
                }
            }

            if ($maxFiles > 0 && count($survivors) > $maxFiles) {
                usort($survivors, static fn (string $a, string $b): int => (is_file($a) ? (filemtime($a) ?: 0) : 0) <=> (is_file($b) ? (filemtime($b) ?: 0) : 0));
                $excess = count($survivors) - $maxFiles;
                for ($i = 0; $i < $excess; $i++) {
                    $victim = $survivors[$i];
                    if (function_exists('nhSafeUnlink') ? nhSafeUnlink($victim) : (is_file($victim) && unlink($victim))) {
                        $deletedOverflow++;
                    }
                }
                $remaining = count($survivors) - $deletedOverflow;
            } else {
                $remaining = count($survivors);
            }
        } finally {
            restore_error_handler();
        }

        return [
            'scanned'          => $scanned,
            'deleted_expired'  => $deletedExpired,
            'deleted_overflow' => $deletedOverflow,
            'remaining'        => max(0, $remaining),
        ];
    }
}
