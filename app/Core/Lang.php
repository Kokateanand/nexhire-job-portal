<?php
/**
 * NexHire - Language Manager
 * Supports admin-configured default_language with safe English fallback.
 */

class Lang {
    private static string $locale = DEFAULT_LANGUAGE;
    private static array $translations = [];
    private static array $loaded = [];

    public static function init(bool $forceRefresh = false): void {
        $supported = self::supported();
        $defaultLang = defined('DEFAULT_LANGUAGE') ? (string) DEFAULT_LANGUAGE : 'en';
        $configured = function_exists('getSetting')
            ? strtolower(trim((string) getSetting('default_language', $defaultLang, $forceRefresh)))
            : strtolower($defaultLang);

        $target = isset($supported[$configured]) ? $configured : 'en';
        if (self::$locale !== $target) {
            self::$loaded = [];
        }
        self::$locale = $target;

        if (class_exists('Session', false) && session_status() === PHP_SESSION_ACTIVE) {
            Session::set('locale', $target);
        }

        self::load('common');
        self::load('auth');
    }

    /**
     * Set active UI locale if supported.
     */
    public static function setLocale(string $locale): void {
        $supported = self::supported();
        $clean = strtolower(trim($locale));
        $target = isset($supported[$clean]) ? $clean : 'en';
        if (self::$locale !== $target) {
            self::$loaded = [];
        }
        self::$locale = $target;
        if (class_exists('Session', false) && session_status() === PHP_SESSION_ACTIVE) {
            Session::set('locale', $target);
        }
        self::load('common');
        self::load('auth');
    }

    /**
     * Get current active locale code.
     */
    public static function getLocale(): string {
        return self::$locale ?: 'en';
    }

    /**
     * Load a translation group for active locale and English fallback.
     */
    public static function load(string $group, ?string $forLocale = null): void {
        $loc = $forLocale ?: self::$locale;
        $key = $loc . '.' . $group;
        if (isset(self::$loaded[$key])) {
            return;
        }

        $file = APP_PATH . '/Config/lang/' . $loc . '/' . $group . '.php';
        if (file_exists($file)) {
            $translations = require $file;
            if (is_array($translations)) {
                self::$translations[$loc][$group] = $translations;
            }
        }
        self::$loaded[$key] = true;

        if ($loc !== 'en' && !isset(self::$loaded['en.' . $group])) {
            self::load($group, 'en');
        }
    }

    /**
     * Get a translation string (falls back cleanly to English, then key name).
     */
    public static function get(string $key, array $replace = []): string {
        $parts = explode('.', $key, 2);
        $group = $parts[0];
        $item = $parts[1] ?? '';

        $loc = self::$locale ?: 'en';
        if (!isset(self::$loaded[$loc . '.' . $group])) {
            self::load($group, $loc);
        }

        $text = self::$translations[$loc][$group][$item]
            ?? self::$translations['en'][$group][$item]
            ?? $key;

        foreach ($replace as $placeholder => $value) {
            $text = str_replace(':' . $placeholder, (string)$value, $text);
        }

        if (!array_key_exists('site_name', $replace) && (str_contains($text, ':site_name') || str_contains($text, '{site_name}'))) {
            $brand = function_exists('siteBrandName') ? siteBrandName() : (defined('APP_NAME') ? APP_NAME : 'Job Portal');
            $text = str_replace([':site_name', '{site_name}'], $brand, $text);
        }

        return $text;
    }

    /**
     * Supported portal interface languages.
     *
     * @return array<string, string>
     */
    public static function supported(): array {
        if (class_exists(\App\Core\SettingsRegistry::class)) {
            return \App\Core\SettingsRegistry::SUPPORTED_LANGUAGES;
        }
        return [
            'en' => 'English',
            'hi' => 'हिन्दी (Hindi)',
            'es' => 'Español (Spanish)',
        ];
    }

    public static function isRtl(): bool {
        return false;
    }
}

if (!function_exists('__')) {
    function __(string $key, array $replace = []): string {
        return Lang::get($key, $replace);
    }
}
