<?php
/**
 * NexHire - Helper Functions
 * Global utility functions used throughout the application
 */

// Load Modular Domain Helpers
require_once __DIR__ . '/Helpers/SecurityHelpers.php';
require_once __DIR__ . '/Helpers/ViewHelpers.php';
require_once __DIR__ . '/Helpers/AiHelpers.php';
if (!function_exists('__') && file_exists(__DIR__ . '/Lang.php')) {
    require_once __DIR__ . '/Lang.php';
}

if (!function_exists('isProduction')) {
    /**
     * Determine whether application is running in a production environment.
     */
    function isProduction(): bool {
        $env = defined('APP_ENV') ? APP_ENV : (function_exists('env') ? (string)env('APP_ENV', 'production') : 'production');
        return in_array(strtolower($env), ['production', 'prod', 'live'], true);
    }
}

if (!function_exists('isDebug')) {
    /**
     * Determine whether application is running in debug mode.
     * Guaranteed to return false in production to prevent information disclosure.
     */
    function isDebug(): bool {
        if (isProduction()) {
            return false;
        }
        if (defined('APP_DEBUG')) {
            return (bool) APP_DEBUG;
        }
        return function_exists('env') ? (bool) env('APP_DEBUG', false) : false;
    }
}

// Universal PSR-0/PSR-4 autoloader (zero eager loading of unused models/services)
spl_autoload_register(function ($class) {
    static $classMap = [
        'JWTService'                               => '/Core/JWTService.php',
        'App\\Core\\JWTService'                    => '/Core/JWTService.php',
        'InsecureJwtSecretException'               => '/Core/JWTService.php',
        'App\\Core\\InsecureJwtSecretException'    => '/Core/JWTService.php',
        'RowLevelSecurity'                         => '/Core/RowLevelSecurity.php',
        'App\\Core\\RowLevelSecurity'              => '/Core/RowLevelSecurity.php',
        'RlsViolationException'                    => '/Core/RowLevelSecurity.php',
        'App\\Core\\RlsViolationException'         => '/Core/RowLevelSecurity.php',
        'Schema'                                   => '/Core/Schema.php',
        'App\\Core\\Schema'                        => '/Core/Schema.php',
        'BaseSchema'                               => '/Core/Schema.php',
        'App\\Core\\BaseSchema'                    => '/Core/Schema.php',
        'StringSchema'                             => '/Core/Schema.php',
        'App\\Core\\StringSchema'                  => '/Core/Schema.php',
        'IntSchema'                                => '/Core/Schema.php',
        'App\\Core\\IntSchema'                     => '/Core/Schema.php',
        'NumberSchema'                             => '/Core/Schema.php',
        'App\\Core\\NumberSchema'                  => '/Core/Schema.php',
        'FloatSchema'                              => '/Core/Schema.php',
        'App\\Core\\FloatSchema'                   => '/Core/Schema.php',
        'BooleanSchema'                            => '/Core/Schema.php',
        'App\\Core\\BooleanSchema'                 => '/Core/Schema.php',
        'EnumSchema'                               => '/Core/Schema.php',
        'App\\Core\\EnumSchema'                    => '/Core/Schema.php',
        'DateSchema'                               => '/Core/Schema.php',
        'App\\Core\\DateSchema'                    => '/Core/Schema.php',
        'ArraySchema'                              => '/Core/Schema.php',
        'App\\Core\\ArraySchema'                   => '/Core/Schema.php',
        'ObjectSchema'                             => '/Core/Schema.php',
        'App\\Core\\ObjectSchema'                  => '/Core/Schema.php',
        'PurePdfBuilder'                           => '/Services/ReportExportService.php',
        'App\\Services\\PurePdfBuilder'            => '/Services/ReportExportService.php',
        'Schemas'                                  => '/Config/Schemas.php',
        'App\\Config\\Schemas'                     => '/Config/Schemas.php',
        'Crypto'                                   => '/Core/Crypto.php',
        'App\\Core\\Crypto'                        => '/Core/Crypto.php',
        'SettingsRegistry'                         => '/Core/SettingsRegistry.php',
        'App\\\\Core\\\\SettingsRegistry'              => '/Core/SettingsRegistry.php',
    ];
    $appRoot = dirname(__DIR__);
    if (isset($classMap[$class])) {
        $mapped = $appRoot . $classMap[$class];
        if (file_exists($mapped)) {
            require_once $mapped;
            $clean = basename(str_replace('\\', '/', $class));
            foreach (['App\\Core\\', 'App\\Services\\', 'App\\Config\\'] as $nsPrefix) {
                $fqcn = $nsPrefix . $clean;
                if (!class_exists($class, false) && class_exists($fqcn, false)) {
                    class_alias($fqcn, $class);
                    break;
                } elseif (class_exists($clean, false) && !class_exists($fqcn, false)) {
                    class_alias($clean, $fqcn);
                }
            }
            if (!class_exists($class, false) && class_exists($clean, false)) {
                class_alias($clean, $class);
            }
            return;
        }
    }
    if (str_starts_with($class, 'App\\')) {
        $rel = str_replace('\\', '/', substr($class, 4));
        $file = $appRoot . '/' . $rel . '.php';
        if (file_exists($file)) {
            require_once $file;
            $clean = basename(str_replace('\\', '/', $class));
            if (!class_exists($class, false) && class_exists($clean, false)) {
                class_alias($clean, $class);
            } elseif (class_exists($class, false) && !class_exists($clean, false)) {
                class_alias($class, $clean);
            }
            return;
        }
    }
    if (str_starts_with($class, 'Tests\\')) {
        $rel = str_replace('\\', '/', $class);
        $file = dirname($appRoot) . '/' . $rel . '.php';
        if (file_exists($file)) {
            require_once $file;
            return;
        }
    }
    $cleanClass = basename(str_replace('\\', '/', $class));
    $dirs = [
        $appRoot . '/Services/',
        $appRoot . '/Models/',
        $appRoot . '/Core/',
        $appRoot . '/Controllers/',
        $appRoot . '/Contracts/',
        $appRoot . '/Services/Adapters/',
    ];
    foreach ($dirs as $dir) {
        $file = $dir . $cleanClass . '.php';
        if (file_exists($file)) {
            require_once $file;
            foreach (['App\\Services\\', 'App\\Core\\', 'App\\Config\\'] as $nsPrefix) {
                $namespaced = $nsPrefix . $cleanClass;
                if (!class_exists($class, false) && class_exists($namespaced, false)) {
                    class_alias($namespaced, $class);
                } elseif (class_exists($cleanClass, false) && !class_exists($namespaced, false)) {
                    class_alias($cleanClass, $namespaced);
                }
            }
            return;
        }
    }
    static $composerLoaded = false;
    if (!$composerLoaded) {
        $composerLoaded = true;
        $composerAutoload = dirname($appRoot) . '/vendor/autoload.php';
        if (file_exists($composerAutoload)) {
            require_once $composerAutoload;
        }
    }
});

// Polyfills for multibyte string functions in case mbstring extension is not enabled
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $string, ?string $encoding = null): int {
        return strlen($string);
    }
}

if (!function_exists('mb_substr')) {
    function mb_substr(string $string, int $start, ?int $length = null, ?string $encoding = null): string {
        return $length === null ? substr($string, $start) : substr($string, $start, $length);
    }
}

if (!function_exists('mb_strtoupper')) {
    function mb_strtoupper(string $string, ?string $encoding = null): string {
        return strtoupper($string);
    }
}

// Modular Helper Subsystems
require_once __DIR__ . '/Helpers/CoreUtilityHelpers.php';
require_once __DIR__ . '/Helpers/SettingsSecurityHelpers.php';
require_once __DIR__ . '/Helpers/PortalBrandMediaHelpers.php';
require_once __DIR__ . '/Helpers/MenuNavigationHelpers.php';
