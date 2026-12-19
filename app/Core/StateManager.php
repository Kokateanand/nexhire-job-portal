<?php
namespace App\Core;

/**
 * NexHire - Application State Manager
 * Centralizes backend session state, drafts, user preferences, and client-side hydration.
 */
class StateManager {

    /**
     * Cache of in-memory request state
     */
    private static array $requestState = [];

    /**
     * Retrieve a value from session or request state using dot notation
     */
    public static function get(string $key, mixed $default = null): mixed {
        if (isset(self::$requestState[$key])) {
            return self::$requestState[$key];
        }

        if (session_status() !== PHP_SESSION_ACTIVE && class_exists('Session') && \Session::hasIncomingSessionCookie() && !\Session::isWebhookOrStatelessApi()) {
            \Session::start();
        }

        $sessionData = $_SESSION['_app_state'] ?? [];
        return self::arrayGet($sessionData, $key, $default);
    }

    /**
     * Store a value in state using dot notation
     */
    public static function set(string $key, mixed $value, bool $persistToSession = true): void {
        self::$requestState[$key] = $value;

        if ($persistToSession) {
            if (session_status() !== PHP_SESSION_ACTIVE && class_exists('Session')) {
                if (!\Session::shouldStartSessionForRequest()) {
                    return;
                }
                \Session::start();
            }

            if (!isset($_SESSION['_app_state']) || !is_array($_SESSION['_app_state'])) {
                $_SESSION['_app_state'] = [];
            }

            self::arraySet($_SESSION['_app_state'], $key, $value);
        }
    }

    /**
     * Check if a state key exists
     */
    public static function has(string $key): bool {
        if (isset(self::$requestState[$key])) {
            return true;
        }

        if (session_status() !== PHP_SESSION_ACTIVE && class_exists('Session') && \Session::hasIncomingSessionCookie() && !\Session::isWebhookOrStatelessApi()) {
            \Session::start();
        }

        $sessionData = $_SESSION['_app_state'] ?? [];
        return self::arrayHas($sessionData, $key);
    }

    /**
     * Remove a state key
     */
    public static function remove(string $key): void {
        unset(self::$requestState[$key]);

        if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['_app_state'])) {
            self::arrayRemove($_SESSION['_app_state'], $key);
        }
    }

    /**
     * Save a multi-step form or editor draft
     */
    public static function saveDraft(string $formKey, array $data, int $ttlSeconds = 86400): void {
        if (session_status() !== PHP_SESSION_ACTIVE && class_exists('Session')) {
            if (!\Session::shouldStartSessionForRequest()) {
                return;
            }
            \Session::start();
        }

        if (!isset($_SESSION['_drafts'])) {
            $_SESSION['_drafts'] = [];
        }

        $_SESSION['_drafts'][$formKey] = [
            'data'       => $data,
            'updated_at' => time(),
            'expires_at' => time() + $ttlSeconds
        ];
    }

    /**
     * Retrieve an active draft by form key
     */
    public static function getDraft(string $formKey, array $default = []): array {
        if (session_status() !== PHP_SESSION_ACTIVE && class_exists('Session') && \Session::hasIncomingSessionCookie() && !\Session::isWebhookOrStatelessApi()) {
            \Session::start();
        }

        if (!isset($_SESSION['_drafts'][$formKey])) {
            return $default;
        }

        $draft = $_SESSION['_drafts'][$formKey];
        if (isset($draft['expires_at']) && time() > $draft['expires_at']) {
            unset($_SESSION['_drafts'][$formKey]);
            return $default;
        }

        return $draft['data'] ?? $default;
    }

    /**
     * Clear an active draft
     */
    public static function clearDraft(string $formKey): void {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        if (isset($_SESSION['_drafts'][$formKey])) {
            unset($_SESSION['_drafts'][$formKey]);
        }
    }

    /**
     * Store or update user preference
     */
    public static function setPreference(string $key, mixed $value): void {
        self::set('preferences.' . $key, $value, true);
    }

    /**
     * Get user preference with fallback
     */
    public static function getPreference(string $key, mixed $default = null): mixed {
        return self::get('preferences.' . $key, $default);
    }

    /**
     * Generate safe client-side hydration payload for front-end store
     */
    public static function getInitialState(): array {
        if (session_status() !== PHP_SESSION_ACTIVE && class_exists('Session') && \Session::shouldStartSessionForRequest()) {
            \Session::start();
        }

        $userId = class_exists('Session') ? \Session::userId() : null;
        $userRole = class_exists('Session') ? \Session::userRole() : null;
        $userName = class_exists('Session') ? \Session::get('user_name', '') : '';
        $userEmail = class_exists('Session') ? \Session::get('user_email', '') : '';
        $isLoggedIn = class_exists('Session') && \Session::isLoggedIn();

        $unreadCount = 0;
        if ($userId && function_exists('getDB')) {
            try {
                $db = getDB();
                $stmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
                $stmt->execute([$userId]);
                $unreadCount = (int)$stmt->fetchColumn();
            } catch (\Throwable $e) {
                error_log("[StateManager::capture]: Failed to fetch unread notification count: " . $e->getMessage());
            }
        }

        $flashes = [];
        if (class_exists('Session')) {
            $flashes = \Session::peekFlash();
        }

        return [
            'theme'         => self::getPreference('theme', $_SESSION['theme'] ?? 'light'),
            'user'          => [
                'id'         => $userId,
                'role'       => $userRole,
                'name'       => $userName,
                'email'      => $userEmail,
                'isLoggedIn' => $isLoggedIn,
            ],
            'csrf'          => [
                'name'  => defined('CSRF_TOKEN_NAME') ? CSRF_TOKEN_NAME : '_csrf_token',
                'token' => function_exists('csrf_token') ? csrf_token() : '',
            ],
            'baseUrl'       => defined('BASE_URL') ? BASE_URL : '',
            'notifications' => [
                'unreadCount'  => $unreadCount,
                'soundEnabled' => (bool)self::getPreference('notif_sound', true),
            ],
            'preferences'   => self::get('preferences', []),
            'siteName'      => function_exists('getSetting') ? (trim((string)getSetting('site_name', APP_NAME)) ?: APP_NAME) : APP_NAME,
            'minJobSalary'  => max(0, (int)(function_exists('getSetting') ? getSetting('min_job_salary', '10000') : 10000)),
            'currency'      => [
                'code'   => function_exists('currencyCode') ? currencyCode() : 'INR',
                'symbol' => function_exists('currencySymbol') ? currencySymbol() : '₹',
                'locale' => function_exists('currencyLocale') ? currencyLocale() : 'en-IN',
            ],
            'flashes'       => $flashes,
        ];
    }

    /**
     * Render an HTML inline script tag with initial dehydrated state
     */
    public static function renderHydrationScript(): string {
        $stateJson = json_encode(self::getInitialState(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);
        $curSym = json_encode(function_exists('currencySymbol') ? currencySymbol() : '₹');
        $curLoc = json_encode(function_exists('currencyLocale') ? currencyLocale() : 'en-IN');
        $minSal = max(0, (int)(function_exists('getSetting') ? getSetting('min_job_salary', '10000') : 10000));
        $siteName = json_encode(function_exists('getSetting') ? (trim((string)getSetting('site_name', APP_NAME)) ?: APP_NAME) : APP_NAME);
        $nonce = function_exists('cspNonce') ? cspNonce() : '';
        return "<script nonce=\"{$nonce}\">window.__APP_INITIAL_STATE__ = {$stateJson}; window.APP_CURRENCY_SYMBOL = {$curSym}; window.APP_CURRENCY_LOCALE = {$curLoc}; window.APP_MIN_JOB_SALARY = {$minSal}; window.APP_SITE_NAME = {$siteName};</script>";
    }

    // --- Helper array traversal methods ---

    private static function arrayGet(array $array, string $key, mixed $default = null): mixed {
        if (isset($array[$key])) {
            return $array[$key];
        }

        foreach (explode('.', $key) as $segment) {
            if (!is_array($array) || !array_key_exists($segment, $array)) {
                return $default;
            }
            $array = $array[$segment];
        }

        return $array;
    }

    private static function arraySet(array &$array, string $key, mixed $value): void {
        $keys = explode('.', $key);
        while (count($keys) > 1) {
            $k = array_shift($keys);
            if (!isset($array[$k]) || !is_array($array[$k])) {
                $array[$k] = [];
            }
            $array = &$array[$k];
        }
        $array[array_shift($keys)] = $value;
    }

    private static function arrayHas(array $array, string $key): bool {
        $keys = explode('.', $key);
        foreach ($keys as $segment) {
            if (!is_array($array) || !array_key_exists($segment, $array)) {
                return false;
            }
            $array = $array[$segment];
        }
        return true;
    }

    private static function arrayRemove(array &$array, string $key): void {
        $keys = explode('.', $key);
        while (count($keys) > 1) {
            $k = array_shift($keys);
            if (!isset($array[$k]) || !is_array($array[$k])) {
                return;
            }
            $array = &$array[$k];
        }
        unset($array[array_shift($keys)]);
    }
}

// Global class alias
if (!class_exists('StateManager', false)) {
    class_alias(StateManager::class, 'StateManager');
}
