<?php
namespace App\Core {

/**
 * NexHire - Environment Configuration Loader
 * Centralizes .env loading and provides type-aware environment variable resolution.
 */
class Env {
    /**
     * Cache of loaded environment variables
     */
    private static array $variables = [];

    /**
     * Tracks whether environment variables have already been loaded
     */
    private static bool $loaded = false;

    /**
     * Root directory of the application
     */
    private static ?string $rootDir = null;

    /**
     * Load environment variables from .env files
     */
    public static function load(?string $rootDir = null, bool $force = false): void {
        if (self::$loaded && !$force) {
            return;
        }

        self::$rootDir = $rootDir ? rtrim($rootDir, '/\\') : dirname(__DIR__, 2);
        
        $envFile = self::$rootDir . '/.env';

        $isTesting = (defined('NEXHIRE_TEST_MODE') && NEXHIRE_TEST_MODE === true)
            || ((getenv('APP_ENV') ?: ($_ENV['APP_ENV'] ?? '')) === 'testing');
        if (!$isTesting && PHP_SAPI === 'cli') {
            $scriptRunning = $_SERVER['SCRIPT_FILENAME'] ?? ($_SERVER['argv'][0] ?? '');
            if (!empty($scriptRunning)) {
                $normScript = str_replace('\\', '/', $scriptRunning);
                if (str_contains($normScript, '/tests/') || str_starts_with($normScript, 'tests/') || str_starts_with(basename($normScript), 'test_') || str_contains($normScript, '/phpunit') || basename($normScript) === 'phpunit') {
                    $isTesting = true;
                }
            }
        }

        // Only fall back to .env.example in non-testing runtimes (never inject sample prod defaults into CI/tests)
        if (!file_exists($envFile) && !$isTesting) {
            $envFile = self::$rootDir . '/.env.example';
        }

        // Fast OPcacheable compiled env cache for non-testing requests
        $loadedFromCache = false;
        if (!$force && !$isTesting && is_file($envFile)) {
            $envMtime = filemtime($envFile);
            $compiledFile = self::$rootDir . '/writable/cache/env_compiled_' . substr(md5($envFile), 0, 8) . '.php';
            if ($envMtime && is_file($compiledFile) && is_readable($compiledFile)) {
                set_error_handler(static fn (): bool => true);
                try {
                    $cached = include $compiledFile;
                } finally {
                    restore_error_handler();
                }
                if (is_array($cached) && ($cached['mtime'] ?? 0) === $envMtime && is_array($cached['vars'] ?? null)) {
                    foreach ($cached['vars'] as $k => $v) {
                        $sys = getenv($k);
                        if ($sys !== false && $sys !== '') {
                            self::$variables[$k] = $sys;
                        } else {
                            self::$variables[$k] = $v;
                            $_ENV[$k] = $v;
                            $_SERVER[$k] = $v;
                            putenv("{$k}={$v}");
                        }
                    }
                    $loadedFromCache = true;
                }
            }
            if (!$loadedFromCache) {
                $parsedVars = self::parseFile($envFile);
                $appEnvCheck = self::$variables['APP_ENV'] ?? 'development';
                if (PHP_SAPI !== 'cli' && $appEnvCheck !== 'testing' && $envMtime && !empty($parsedVars)) {
                    $cacheDir = dirname($compiledFile);
                    if (!is_dir($cacheDir)) {
                        set_error_handler(static fn (): bool => true);
                        try {
                            mkdir($cacheDir, 0755, true);
                        } finally {
                            restore_error_handler();
                        }
                    }
                    if (is_dir($cacheDir) && is_writable($cacheDir)) {
                        $export = "<?php\nreturn " . var_export(['mtime' => $envMtime, 'vars' => $parsedVars], true) . ";\n";
                        set_error_handler(static fn (): bool => true);
                        try {
                            file_put_contents($compiledFile, $export, LOCK_EX);
                        } finally {
                            restore_error_handler();
                        }
                    }
                }
            }
        } else {
            if (file_exists($envFile)) {
                self::parseFile($envFile);
            }
        }

        $appEnv = self::$variables['APP_ENV'] ?? (getenv('APP_ENV') ?: 'development');
        $isTesting = $isTesting || ($appEnv === 'testing');

        if ($isTesting) {
            $testEnvFile = self::$rootDir . '/.env.testing';
            if (file_exists($testEnvFile)) {
                self::parseFile($testEnvFile, true);
            }
        }

        // Backward compatibility for legacy $GLOBALS['_env']
        $GLOBALS['_env'] = self::$variables;
        self::$loaded = true;
    }

    /**
     * Parse an environment file line-by-line and return the raw parsed key-value map.
     */
    private static function parseFile(string $filePath, bool $override = false): array {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return [];
        }
        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return [];
        }

        $parsed = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) {
                continue;
            }

            // Skip comment lines
            if (str_starts_with($line, '#') ||
                str_starts_with($line, '//') ||
                str_starts_with($line, '/*') ||
                str_starts_with($line, '*') ||
                str_starts_with($line, '<?')) {
                continue;
            }

            if (!str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            if (empty($key)) {
                continue;
            }

            // Handle quoted values
            if (strlen($value) >= 2) {
                $firstChar = $value[0];
                $lastChar = substr($value, -1);

                if (($firstChar === '"' && $lastChar === '"') || ($firstChar === "'" && $lastChar === "'")) {
                    $value = substr($value, 1, -1);
                    if ($firstChar === '"') {
                        // Unescape common escape sequences in double-quoted strings
                        $value = str_replace(['\\n', '\\r', '\\t', '\\"', '\\\\'], ["\n", "\r", "\t", '"', '\\'], $value);
                    }
                } else {
                    // Strip unquoted inline comments
                    if (str_contains($value, ' #')) {
                        $value = trim(explode(' #', $value, 2)[0]);
                    } elseif (str_contains($value, ' //')) {
                        $value = trim(explode(' //', $value, 2)[0]);
                    }
                }
            } else {
                if (str_contains($value, ' #')) {
                    $value = trim(explode(' #', $value, 2)[0]);
                }
            }

            $parsed[$key] = $value;

            // Respect pre-existing system environment variables (Docker, Apache, FastCGI, CLI)
            if (!$override && !isset(self::$variables[$key])) {
                $systemVal = getenv($key);
                if ($systemVal === false) {
                    $systemVal = $_SERVER[$key] ?? ($_ENV[$key] ?? null);
                }
                if ($systemVal !== null && $systemVal !== false && $systemVal !== '') {
                    self::$variables[$key] = $systemVal;
                    continue;
                }
            }

            if ($override || !isset(self::$variables[$key])) {
                self::$variables[$key] = $value;
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
                putenv("{$key}={$value}");
            }
        }
        return $parsed;
    }

    /**
     * Retrieve an environment variable with optional default value and type coercion
     */
    public static function get(string $key, mixed $default = null): mixed {
        if (!self::$loaded) {
            self::load();
        }

        $val = null;
        if (isset(self::$variables[$key]) && self::$variables[$key] !== '') {
            $val = self::$variables[$key];
        } else {
            $val = (isset($_ENV[$key]) && $_ENV[$key] !== '') ? $_ENV[$key] : null;
            if ($val === null) {
                $sysEnv = getenv($key);
                if ($sysEnv !== false && $sysEnv !== '') {
                    $val = $sysEnv;
                }
            }
            if ($val === null) {
                $val = (isset($_SERVER[$key]) && $_SERVER[$key] !== '') ? $_SERVER[$key] : null;
            }
            if ($val === null) {
                $val = (isset($GLOBALS['_env'][$key]) && $GLOBALS['_env'][$key] !== '') ? $GLOBALS['_env'][$key] : (self::$variables[$key] ?? null);
            }
        }

        if ($val === false || $val === null || $val === '') {
            return $default;
        }

        if (is_bool($val)) {
            return $val;
        }

        return match(strtolower((string)$val)) {
            'true', '(true)'   => true,
            'false', '(false)' => false,
            'empty', '(empty)' => '',
            'null', '(null)'   => null,
            default            => $val,
        };
    }

    /**
     * Determine if an environment key is set and non-empty
     */
    public static function has(string $key): bool {
        if (!self::$loaded) {
            self::load();
        }
        return isset(self::$variables[$key]) || isset($_ENV[$key]) || getenv($key) !== false;
    }

    /**
     * Set an environment variable in runtime
     */
    public static function set(string $key, mixed $value): void {
        self::$variables[$key] = $value;
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
        $GLOBALS['_env'][$key] = $value;
        putenv("{$key}=" . (is_bool($value) ? ($value ? 'true' : 'false') : (string)$value));
    }

    /**
     * Reset the loaded environment state (useful for tests)
     */
    public static function reset(): void {
        self::$loaded = false;
        self::$variables = [];
    }
}
}

namespace {
    // Global class alias for non-namespaced access
    if (!class_exists('Env', false)) {
        class_alias(\App\Core\Env::class, 'Env');
    }

    // Universal env() helper function in global namespace
    if (!function_exists('env')) {
        function env(string $key, mixed $default = null): mixed {
            return \App\Core\Env::get($key, $default);
        }
    }
}
