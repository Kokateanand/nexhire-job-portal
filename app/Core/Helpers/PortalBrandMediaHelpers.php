<?php
/**
 * NexHire - Portal Stats, Currency, Branding, Media & CMS Token Helpers
 */

/**
 * Query live database portal metrics (cached 60s, no fabricated fallback numbers).
 */
if (!function_exists('getPortalStats')) {
function getPortalStats(bool $forceRefresh = false): array {
    if (!class_exists('Cache')) {
        require_once dirname(__DIR__) . '/Cache.php';
    }
    if ($forceRefresh) {
        Cache::forget('portal_live_stats');
    }
    return Cache::remember('portal_live_stats', 60, function() {
        $stats = [
            'active_jobs'        => 0,
            'total_companies'    => 0,
            'total_seekers'      => 0,
            'total_applications' => 0,
            'reviews_count'      => 0,
            'avg_rating'         => 0.0,
        ];
        try {
            $db = getDB();
            $stats['active_jobs']        = (int) $db->query("SELECT COUNT(*) FROM jobs WHERE status = 'active' AND (deadline IS NULL OR deadline >= CURDATE())")->fetchColumn();
            $stats['total_companies']    = (int) $db->query("SELECT COUNT(*) FROM companies")->fetchColumn();
            $stats['total_seekers']      = (int) $db->query("SELECT COUNT(*) FROM users WHERE role = 'jobseeker' AND status = 'active'")->fetchColumn();
            $stats['total_applications'] = (int) $db->query("SELECT COUNT(*) FROM job_applications")->fetchColumn();
            $rev = $db->query("SELECT COUNT(*) AS cnt, COALESCE(ROUND(AVG(overall_rating), 1), 0) AS avg_r FROM company_reviews WHERE status = 'approved'")->fetch(PDO::FETCH_ASSOC);
            if ($rev) {
                $stats['reviews_count'] = (int) ($rev['cnt'] ?? 0);
                $stats['avg_rating']    = (float) ($rev['avg_r'] ?? 0);
            }
        } catch (\Throwable $e) {
            error_log('[getPortalStats] ' . $e->getMessage());
        }
        return $stats;
    });
}
}

/**
 * Resolve dynamic Hero & Showcase stats (live DB counts by default, or Admin manual override).
 */
if (!function_exists('getDynamicPortalStats')) {
function getDynamicPortalStats(bool $forceRefresh = false): array {
    $live = getPortalStats($forceRefresh);
    $mode = getSetting('stats_source_mode', 'live');

    $defaults = [
        1 => [
            'val'   => number_format($live['active_jobs']),
            'count' => $live['active_jobs'],
            'lbl'   => getSetting('hero_stat_1_lbl', getSetting('homepage_stat1_label', 'Total Positions')),
        ],
        2 => [
            'val'   => number_format($live['total_companies']),
            'count' => $live['total_companies'],
            'lbl'   => getSetting('hero_stat_2_lbl', getSetting('homepage_stat2_label', 'IT Companies')),
        ],
        3 => [
            'val'   => number_format($live['total_seekers']),
            'count' => $live['total_seekers'],
            'lbl'   => getSetting('hero_stat_3_lbl', getSetting('homepage_stat3_label', 'Registered Seekers')),
        ],
        4 => [
            'val'   => $live['reviews_count'] > 0 ? ($live['avg_rating'] . ' ★') : number_format($live['total_applications']),
            'count' => $live['reviews_count'] > 0 ? $live['avg_rating'] : $live['total_applications'],
            'lbl'   => getSetting('hero_stat_4_lbl', $live['reviews_count'] > 0 ? 'Avg Rating' : 'Applications Submitted'),
        ],
    ];

    if ($mode === 'custom') {
        for ($i = 1; $i <= 4; $i++) {
            $customVal = trim((string) getSetting("hero_stat_{$i}_val", ''));
            if ($customVal !== '') {
                $defaults[$i]['val'] = $customVal;
                $numeric = (int) preg_replace('/[^0-9]/', '', $customVal);
                $defaults[$i]['count'] = $numeric;
            }
        }
    }

    return [
        'mode'  => $mode,
        'live'  => $live,
        'slots' => $defaults,
    ];
}
}

/**
 * Canonical ISO-4217 currency defaults map (symbol, formatting locale, minor-unit multiplier)
 */
if (!function_exists('currencyDefaultsMap')) {
function currencyDefaultsMap(): array {
    return [
        'INR' => ['symbol' => '₹',    'locale' => 'en-IN', 'decimals' => 2],
        'USD' => ['symbol' => '$',    'locale' => 'en-US', 'decimals' => 2],
        'EUR' => ['symbol' => '€',    'locale' => 'en-IE', 'decimals' => 2],
        'GBP' => ['symbol' => '£',    'locale' => 'en-GB', 'decimals' => 2],
        'AED' => ['symbol' => 'د.إ',  'locale' => 'en-AE', 'decimals' => 2],
        'SGD' => ['symbol' => 'S$',   'locale' => 'en-SG', 'decimals' => 2],
        'CAD' => ['symbol' => 'C$',   'locale' => 'en-CA', 'decimals' => 2],
        'AUD' => ['symbol' => 'A$',   'locale' => 'en-AU', 'decimals' => 2],
        'JPY' => ['symbol' => '¥',    'locale' => 'ja-JP', 'decimals' => 0],
        'CHF' => ['symbol' => 'CHF ', 'locale' => 'de-CH', 'decimals' => 2],
        'SAR' => ['symbol' => '﷼',    'locale' => 'en-SA', 'decimals' => 2],
    ];
}
}

/**
 * Get dynamic platform currency symbol
 */
if (!function_exists('currencySymbol')) {
function currencySymbol(): string {
    $fallback = defined('DEFAULT_CURRENCY_SYMBOL') ? (string) DEFAULT_CURRENCY_SYMBOL : '₹';
    $sym = trim((string) getSetting('currency_symbol', ''));
    if ($sym !== '') {
        return $sym;
    }
    $map = currencyDefaultsMap();
    return $map[currencyCode()]['symbol'] ?? $fallback;
}
}

/**
 * Resolve display symbol for an explicit ISO currency code (falls back to global currencySymbol)
 */
if (!function_exists('currencySymbolFor')) {
function currencySymbolFor(?string $currencyCode = null): string {
    $clean = strtoupper(trim((string) $currencyCode));
    if ($clean === '' || $clean === currencyCode()) {
        return currencySymbol();
    }
    $map = currencyDefaultsMap();
    return $map[$clean]['symbol'] ?? ($clean . ' ');
}
}

/**
 * Get dynamic ISO-4217 currency code (3 uppercase letters)
 */
if (!function_exists('currencyCode')) {
function currencyCode(): string {
    $defaultCode = defined('DEFAULT_CURRENCY_CODE') ? (string) DEFAULT_CURRENCY_CODE : 'INR';
    $code = strtoupper(trim((string) getSetting('currency', $defaultCode)));
    return preg_match('/^[A-Z]{3}$/', $code) ? $code : $defaultCode;
}
}

/**
 * Get dynamic currency number formatting locale (e.g. en-IN, en-US, en-GB)
 */
if (!function_exists('currencyLocale')) {
function currencyLocale(): string {
    $loc = trim((string) getSetting('currency_locale', ''));
    if ($loc !== '') {
        return $loc;
    }
    $map = currencyDefaultsMap();
    return $map[currencyCode()]['locale'] ?? 'en-US';
}
}

/**
 * Format monetary amount using Admin-configured currency symbol
 */
if (!function_exists('formatCurrency')) {
function formatCurrency(float|int|string|null $amount, ?int $decimals = null, ?string $currency = null): string {
    $val = (float) ($amount ?? 0);
    $neg = $val < 0;
    if ($decimals === null) {
        $cfgDec = function_exists('getSetting') ? trim((string)getSetting('currency_decimals', '2')) : '2';
        $decimals = ($cfgDec === '0') ? 0 : 2;
    }
    $sym = $currency !== null ? currencySymbolFor($currency) : currencySymbol();
    $formatted = function_exists('formatNumberForCurrencyLocale')
        ? formatNumberForCurrencyLocale(abs($val), $decimals)
        : number_format(abs($val), $decimals);
    if (function_exists('applyCurrencySymbolPosition')) {
        return applyCurrencySymbolPosition($sym, $formatted, $neg);
    }
    $prefix = $neg ? '-' : '';
    return $prefix . $sym . $formatted;
}
}

/**
 * Check whether a platform feature module is globally enabled in Admin settings
 */
if (!function_exists('isModuleEnabled')) {
function isModuleEnabled(string $settingKey, string $default = '1'): bool {
    if (in_array($settingKey, ['module_boosts_enabled', 'module_profile_boost_enabled', 'jobseeker_ads_enabled'], true)) {
        return (string) getSetting('module_boosts_enabled', $default) !== '0'
            && (string) getSetting('module_profile_boost_enabled', $default) !== '0'
            && (string) getSetting('jobseeker_ads_enabled', $default) !== '0';
    }
    if (in_array($settingKey, ['module_chatbot_enabled', 'chatbot_enabled'], true)) {
        return (string) getSetting('module_chatbot_enabled', $default) !== '0'
            && (string) getSetting('chatbot_enabled', $default) !== '0';
    }
    return (string) getSetting($settingKey, $default) !== '0';
}
}

/**
 * Safely resolve URL for a media file stored in uploads/ or public/
 */
if (!function_exists('getSettingMediaUrl')) {
function getSettingMediaUrl(?string $path, string $default = ''): string {
    if (empty($path)) {
        return $default !== '' ? asset($default) : '';
    }
    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
        return $path;
    }
    $trimmed = ltrim($path, '/');
    if (str_starts_with($trimmed, 'uploads/')) {
        return asset($trimmed);
    }
    if (defined('UPLOAD_PATH') && file_exists(UPLOAD_PATH . '/' . $trimmed)) {
        return asset('uploads/' . $trimmed);
    }
    if (defined('PUBLIC_PATH') && file_exists(PUBLIC_PATH . '/' . $trimmed)) {
        return asset($trimmed);
    }
    // Check WebP variant when a setting still stores .png/.jpg after asset WebP migration
    $webpTrimmed = preg_replace('/\.(png|jpe?g)$/i', '.webp', $trimmed);
    if (is_string($webpTrimmed) && $webpTrimmed !== $trimmed) {
        if (defined('UPLOAD_PATH') && file_exists(UPLOAD_PATH . '/' . $webpTrimmed)) {
            return asset('uploads/' . $webpTrimmed);
        }
        if (defined('PUBLIC_PATH') && file_exists(PUBLIC_PATH . '/' . $webpTrimmed)) {
            return asset($webpTrimmed);
        }
    }
    return asset('uploads/' . $trimmed);
}
}

/**
 * Render dynamic site logo across navbar, footer, auth, or dashboard
 */
if (!function_exists('renderSiteLogo')) {
function renderSiteLogo(string $context = 'navbar'): string {
    $logoPath = '';
    if ($context === 'mobile') {
        $logoPath = getSetting('site_logo_mobile') ?: getSetting('site_logo_desktop') ?: getSetting('site_logo', '');
    } elseif ($context === 'footer' || $context === 'tablet') {
        $logoPath = getSetting('site_logo_footer') ?: getSetting('site_logo_desktop') ?: getSetting('site_logo', '');
    } else {
        $logoPath = getSetting('site_logo_desktop') ?: getSetting('site_logo', '');
    }

    $siteName = getSetting('site_name', APP_NAME);
    $brandName = $siteName;
    if (in_array($context, ['nav', 'navbar', 'mobile', 'footer', 'tablet', 'auth'], true)) {
        $headerBrand = trim((string)getSetting('header_brand_name', ''));
        if ($headerBrand !== '' && ($siteName === '' || stripos($siteName, 'NexHire') !== false)) {
            $brandName = $headerBrand;
        }
    }
    $logoType = getSetting('site_logo_type', 'badge_text');
    $badgeText = trim((string)getSetting('header_logo_badge_text', getSetting('site_logo_badge', '')));
    if ($badgeText === '') {
        $badgeText = mb_strtoupper(mb_substr($brandName, 0, 1));
    }

    if ($logoType === 'text_only') {
        return '<span class="brand-text-only">' . htmlspecialchars($brandName) . '</span>';
    }

    $lazyAttr = ($context === 'footer') ? ' loading="lazy" decoding="async"' : ' decoding="async"';

    if (!empty($logoPath) && ($logoType === 'image' || $logoType === 'image_text' || $logoType !== 'badge_text')) {
        $logoUrl = getSettingMediaUrl($logoPath);
        $logoW = 140;
        $logoH = 36;
        if (defined('PUBLIC_PATH') && !str_starts_with($logoPath, 'http')) {
            $localCandidate = rtrim(PUBLIC_PATH, '/\\') . '/' . ltrim(str_replace('\\', '/', $logoPath), '/');
            if (!is_file($localCandidate)) {
                $localCandidate = rtrim(PUBLIC_PATH, '/\\') . '/uploads/' . ltrim(str_replace('\\', '/', $logoPath), '/');
            }
            if (is_file($localCandidate) && is_readable($localCandidate) && !str_ends_with(strtolower($localCandidate), '.svg')) {
                $imgErr = null;
                $dims = function_exists('nhStreamCall')
                    ? nhStreamCall(static fn (): array|false => getimagesize($localCandidate), $imgErr)
                    : getimagesize($localCandidate);
                if (!empty($dims[0]) && !empty($dims[1])) {
                    $logoW = (int)$dims[0];
                    $logoH = (int)$dims[1];
                } elseif ($imgErr !== null) {
                    error_log("[renderSiteLogo] Failed reading image dimensions for '{$localCandidate}': {$imgErr}");
                }
            }
        }
        $imgHtml = '<div class="brand-custom-logo-wrap ' . htmlspecialchars($context) . '-logo-wrap"><img src="' . htmlspecialchars($logoUrl) . '" alt="' . htmlspecialchars($brandName) . '" width="' . $logoW . '" height="' . $logoH . '" class="site-custom-logo"' . $lazyAttr . '></div>';
        return ($logoType === 'image_text')
            ? $imgHtml . '<span>' . htmlspecialchars($brandName) . '</span>'
            : $imgHtml;
    }

    // Default: Initial Badge + Brand Text
    return '<div class="brand-icon" aria-hidden="true">' . htmlspecialchars($badgeText) . '</div><span>' . htmlspecialchars($brandName) . '</span>';
}
}


/**
 * Format and sanitize page title cleanly across layouts:
 * - Strips redundant trailing brand suffixes (e.g. '| NexHire', '| NexHire Job Portal')
 * - Falls back to SEO title or custom default if empty or placeholder
 * - Avoids duplicate brand names
 */
if (!function_exists('formatPageTitle')) {
function formatPageTitle(?string $rawTitle, string $default = ''): string {
    $siteName = getSetting('site_name', APP_NAME);
    $siteTagline = getSetting('site_tagline', 'Your Next Career Starts Here');
    $seoTitle = getSetting('seo_meta_title', $siteName . ' - ' . $siteTagline);

    $title = trim($rawTitle ?? '');

    // If completely empty or generic placeholder
    if ($title === '' || strcasecmp($title, 'Home') === 0 || strcasecmp($title, $siteName) === 0 || strcasecmp($title, 'NexHire') === 0 || strcasecmp($title, APP_NAME) === 0) {
        if ($default !== '' && strcasecmp($default, 'Dashboard') !== 0 && strcasecmp($default, 'Auth') !== 0) {
            $title = $default;
        } else {
            return $seoTitle;
        }
    }

    // Strip any existing brand name suffix (case-insensitive) to prevent "Title | Brand | Brand"
    $brandVariants = array_unique([$siteName, APP_NAME, $siteName . ' Job Portal', 'NexHire Job Portal', 'NexHire']);
    usort($brandVariants, fn($a, $b) => strlen($b) - strlen($a));

    foreach ($brandVariants as $brand) {
        $pattern = '/\s*\|\s*' . preg_quote($brand, '/') . '\s*$/i';
        $title = preg_replace($pattern, '', $title);
    }
    $title = trim($title);

    // If stripping resulted in empty string
    if ($title === '') {
        return mb_substr($seoTitle, 0, 60);
    }

    // If title already has the full siteName anywhere (e.g. "About NexHire Job Portal"), do not append redundant suffix
    if (stripos($title, $siteName) !== false) {
        if (mb_strlen($title) > 60) {
            $shortened = mb_substr($title, 0, 57);
            $lastSpace = mb_strrpos($shortened, ' ');
            return ($lastSpace !== false ? mb_substr($shortened, 0, $lastSpace) : $shortened) . '...';
        }
        return $title;
    }

    // Append clean brand suffix without ugly mid-word "..." truncation on standard titles
    $suffix = ' | ' . $siteName;
    if (mb_strlen($title . $suffix) <= 65) {
        return $title . $suffix;
    }

    // Fall back to compact pwa_short_name or first brand word (without leaking legacy APP_NAME)
    $compactBrand = trim((string)getSetting('pwa_short_name', '')) ?: trim((string)strtok($siteName, ' '));
    if ($compactBrand !== '' && strcasecmp($siteName, $compactBrand) !== 0 && mb_strlen($title . ' | ' . $compactBrand) <= 65) {
        return $title . ' | ' . $compactBrand;
    }

    // If title itself is within 65 chars, use title cleanly without redundant suffix
    if (mb_strlen($title) <= 65) {
        return $title;
    }

    $shortened = mb_substr($title, 0, 62);
    $lastSpace = mb_strrpos($shortened, ' ');
    return ($lastSpace !== false ? mb_substr($shortened, 0, $lastSpace) : $shortened) . '...';
}
}


/**
 * Render comprehensive, modern favicon & PWA icon meta tags
 */
if (!function_exists('renderFaviconTags')) {
function renderFaviconTags(): string {
    $customFavicon = getSetting('site_favicon');
    $siteName = getSetting('site_name', APP_NAME);
    $rawShortName = trim((string)getSetting('pwa_short_name', ''));
    $appTitle = $rawShortName !== '' ? str_ireplace(['{{site_name}}', '{site_name}'], $siteName, $rawShortName) : $siteName;

    $html = "<!-- Favicon & Touch Icons -->\n";
    if (!empty($customFavicon)) {
        $customUrl = getSettingMediaUrl($customFavicon);
        $html .= '    <link rel="icon" href="' . htmlspecialchars($customUrl) . '">' . "\n";
        $html .= '    <link rel="apple-touch-icon" href="' . htmlspecialchars($customUrl) . '">' . "\n";
    } else {
        $html .= '    <link rel="icon" type="image/svg+xml" href="' . htmlspecialchars(asset('favicon.svg')) . '">' . "\n";
        $html .= '    <link rel="icon" type="image/png" sizes="32x32" href="' . htmlspecialchars(asset('favicon-32x32.png')) . '">' . "\n";
        $html .= '    <link rel="icon" type="image/png" sizes="16x16" href="' . htmlspecialchars(asset('favicon-16x16.png')) . '">' . "\n";
        $html .= '    <link rel="apple-touch-icon" sizes="180x180" href="' . htmlspecialchars(asset('apple-touch-icon.png')) . '">' . "\n";
        $html .= '    <link rel="shortcut icon" href="' . htmlspecialchars(asset('favicon.ico')) . '">' . "\n";
    }
    if (getSetting('pwa_enabled', '1') === '1') {
        $manSig = substr(md5(implode('|', [
            (string)$siteName,
            (string)getSetting('site_tagline', ''),
            (string)getSetting('pwa_app_name', ''),
            (string)$rawShortName,
            (string)getSetting('pwa_description', ''),
            (string)getSetting('pwa_start_url', '/'),
            (string)getSetting('pwa_display', 'standalone'),
            (string)getSetting('pwa_theme_color', ''),
            (string)getSetting('pwa_background_color', ''),
            (string)getSetting('theme_primary_color', ''),
            (string)$customFavicon,
        ])), 0, 8);
        $html .= '    <link rel="manifest" href="' . htmlspecialchars(url('/site.webmanifest') . '?v=' . $manSig) . '">' . "\n";
    }
    $html .= '    <meta name="apple-mobile-web-app-title" content="' . htmlspecialchars($appTitle) . '">' . "\n";
    $html .= '    <meta name="application-name" content="' . htmlspecialchars($appTitle) . '">';
    return $html;
}
}


/**
 * Render dynamic copyright text with current year and site name
 */
if (!function_exists('renderCopyrightText')) {
function renderCopyrightText(): string {
    $siteName = getSetting('site_name', APP_NAME);
    $currentYear = date('Y');
    
    // Retrieve template from database settings
    $tpl = getSetting('footer_copyright') ?: getSetting('footer_copyright_text', '© {year} {site_name}. All rights reserved.');
    
    // Replace {year}, {current_year}, [year], {site_name}, [site_name]
    $replaced = str_ireplace(
        ['{year}', '{current_year}', '[year]', '{{site_name}}', '{site_name}', '[site_name]', '{site name}'],
        [$currentYear, $currentYear, $currentYear, e($siteName), e($siteName), e($siteName), e($siteName)],
        $tpl
    );
    
    // If the template contains a stale hardcoded year that does NOT match current year,
    // e.g. "© 2024", update it to include current year
    if (!str_contains($replaced, $currentYear)) {
        $replaced = preg_replace('/(©|&copy;|Copyright)\s*(\d{4})(?!\s*-\s*\d{4})/i', '$1 $2 - ' . $currentYear, $replaced);
        if (!str_contains($replaced, $currentYear)) {
            $replaced = preg_replace('/(©|&copy;|Copyright)\s*/i', '$1 ' . $currentYear . ' ', $replaced);
        }
    }
    
    return $replaced;
}
}

/**
 * Dynamic white-label site brand name resolved from Admin site_name setting.
 */
if (!function_exists('siteBrandName')) {
function siteBrandName(): string {
    $fallback = defined('APP_NAME') ? APP_NAME : 'Job Portal';
    if (function_exists('getSetting')) {
        $val = trim((string)getSetting('site_name', $fallback));
        if ($val !== '') {
            return $val;
        }
    }
    return $fallback;
}
}

/**
 * URL/filename-safe lowercase slug derived from dynamic site_name.
 */
if (!function_exists('siteBrandSlug')) {
function siteBrandSlug(): string {
    $slug = strtolower((string)preg_replace('/[^a-z0-9]+/i', '-', siteBrandName()));
    return trim($slug, '-') ?: 'portal';
}
}

/**
 * Clean hostname derived from BASE_URL or HTTP_HOST for dynamic default emails/identifiers.
 */
if (!function_exists('siteDomainHost')) {
function siteDomainHost(): string {
    $rawHost = '';
    if (defined('BASE_URL')) {
        $rawHost = (string)(parse_url(BASE_URL, PHP_URL_HOST) ?: '');
    }
    if ($rawHost === '' && !empty($_SERVER['HTTP_HOST'])) {
        $rawHost = (string)preg_replace('/:\d+$/', '', (string)$_SERVER['HTTP_HOST']);
    }
    $clean = preg_replace('/^www\./i', '', trim($rawHost));
    return ($clean !== '' && strpos($clean, '.') !== false) ? strtolower($clean) : 'example.com';
}
}

/**
 * Dynamic support email from Admin settings with host-based fallback.
 */
if (!function_exists('siteSupportEmail')) {
function siteSupportEmail(): string {
    if (function_exists('getSetting')) {
        foreach (['support_email', 'contact_email', 'site_email'] as $key) {
            $val = trim((string)getSetting($key, ''));
            if ($val !== '') return $val;
        }
    }
    $host = siteDomainHost();
    if (filter_var($host, FILTER_VALIDATE_IP) !== false || $host === 'localhost') {
        $host = 'nexhire.local';
    }
    return 'support@' . $host;
}
}

/**
 * Normalize a social media profile URL and strip bare root placeholder URLs (e.g. https://facebook.com).
 */
if (!function_exists('cleanSocialProfileUrl')) {
function cleanSocialProfileUrl(?string $raw): string {
    $url = trim((string) $raw);
    if ($url === '' || $url === '#') {
        return '';
    }
    $parsed = parse_url($url);
    if (!is_array($parsed) || empty($parsed['scheme']) || !in_array(strtolower($parsed['scheme']), ['http', 'https'], true) || empty($parsed['host'])) {
        return '';
    }
    $host = strtolower(preg_replace('/^www\./i', '', $parsed['host']));
    $path = trim((string) ($parsed['path'] ?? ''), '/');
    $query = trim((string) ($parsed['query'] ?? ''));
    $placeholderDomains = ['facebook.com', 'fb.com', 'twitter.com', 'x.com', 'linkedin.com', 'instagram.com', 'youtube.com', 'youtu.be'];
    if (in_array($host, $placeholderDomains, true) && $path === '' && $query === '') {
        return '';
    }
    return $url;
}
}

/**
 * Dynamic admin email from Admin settings with host-based fallback.
 */
if (!function_exists('siteAdminEmail')) {
function siteAdminEmail(): string {
    if (function_exists('getSetting')) {
        foreach (['admin_email', 'contact_email', 'site_email'] as $key) {
            $val = trim((string)getSetting($key, ''));
            if ($val !== '') return $val;
        }
    }
    return 'admin@' . siteDomainHost();
}
}

/**
 * Dynamic no-reply sender email from Admin settings with host-based fallback.
 */
if (!function_exists('siteNoreplyEmail')) {
function siteNoreplyEmail(): string {
    if (function_exists('getSetting')) {
        foreach (['mail_from_email', 'noreply_email', 'contact_email'] as $key) {
            $val = trim((string)getSetting($key, ''));
            if ($val !== '') return $val;
        }
    }
    return 'noreply@' . siteDomainHost();
}
}

/**
 * Canonical route map for built-in static & legal CMS override slugs.
 */
if (!function_exists('cmsBuiltInRouteMap')) {
function cmsBuiltInRouteMap(): array {
    return [
        'about'            => '/about',
        'contact'          => '/contact',
        'privacy-policy'   => '/privacy-policy',
        'terms-of-service' => '/terms-of-service',
        'cookie-policy'    => '/cookie-policy',
        'how-it-works'     => '/how-it-works',
    ];
}
}

/**
 * Expand dynamic white-label tokens inside CMS legal/info page fields.
 */
if (!function_exists('renderCmsTokens')) {
function renderCmsTokens(string $text, bool $escapeForHtml = false): string {
    if ($text === '' || strpos($text, '{') === false) {
        return $text;
    }
    $siteName = siteBrandName();
    $legalName = function_exists('getSetting') ? (trim((string)getSetting('company_legal_name', $siteName)) ?: $siteName) : $siteName;
    $address = function_exists('getSetting') ? trim((string)getSetting('contact_address', '')) : '';
    $siteUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : ('https://' . siteDomainHost());
    $map = [
        '{{site_name}}'       => $siteName,
        '{site_name}'         => $siteName,
        '{{site name}}'       => $siteName,
        '{site name}'         => $siteName,
        '{{support_email}}'   => siteSupportEmail(),
        '{support_email}'     => siteSupportEmail(),
        '{{admin_email}}'     => siteAdminEmail(),
        '{admin_email}'       => siteAdminEmail(),
        '{{legal_name}}'      => $legalName,
        '{legal_name}'        => $legalName,
        '{{contact_address}}' => $address,
        '{contact_address}'   => $address,
        '{{site_url}}'        => $siteUrl,
        '{site_url}'          => $siteUrl,
        '{{year}}'            => date('Y'),
        '{year}'              => date('Y'),
    ];
    $vals = array_values($map);
    if ($escapeForHtml) {
        $vals = array_map(static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8'), $vals);
    }
    return str_ireplace(array_keys($map), $vals, $text);
}
}

/**
 * Canonical ordered list of homepage sections editable via Site Customizer.
 */
if (!function_exists('homepageSectionCatalog')) {
function homepageSectionCatalog(): array {
    return [
        'hero'          => ['label' => 'Hero Banner & Job Search',   'icon' => 'fa-rocket',          'desc' => 'Main headline, job search bar, portal metrics, and hero visual'],
        'hiring_banner' => ['label' => 'Dual Placement Hub Banner',  'icon' => 'fa-network-wired',   'desc' => 'For Employers & For Job Seekers interactive path cards'],
        'categories'    => ['label' => 'Browse by Category',         'icon' => 'fa-th-large',        'desc' => 'Active job categories grid with live opening counts'],
        'featured_ads'  => ['label' => 'Promoted Spotlight Ads',     'icon' => 'fa-bullhorn',        'desc' => 'Sponsored ad strip (renders when active ads exist & Ads module is on)'],
        'featured_jobs' => ['label' => 'Featured Jobs',              'icon' => 'fa-star',            'desc' => 'Highlighted featured job openings'],
        'latest_jobs'   => ['label' => 'Latest Jobs',                'icon' => 'fa-briefcase',       'desc' => 'Most recent active job listings grid'],
        'faq'           => ['label' => 'Frequently Asked Questions', 'icon' => 'fa-question-circle', 'desc' => 'Expandable FAQ accordion (respects FAQ module switch)'],
        'cta'           => ['label' => 'Pre-Footer Call To Action',  'icon' => 'fa-user-plus',       'desc' => 'Bottom conversion card with register and browse buttons'],
    ];
}
}

/**
 * Canonical ordered list of footer link columns editable via Site Customizer.
 */
if (!function_exists('footerColumnCatalog')) {
function footerColumnCatalog(): array {
    return [
        'col1' => ['label' => 'Column 1 Links', 'title_key' => 'footer_col1_title', 'default_title' => 'For Job Seekers', 'menu_group' => 'public_footer_seekers',   'enabled_key' => 'footer_col1_enabled'],
        'col2' => ['label' => 'Column 2 Links', 'title_key' => 'footer_col2_title', 'default_title' => 'For Employers',   'menu_group' => 'public_footer_employers', 'enabled_key' => 'footer_col2_enabled'],
        'col3' => ['label' => 'Column 3 Links', 'title_key' => 'footer_col3_title', 'default_title' => 'Company',         'menu_group' => 'public_footer_company',   'enabled_key' => 'footer_col3_enabled'],
    ];
}
}

/**
 * Shared order normalizer for associative position maps or ordered lists against known keys.
 * Ensures every canonical key appears once in deterministic order.
 */
if (!function_exists('normalizeOrderedCatalogKeys')) {
function normalizeOrderedCatalogKeys(array $catalogKeys, mixed $raw = null): array {
    if ($raw === null || $raw === '' || $raw === []) {
        return $catalogKeys;
    }

    $parsed = $raw;
    if (is_string($parsed)) {
        $trimmed = trim($parsed);
        if ($trimmed === '') {
            return $catalogKeys;
        }
        if ($trimmed[0] === '[' || $trimmed[0] === '{') {
            $decoded = json_decode($trimmed, true);
            $parsed = is_array($decoded) ? $decoded : explode(',', $trimmed);
        } else {
            $parsed = explode(',', $trimmed);
        }
    }

    if (!is_array($parsed) || empty($parsed)) {
        return $catalogKeys;
    }

    $defaultPos = array_flip($catalogKeys);
    $hasAssocPriority = false;
    foreach ($catalogKeys as $ck) {
        if (array_key_exists($ck, $parsed) && is_numeric($parsed[$ck])) {
            $hasAssocPriority = true;
            break;
        }
    }

    if ($hasAssocPriority) {
        $ordered = $catalogKeys;
        usort($ordered, static function (string $a, string $b) use ($parsed, $defaultPos): int {
            $pa = (array_key_exists($a, $parsed) && is_numeric($parsed[$a])) ? (int) $parsed[$a] : (9000 + $defaultPos[$a]);
            $pb = (array_key_exists($b, $parsed) && is_numeric($parsed[$b])) ? (int) $parsed[$b] : (9000 + $defaultPos[$b]);
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }
            return $defaultPos[$a] <=> $defaultPos[$b];
        });
        return $ordered;
    }

    $ordered = [];
    $seen = [];
    foreach ($parsed as $item) {
        if (!is_string($item) && !is_numeric($item)) {
            continue;
        }
        $k = trim((string) $item);
        if (isset($defaultPos[$k]) && !isset($seen[$k])) {
            $seen[$k] = true;
            $ordered[] = $k;
        }
    }
    foreach ($catalogKeys as $ck) {
        if (!isset($seen[$ck])) {
            $ordered[] = $ck;
        }
    }
    return $ordered;
}
}

/**
 * Return ordered homepage section keys honoring admin Customizer configuration.
 */
if (!function_exists('normalizeHomepageSectionOrder')) {
function normalizeHomepageSectionOrder(mixed $raw = null): array {
    $catalogKeys = array_keys(homepageSectionCatalog());
    if ($raw === null) {
        $raw = function_exists('getSetting') ? getSetting('home_section_order', '') : '';
    }
    return normalizeOrderedCatalogKeys($catalogKeys, $raw);
}
}

/**
 * Determine whether a homepage section is enabled (default true).
 */
if (!function_exists('isHomepageSectionEnabled')) {
function isHomepageSectionEnabled(string $sectionKey): bool {
    $catalog = homepageSectionCatalog();
    if (!isset($catalog[$sectionKey])) {
        return false;
    }
    if (!function_exists('getSetting')) {
        return true;
    }
    return getSetting('home_section_' . $sectionKey . '_enabled', '1') !== '0';
}
}

/**
 * Return ordered footer column keys honoring admin Customizer configuration.
 */
if (!function_exists('normalizeFooterColumnOrder')) {
function normalizeFooterColumnOrder(mixed $raw = null): array {
    $catalogKeys = array_keys(footerColumnCatalog());
    if ($raw === null) {
        $raw = function_exists('getSetting') ? getSetting('footer_col_order', '') : '';
    }
    return normalizeOrderedCatalogKeys($catalogKeys, $raw);
}
}

/**
 * Determine whether a footer column is enabled (default true).
 */
if (!function_exists('isFooterColumnEnabled')) {
function isFooterColumnEnabled(string $colKey): bool {
    $catalog = footerColumnCatalog();
    if (!isset($catalog[$colKey])) {
        return false;
    }
    if (!function_exists('getSetting')) {
        return true;
    }
    return getSetting($catalog[$colKey]['enabled_key'], '1') !== '0';
}
}

if (!function_exists('sanitizeCssFontStack')) {
function sanitizeCssFontStack(string $val, string $fallback = "'Inter', sans-serif"): string {
    $clean = html_entity_decode(trim($val), ENT_QUOTES, 'UTF-8');
    $clean = preg_replace('/[^a-zA-Z0-9\s,\-\'"]/', '', $clean) ?? '';
    $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? '');
    return $clean !== '' ? $clean : $fallback;
}
}

if (!function_exists('siteThemeTokens')) {
function siteThemeTokens(): array {
    $primary = function_exists('getSetting') ? trim((string)getSetting('theme_primary_color', '#6C63FF')) : '#6C63FF';
    $primaryDark = function_exists('getSetting') ? trim((string)getSetting('theme_primary_dark', '#5A52E0')) : '#5A52E0';
    $accent = function_exists('getSetting') ? trim((string)getSetting('theme_accent_color', '#00D2D3')) : '#00D2D3';
    $fontSans = function_exists('getSetting') ? trim((string)getSetting('font_family', getSetting('theme_font_family', "'Inter', -apple-system, BlinkMacSystemFont, sans-serif"))) : "'Inter', -apple-system, BlinkMacSystemFont, sans-serif";
    $fontHead = function_exists('getSetting') ? trim((string)getSetting('heading_font_family', getSetting('theme_heading_font_family', "'Outfit', 'Inter', sans-serif"))) : "'Outfit', 'Inter', sans-serif";

    $cleanHex = static fn(string $val, string $fallback): string => preg_match('/^#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3})?$/', $val) ? $val : $fallback;
    return [
        'primary'      => $cleanHex($primary, '#6C63FF'),
        'primary_dark' => $cleanHex($primaryDark, '#5A52E0'),
        'accent'       => $cleanHex($accent, '#00D2D3'),
        'font_sans'    => sanitizeCssFontStack($fontSans, "'Inter', sans-serif"),
        'font_heading' => sanitizeCssFontStack($fontHead, "'Outfit', 'Inter', sans-serif"),
    ];
}
}

if (!function_exists('hexToRgbFloat')) {
function hexToRgbFloat(string $hex, array $fallback = [0.42, 0.39, 1.0]): array {
    $h = ltrim(trim($hex), '#');
    if (strlen($h) === 3 && ctype_xdigit($h)) {
        $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
    }
    if (strlen($h) !== 6 || !ctype_xdigit($h)) {
        return $fallback;
    }
    return [
        round(hexdec(substr($h, 0, 2)) / 255, 3),
        round(hexdec(substr($h, 2, 2)) / 255, 3),
        round(hexdec(substr($h, 4, 2)) / 255, 3),
    ];
}
}

if (!function_exists('siteBrandLogoUrl')) {
function siteBrandLogoUrl(string $context = 'desktop'): string {
    if (!function_exists('getSetting')) {
        return '';
    }
    $path = ($context === 'footer')
        ? (getSetting('site_logo_footer') ?: getSetting('site_logo_desktop') ?: getSetting('site_logo', ''))
        : (getSetting('site_logo_desktop') ?: getSetting('site_logo', ''));
    $path = trim((string)$path);
    if ($path === '') {
        return '';
    }
    return function_exists('getSettingMediaUrl') ? getSettingMediaUrl($path) : '';
}
}

if (!function_exists('renderDynamicGoogleFontsLink')) {
function renderDynamicGoogleFontsLink(bool $async = true, string $display = 'swap', string $asyncAttrVal = 'font'): string {
    $tokens = siteThemeTokens();
    $combined = strtolower($tokens['font_sans'] . ' ' . $tokens['font_heading']);
    $specs = [
        'inter'             => 'Inter:wght@300;400;500;600;700;800',
        'outfit'            => 'Outfit:wght@400;500;600;700;800',
        'plus jakarta sans' => 'Plus+Jakarta+Sans:wght@400;500;600;700;800',
        'poppins'           => 'Poppins:wght@400;500;600;700;800',
        'roboto'            => 'Roboto:wght@400;500;700',
    ];
    $pubDir = defined('PUBLIC_PATH') ? rtrim(PUBLIC_PATH, '/\\') : (defined('ROOT_PATH') ? ROOT_PATH . '/public' : '');
    $hasLocalInter = $pubDir !== '' && is_file($pubDir . '/fonts/inter-latin.woff2');
    $hasLocalOutfit = $pubDir !== '' && is_file($pubDir . '/fonts/outfit-latin.woff2');
    $hasLocalPlusJakarta = $pubDir !== '' && is_file($pubDir . '/fonts/plus-jakarta-sans-latin.woff2');
    $disp = in_array($display, ['swap', 'optional', 'fallback'], true) ? $display : 'swap';
    $nonceAttr = class_exists(\App\Core\SecurityHeaders::class)
        ? \App\Core\SecurityHeaders::nonceAttr()
        : (function_exists('cspNonce') ? ' nonce="' . htmlspecialchars((string)cspNonce(), ENT_QUOTES, 'UTF-8') . '"' : '');

    $out = [];
    if ($hasLocalInter || $hasLocalOutfit || $hasLocalPlusJakarta) {
        $uniLatin = 'U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD';
        $css = '';
        $usesOutfit = str_contains($combined, 'outfit');
        $usesPlusJakarta = str_contains($combined, 'plus jakarta sans');
        $usesInter = str_contains($combined, 'inter') || (!$usesOutfit && !$usesPlusJakarta);
        if ($hasLocalInter) {
            $iUrl = htmlspecialchars(function_exists('asset') ? asset('fonts/inter-latin.woff2') : '/fonts/inter-latin.woff2', ENT_QUOTES, 'UTF-8');
            if ($usesInter) {
                $out[] = '<link rel="preload" as="font" type="font/woff2" href="' . $iUrl . '" crossorigin>';
            }
            $css .= "@font-face{font-family:'Inter';font-style:normal;font-weight:300 800;font-display:{$disp};src:url('{$iUrl}') format('woff2');unicode-range:{$uniLatin}}";
        }
        if ($hasLocalOutfit) {
            $oUrl = htmlspecialchars(function_exists('asset') ? asset('fonts/outfit-latin.woff2') : '/fonts/outfit-latin.woff2', ENT_QUOTES, 'UTF-8');
            if ($usesOutfit) {
                $out[] = '<link rel="preload" as="font" type="font/woff2" href="' . $oUrl . '" crossorigin>';
            }
            $css .= "@font-face{font-family:'Outfit';font-style:normal;font-weight:400 800;font-display:{$disp};src:url('{$oUrl}') format('woff2');unicode-range:{$uniLatin}}";
        }
        if ($hasLocalPlusJakarta) {
            $pUrl = htmlspecialchars(function_exists('asset') ? asset('fonts/plus-jakarta-sans-latin.woff2') : '/fonts/plus-jakarta-sans-latin.woff2', ENT_QUOTES, 'UTF-8');
            if ($usesPlusJakarta) {
                $out[] = '<link rel="preload" as="font" type="font/woff2" href="' . $pUrl . '" crossorigin>';
            }
            $css .= "@font-face{font-family:'Plus Jakarta Sans';font-style:normal;font-weight:400 800;font-display:{$disp};src:url('{$pUrl}') format('woff2');unicode-range:{$uniLatin}}";
        }
        $out[] = '<style id="selfhosted-fonts"' . $nonceAttr . '>' . $css . '</style>';
    }

    $externalFamilies = [];
    if (!$hasLocalInter) {
        $externalFamilies[] = $specs['inter'];
    }
    if (!$hasLocalOutfit && str_contains($combined, 'outfit')) {
        $externalFamilies[] = $specs['outfit'];
    }
    if (!$hasLocalPlusJakarta && str_contains($combined, 'plus jakarta sans')) {
        $externalFamilies[] = $specs['plus jakarta sans'];
    }
    foreach (['poppins', 'roboto'] as $extraNeedle) {
        if (str_contains($combined, $extraNeedle)) {
            $externalFamilies[] = $specs[$extraNeedle];
        }
    }

    if (!empty($externalFamilies)) {
        $href = 'https://fonts.googleapis.com/css2?family=' . implode('&family=', $externalFamilies) . '&display=' . $disp;
        $safeHref = htmlspecialchars($href, ENT_QUOTES, 'UTF-8');
        $out[] = '<link rel="preconnect" href="https://fonts.googleapis.com">';
        $out[] = '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
        if ($async) {
            $out[] = '<link rel="stylesheet" href="' . $safeHref . '" media="print" data-async-style="' . htmlspecialchars($asyncAttrVal, ENT_QUOTES, 'UTF-8') . '">';
            $out[] = '<noscript><link rel="stylesheet" href="' . $safeHref . '"></noscript>';
        } else {
            $out[] = '<link rel="stylesheet" href="' . $safeHref . '">';
        }
    }

    return implode("\n    ", $out);
}
}

if (!function_exists('renderBrandThemeCssVars')) {
function renderBrandThemeCssVars(string $extraCss = ''): string {
    $tokens = siteThemeTokens();
    $nonceAttr = class_exists(\App\Core\SecurityHeaders::class)
        ? \App\Core\SecurityHeaders::nonceAttr()
        : (function_exists('cspNonce') ? ' nonce="' . htmlspecialchars((string)cspNonce(), ENT_QUOTES, 'UTF-8') . '"' : '');
    return '<style id="dynamic-theme-customization"' . $nonceAttr . '>' . "\n"
        . "    :root {\n"
        . '        --primary: ' . htmlspecialchars($tokens['primary'], ENT_QUOTES, 'UTF-8') . ";\n"
        . '        --primary-hover: ' . htmlspecialchars($tokens['primary_dark'], ENT_QUOTES, 'UTF-8') . ";\n"
        . '        --accent: ' . htmlspecialchars($tokens['accent'], ENT_QUOTES, 'UTF-8') . ";\n"
        . '        --font-sans: ' . sanitizeCssFontStack($tokens['font_sans'], "'Inter', sans-serif") . ";\n"
        . '        --font-heading: ' . sanitizeCssFontStack($tokens['font_heading'], "'Outfit', 'Inter', sans-serif") . ";\n"
        . '        --font-heading-theme: ' . sanitizeCssFontStack($tokens['font_heading'], "'Outfit', 'Inter', sans-serif") . ";\n"
        . "    }\n"
        . ($extraCss !== '' ? "    {$extraCss}\n" : '')
        . '</style>';
}
}

if (!function_exists('siteOpenGraphLocale')) {
function siteOpenGraphLocale(): string {
    $configured = function_exists('getSetting') ? trim((string)getSetting('site_locale', '')) : '';
    if ($configured !== '' && $configured !== 'en_US') {
        return $configured;
    }
    $lang = class_exists('Lang')
        ? Lang::getLocale()
        : (function_exists('getSetting') ? trim((string)getSetting('default_language', 'en')) : 'en');
    return match (strtolower($lang)) {
        'hi' => 'hi_IN',
        'es' => 'es_ES',
        'fr' => 'fr_FR',
        'de' => 'de_DE',
        default => ($configured !== '' ? $configured : 'en_US'),
    };
}
}

if (!function_exists('getConfiguredGa4Id')) {
/**
 * Resolve configured GA4 Measurement ID while ignoring seeded G-XXXX placeholder values.
 */
function getConfiguredGa4Id(): string {
    foreach (['google_analytics_id', 'seo_ga_id'] as $key) {
        $val = trim((string) getSetting($key, ''));
        if ($val !== '' && !preg_match('/^G-X+$/i', $val)) {
            return $val;
        }
    }
    return '';
}
}



