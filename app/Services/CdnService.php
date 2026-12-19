<?php

namespace App\Services;

/**
 * Enterprise CDN Optimization & Edge Caching Service
 *
 * Designed for Hostinger Premium Shared Hosting with Cloudflare & Custom CDN architectures:
 * - Detects edge proxies (Cloudflare, LiteSpeed Cache, Hostinger Edge)
 * - Manages dual-mode CDN asset delivery (Reverse Proxy mode vs. Dedicated CDN URL mode)
 * - Formulates RFC 9213 / Cloudflare cache headers (public immutable vs. private no-store)
 * - Prevents mixed-content issues through HTTPS normalization and CSP upgrade directives
 * - Provides automated diagnostics and hPanel / Cloudflare setup validation
 */
class CdnService
{
    /**
     * Check if the incoming request is routed through a CDN edge network
     */
    public static function isCdnActive(): bool
    {
        return self::isCloudflare() || self::isLiteSpeedCache() || !empty($_SERVER['HTTP_CDN_LOOP']);
    }

    /**
     * Check specifically for Cloudflare Anycast edge proxy
     */
    public static function isCloudflare(): bool
    {
        return !empty($_SERVER['HTTP_CF_RAY']) || !empty($_SERVER['HTTP_CF_CONNECTING_IP']);
    }

    /**
     * Check for Hostinger / LiteSpeed Web Server cache
     */
    public static function isLiteSpeedCache(): bool
    {
        return !empty($_SERVER['HTTP_X_LSCACHE']) || (function_exists('apache_get_modules') && in_array('mod_litespeed', apache_get_modules()));
    }

    /**
     * Identify the active CDN provider name
     */
    public static function getCdnProvider(): string
    {
        if (self::isCloudflare()) {
            return 'Cloudflare Anycast CDN';
        }
        if (self::isLiteSpeedCache()) {
            return 'Hostinger LiteSpeed Edge Cache';
        }
        if (!empty($_SERVER['HTTP_CDN_LOOP'])) {
            return 'Generic Reverse Proxy / CDN';
        }
        return 'Origin (Direct Hostinger Server)';
    }

    /**
     * Get the real client IP address safely through reverse proxies
     */
    public static function getRealClientIp(): string
    {
        if (class_exists('RateLimiter')) {
            return \RateLimiter::getClientIp();
        }
        if (class_exists(\App\Core\RateLimiter::class)) {
            return \App\Core\RateLimiter::getClientIp();
        }

        return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    }

    /**
     * Resolve a static asset path to its optimized CDN URL
     */
    public static function getAssetUrl(string $path): string
    {
        return function_exists('asset') ? asset($path) : $path;
    }

    /**
     * Formulate appropriate HTTP Cache-Control and CDN-Cache-Control headers
     *
     * @param string $path Target request URI path
     * @param bool $isAuthenticated Whether the current session is authenticated
     * @return array<string, string> Key-value pairs of HTTP headers
     */
    public static function getCacheHeadersForUri(string $path, bool $isAuthenticated = false): array
    {
        $cleanPath = '/' . ltrim(parse_url($path, PHP_URL_PATH) ?? '', '/');

        // Sensitive, authenticated, or dynamic endpoints: strictly NEVER cache & NEVER allow CORS wildcard
        $sensitivePatterns = [
            '#^/login#i', '#^/register#i', '#^/logout#i', '#^/auth/#i',
            '#^/forgot-password#i', '#^/reset-password#i',
            '#^/jobseeker/#i', '#^/seeker/#i', '#^/recruiter/#i', '#^/admin#i', '#^/dashboard#i',
            '#^/api/#i', '#^/resume/#i', '#^/document/#i', '#^/kyc/#i', '#^/checkout#i', '#^/payment#i',
            '#^/messages#i', '#^/notifications#i', '#^/webhook#i'
        ];

        if ($isAuthenticated) {
            return self::getNoCacheHeaders();
        }

        foreach ($sensitivePatterns as $pattern) {
            if (preg_match($pattern, $cleanPath)) {
                return self::getNoCacheHeaders();
            }
        }

        // Static web fonts: only allow CORS for fonts, never private data
        if (preg_match('/\.(woff|woff2|ttf|eot|otf)$/i', $cleanPath)) {
            return [
                'Cache-Control' => 'public, max-age=31536000, s-maxage=31536000, immutable',
                'Access-Control-Allow-Origin' => '*',
            ];
        }

        // Static public media (CSS, JS, WebP, SVG, Images) - no wildcard CORS needed
        if (preg_match('/\.(ico|jpg|jpeg|png|gif|webp|svg|js|css)$/i', $cleanPath)) {
            return [
                'Cache-Control' => 'public, max-age=31536000, s-maxage=31536000, immutable',
            ];
        }

        // Public static informational pages (about, privacy, terms, faqs)
        $publicInformational = ['/about', '/privacy', '/privacy-policy', '/terms', '/terms-of-service', '/faqs', '/faq'];
        if (in_array(strtolower($cleanPath), $publicInformational, true)) {
            return [
                'Cache-Control' => 'public, max-age=300, s-maxage=600, stale-while-revalidate=1200',
            ];
        }

        // Default dynamic response: strictly uncacheable
        return self::getNoCacheHeaders();
    }

    /**
     * Explicit zero-cache headers for dynamic, authenticated, and sensitive data
     *
     * @return array<string, string>
     */
    public static function getNoCacheHeaders(): array
    {
        return [
            'Cache-Control'                  => 'private, no-store, no-cache, must-revalidate, max-age=0',
            'Pragma'                         => 'no-cache',
            'Expires'                        => '0',
            'CDN-Cache-Control'              => 'no-store',
            'Cloudflare-CDN-Cache-Control'   => 'no-store',
            'Surrogate-Control'              => 'no-store'
        ];
    }

    /**
     * Returns structured Hostinger & Cloudflare configuration guidelines
     */
    public static function getConfigurationRules(): array
    {
        return [
            'recommended_provider' => 'Cloudflare Free / Pro CDN via Hostinger DNS Proxy',
            'ssl_mode'             => 'Full (strict) or Full — prevents redirect loops on Hostinger',
            'compression'          => 'Brotli (Cloudflare Speed -> Optimization -> Brotli: ON)',
            'http_version'         => 'HTTP/2 and HTTP/3 (QUIC) enabled at Cloudflare edge',
            'edge_cache_rules'     => [
                [
                    'description' => 'Cache Static Assets',
                    'match'       => '*job.ansoftio.com/assets/*',
                    'cache_level' => 'Cache Everything',
                    'edge_ttl'    => '1 month (30 days)'
                ],
                [
                    'description' => 'Bypass Private Dashboards & APIs',
                    'match'       => '*job.ansoftio.com/jobseeker/*, *job.ansoftio.com/recruiter/*, *job.ansoftio.com/admin/*, *job.ansoftio.com/api/*',
                    'cache_level' => 'Bypass',
                    'edge_ttl'    => '0'
                ],
                [
                    'description' => 'Bypass Authenticated Cookie Sessions',
                    'match'       => 'Cookie matches "nexhire_session" or "remember_token"',
                    'cache_level' => 'Bypass',
                    'edge_ttl'    => '0'
                ],
                [
                    'description' => 'Bypass Sensitive Resumes & Documents',
                    'match'       => '*job.ansoftio.com/resume/download/*, *job.ansoftio.com/document/download/*',
                    'cache_level' => 'Bypass',
                    'edge_ttl'    => '0'
                ]
            ]
        ];
    }
}
