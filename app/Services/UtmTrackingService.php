<?php
/**
 * NexHire - Marketing Attribution & UTM Tracking Service
 * Tracks first-touch and last-touch campaign parameters across sessions,
 * enriches outbound share links, and logs conversion attribution.
 */

if (!class_exists('Session') && file_exists(dirname(__DIR__) . '/Core/Session.php')) {
    require_once dirname(__DIR__) . '/Core/Session.php';
}

class UtmTrackingService {
    private static bool $initialized = false;

    /**
     * Recognized campaign parameters
     */
    public const PARAM_SOURCE   = 'utm_source';
    public const PARAM_MEDIUM   = 'utm_medium';
    public const PARAM_CAMPAIGN = 'utm_campaign';
    public const PARAM_TERM     = 'utm_term';
    public const PARAM_CONTENT  = 'utm_content';

    public const CLICK_GCLID    = 'gclid';
    public const CLICK_FBCLID   = 'fbclid';
    public const CLICK_MSCLKID  = 'msclkid';
    public const CLICK_TTCLID   = 'ttclid';
    public const CLICK_REF      = 'ref';

    /**
     * Initialize UTM tracking for current request
     */
    public static function init(): void {
        if (self::$initialized) return;
        self::$initialized = true;

        $incoming = self::captureFromGlobals();
        if (!empty($incoming)) {
            // Last touch is always updated in cookie, and in session only if already active
            if (session_status() === PHP_SESSION_ACTIVE) {
                Session::set('utm_last_touch', $incoming);
            }
            self::setCookieData('nexhire_utm_last', $incoming);

            // First touch is preserved across the user journey
            if (!Session::has('utm_first_touch') && empty(self::getCookieData('nexhire_utm_first'))) {
                if (session_status() === PHP_SESSION_ACTIVE) {
                    Session::set('utm_first_touch', $incoming);
                }
                self::setCookieData('nexhire_utm_first', $incoming);
            }
        }
    }

    /**
     * Capture campaign parameters from current request globals (GET or POST)
     */
    public static function captureFromGlobals(): ?array {
        $source = self::sanitize($_GET[self::PARAM_SOURCE] ?? $_POST[self::PARAM_SOURCE] ?? null);
        $medium = self::sanitize($_GET[self::PARAM_MEDIUM] ?? $_POST[self::PARAM_MEDIUM] ?? null);
        $campaign = self::sanitize($_GET[self::PARAM_CAMPAIGN] ?? $_POST[self::PARAM_CAMPAIGN] ?? null);
        $term = self::sanitize($_GET[self::PARAM_TERM] ?? $_POST[self::PARAM_TERM] ?? null);
        $content = self::sanitize($_GET[self::PARAM_CONTENT] ?? $_POST[self::PARAM_CONTENT] ?? null);

        // Click identifiers
        $clickId = self::sanitize($_GET[self::CLICK_GCLID] ?? $_POST[self::CLICK_GCLID] ?? $_GET[self::CLICK_FBCLID] ?? $_POST[self::CLICK_FBCLID] ?? $_GET[self::CLICK_MSCLKID] ?? $_GET[self::CLICK_TTCLID] ?? $_POST['click_id'] ?? null);
        $ref = self::sanitize($_GET[self::CLICK_REF] ?? $_POST[self::CLICK_REF] ?? null);

        // Auto-detect organic search / referrer if no explicit source provided
        if (empty($source) && !empty($clickId)) {
            $source = !empty($_GET[self::CLICK_GCLID] ?? $_POST[self::CLICK_GCLID] ?? null) ? 'google' : (!empty($_GET[self::CLICK_FBCLID] ?? $_POST[self::CLICK_FBCLID] ?? null) ? 'facebook' : 'cpc');
            $medium = 'cpc';
        } elseif (empty($source) && !empty($ref)) {
            $source = $ref;
            $medium = 'referral';
        }

        if (empty($source) && empty($campaign) && empty($clickId)) {
            return null;
        }

        return [
            'utm_source'   => $source ?: 'unknown',
            'utm_medium'   => $medium ?: 'unknown',
            'utm_campaign' => $campaign ?: 'direct',
            'utm_term'     => $term ?: '',
            'utm_content'  => $content ?: '',
            'click_id'     => $clickId ?: '',
            'landing_url'  => substr($_SERVER['REQUEST_URI'] ?? '/', 0, 500),
            'referrer_url' => substr($_SERVER['HTTP_REFERER'] ?? '', 0, 500),
            'ip_address'   => substr($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1', 0, 45),
            'user_agent'   => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
            'captured_at'  => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * Get active attribution data (combining session & cookie)
     */
    public static function getAttribution(): array {
        $lastTouch = Session::get('utm_last_touch') ?: self::getCookieData('nexhire_utm_last');
        $firstTouch = Session::get('utm_first_touch') ?: self::getCookieData('nexhire_utm_first') ?: $lastTouch;

        return [
            'first_touch' => $firstTouch,
            'last_touch'  => $lastTouch,
        ];
    }

    /**
     * Get the most relevant last-touch campaign data
     */
    public static function getLastTouch(): ?array {
        return Session::get('utm_last_touch') ?: self::getCookieData('nexhire_utm_last');
    }

    /**
     * Get initial discovery first-touch campaign data
     */
    public static function getFirstTouch(): ?array {
        return Session::get('utm_first_touch') ?: self::getCookieData('nexhire_utm_first') ?: self::getLastTouch();
    }

    /**
     * Build URL with appended UTM parameters safely
     */
    public static function buildUrl(string $url, array $params = []): string {
        if (empty($params)) return $url;

        $parsed = parse_url($url);
        $query = [];
        if (!empty($parsed['query'])) {
            parse_str($parsed['query'], $query);
        }

        foreach ($params as $k => $v) {
            if ($v !== null && $v !== '') {
                $query[$k] = $v;
            }
        }

        $scheme   = isset($parsed['scheme']) ? $parsed['scheme'] . '://' : '';
        $host     = $parsed['host'] ?? '';
        $port     = isset($parsed['port']) ? ':' . $parsed['port'] : '';
        $user     = $parsed['user'] ?? '';
        $pass     = isset($parsed['pass']) ? ':' . $parsed['pass'] : '';
        $pass     = ($user || $pass) ? "$pass@" : '';
        $path     = $parsed['path'] ?? '';
        $newQuery = !empty($query) ? '?' . http_build_query($query) : '';
        $fragment = isset($parsed['fragment']) ? '#' . $parsed['fragment'] : '';

        return "$scheme$user$pass$host$port$path$newQuery$fragment";
    }

    /**
     * Generate standard social sharing URL with UTM tracking tags
     */
    public static function getShareUrl(string $targetUrl, string $channel, string $campaign = 'social_share'): string {
        $cleanTarget = $targetUrl;
        // Strip any existing utm params from target to prevent duplicates
        $parsed = parse_url($targetUrl);
        if (!empty($parsed['query'])) {
            parse_str($parsed['query'], $existing);
            foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid', 'ref'] as $p) {
                unset($existing[$p]);
            }
            $cleanQuery = !empty($existing) ? '?' . http_build_query($existing) : '';
            $scheme = isset($parsed['scheme']) ? $parsed['scheme'] . '://' : '';
            $host = $parsed['host'] ?? '';
            $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';
            $path = $parsed['path'] ?? '';
            $fragment = isset($parsed['fragment']) ? '#' . $parsed['fragment'] : '';
            $cleanTarget = "$scheme$host$port$path$cleanQuery$fragment";
        }

        return self::buildUrl($cleanTarget, [
            self::PARAM_SOURCE   => $channel,
            self::PARAM_MEDIUM   => 'social_share',
            self::PARAM_CAMPAIGN => $campaign,
        ]);
    }

    /**
     * Record a conversion event associated with campaign attribution
     */
    public static function recordConversion(string $eventType, $referenceId = null, $userId = null, ?array $overrideAttribution = null): bool {
        $attribution = $overrideAttribution ?: self::getLastTouch();
        if (empty($attribution)) {
            $attribution = [
                'utm_source'   => 'direct',
                'utm_medium'   => 'none',
                'utm_campaign' => 'direct',
                'utm_term'     => '',
                'utm_content'  => '',
                'click_id'     => '',
                'landing_url'  => substr($_SERVER['REQUEST_URI'] ?? '/', 0, 500),
                'referrer_url' => substr($_SERVER['HTTP_REFERER'] ?? '', 0, 500),
            ];
        }

        try {
            self::ensureTable();
            $db = getDB();
            $stmt = $db->prepare("
                INSERT INTO utm_conversions (
                    session_id, user_id, event_type, reference_id,
                    utm_source, utm_medium, utm_campaign, utm_term, utm_content,
                    click_id, landing_url, referrer_url, ip_address, user_agent, created_at
                ) VALUES (
                    :session_id, :user_id, :event_type, :reference_id,
                    :utm_source, :utm_medium, :utm_campaign, :utm_term, :utm_content,
                    :click_id, :landing_url, :referrer_url, :ip_address, :user_agent, NOW()
                )
            ");

            $sessionId = (function_exists('session_id') && session_id()) ? session_id() : 'cli_sess_' . bin2hex(random_bytes(8));
            return $stmt->execute([
                ':session_id'   => $sessionId,
                ':user_id'      => $userId ? (int)$userId : null,
                ':event_type'   => substr($eventType, 0, 64),
                ':reference_id' => $referenceId ? substr((string)$referenceId, 0, 128) : null,
                ':utm_source'   => substr($attribution['utm_source'] ?? 'unknown', 0, 100),
                ':utm_medium'   => substr($attribution['utm_medium'] ?? 'unknown', 0, 100),
                ':utm_campaign' => substr($attribution['utm_campaign'] ?? 'direct', 0, 150),
                ':utm_term'     => substr($attribution['utm_term'] ?? '', 0, 150),
                ':utm_content'  => substr($attribution['utm_content'] ?? '', 0, 150),
                ':click_id'     => substr($attribution['click_id'] ?? '', 0, 150),
                ':landing_url'  => substr($attribution['landing_url'] ?? '', 0, 500),
                ':referrer_url' => substr($attribution['referrer_url'] ?? '', 0, 500),
                ':ip_address'   => substr($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1', 0, 45),
                ':user_agent'   => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
            ]);
        } catch (\Throwable $e) {
            error_log("[UtmTrackingService] Conversion record failed: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Ensure utm_conversions table exists
     */
    private static function ensureTable(): void {
        static $checked = false;
        if ($checked) return;
        $checked = true;

        try {
            $db = getDB();
            $db->exec("
                CREATE TABLE IF NOT EXISTS utm_conversions (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    session_id VARCHAR(128) NOT NULL,
                    user_id INT NULL,
                    event_type VARCHAR(64) NOT NULL,
                    reference_id VARCHAR(128) NULL,
                    utm_source VARCHAR(100) NULL,
                    utm_medium VARCHAR(100) NULL,
                    utm_campaign VARCHAR(150) NULL,
                    utm_term VARCHAR(150) NULL,
                    utm_content VARCHAR(150) NULL,
                    click_id VARCHAR(150) NULL,
                    landing_url VARCHAR(500) NULL,
                    referrer_url VARCHAR(500) NULL,
                    ip_address VARCHAR(45) NULL,
                    user_agent VARCHAR(255) NULL,
                    created_at DATETIME NOT NULL,
                    INDEX idx_utm_source (utm_source),
                    INDEX idx_utm_campaign (utm_campaign),
                    INDEX idx_event_type (event_type),
                    INDEX idx_user_id (user_id),
                    INDEX idx_created_at (created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            ");
        } catch (\Throwable $e) {
            error_log("[UtmTrackingService] Ensure table error: " . $e->getMessage());
        }
    }

    /**
     * Sanitize parameter value
     */
    private static function sanitize(?string $val): ?string {
        if ($val === null) return null;
        $clean = trim(strip_tags($val));
        if ($clean === '') return null;
        return substr($clean, 0, 150);
    }

    /**
     * Save cookie helper
     */
    private static function setCookieData(string $name, array $data): void {
        if (headers_sent()) return;
        $isSecure = function_exists('isHttps') ? isHttps() : ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['SERVER_PORT'] ?? 0) == 443);
        setcookie($name, json_encode($data), [
            'expires'  => time() + (86400 * 30),
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isSecure,
            'httponly' => false, // accessible to JS for form injection
            'samesite' => 'Lax'
        ]);
    }

    /**
     * Read cookie helper
     */
    private static function getCookieData(string $name): ?array {
        if (!isset($_COOKIE[$name])) return null;
        $decoded = json_decode($_COOKIE[$name], true);
        return is_array($decoded) ? $decoded : null;
    }
}
