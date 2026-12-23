<?php
/**
 * NexHire - Centralized Security Headers Enforcement Engine
 * Sets HTTP security headers including Content-Security-Policy,
 * X-Frame-Options, Strict-Transport-Security, X-Content-Type-Options, Referrer-Policy,
 * and Permissions-Policy across all web, API, and file streaming responses.
 */

namespace App\Core;

class SecurityHeaders {

    /**
     * Check if current request is running over HTTPS or in production environment
     */
    public static function isHttps(): bool {
        if (function_exists('isHttps') && isHttps()) {
            return true;
        }
        return (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
            || (isset($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_SSL']) === 'on')
            || (isset($_SERVER['HTTP_X_FORWARDED_SCHEME']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_SCHEME']) === 'https')
            || (isset($_SERVER['HTTP_CF_VISITOR']) && str_contains((string)$_SERVER['HTTP_CF_VISITOR'], 'https'))
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PORT']) && (int)$_SERVER['HTTP_X_FORWARDED_PORT'] === 443)
            || (!empty($_SERVER['HTTP_FRONT_END_HTTPS']) && strtolower((string)$_SERVER['HTTP_FRONT_END_HTTPS']) !== 'off');
    }

    /**
     * Send Strict-Transport-Security only on HTTPS requests or non-loopback production hosts
     */
    private static function shouldSendHsts(): bool {
        if (self::isHttps()) {
            return true;
        }
        $reqHost = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
        $isLoopbackHost = $reqHost !== '' && (str_starts_with($reqHost, 'localhost') || str_starts_with($reqHost, '127.0.0.1') || str_starts_with($reqHost, '[::1]'));
        return !$isLoopbackHost && defined('APP_ENV') && in_array(strtolower(APP_ENV), ['production', 'prod', 'live'], true);
    }

    /**
     * Get the active cryptographic CSP nonce for the current request.
     */
    public static function getNonce(): string {
        if (function_exists('cspNonce')) {
            $nonce = (string)cspNonce();
            if ($nonce !== '') {
                return $nonce;
            }
        }
        return defined('CSP_NONCE') ? (string)CSP_NONCE : '';
    }

    /**
     * Return a formatted nonce="..." attribute snippet for dynamic PHP HTML emitters.
     */
    public static function nonceAttr(): string {
        $nonce = self::getNonce();
        return $nonce !== '' ? ' nonce="' . htmlspecialchars($nonce, ENT_QUOTES, 'UTF-8') . '"' : '';
    }

    /**
     * Determine whether Content-Security-Policy should run in Report-Only monitoring mode.
     * Supports env('CSP_REPORT_ONLY') override or Admin setting 'csp_report_only' (default enforcing: false).
     */
    public static function isReportOnlyMode(): bool {
        $envRaw = getenv('CSP_REPORT_ONLY');
        if ($envRaw === false && isset($_ENV['CSP_REPORT_ONLY'])) {
            $envRaw = (string)$_ENV['CSP_REPORT_ONLY'];
        }
        if ($envRaw === false && isset($_SERVER['CSP_REPORT_ONLY'])) {
            $envRaw = (string)$_SERVER['CSP_REPORT_ONLY'];
        }
        if (is_string($envRaw) && $envRaw !== '') {
            $norm = strtolower(trim($envRaw));
            if ($norm === '1' || $norm === 'true') {
                return true;
            }
            if ($norm === '0' || $norm === 'false') {
                return false;
            }
        }
        if (function_exists('getSetting') && function_exists('getDB')) {
            try {
                return getSetting('csp_report_only', '0') === '1';
            } catch (\Throwable $e) {
                return false;
            }
        }
        return false;
    }

    /**
     * Build the standard Content-Security-Policy directive string
     */
    public static function buildCsp(bool $isApi = false, bool $reportOnly = false): string {
        if ($isApi) {
            return "default-src 'none'; frame-ancestors 'none'; sandbox";
        }

        $nonce = self::getNonce();
        $noncePolicy = !empty($nonce) ? " 'nonce-{$nonce}'" : '';
        $devOrigins = (defined('APP_ENV') && APP_ENV === 'development') ? ' http://localhost:* http://127.0.0.1:* ws://localhost:* ws://127.0.0.1:*' : '';
        $cdnOrigin = (defined('CDN_URL') && !empty(CDN_URL)) ? ' ' . CDN_URL : '';
        $upgradeInsecure = (!$reportOnly && self::isHttps()) ? "upgrade-insecure-requests; " : "";
        $customOriginsList = class_exists(\App\Core\SettingsRegistry::class)
            ? \App\Core\SettingsRegistry::extractAllowedScriptOrigins()
            : [];
        $customOriginsStr = !empty($customOriginsList) ? (' ' . implode(' ', $customOriginsList)) : '';
        $scriptSources = "'self'{$noncePolicy}{$cdnOrigin} https://cdn.jsdelivr.net https://www.googletagmanager.com https://www.google-analytics.com https://js.stripe.com https://checkout.razorpay.com https://challenges.cloudflare.com https://www.google.com https://www.gstatic.com https://maps.googleapis.com https://www.clarity.ms https://scripts.clarity.ms{$customOriginsStr}{$devOrigins}";
        $styleSources = "'self'{$noncePolicy}{$cdnOrigin} https://cdn.jsdelivr.net https://fonts.googleapis.com https://cdnjs.cloudflare.com{$devOrigins}";

        return "{$upgradeInsecure}"
            . "default-src 'self'{$cdnOrigin}{$devOrigins}; "
            . "script-src {$scriptSources}; "
            . "script-src-elem {$scriptSources}; "
            . "script-src-attr 'none'; "
            . "style-src {$styleSources}; "
            . "style-src-elem {$styleSources}; "
            . "style-src-attr 'unsafe-inline'; "
            . "font-src 'self' data:{$cdnOrigin} https://fonts.gstatic.com https://cdnjs.cloudflare.com{$devOrigins}; "
            . "img-src 'self'{$cdnOrigin} data: https: blob:{$devOrigins}; "
            . "media-src 'self'{$cdnOrigin} blob: data:{$devOrigins}; "
            . "connect-src 'self' https://fonts.googleapis.com https://fonts.gstatic.com https://nominatim.openstreetmap.org https://www.google-analytics.com https://analytics.google.com https://www.google.com https://api.stripe.com https://api.razorpay.com https://challenges.cloudflare.com https://*.peerjs.com wss://*.peerjs.com https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://*.clarity.ms https://www.clarity.ms{$customOriginsStr}{$devOrigins}; "
            . "frame-src 'self' blob: data: https://challenges.cloudflare.com https://www.google.com https://maps.google.com https://checkout.razorpay.com https://api.razorpay.com https://js.stripe.com https://www.youtube.com https://www.youtube-nocookie.com; "
            . "frame-ancestors 'self'; "
            . "object-src 'none'; "
            . "base-uri 'self'; "
            . "form-action 'self' https://checkout.razorpay.com https://api.razorpay.com https://js.stripe.com; "
            . "report-uri /csp-report";
    }

    /**
     * Send standard web UI security headers
     *
     * @param string|null $customCsp Optional custom CSP override
     */
    public static function send(?string $customCsp = null): void {
        if (headers_sent()) {
            return;
        }

        // 1. Content-Security-Policy (Enforcing by default, or Report-Only during rollout validation)
        if ($customCsp !== null) {
            header("Content-Security-Policy: {$customCsp}");
        } elseif (self::isReportOnlyMode()) {
            $reportCsp = self::buildCsp(false, true);
            header_remove('Content-Security-Policy');
            header("Content-Security-Policy-Report-Only: {$reportCsp}");
        } else {
            $csp = self::buildCsp(false, false);
            header("Content-Security-Policy: {$csp}");
        }

        // 2. X-Frame-Options (Clickjacking defense)
        header('X-Frame-Options: SAMEORIGIN');

        // 3. Strict-Transport-Security (HSTS - 1 Year with subdomains and preload)
        if (self::shouldSendHsts()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
        }

        // 4. Complementary Security Headers
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-XSS-Protection: 0');
        header('Permissions-Policy: camera=(self), microphone=(self), display-capture=(self), geolocation=(self), payment=(), usb=(), magnetometer=(), gyroscope=(), accelerometer=()');
        header('Cross-Origin-Opener-Policy: same-origin-allow-popups');

        // Strip source map leakage
        header_remove('SourceMap');
        header_remove('X-SourceMap');
    }

    /**
     * Send API-specific security headers (DENY framing, strict non-exec CSP)
     * Supports optional custom Cache-Control for public/read-heavy endpoints with ETag revalidation.
     */
    public static function sendApiHeaders(?string $cacheControl = null): void {
        if (headers_sent()) {
            return;
        }

        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Content-Security-Policy: default-src \'none\'; frame-ancestors \'none\'; sandbox');
        
        if (self::shouldSendHsts()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
        }

        header('Referrer-Policy: no-referrer');
        if ($cacheControl !== null) {
            header('Cache-Control: ' . $cacheControl);
            header_remove('Pragma');
        } else {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
        }
        header('X-XSS-Protection: 0');
        header_remove('SourceMap');
        header_remove('X-SourceMap');
    }

    /**
     * Send file download / streaming security headers
     */
    public static function sendDownloadHeaders(): void {
        if (headers_sent()) {
            return;
        }

        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Content-Security-Policy: default-src \'none\'; sandbox');
        
        if (self::shouldSendHsts()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
        }

        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Cache-Control: private, no-cache, no-store, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('X-XSS-Protection: 0');
        header_remove('SourceMap');
        header_remove('X-SourceMap');
    }
}

// Global class alias for backward compatibility and non-namespaced callers
if (!class_exists('SecurityHeaders')) {
    class_alias(SecurityHeaders::class, 'SecurityHeaders');
}
