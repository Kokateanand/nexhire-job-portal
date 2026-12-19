<?php
/**
 * NexHire - Reusable Server-Verified CAPTCHA & Anti-Bot Protection Service
 *
 * Supports:
 * - Google reCAPTCHA v2 Checkbox ("I'm not a robot")
 * - Cloudflare Turnstile (Managed / Checkbox)
 *
 * Security guarantees:
 * - Fail-closed on missing/empty/malformed/expired/reused tokens, hostname mismatches,
 *   invalid secrets, or provider timeouts/unreachable errors whenever active
 *   (and strictly fail-closed on missing keys/disabled/localhost bypass in APP_ENV=production or emergency mode).
 * - Single-use token replay prevention via atomic cache + locked file store.
 * - Built-in honeypot + HMAC-signed minimum submission-time bot traps.
 * - No math-puzzle or fake CAPTCHA fallbacks. Outside production/emergency mode without
 *   fail_closed_* options, unset keys cleanly skip verification while login endpoints
 *   enforce DB lockout + rate limits and admin displays a warning banner.
 */

class CaptchaService {
    private static ?array $mockResponse = null;

    /**
     * Resolve the visitor IP address consistently across controllers.
     */
    public static function resolveClientIp(?string $ip = null): string {
        if ($ip !== null && $ip !== '') {
            return $ip;
        }
        return class_exists('RateLimiter')
            ? RateLimiter::getClientIp()
            : ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    /**
     * Storage file for consumed CAPTCHA tokens to prevent single-use replay attacks.
     */
    private static function getStorageFile(): string {
        $dir = dirname(__DIR__, 2) . '/writable/rate_limits';
        nhEnsureDir($dir, 0755);
        return $dir . '/consumed_captcha_tokens.json';
    }

    /**
     * Check if a verified CAPTCHA token hash has already been consumed.
     */
    public static function isTokenConsumed(string $tokenHash): bool {
        $usedKey = 'consumed_captcha_' . $tokenHash;
        if (class_exists('Cache') && Cache::has($usedKey)) {
            return true;
        }

        $file = self::getStorageFile();
        if (!file_exists($file)) {
            return false;
        }

        $fp = is_readable($file) ? nhStreamCall(static fn () => fopen($file, 'r'), $_) : false;
        if (!$fp) {
            return false;
        }

        $consumed = false;
        if (flock($fp, LOCK_SH)) {
            $raw = stream_get_contents($fp);
            $data = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($data) && isset($data[$tokenHash]) && (int)$data[$tokenHash] > time()) {
                $consumed = true;
            }
            flock($fp, LOCK_UN);
        }
        fclose($fp);

        return $consumed;
    }

    /**
     * Mark a CAPTCHA token hash as consumed so it cannot be replayed.
     */
    public static function markTokenConsumed(string $tokenHash, int $ttl = 600): void {
        $usedKey = 'consumed_captcha_' . $tokenHash;
        if (class_exists('Cache')) {
            Cache::set($usedKey, 1, $ttl);
        }

        $file = self::getStorageFile();
        $openErr = null;
        $fp = nhStreamCall(static fn () => fopen($file, 'c+'), $openErr);
        if (!$fp) {
            if ($openErr !== null) {
                error_log("[CaptchaService] Unable to open consumed token store: {$openErr}");
            }
            return;
        }

        if (flock($fp, LOCK_EX)) {
            $raw = stream_get_contents($fp);
            $data = (is_string($raw) && $raw !== '') ? json_decode($raw, true) : [];
            if (!is_array($data)) {
                $data = [];
            }

            $now = time();
            foreach ($data as $hash => $expiry) {
                if ((int)$expiry <= $now) {
                    unset($data[$hash]);
                }
            }

            $data[$tokenHash] = $now + $ttl;

            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($data));
            fflush($fp);
            flock($fp, LOCK_UN);
        }
        fclose($fp);
    }

    /**
     * Clear consumed CAPTCHA tokens (primarily for test isolation).
     */
    public static function clearConsumedTokens(): void {
        $file = self::getStorageFile();
        nhSafeUnlink($file);
    }

    /**
     * Filter out template placeholder strings (e.g. your_turnstile_public_site_key) from .env.example.
     */
    public static function sanitizeConfiguredKey(string $val): string {
        $trimmed = trim($val);
        if ($trimmed === '') {
            return '';
        }
        $lower = strtolower($trimmed);
        if (str_starts_with($lower, 'your_') || str_starts_with($lower, 'change_this') || str_contains($lower, '_placeholder')) {
            return '';
        }
        return $trimmed;
    }

    /**
     * Whether CAPTCHA protection is enabled by admin settings (or .env when DB unset).
     */
    public static function isEnabled(): bool {
        if (class_exists('RateLimiter') && RateLimiter::isEmergencyMode()) {
            return true;
        }
        $dbOrEnv = strtolower(trim((string) getSetting('recaptcha_enabled', '1')));
        return in_array($dbOrEnv, ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * Active provider slug: 'recaptcha' or 'turnstile'.
     */
    public static function getProvider(): string {
        $provider = strtolower(trim((string) getSetting('captcha_provider', '')));
        if ($provider === '' && function_exists('env')) {
            $provider = strtolower(trim((string) env('CAPTCHA_PROVIDER', 'recaptcha')));
        }
        if (in_array($provider, ['recaptcha', 'turnstile'], true)) {
            return $provider;
        }
        return 'recaptcha';
    }

    /**
     * Whether BOTH public site key and server secret key exist for the active provider.
     */
    public static function isConfigured(): bool {
        return self::getSiteKey() !== '' && self::getSecretKey() !== '';
    }

    /**
     * True only when CAPTCHA is enabled, configured, and not under explicit localhost testing bypass.
     */
    public static function isActive(): bool {
        return self::isEnabled() && self::isConfigured() && !self::isLocalhostBypassActive();
    }

    /**
     * Whether explicit localhost-only CAPTCHA bypass setting is turned ON in Admin or .env.
     */
    public static function isLocalhostBypassSettingOn(): bool {
        if ((string) getSetting('captcha_localhost_bypass', '0') === '1') {
            return true;
        }
        $envBypass = strtolower(trim((string) (function_exists('env') ? env('CAPTCHA_LOCALHOST_BYPASS', '') : (getenv('CAPTCHA_LOCALHOST_BYPASS') ?: ''))));
        return in_array($envBypass, ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * Determine whether application is running in a production environment.
     */
    public static function isProductionEnv(): bool {
        if (function_exists('isProduction')) {
            return isProduction();
        }
        $env = defined('APP_ENV') ? (string) APP_ENV : (getenv('APP_ENV') ?: 'production');
        return in_array(strtolower(trim($env)), ['production', 'prod', 'live'], true);
    }

    /**
     * Return structured admin configuration warning whenever CAPTCHA is disabled,
     * unconfigured, or relying on localhost bypass settings.
     *
     * @return ?array{severity: string, is_production_blocked: bool, is_localhost_bypass: bool, title: string, message: string}
     */
    public static function getAdminWarning(): ?array {
        $isProd = self::isProductionEnv();
        $enabled = self::isEnabled();
        $configured = self::isConfigured();
        $bypassSettingOn = self::isLocalhostBypassSettingOn();
        $bypassActive = self::isLocalhostBypassActive();
        $providerLabel = self::getProvider() === 'turnstile' ? 'Cloudflare Turnstile' : 'Google reCAPTCHA v2';

        if ($isProd) {
            if (!$configured) {
                $stateNote = $enabled
                    ? "CAPTCHA is enabled ({$providerLabel}) without configured site/secret keys."
                    : "CAPTCHA is disabled and {$providerLabel} site/secret keys are missing.";
                return [
                    'severity' => 'critical',
                    'is_production_blocked' => true,
                    'is_localhost_bypass' => $bypassSettingOn,
                    'title' => $enabled
                        ? 'Critical Configuration Warning: CAPTCHA Keys Missing in Production'
                        : 'Critical Security Warning: CAPTCHA Disabled & Keys Missing in Production',
                    'message' => "{$stateNote} In APP_ENV=production, Login, Admin Login, Registration, Forgot Password, and public forms FAIL CLOSED until valid keys are configured in .env or Admin Security and CAPTCHA is enabled.",
                ];
            }

            if (!$enabled) {
                return [
                    'severity' => 'critical',
                    'is_production_blocked' => true,
                    'is_localhost_bypass' => $bypassSettingOn,
                    'title' => 'Critical Security Warning: CAPTCHA Disabled in Production',
                    'message' => "CAPTCHA challenge ({$providerLabel}) is currently turned off while APP_ENV=production. Protected login, registration, admin login, and public forms FAIL CLOSED until CAPTCHA is re-enabled in Security Settings or RECAPTCHA_ENABLED=true.",
                ];
            }

            if ($bypassSettingOn) {
                return [
                    'severity' => 'warning',
                    'is_production_blocked' => false,
                    'is_localhost_bypass' => true,
                    'title' => 'Configuration Warning: CAPTCHA Localhost Bypass Toggle Enabled in Production',
                    'message' => 'CAPTCHA_LOCALHOST_BYPASS / captcha_localhost_bypass is enabled. Production ignores this bypass and strictly enforces verification, but you should disable this toggle in Security Settings and .env.',
                ];
            }

            return null;
        }

        if ($bypassActive) {
            return [
                'severity' => 'warning',
                'is_production_blocked' => false,
                'is_localhost_bypass' => true,
                'title' => 'Localhost Testing Mode: CAPTCHA Bypassed Locally',
                'message' => 'The "I\'m not a robot" challenge is skipped on localhost / 127.0.0.1 only because captcha_localhost_bypass is enabled. Live production (APP_ENV=production) ignores this bypass and fails closed without valid keys.',
            ];
        }

        if (!$enabled && !$configured) {
            return [
                'severity' => 'warning',
                'is_production_blocked' => false,
                'is_localhost_bypass' => $bypassSettingOn,
                'title' => 'Security Warning: CAPTCHA Disabled & Keys Not Configured',
                'message' => "CAPTCHA is disabled and {$providerLabel} keys are not set yet. In APP_ENV=production, Login, Admin Login, Registration, and Forgot Password fail closed until CAPTCHA is enabled with valid keys.",
            ];
        }

        if (!$enabled) {
            return [
                'severity' => 'warning',
                'is_production_blocked' => false,
                'is_localhost_bypass' => $bypassSettingOn,
                'title' => 'Security Warning: CAPTCHA Challenge is Disabled',
                'message' => 'CAPTCHA protection has been turned off locally. In APP_ENV=production, disabling CAPTCHA causes protected endpoints to fail closed; re-enable it in Security Settings.',
            ];
        }

        if (!$configured) {
            return [
                'severity' => 'warning',
                'is_production_blocked' => false,
                'is_localhost_bypass' => $bypassSettingOn,
                'title' => 'Security Warning: Anti-Bot CAPTCHA Keys Not Configured',
                'message' => "{$providerLabel} keys are not set yet. In APP_ENV=production, Login, Admin Login, Registration, Forgot Password, and public forms fail closed until valid keys are configured.",
            ];
        }

        if ($bypassSettingOn) {
            return [
                'severity' => 'warning',
                'is_production_blocked' => false,
                'is_localhost_bypass' => true,
                'title' => 'Configuration Notice: CAPTCHA Localhost Bypass Toggle Enabled',
                'message' => 'captcha_localhost_bypass is switched ON (currently inactive on CLI/proxied hosts). Turn it off before shipping configuration changes to production.',
            ];
        }

        return null;
    }

    /**
     * Verify strictly at network & SAPI level that the request originates directly from local loopback,
     * never from CLI/test harnesses, reverse proxies, or a live/production domain.
     */
    public static function isGenuineLocalhostRequest(): bool {
        if (self::isProductionEnv()) {
            return false;
        }
        if (PHP_SAPI === 'cli' || defined('TESTING') || defined('NEXHIRE_TESTING') || (defined('APP_ENV') && APP_ENV === 'testing')) {
            return false;
        }

        $proxyHeaders = ['HTTP_X_FORWARDED_FOR', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_CLIENT_IP', 'HTTP_FORWARDED'];
        foreach ($proxyHeaders as $hdr) {
            if (!empty($_SERVER[$hdr])) {
                return false;
            }
        }

        $remoteAddr = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        if (!in_array($remoteAddr, ['127.0.0.1', '::1'], true)) {
            return false;
        }

        $serverAddr = trim((string) ($_SERVER['SERVER_ADDR'] ?? ''));
        if ($serverAddr !== '' && !in_array($serverAddr, ['127.0.0.1', '::1'], true)) {
            return false;
        }

        $rawHost = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '')));
        if (preg_match('/^\[([^\]]+)\](?::\d+)?$/', $rawHost, $m)) {
            $hostOnly = $m[1];
        } elseif (substr_count($rawHost, ':') === 1) {
            $hostOnly = explode(':', $rawHost, 2)[0];
        } else {
            $hostOnly = $rawHost;
        }
        $hostOnly = rtrim($hostOnly, '.');

        return in_array($hostOnly, ['localhost', '127.0.0.1', '::1'], true);
    }

    /**
     * True ONLY when localhost bypass is explicitly enabled AND request is genuinely local loopback.
     * Live production servers ALWAYS return false regardless of DB toggle state.
     */
    public static function isLocalhostBypassActive(): bool {
        return self::isLocalhostBypassSettingOn() && self::isGenuineLocalhostRequest();
    }

    /**
     * Public widget site key for the active provider.
     */
    public static function getSiteKey(): string {
        return self::sanitizeConfiguredKey(match (self::getProvider()) {
            'turnstile' => (string) getSetting('turnstile_site_key', ''),
            default     => (string) getSetting('recaptcha_site_key', ''),
        });
    }

    /**
     * Server-only secret key for the active provider. Never expose to views or JS.
     */
    public static function getSecretKey(): string {
        return self::sanitizeConfiguredKey(match (self::getProvider()) {
            'turnstile' => (string) getSetting('turnstile_secret_key', ''),
            default     => (string) getSetting('recaptcha_secret_key', ''),
        });
    }

    /**
     * Set a mock provider HTTP JSON payload for CLI/automated tests.
     * Ignored in web SAPI requests unless NEXHIRE_TESTING is explicitly defined.
     */
    public static function setMockResponse(?array $response): void {
        if (PHP_SAPI === 'cli' || defined('NEXHIRE_TESTING')) {
            self::$mockResponse = $response;
        }
    }

    /**
     * Internal HMAC secret for signed form-timing tokens.
     */
    private static function getFormTrapSecret(): string {
        $key = (defined('APP_KEY') && APP_KEY !== '') ? (string) APP_KEY : '';
        if ($key === '') {
            $key = (string) env('APP_KEY', 'nexhire_default_form_trap_key');
        }
        return hash_hmac('sha256', 'nexhire_bot_trap_v1', $key);
    }

    /**
     * Create a signed timestamp signature bound to a specific form key.
     */
    public static function signFormTimestamp(string $formKey, string $timestamp): string {
        return hash_hmac('sha256', $formKey . '|' . $timestamp, self::getFormTrapSecret());
    }

    /**
     * Render hidden honeypot field + signed minimum submission-time tokens.
     */
    public static function renderBotTraps(string $formKey = 'default'): string {
        $safeKey = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $formKey) ?: 'default';
        $ts = (string) time();
        $sig = self::signFormTimestamp($safeKey, $ts);

        $html  = '<div style="position:absolute;left:-9999px;top:-9999px;width:1px;height:1px;overflow:hidden;opacity:0;pointer-events:none;" aria-hidden="true">';
        $html .= '<label for="website_hp_' . htmlspecialchars($safeKey, ENT_QUOTES, 'UTF-8') . '">Leave this field empty</label>';
        $html .= '<input type="text" id="website_hp_' . htmlspecialchars($safeKey, ENT_QUOTES, 'UTF-8') . '" name="website_hp" value="" tabindex="-1" autocomplete="new-password">';
        $html .= '<input type="hidden" name="_form_ts" value="' . htmlspecialchars($ts, ENT_QUOTES, 'UTF-8') . '">';
        $html .= '<input type="hidden" name="_form_sig" value="' . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . '">';
        $html .= '<input type="hidden" name="_form_key" value="' . htmlspecialchars($safeKey, ENT_QUOTES, 'UTF-8') . '">';
        $html .= '</div>';

        return $html;
    }

    /**
     * Collect POST or JSON request input consistently.
     */
    private static function collectRequestData(): array {
        $data = $_POST;
        $contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
        if (empty($data) || stripos((string) $contentType, 'application/json') !== false) {
            $raw = file_get_contents('php://input');
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $data = array_merge($decoded, $data);
                }
            }
        }
        return $data;
    }

    /**
     * Enforce honeypot + signed timestamp checks on form submissions.
     *
     * @return array{success: bool, error: ?string, reason: ?string}
     */
    public static function checkBotTraps(string $formKey = 'default', int $minSeconds = 2, ?array $input = null): array {
        $safeKey = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $formKey) ?: 'default';
        $data = $input ?? self::collectRequestData();

        // 1. Honeypot trap check
        $hpValue = trim((string) ($data['website_hp'] ?? $data['hp_field'] ?? ''));
        if ($hpValue !== '') {
            return [
                'success' => false,
                'reason'  => 'honeypot',
                'error'   => 'Automated submission blocked. Please try again normally.'
            ];
        }

        // 2. Signed timestamp presence & integrity check
        $tsRaw = trim((string) ($data['_form_ts'] ?? ''));
        $sig   = trim((string) ($data['_form_sig'] ?? ''));
        $postedKey = trim((string) ($data['_form_key'] ?? $safeKey));

        if ($tsRaw === '' || $sig === '' || !ctype_digit($tsRaw)) {
            return [
                'success' => false,
                'reason'  => 'missing_form_ts',
                'error'   => 'Security check expired or missing form token. Please reload the page and try again.'
            ];
        }

        if ($postedKey !== $safeKey) {
            return [
                'success' => false,
                'reason'  => 'form_key_mismatch',
                'error'   => 'Form verification mismatch. Please reload the page and try again.'
            ];
        }

        $expectedSig = self::signFormTimestamp($safeKey, $tsRaw);
        if (!hash_equals($expectedSig, $sig)) {
            return [
                'success' => false,
                'reason'  => 'invalid_form_sig',
                'error'   => 'Invalid form security signature. Please reload the page and try again.'
            ];
        }

        // 3. Submission timing check (reject sub-human bursts and stale forms > 4h)
        $ts = (int) $tsRaw;
        $age = time() - $ts;
        if ($age < -60) {
            return [
                'success' => false,
                'reason'  => 'invalid_form_time',
                'error'   => 'Invalid form timestamp. Please reload the page and try again.'
            ];
        }
        if ($age < $minSeconds) {
            return [
                'success' => false,
                'reason'  => 'submitted_too_fast',
                'error'   => 'Form submitted too quickly. Please pause a moment and try again.'
            ];
        }
        if ($age > 14400) {
            return [
                'success' => false,
                'reason'  => 'form_expired',
                'error'   => 'Form session expired. Please refresh the page and submit again.'
            ];
        }

        return ['success' => true, 'reason' => null, 'error' => null];
    }

    /**
     * Extract provider response token from POST or JSON payload.
     */
    public static function extractTokenFromRequest(?array $input = null): string {
        $data = $input ?? self::collectRequestData();
        $provider = self::getProvider();

        $fields = ($provider === 'turnstile')
            ? ['cf-turnstile-response', 'captcha_token', 'g-recaptcha-response']
            : ['g-recaptcha-response', 'captcha_token', 'cf-turnstile-response'];

        foreach ($fields as $field) {
            if (!empty($data[$field]) && is_string($data[$field])) {
                return trim($data[$field]);
            }
        }
        return '';
    }

    /**
     * Render official provider widget HTML + always render bot traps.
     * When keys are unset or disabled, returns bot traps only (no fake widget).
     */
    public static function renderWidget(string $instanceId = 'default'): string {
        $cleanId = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $instanceId) ?: 'default';
        $html = self::renderBotTraps($cleanId);

        if (self::isEnabled() && self::isLocalhostBypassActive()) {
            $html .= '<div class="captcha-localhost-bypass-notice" style="margin: 12px 0; padding: 10px 14px; border-radius: 10px; border: 1px dashed rgba(59,130,246,0.45); background: rgba(59,130,246,0.06); color: #1e40af; font-size: 12.5px; display: flex; align-items: center; gap: 10px;">';
            $html .= '<i class="fas fa-laptop-code" style="color:#3b82f6; flex-shrink:0;"></i>';
            $html .= '<span><strong>Localhost Testing Mode:</strong> "I\'m not a robot" CAPTCHA is bypassed locally (automatically enforced on live domains).</span>';
            $html .= '</div>';
            return $html;
        }

        if (!self::isActive()) {
            if (self::isProductionEnv() || $cleanId === 'admin_login') {
                $warn = self::getAdminWarning();
                if ($warn) {
                    $isCrit = !empty($warn['is_production_blocked']);
                    $bg = $isCrit ? '#fef2f2' : '#fffbeb';
                    $fg = $isCrit ? '#991b1b' : '#92400e';
                    $bd = $isCrit ? 'rgba(220,38,38,0.35)' : 'rgba(217,119,6,0.35)';
                    if (self::isProductionEnv() && $cleanId !== 'admin_login') {
                        $titleText = 'Security Verification Unavailable';
                        $bodyText  = 'Anti-bot security verification is required on this form but is not active on this server yet. Please try again later or contact the site administrator.';
                    } else {
                        $titleText = $warn['title'];
                        $bodyText  = $warn['message'];
                    }
                    $html .= '<div class="captcha-config-warning-notice" role="alert" style="margin: 12px 0; padding: 10px 14px; border-radius: 10px; border: 1px solid ' . $bd . '; background: ' . $bg . '; color: ' . $fg . '; font-size: 12.5px; line-height: 1.45;">';
                    $html .= '<strong>' . htmlspecialchars($titleText, ENT_QUOTES, 'UTF-8') . ':</strong> ';
                    $html .= htmlspecialchars($bodyText, ENT_QUOTES, 'UTF-8');
                    $html .= '</div>';
                }
            }
            return $html;
        }

        $provider = self::getProvider();
        $siteKey = htmlspecialchars(self::getSiteKey(), ENT_QUOTES, 'UTF-8');
        $scriptSrc = $provider === 'turnstile'
            ? 'https://challenges.cloudflare.com/turnstile/v0/api.js'
            : 'https://www.google.com/recaptcha/api.js';

        $html .= '<div class="captcha-widget-wrap" data-captcha-provider="' . htmlspecialchars($provider, ENT_QUOTES, 'UTF-8') . '" data-captcha-instance="' . htmlspecialchars($cleanId, ENT_QUOTES, 'UTF-8') . '" data-captcha-script="' . htmlspecialchars($scriptSrc, ENT_QUOTES, 'UTF-8') . '" style="margin: 12px 0; min-height: 78px; display: flex; flex-direction: column; justify-content: center;">';

        if ($provider === 'turnstile') {
            $html .= '<div class="cf-turnstile" id="captcha_widget_' . htmlspecialchars($cleanId, ENT_QUOTES, 'UTF-8') . '" data-sitekey="' . $siteKey . '" data-theme="light"></div>';
        } else {
            $html .= '<div class="g-recaptcha" id="captcha_widget_' . htmlspecialchars($cleanId, ENT_QUOTES, 'UTF-8') . '" data-sitekey="' . $siteKey . '"></div>';
        }

        $html .= '<button type="button" class="captcha-lazy-hint" data-csp-click="triggerLazyCaptcha" data-csp-arg0-type="this" style="display:flex; align-items:center; justify-content:space-between; gap:10px; width:100%; min-height:66px; padding:12px 14px; border:1px dashed #cbd5e1; border-radius:10px; background:#f8fafc; color:#475569; font-size:12.5px; text-align:left; cursor:pointer;">';
        $html .= '<span><i class="fas fa-shield-alt" aria-hidden="true" style="color:#4f46e5; margin-right:6px;"></i>Security verification loads automatically when you enter details.</span>';
        $html .= '<span style="font-weight:700; color:#4f46e5; white-space:nowrap;">Load check</span>';
        $html .= '</button>';
        $html .= '</div>';
        return $html;
    }

    /**
     * Reset static script flag (primarily useful in unit/integration tests rendering multiple pages).
     */
    public static function resetRenderState(): void {
        // Retained for backward compatibility with callers clearing per-request widget state.
    }

    /**
     * Guard CAPTCHA endpoint verification bursts by IP.
     */
    public static function checkRateLimit(?string $ip = null): bool {
        if (!class_exists('RateLimiter')) {
            return true;
        }
        $clientIp = self::resolveClientIp($ip);
        return RateLimiter::check('captcha_verify_' . $clientIp, 60, 60);
    }

    /**
     * Server-side CAPTCHA token verification.
     * Checks provider configuration, token presence, replay uniqueness, provider API response, and hostname match.
     * Fail-closed when CAPTCHA is active; in APP_ENV=production or emergency mode, missing keys,
     * disabled CAPTCHA, or localhost bypass flags never allow open access. Outside production without fail_closed_*
     * options, unset keys or disabled states return ['success' => true, 'skipped' => true].
     */
    public static function verify(?string $token, ?string $ip = null, array $options = []): array {
        $isProd = self::isProductionEnv();
        $isEmergency = class_exists('RateLimiter') && RateLimiter::isEmergencyMode();
        $forceStrict = $isProd || $isEmergency;

        if (!self::isConfigured()) {
            if ($forceStrict || !empty($options['fail_closed_unconfigured'])) {
                $reason = !self::isEnabled() ? 'disabled_and_unconfigured' : 'unconfigured';
                error_log('[CaptchaService] Fail-closed (' . $reason . '): CAPTCHA keys missing (' . self::getProvider() . ') in production/emergency mode.');
                return [
                    'success' => false,
                    'reason'  => $reason,
                    'error'   => 'Security verification is not configured on this server. Please contact the site administrator to configure CAPTCHA keys.'
                ];
            }
            return [
                'success' => true,
                'skipped' => true,
                'reason'  => !self::isEnabled() ? 'disabled' : 'unconfigured'
            ];
        }

        if (!self::isEnabled()) {
            if ($forceStrict || !empty($options['fail_closed_disabled'])) {
                error_log('[CaptchaService] Fail-closed (disabled_in_production): CAPTCHA is disabled while running in production/emergency environment.');
                return [
                    'success' => false,
                    'reason'  => 'disabled_in_production',
                    'error'   => 'Anti-bot CAPTCHA protection cannot be bypassed in production. Please enable CAPTCHA in Security Settings.'
                ];
            }
            return ['success' => true, 'skipped' => true, 'reason' => 'disabled'];
        }

        if (!$forceStrict && self::isLocalhostBypassActive()) {
            return ['success' => true, 'skipped' => true, 'reason' => 'localhost_bypass'];
        }

        if (!self::checkRateLimit($ip)) {
            return [
                'success' => false,
                'reason'  => 'rate_limited',
                'error'   => 'Too many verification attempts. Please wait a minute and try again.'
            ];
        }

        $cleanToken = trim((string) ($token ?? ''));
        if ($cleanToken === '') {
            return [
                'success' => false,
                'reason'  => 'missing_token',
                'error'   => 'Please complete the "I\'m not a robot" CAPTCHA verification.'
            ];
        }

        if (strlen($cleanToken) > 4096 || preg_match('/[\x00-\x1F\x7F]/', $cleanToken)) {
            return [
                'success' => false,
                'reason'  => 'malformed_token',
                'error'   => 'Invalid CAPTCHA token received. Please reload the page and try again.'
            ];
        }

        // Single-use replay defense BEFORE calling upstream provider
        $tokenHash = hash('sha256', $cleanToken);
        if (self::isTokenConsumed($tokenHash)) {
            return [
                'success' => false,
                'reason'  => 'token_reused',
                'error'   => 'CAPTCHA verification token has already been used or expired. Please complete a new challenge.'
            ];
        }

        $provider = self::getProvider();
        $secret = self::getSecretKey();
        $clientIp = self::resolveClientIp($ip);

        $result = ($provider === 'turnstile')
            ? self::verifyCloudflareTurnstile($cleanToken, $secret, $clientIp)
            : self::verifyGoogleRecaptcha($cleanToken, $secret, $clientIp);

        if (!empty($result['success'])) {
            self::markTokenConsumed($tokenHash, 600);
        }

        return $result;
    }

    /**
     * Validate provider-returned hostname against the application's expected hostnames.
     */
    public static function isAllowedHostname(?string $responseHostname): bool {
        $host = strtolower(trim((string) $responseHostname));
        $host = rtrim($host, '.');
        if ($host === '') {
            return false;
        }

        $allowed = [];
        $candidates = [
            $_SERVER['HTTP_HOST'] ?? '',
            $_SERVER['SERVER_NAME'] ?? '',
            defined('APP_URL') ? (string) parse_url(APP_URL, PHP_URL_HOST) : '',
        ];

        foreach ($candidates as $candidate) {
            $norm = strtolower(trim((string) $candidate));
            // Strip optional :port while avoiding mangling IPv6 unless bracketed
            if (preg_match('/^\[([^\]]+)\](?::\d+)?$/', $norm, $m)) {
                $norm = $m[1];
            } elseif (substr_count($norm, ':') === 1) {
                $norm = explode(':', $norm, 2)[0];
            }
            $norm = rtrim($norm, '.');
            if ($norm !== '') {
                $allowed[] = $norm;
            }
        }

        if (empty($allowed)) {
            $allowed[] = 'localhost';
        }

        // Normalize loopback dev aliases when running locally on localhost or 127.0.0.1
        if (in_array('localhost', $allowed, true) || in_array('127.0.0.1', $allowed, true)) {
            $allowed[] = 'localhost';
            $allowed[] = '127.0.0.1';
        }

        $allowed = array_values(array_unique($allowed));
        return in_array($host, $allowed, true);
    }

    /**
     * Verify Google reCAPTCHA v2 token with Google's siteverify API.
     */
    private static function verifyGoogleRecaptcha(string $token, string $secret, string $ip): array {
        $data = self::queryProvider(
            'https://www.google.com/recaptcha/api/siteverify',
            ['secret' => $secret, 'response' => $token, 'remoteip' => $ip]
        );

        return self::evaluateProviderResponse($data, 'recaptcha');
    }

    /**
     * Verify Cloudflare Turnstile token with Cloudflare's siteverify API.
     */
    private static function verifyCloudflareTurnstile(string $token, string $secret, string $ip): array {
        $data = self::queryProvider(
            'https://challenges.cloudflare.com/turnstile/v0/siteverify',
            ['secret' => $secret, 'response' => $token, 'remoteip' => $ip]
        );

        return self::evaluateProviderResponse($data, 'turnstile');
    }

    /**
     * Evaluate decoded provider JSON response fail-closed (including hostname validation).
     */
    private static function evaluateProviderResponse(?array $data, string $provider): array {
        if ($data === null || !empty($data['__transport_failed'])) {
            return [
                'success' => false,
                'reason'  => 'provider_unreachable',
                'error'   => 'CAPTCHA verification service could not be reached or timed out. Please try again.'
            ];
        }

        if (empty($data['success']) || $data['success'] !== true) {
            $codes = is_array($data['error-codes'] ?? null) ? $data['error-codes'] : [];
            if (in_array('invalid-input-secret', $codes, true) || in_array('missing-input-secret', $codes, true)) {
                error_log("[CaptchaService:{$provider}] Provider rejected secret key (" . implode(',', $codes) . ")");
                return [
                    'success' => false,
                    'reason'  => 'invalid_secret',
                    'error'   => 'CAPTCHA server verification configuration error. Please contact the site administrator.'
                ];
            }
            if (in_array('timeout-or-duplicate', $codes, true)) {
                return [
                    'success' => false,
                    'reason'  => 'token_expired_or_duplicate',
                    'error'   => 'CAPTCHA verification expired or was already used. Please complete the challenge again.'
                ];
            }
            return [
                'success' => false,
                'reason'  => 'verification_failed',
                'error'   => 'CAPTCHA verification failed. Please complete the "I\'m not a robot" check again.'
            ];
        }

        $respHost = isset($data['hostname']) ? (string) $data['hostname'] : '';
        if (!self::isAllowedHostname($respHost)) {
            error_log("[CaptchaService:{$provider}] Hostname mismatch: returned '{$respHost}'");
            return [
                'success' => false,
                'reason'  => 'hostname_mismatch',
                'error'   => 'CAPTCHA verification hostname mismatch. Please reload this page and try again.'
            ];
        }

        return [
            'success'  => true,
            'provider' => $provider,
            'hostname' => $respHost
        ];
    }

    /**
     * Query provider verification endpoint (or CLI test mock if explicitly set).
     */
    private static function queryProvider(string $url, array $fields): ?array {
        if (self::$mockResponse !== null && (PHP_SAPI === 'cli' || defined('NEXHIRE_TESTING'))) {
            return self::$mockResponse;
        }

        $raw = self::postRequest($url, http_build_query($fields));
        if ($raw === null || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Resolve CA bundle path cleanly on Windows/Shared Hosting for SSL verification.
     */
    public static function resolveCaBundle(): ?string {
        $local = dirname(__DIR__, 2) . '/writable/cacert.pem';
        if (file_exists($local) && filesize($local) > 10000) {
            return $local;
        }
        $candidates = [
            ini_get('curl.cainfo') ?: '',
            ini_get('openssl.cafile') ?: '',
            'C:\\xampp\\php\\extras\\ssl\\cacert.pem',
            'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt',
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
        ];
        foreach ($candidates as $path) {
            if ($path !== '' && is_file($path)) {
                return $path;
            }
        }
        return null;
    }

    /**
     * Send HTTPS POST request using cURL primary, falling back to file_get_contents
     * ONLY if cURL extension is unavailable. Strict SSL peer & host verification enforced.
     */
    private static function postRequest(string $url, string $postData): ?string {
        $caBundle = self::resolveCaBundle();

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return null;
            }
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $postData,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
            ]);
            if ($caBundle !== null) {
                curl_setopt($ch, CURLOPT_CAINFO, $caBundle);
            }
            $result = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);
            curl_close($ch);

            if ($result === false || $httpCode !== 200) {
                error_log("[CaptchaService] cURL HTTP {$httpCode} error for {$url}: {$curlErr}");
                return null;
            }
            return is_string($result) ? $result : null;
        }

        // Fallback ONLY if cURL extension is missing on hosting
        $sslOpts = [
            'verify_peer'      => true,
            'verify_peer_name' => true,
        ];
        if ($caBundle !== null) {
            $sslOpts['cafile'] = $caBundle;
        }

        $context = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Content-Type: application/x-www-form-urlencoded\r\nContent-Length: " . strlen($postData) . "\r\n",
                'content'       => $postData,
                'timeout'       => 8,
                'ignore_errors' => false,
            ],
            'ssl' => $sslOpts,
        ]);

        $httpErr = null;
        $result = function_exists('nhStreamCall')
            ? nhStreamCall(static fn () => file_get_contents($url, false, $context), $httpErr)
            : file_get_contents($url, false, $context);
        if ($result === false) {
            error_log("[CaptchaService] stream POST failed for {$url}" . ($httpErr ? ": {$httpErr}" : ''));
            return null;
        }
        return $result;
    }
}
