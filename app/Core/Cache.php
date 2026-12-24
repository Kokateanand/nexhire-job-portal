<?php
/**
 * NexHire - Multi-Tier High Performance Cache System
 * 
 * Tier 1: In-Memory Static Request Cache (0ms - avoids repeated lookups in same request)
 * Tier 2: Redis Client (via pure-PHP RESP RedisClient if server available)
 * Tier 3: Local Filesystem Atomic Cache (in writable/cache/ with TTL validation & safe deserialization)
 * 
 * Features:
 * - Real-time Cache Hit/Miss Telemetry & Persistent Statistics
 * - Tagging & Prefix-Based Invalidation for Bulk Entity Eviction
 * - Safe Deserialization (allowed_classes => false against CWE-502)
 * - Atomic File Swaps & Path Traversal Defense
 * - LiteSpeed Cache (LSCache) & OPcache Compatibility
 * - Automatic Garbage Collection Lottery
 * 
 * Works seamlessly on Hostinger Premium Shared Hosting and cPanel/LiteSpeed environments.
 */

class Cache {
    private static array $memoryCache = [];
    private static string $cacheDir = '';
    private static bool $initialized = false;
    private static bool $shutdownRegistered = false;

    /**
     * Request-level telemetry metrics
     */
    private static array $requestMetrics = [
        'hits'    => 0,
        'misses'  => 0,
        'sets'    => 0,
        'forgets' => 0,
    ];

    /**
     * Initialize filesystem cache directory and security protection
     */
    private static function init(): void {
        if (self::$initialized) {
            return;
        }

        $root = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
        self::$cacheDir = $root . '/writable/cache';

        if (function_exists('nhEnsureDir')) {
            nhEnsureDir(self::$cacheDir, 0755);
        } elseif (!is_dir(self::$cacheDir)) {
            mkdir(self::$cacheDir, 0755, true);
        }

        // Security: Ensure direct web access to serialized cache files is strictly forbidden
        $htaccess = self::$cacheDir . '/.htaccess';
        if (!file_exists($htaccess)) {
            $content = "# Deny all direct web access to serialized cache objects\n"
                     . "<IfModule mod_authz_core.c>\n"
                     . "    Require all denied\n"
                     . "</IfModule>\n"
                     . "<IfModule !mod_authz_core.c>\n"
                     . "    Order Deny,Allow\n"
                     . "    Deny from all\n"
                     . "</IfModule>\n"
                     . "<Files \"*\">\n"
                     . "    <IfModule mod_authz_core.c>\n"
                     . "        Require all denied\n"
                     . "    </IfModule>\n"
                     . "    <IfModule !mod_authz_core.c>\n"
                     . "        Order Deny,Allow\n"
                     . "        Deny from all\n"
                     . "    </IfModule>\n"
                     . "</Files>\n";
            if (function_exists('nhWriteFileAtomic')) {
                nhWriteFileAtomic($htaccess, $content, 0644);
            } else {
                file_put_contents($htaccess, $content, LOCK_EX);
            }
        }

        // Sample request cache metrics (1 in 20 non-debug requests) to avoid per-request lock/disk contention
        if (!self::$shutdownRegistered && php_sapi_name() !== 'cli' && ((defined('APP_DEBUG') && APP_DEBUG) || mt_rand(1, 20) === 1)) {
            register_shutdown_function([self::class, 'flushMetrics']);
            self::$shutdownRegistered = true;
        }

        // Occasional lightweight garbage collection lottery (1 in 500 requests)
        if (mt_rand(1, 500) === 1) {
            self::gc();
        }

        self::$initialized = true;
    }

    /**
     * Sanitize cache key for filesystem and redis safety
     */
    public static function sanitizeKey(string $key): string {
        return preg_replace('/[^a-zA-Z0-9_\-\.:]/', '_', $key);
    }

    /**
     * Resolve active database scope prefix so separate databases or test DBs
     * sharing writable/cache/ or Redis never overwrite or evict each other's keys.
     */
    private static function resolveScopePrefix(): string {
        $constDb = defined('DB_NAME') ? (string) constant('DB_NAME') : '';
        if ($constDb !== '') {
            return self::sanitizeKey($constDb);
        }
        $isTesting = (defined('NEXHIRE_TEST_MODE') && NEXHIRE_TEST_MODE === true)
            || (getenv('APP_ENV') === 'testing')
            || (($_ENV['APP_ENV'] ?? '') === 'testing');
        if ($isTesting) {
            $testDb = (string) (getenv('DB_TEST_NAME') ?: ($_ENV['DB_TEST_NAME'] ?? ''));
            if ($testDb !== '') {
                return self::sanitizeKey($testDb);
            }
        }
        $envDb = (string) (getenv('DB_NAME') ?: ($_ENV['DB_NAME'] ?? getenv('DB_DATABASE') ?: ($_ENV['DB_DATABASE'] ?? '')));
        return self::sanitizeKey($envDb !== '' ? $envDb : 'default');
    }

    /**
     * Compute the DB-scoped storage key used across memory, Redis, and disk tiers.
     */
    private static function scopedKey(string $key): string {
        return self::resolveScopePrefix() . ':' . self::sanitizeKey($key);
    }

    /**
     * Get item from cache
     */
    public static function get(string $key, mixed $default = null): mixed {
        $safeKey = self::scopedKey($key);

        // Tier 1: Memory Cache (0ms)
        if (array_key_exists($safeKey, self::$memoryCache)) {
            $item = self::$memoryCache[$safeKey];
            if ($item['expires_at'] === 0 || $item['expires_at'] > time()) {
                self::$requestMetrics['hits']++;
                return $item['value'];
            }
            unset(self::$memoryCache[$safeKey]);
        }

        // Tier 2: Redis (only if explicitly enabled)
        if (defined('REDIS_ENABLED') && REDIS_ENABLED && class_exists('RedisClient') && RedisClient::connect()) {
            try {
                $raw = RedisClient::get('nhc:' . $safeKey);
                if ($raw !== null && $raw !== false) {
                    $decoded = json_decode((string)$raw, true);
                    if (is_array($decoded) && array_key_exists('v', $decoded)) {
                        $val = $decoded['v'];
                        self::$memoryCache[$safeKey] = ['value' => $val, 'expires_at' => time() + 30];
                        self::$requestMetrics['hits']++;
                        return $val;
                    }
                }
            } catch (\Throwable $e) {
                error_log("Cache: Redis get failed for key '{$safeKey}': " . $e->getMessage());
            }
        }

        // Tier 3: Filesystem Cache
        self::init();
        $filePath = self::$cacheDir . '/' . md5($safeKey) . '.cache';
        if (file_exists($filePath)) {
            $content = function_exists('nhReadFile') ? (nhReadFile($filePath) ?? false) : (is_readable($filePath) ? file_get_contents($filePath) : false);
            if ($content !== false) {
                // Security Hardening (CWE-502): Never allow object instantiation during deserialization
                $data = function_exists('nhSafeUnserialize') ? nhSafeUnserialize($content) : unserialize($content, ['allowed_classes' => false]);
                if (is_array($data) && isset($data['expires_at']) && array_key_exists('value', $data)) {
                    if ($data['expires_at'] === 0 || $data['expires_at'] > time()) {
                        self::$memoryCache[$safeKey] = ['value' => $data['value'], 'expires_at' => $data['expires_at']];
                        self::$requestMetrics['hits']++;
                        return $data['value'];
                    }
                    function_exists('nhSafeUnlink') ? nhSafeUnlink($filePath) : (is_file($filePath) && unlink($filePath));
                }
            }
        }

        self::$requestMetrics['misses']++;
        return $default;
    }

    /**
     * Check if item exists in cache and has not expired
     */
    public static function has(string $key): bool {
        return self::get($key) !== null;
    }

    /**
     * Set item in cache with TTL in seconds and optional entity tags
     */
    public static function set(string $key, mixed $value, int $ttl = 300, array $tags = []): bool {
        $safeKey = self::scopedKey($key);
        $expiresAt = $ttl > 0 ? (time() + $ttl) : 0;

        // Tier 1: Memory Cache
        self::$memoryCache[$safeKey] = [
            'value'      => $value,
            'expires_at' => $expiresAt,
            'tags'       => $tags,
        ];

        // Tier 2: Redis (only if explicitly enabled)
        $redisSaved = false;
        if (defined('REDIS_ENABLED') && REDIS_ENABLED && class_exists('RedisClient') && RedisClient::connect()) {
            try {
                $payload = json_encode(['v' => $value, 't' => $tags]);
                if ($payload !== false) {
                    $redisSaved = (bool) RedisClient::set('nhc:' . $safeKey, $payload, max(1, $ttl));
                }
            } catch (\Throwable $e) {
                error_log("Cache: Redis set failed for key '{$safeKey}': " . $e->getMessage());
            }
        }

        // Tier 3: Filesystem Cache (Atomic write via temp file + rename)
        self::init();
        $filePath = self::$cacheDir . '/' . md5($safeKey) . '.cache';
        $tempPath = $filePath . '.' . uniqid('tmp_', true);
        $payload = serialize([
            'key'        => $safeKey,
            'value'      => $value,
            'expires_at' => $expiresAt,
            'created_at' => time(),
            'tags'       => $tags,
        ]);

        if (function_exists('nhWriteFileAtomic')) {
            if (nhWriteFileAtomic($filePath, $payload, 0640)) {
                self::$requestMetrics['sets']++;
                return true;
            }
        } else {
            $written = file_put_contents($tempPath, $payload);
            if ($written !== false) {
                if (rename($tempPath, $filePath)) {
                    self::$requestMetrics['sets']++;
                    return true;
                }
            }
            if (is_file($tempPath)) {
                unlink($tempPath);
            }
        }

        self::$requestMetrics['sets']++;
        return $redisSaved;
    }

    /**
     * Get an item from cache, or execute the given Closure and store the result
     */
    public static function remember(string $key, int $ttl, callable $callback, array $tags = []): mixed {
        $value = self::get($key);
        if ($value !== null) {
            return $value;
        }

        $value = $callback();
        self::set($key, $value, $ttl, $tags);
        return $value;
    }

    /**
     * Remove an item from cache
     */
    public static function forget(string $key): bool {
        $safeKey = self::scopedKey($key);
        unset(self::$memoryCache[$safeKey]);

        if (defined('REDIS_ENABLED') && REDIS_ENABLED && class_exists('RedisClient') && RedisClient::connect()) {
            try {
                RedisClient::del('nhc:' . $safeKey);
            } catch (\Throwable $e) {
                error_log("Cache: Redis del failed for key '{$safeKey}': " . $e->getMessage());
            }
        }

        self::init();
        $filePath = self::$cacheDir . '/' . md5($safeKey) . '.cache';
        $unlinked = true;
        if (file_exists($filePath)) {
            $unlinked = function_exists('nhSafeUnlink') ? nhSafeUnlink($filePath) : unlink($filePath);
        }
        self::$requestMetrics['forgets']++;
        return $unlinked;
    }

    /**
     * Invalidate all cache items matching a key prefix (e.g. 'jobs_', 'category_')
     */
    public static function forgetByPrefix(string $prefix): int {
        self::init();
        $cleanPrefix = self::scopedKey($prefix);
        $deleted = 0;

        // 1. Memory Tier
        foreach (array_keys(self::$memoryCache) as $k) {
            if (str_starts_with($k, $cleanPrefix)) {
                unset(self::$memoryCache[$k]);
                $deleted++;
            }
        }

        // 2. Filesystem Tier
        $files = glob(self::$cacheDir . '/*.cache');
        if ($files) {
            foreach ($files as $file) {
                $content = function_exists('nhReadFile') ? (nhReadFile($file) ?? false) : (is_readable($file) ? file_get_contents($file) : false);
                if ($content !== false) {
                    $data = function_exists('nhSafeUnserialize') ? nhSafeUnserialize($content) : unserialize($content, ['allowed_classes' => false]);
                    if (is_array($data) && isset($data['key']) && str_starts_with($data['key'], $cleanPrefix)) {
                        if (function_exists('nhSafeUnlink') ? nhSafeUnlink($file) : (is_file($file) && unlink($file))) {
                            $deleted++;
                        }
                    }
                }
            }
        }

        self::$requestMetrics['forgets'] += $deleted;
        return $deleted;
    }

    /**
     * Invalidate all cache items tagged with a specific tag
     */
    public static function forgetTag(string $tag): int {
        return self::forgetTags([$tag]);
    }

    /**
     * Invalidate all cache items containing any of the specified tags
     */
    public static function forgetTags(array $tags): int {
        self::init();
        if (empty($tags)) {
            return 0;
        }

        $tagSet = array_flip($tags);
        $scopePrefix = self::resolveScopePrefix() . ':';
        $deleted = 0;

        // 1. Memory Tier
        foreach (self::$memoryCache as $k => $item) {
            if (!str_starts_with((string)$k, $scopePrefix) && str_contains((string)$k, ':')) {
                continue;
            }
            $itemTags = $item['tags'] ?? [];
            foreach ($itemTags as $t) {
                if (isset($tagSet[$t])) {
                    unset(self::$memoryCache[$k]);
                    $deleted++;
                    break;
                }
            }
        }

        // 2. Filesystem Tier
        $files = glob(self::$cacheDir . '/*.cache');
        if ($files) {
            foreach ($files as $file) {
                $content = function_exists('nhReadFile') ? (nhReadFile($file) ?? false) : (is_readable($file) ? file_get_contents($file) : false);
                if ($content !== false) {
                    $data = function_exists('nhSafeUnserialize') ? nhSafeUnserialize($content) : unserialize($content, ['allowed_classes' => false]);
                    if (is_array($data) && !empty($data['tags']) && is_array($data['tags'])) {
                        $entryKey = (string)($data['key'] ?? '');
                        if ($entryKey !== '' && !str_starts_with($entryKey, $scopePrefix) && str_contains($entryKey, ':')) {
                            continue;
                        }
                        foreach ($data['tags'] as $t) {
                            if (isset($tagSet[$t])) {
                                if (function_exists('nhSafeUnlink') ? nhSafeUnlink($file) : (is_file($file) && unlink($file))) {
                                    $deleted++;
                                }
                                break;
                            }
                        }
                    }
                }
            }
        }

        self::$requestMetrics['forgets'] += $deleted;
        return $deleted;
    }

    /**
     * Clear in-memory request cache (useful for CLI/workers/tests)
     */
    public static function clearMemory(): void {
        self::$memoryCache = [];
    }

    /**
     * Flush filesystem cache files belonging to the active database scope
     */
    public static function flush(): bool {
        $scopePrefix = self::resolveScopePrefix() . ':';
        foreach (array_keys(self::$memoryCache) as $k) {
            if (str_starts_with((string)$k, $scopePrefix) || !str_contains((string)$k, ':')) {
                unset(self::$memoryCache[$k]);
            }
        }
        self::init();
        $files = glob(self::$cacheDir . '/*.cache');
        $removed = 0;
        if ($files) {
            foreach ($files as $f) {
                $content = function_exists('nhReadFile') ? (nhReadFile($f) ?? false) : (is_readable($f) ? file_get_contents($f) : false);
                if ($content !== false) {
                    $data = function_exists('nhSafeUnserialize') ? nhSafeUnserialize($content) : unserialize($content, ['allowed_classes' => false]);
                    if (is_array($data) && isset($data['key'])) {
                        $entryKey = (string)$data['key'];
                        if (!str_starts_with($entryKey, $scopePrefix) && str_contains($entryKey, ':')) {
                            continue;
                        }
                    }
                }
                if (function_exists('nhSafeUnlink') ? nhSafeUnlink($f) : (is_file($f) && unlink($f))) {
                    $removed++;
                }
            }
        }
        self::$requestMetrics['forgets'] += $removed;
        return true;
    }

    /**
     * Run garbage collection to remove expired cache files
     */
    public static function gc(int $maxAge = 86400): int {
        self::init();
        $now = time();
        $removed = 0;
        $files = glob(self::$cacheDir . '/*.cache');
        if ($files) {
            foreach ($files as $file) {
                $content = function_exists('nhReadFile') ? (nhReadFile($file) ?? false) : (is_readable($file) ? file_get_contents($file) : false);
                if ($content !== false) {
                    $data = function_exists('nhSafeUnserialize') ? nhSafeUnserialize($content) : unserialize($content, ['allowed_classes' => false]);
                    if (is_array($data)) {
                        $expiresAt = $data['expires_at'] ?? 0;
                        $createdAt = $data['created_at'] ?? 0;
                        if (($expiresAt > 0 && $expiresAt < $now) || ($createdAt > 0 && ($now - $createdAt) > $maxAge)) {
                            if (function_exists('nhSafeUnlink') ? nhSafeUnlink($file) : (is_file($file) && unlink($file))) {
                                $removed++;
                            }
                        }
                    }
                }
            }
        }
        return $removed;
    }

    /**
     * Persist telemetry counters to disk in writable/cache/cache_stats.json
     */
    public static function flushMetrics(): void {
        $activity = self::$requestMetrics['hits'] 
                  + self::$requestMetrics['misses'] 
                  + self::$requestMetrics['sets'] 
                  + self::$requestMetrics['forgets'];
        if ($activity === 0) {
            return;
        }

        self::init();
        $statsFile = self::$cacheDir . '/cache_stats.json';
        set_error_handler(static fn (): bool => true);
        try {
            $fp = fopen($statsFile, 'c+');
            if (!$fp) {
                self::$requestMetrics = ['hits' => 0, 'misses' => 0, 'sets' => 0, 'forgets' => 0];
                return;
            }
            // Non-blocking lock prevents concurrent request contention or Windows rename failures under flood
            if (!flock($fp, LOCK_EX | LOCK_NB)) {
                fclose($fp);
                self::$requestMetrics = ['hits' => 0, 'misses' => 0, 'sets' => 0, 'forgets' => 0];
                return;
            }
            try {
                $stats = [
                    'hits'       => 0,
                    'misses'     => 0,
                    'sets'       => 0,
                    'forgets'    => 0,
                    'created_at' => time(),
                    'updated_at' => time(),
                ];
                $raw = stream_get_contents($fp);
                if ($raw) {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded)) {
                        $stats = array_merge($stats, $decoded);
                    }
                }
                $stats['hits']      += self::$requestMetrics['hits'];
                $stats['misses']    += self::$requestMetrics['misses'];
                $stats['sets']      += self::$requestMetrics['sets'];
                $stats['forgets']   += self::$requestMetrics['forgets'];
                $stats['updated_at'] = time();

                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, (string)json_encode($stats, JSON_PRETTY_PRINT));
                fflush($fp);
            } finally {
                flock($fp, LOCK_UN);
                fclose($fp);
                self::$requestMetrics = ['hits' => 0, 'misses' => 0, 'sets' => 0, 'forgets' => 0];
            }
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Get real-time and aggregate cache statistics & hit ratio
     */
    public static function stats(): array {
        self::init();

        $statsFile = self::$cacheDir . '/cache_stats.json';
        $persistent = [
            'hits'       => 0,
            'misses'     => 0,
            'sets'       => 0,
            'forgets'    => 0,
            'created_at' => time(),
            'updated_at' => time(),
        ];

        if (file_exists($statsFile)) {
            $raw = function_exists('nhReadFile') ? (nhReadFile($statsFile) ?? false) : (is_readable($statsFile) ? file_get_contents($statsFile) : false);
            if ($raw) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $persistent = array_merge($persistent, $decoded);
                }
            }
        }

        $totalHits = $persistent['hits'] + self::$requestMetrics['hits'];
        $totalMisses = $persistent['misses'] + self::$requestMetrics['misses'];
        $totalRequests = $totalHits + $totalMisses;
        $hitRatio = $totalRequests > 0 ? round(($totalHits / $totalRequests) * 100, 2) : 0.0;

        // Disk calculations
        $files = glob(self::$cacheDir . '/*.cache') ?: [];
        $totalBytes = 0;
        foreach ($files as $f) {
            if (is_file($f)) {
                $totalBytes += (int) filesize($f);
            }
        }

        return [
            'enabled'         => true,
            'driver'          => 'memory+filesystem',
            'cache_directory' => self::$cacheDir,
            'memory_items'    => count(self::$memoryCache),
            'file_count'      => count($files),
            'total_size_bytes'=> $totalBytes,
            'total_size_kb'   => round($totalBytes / 1024, 2),
            'lifetime_hits'   => $totalHits,
            'lifetime_misses' => $totalMisses,
            'lifetime_sets'   => $persistent['sets'] + self::$requestMetrics['sets'],
            'lifetime_forgets'=> $persistent['forgets'] + self::$requestMetrics['forgets'],
            'hit_ratio'       => $hitRatio,
            'request_hits'    => self::$requestMetrics['hits'],
            'request_misses'  => self::$requestMetrics['misses'],
            'opcache'         => self::opcacheStatus(),
        ];
    }

    /**
     * Reset telemetry statistics counters
     */
    public static function resetStats(): bool {
        self::init();
        self::$requestMetrics = ['hits' => 0, 'misses' => 0, 'sets' => 0, 'forgets' => 0];
        $statsFile = self::$cacheDir . '/cache_stats.json';
        if (file_exists($statsFile)) {
            function_exists('nhSafeUnlink') ? nhSafeUnlink($statsFile) : unlink($statsFile);
        }
        return true;
    }

    /**
     * Evaluate Zend OPcache status and recommendations
     */
    public static function opcacheStatus(): array {
        $loaded = extension_loaded('Zend OPcache');
        $enabled = $loaded && filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOLEAN);

        $status = [
            'extension_loaded' => $loaded,
            'enabled'          => $enabled,
            'cli_enabled'      => $loaded && filter_var(ini_get('opcache.enable_cli'), FILTER_VALIDATE_BOOLEAN),
            'memory_used_mb'   => 0.0,
            'memory_free_mb'   => 0.0,
            'hit_rate'         => 0.0,
            'cached_scripts'   => 0,
            'max_cached_keys'  => (int) ini_get('opcache.max_accelerated_files'),
            'revalidate_freq'  => (int) ini_get('opcache.revalidate_freq'),
            'directives'       => [
                'opcache.enable'                  => ini_get('opcache.enable'),
                'opcache.memory_consumption'     => ini_get('opcache.memory_consumption'),
                'opcache.interned_strings_buffer' => ini_get('opcache.interned_strings_buffer'),
                'opcache.max_accelerated_files'  => ini_get('opcache.max_accelerated_files'),
                'opcache.revalidate_freq'         => ini_get('opcache.revalidate_freq'),
                'opcache.validate_timestamps'     => ini_get('opcache.validate_timestamps'),
                'opcache.save_comments'           => ini_get('opcache.save_comments'),
            ],
            'recommendations'  => [],
        ];

        if ($loaded && function_exists('opcache_get_status') && trim((string) ini_get('opcache.restrict_api')) === '') {
            $opStatus = function_exists('nhStreamCall')
                ? nhStreamCall(static fn () => opcache_get_status(false), $_)
                : opcache_get_status(false);
            if (is_array($opStatus)) {
                $status['enabled'] = !empty($opStatus['opcache_enabled']);
                if (isset($opStatus['memory_usage'])) {
                    $status['memory_used_mb'] = round(($opStatus['memory_usage']['used_memory'] ?? 0) / 1024 / 1024, 2);
                    $status['memory_free_mb'] = round(($opStatus['memory_usage']['free_memory'] ?? 0) / 1024 / 1024, 2);
                }
                if (isset($opStatus['opcache_statistics'])) {
                    $status['hit_rate'] = round($opStatus['opcache_statistics']['opcache_hit_rate'] ?? 0, 2);
                    $status['cached_scripts'] = (int)($opStatus['opcache_statistics']['num_cached_scripts'] ?? 0);
                }
            }
        }

        if (!$loaded || !$enabled) {
            $status['recommendations'][] = 'Enable Zend OPcache in Hostinger hPanel > PHP Configuration > Extensions for 2-3x PHP execution speedups.';
        } else {
            if ((int)$status['directives']['opcache.memory_consumption'] < 64) {
                $status['recommendations'][] = 'Increase opcache.memory_consumption to at least 64MB or 128MB.';
            }
            if ((int)$status['directives']['opcache.max_accelerated_files'] < 10000) {
                $status['recommendations'][] = 'Increase opcache.max_accelerated_files to 10000.';
            }
        }

        return $status;
    }
}
