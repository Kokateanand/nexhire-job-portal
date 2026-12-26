<!DOCTYPE html>
<html lang="<?= e(class_exists('Lang') ? Lang::getLocale() : 'en') ?>" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <!-- iPadOS & iOS Web App Capabilities -->
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="format-detection" content="telephone=no">
    <meta name="robots" content="noindex, nofollow">
    <?php
    $siteName = getSetting('site_name', APP_NAME);
    $rawTitle = $pageTitle ?? $title ?? 'Sign In';
    $displayTitle = formatPageTitle($rawTitle, 'Sign In');
    $customFavicon = getSetting('site_favicon');
    $faviconUrl = !empty($customFavicon) ? getSettingMediaUrl($customFavicon) : asset('images/favicon.svg');
    // SEO meta for auth pages
    $authMetaDesc = $metaDescription ?? $pageDescription ?? ('Sign in to your ' . $siteName . ' account to access your dashboard, jobs, and applications.');
    $authCanonical = rtrim(BASE_URL, '/') . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $authOGImage = getSetting('site_og_image') ? getSettingMediaUrl(getSetting('site_og_image')) : asset('images/og-share.webp');
    if (!empty($authOGImage) && !str_starts_with($authOGImage, 'http://') && !str_starts_with($authOGImage, 'https://')) {
        $authOGImage = (str_starts_with($authOGImage, '/') ? rtrim(BASE_URL, '/') . $authOGImage : rtrim(BASE_URL, '/') . '/' . $authOGImage);
    }
    $authOGImageSecure = str_replace('http://', 'https://', $authOGImage);
    $authTwitterRaw = getSetting('twitter_handle', getSetting('seo_twitter_handle', ''));
    $authTwitterHandle = !empty($authTwitterRaw) ? ('@' . ltrim($authTwitterRaw, '@')) : '';
    ?>
    <title><?= e($displayTitle) ?></title>
    <meta name="description" content="<?= e($authMetaDesc) ?>">
    <link rel="canonical" href="<?= e($authCanonical) ?>">
    
    <!-- Open Graph / Facebook / LinkedIn / WhatsApp -->
    <meta property="og:site_name" content="<?= e($siteName) ?>">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="<?= e(function_exists('siteOpenGraphLocale') ? siteOpenGraphLocale() : 'en_US') ?>">
    <meta property="og:url" content="<?= e($authCanonical) ?>">
    <meta property="og:title" content="<?= e($displayTitle) ?>">
    <meta property="og:description" content="<?= e($authMetaDesc) ?>">
    <meta property="og:image" content="<?= e($authOGImage) ?>">
    <meta property="og:image:secure_url" content="<?= e($authOGImageSecure) ?>">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:type" content="image/png">
    <meta property="og:image:alt" content="<?= e($displayTitle) ?>">
    
    <!-- Twitter Cards (X) -->
    <meta name="twitter:card" content="summary_large_image">
    <?php if (!empty($authTwitterHandle)): ?>
    <meta name="twitter:site" content="<?= e($authTwitterHandle) ?>">
    <meta name="twitter:creator" content="<?= e($authTwitterHandle) ?>">
    <?php endif; ?>
    <meta name="twitter:url" content="<?= e($authCanonical) ?>">
    <meta name="twitter:title" content="<?= e($displayTitle) ?>">
    <meta name="twitter:description" content="<?= e($authMetaDesc) ?>">
    <meta name="twitter:image" content="<?= e($authOGImage) ?>">
    <meta name="twitter:image:alt" content="<?= e($displayTitle) ?>">
    
    <?= renderFaviconTags() ?>
    <?php
    $themePrimary = getSetting('theme_primary_color', '#6C63FF');
    $themePrimaryDark = getSetting('theme_primary_dark', '#5A52E0');
    $themeAccent = getSetting('theme_accent_color', '#00D2D3');
    $rawFontSans = getSetting('font_family', getSetting('theme_font_family', "'Inter', -apple-system, BlinkMacSystemFont, sans-serif"));
    $rawFontHeading = getSetting('heading_font_family', getSetting('theme_heading_font_family', "'Outfit', 'Inter', sans-serif"));
    $themeFontFamily = function_exists('sanitizeCssFontStack') ? sanitizeCssFontStack((string)$rawFontSans, "'Inter', sans-serif") : "'Inter', sans-serif";
    $themeHeadingFontFamily = function_exists('sanitizeCssFontStack') ? sanitizeCssFontStack((string)$rawFontHeading, "'Outfit', 'Inter', sans-serif") : "'Outfit', 'Inter', sans-serif";
    $pwaThemeColor = trim((string)getSetting('pwa_theme_color', '')) ?: $themePrimary;
    ?>
    <meta name="theme-color" content="<?= e($pwaThemeColor) ?>">
    <style id="dynamic-theme-customization" nonce="<?= cspNonce() ?>">
        :root {
            --primary: <?= e($themePrimary) ?>;
            --primary-hover: <?= e($themePrimaryDark) ?>;
            --accent: <?= e($themeAccent) ?>;
            --font-sans: <?= $themeFontFamily ?>;
            --font-heading: <?= $themeHeadingFontFamily ?>;
            --font-heading-theme: <?= $themeHeadingFontFamily ?>;
        }
        .fas,.far,.fab,.fa{display:inline-block;min-width:1em}
    </style>
    
    <!-- CSRF Token -->
    <meta name="csrf-token" content="<?= csrf_token() ?>">
    <meta name="base-url" content="<?= BASE_URL ?>">
    
    <!-- Theme Initializer script (avoid page flash) -->
    <script nonce="<?= cspNonce() ?>">
        (function() {
            document.documentElement.setAttribute('data-theme', 'light');
        })();
    </script>

    <?php
    $authUriPath = '/' . trim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
    $authAdminSlug = '/' . ltrim((string)getSetting('admin_login_path', 'admin-login'), '/');
    $isAuthRegisterRoute = str_starts_with($authUriPath, '/register');
    $isAuthLoginRoute = ($authUriPath === '/login' || $authUriPath === '/seeker/login' || $authUriPath === '/recruiter/login');
    $isAuthAdminRoute = ($authUriPath === $authAdminSlug || $authUriPath === '/admin/login');
    ?>
    <!-- Lean Synchronous Auth CSS (46 KB vs 180 KB Baseline); Defer Icon/Widget/Webfont Stylesheets -->
    <style id="critical-css" nonce="<?= cspNonce() ?>">.fas,.far,.fab,.fa{display:inline-block;min-width:1em}</style>
    <script nonce="<?= cspNonce() ?>">window._nhActionQueue=window._nhActionQueue||[];window.NexHireActions=window.NexHireActions||{register:function(n,f){window._nhActionQueue.push([n,f]);},has:function(){return false;}};</script>
    <link rel="stylesheet" href="<?= asset('css/auth.css') ?>">
    <?php if (!$isAuthLoginRoute && $authUriPath !== '/forgot-password'): ?>
    <link rel="stylesheet" href="<?= asset('css/utilities.css') ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= asset('css/fa-core.css') ?>" media="print" data-async-style="font" data-fa-core="1" data-full-fa-href="<?= e(asset('vendor/fontawesome/css/all.min.css')) ?>">
    <?php if (canShowWidget('site_search_modal')): ?>
    <link rel="stylesheet" href="<?= asset('css/widgets.css') ?>" media="print" data-async-style="font">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= asset('css/print.css') ?>" media="print">
    <noscript>
        <link rel="stylesheet" href="<?= asset('vendor/fontawesome/css/all.min.css') ?>">
        <?php if (canShowWidget('site_search_modal')): ?>
        <link rel="stylesheet" href="<?= asset('css/widgets.css') ?>">
        <?php endif; ?>
    </noscript>

    <!-- Self-Hosted Core Typography (Zero External Render-Block, Zero FOUT CLS) -->
    <?= function_exists('renderDynamicGoogleFontsLink') ? renderDynamicGoogleFontsLink(true, 'swap', 'webfont') : '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Outfit:wght@400;500;600;700;800&display=swap" media="print" data-async-style="webfont">' ?>
    <?php
    $consent = $_COOKIE['cookie_consent_accepted'] ?? '';
    $activeClarityId = getSetting('clarity_project_id') ?: getSetting('seo_clarity_project_id', '');
    if (!empty($activeClarityId)):
    ?>
    <script nonce="<?= cspNonce() ?>">window.nexhireClarityId = '<?= e($activeClarityId) ?>';</script>
    <?php if ($consent === 'all' && canShowWidget('analytics')): ?>
    <!-- Microsoft Clarity Analytics (Heatmaps & Session Recordings) -->
    <script type="text/javascript" nonce="<?= cspNonce() ?>">
        (function(c,l,a,r,i,t,y){
            c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};
            t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;
            y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);
        })(window, document, "clarity", "script", "<?= e($activeClarityId) ?>");
    </script>
    <?php endif; endif; ?>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/csp-delegated.js') ?>" defer></script>
    <?php
    $isAdminSessionForScripts = class_exists('Session') && Session::isLoggedIn() && strtolower((string)(Session::userRole() ?? Session::get('role') ?? '')) === 'admin';
    if (class_exists(\App\Core\SettingsRegistry::class)) {
        echo \App\Core\SettingsRegistry::renderCustomScripts('header', $isAdminSessionForScripts);
    }
    ?>
</head>
<body class="auth-layout-body">
    <?php include VIEWS_PATH . '/shared/loading_bar.php'; ?>
    <a href="#main-auth-content" class="skip-to-content">Skip to main content</a>
    <!-- Screen reader status announcer for accessible dynamic updates -->
    <div id="a11y-status-announcer" class="sr-only" role="status" aria-live="polite" aria-atomic="true"></div>
    <header class="auth-topbar">
        <div class="auth-topbar-inner">
            <a href="<?= url('/') ?>" class="auth-brand">
                <?= renderSiteLogo('nav') ?>
            </a>
            <div class="auth-topbar-right">
                <?php if (Session::isLoggedIn()): ?>
                    <span>Signed in? <a href="<?= url('/dashboard') ?>">Go to Dashboard</a></span>
                <?php elseif ($isAuthRegisterRoute): ?>
                    <span>Already Registered? <a href="<?= url('/login') ?>">Login</a> here</span>
                <?php elseif ($isAuthLoginRoute): ?>
                    <span>New to <?= e($siteName) ?>? <a href="<?= url('/register') ?>">Register</a> for free</span>
                <?php elseif ($isAuthAdminRoute): ?>
                    <span>Public portal? <a href="<?= url('/login') ?>">User Login</a></span>
                <?php else: ?>
                    <span>Back to <a href="<?= url('/login') ?>">Login</a></span>
                <?php endif; ?>
            </div>
        </div>
    </header>
    <main class="auth-page" id="main-auth-content" tabindex="-1">
        <div class="auth-container <?= !empty($authContainerClass) ? e($authContainerClass) : '' ?>">
            <?php $authFlashes = Session::hasFlash() ? Session::getFlash() : []; ?>
            <?php if (!empty($authFlashes)): ?>
            <div class="auth-flash-stack" id="authFlashBannerStack" role="region" aria-label="Status Messages" aria-live="polite" aria-atomic="true">
                <?php foreach ($authFlashes as $type => $messages): ?>
                    <?php foreach ((array)$messages as $msg): ?>
                    <div class="auth-flash-banner alert-<?= e($type) ?>" role="<?= $type === 'error' ? 'alert' : 'status' ?>">
                        <i class="alert-icon fas <?= match($type) { 'success'=>'fa-check-circle','error'=>'fa-exclamation-circle','warning'=>'fa-exclamation-triangle',default=>'fa-info-circle' } ?>" aria-hidden="true"></i>
                        <span class="auth-flash-msg"><?= e($msg) ?></span>
                        <button type="button" class="auth-flash-close" data-dismiss="auth-banner" aria-label="Dismiss notification">&times;</button>
                    </div>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <div class="toast-container" id="toastContainer" role="region" aria-label="Notifications" aria-live="polite" aria-atomic="true"></div>
            
            <?= $content ?>
        </div>
    </main>

    <footer class="auth-bottom-legal" aria-label="Legal &amp; Support Links">
        <div class="auth-bottom-legal-inner">
            <div class="auth-legal-links">
                <a href="<?= url('/about') ?>">About Us</a>
                <span class="auth-legal-sep" aria-hidden="true"></span>
                <a href="<?= url('/contact') ?>">Contact Us</a>
                <span class="auth-legal-sep" aria-hidden="true"></span>
                <a href="<?= url('/faqs') ?>">FAQs</a>
                <span class="auth-legal-sep" aria-hidden="true"></span>
                <a href="<?= url('/terms') ?>">Terms and Conditions</a>
                <span class="auth-legal-sep" aria-hidden="true"></span>
                <a href="<?= url('/privacy') ?>">Privacy Policy</a>
            </div>
            <div class="auth-legal-copy">All rights reserved &copy; <?= date('Y') ?> <?= e($siteName) ?></div>
        </div>
    </footer>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/app.js') ?>" defer></script>
    <?php if ($isAuthRegisterRoute): ?>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/modules/forms.js') ?>" data-chunk="forms" defer></script>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/modules/modern-select.js') ?>" data-chunk="modern-select" defer></script>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/modules/lazyload.js') ?>" data-chunk="lazyload" defer></script>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/location-selector.js') ?>" defer></script>
    <?php endif; ?>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/auth.js') ?>" defer></script>
    <script nonce="<?= cspNonce() ?>">window.NEXHIRE_PWA_ENABLED = <?= (!class_exists('WebPushService') || WebPushService::isPwaEnabled()) ? 'true' : 'false' ?>; window.NEXHIRE_PWA_OFFLINE_CACHE = <?= (!class_exists('WebPushService') || WebPushService::isOfflineCacheEnabled()) ? 'true' : 'false' ?>; window.NEXHIRE_PUSH_ENABLED = <?= (!class_exists('WebPushService') || WebPushService::isEnabled()) ? 'true' : 'false' ?>; window.APP_SITE_NAME = <?= json_encode(getSetting('site_name', APP_NAME)) ?>; window.APP_PWA_THEME_COLOR = <?= json_encode($pwaThemeColor) ?>; window.APP_PWA_ICON = <?= json_encode(class_exists('WebPushService') ? WebPushService::getDefaultPushIcon() : asset('android-chrome-192x192.png')) ?>;</script>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/modules/pwa.js') ?>" defer></script>
    <?php if (canShowWidget('site_search_modal')): ?>
        <?php include VIEWS_PATH . '/shared/site_search_modal.php'; ?>
    <?php endif; ?>
    <?php if (canShowWidget('back_to_top')): ?>
        <?php include VIEWS_PATH . '/shared/back_to_top.php'; ?>
    <?php endif; ?>
    <?php include VIEWS_PATH . '/shared/cookie_consent.php'; ?>
    <script nonce="<?= cspNonce() ?>">
    window.nexhireResetCaptchas = function() {
        try {
            if (window.grecaptcha && typeof window.grecaptcha.reset === 'function') {
                document.querySelectorAll('.g-recaptcha').forEach(function(el, idx) {
                    try { window.grecaptcha.reset(idx); } catch (e) {}
                });
                try { window.grecaptcha.reset(); } catch (e) {}
            }
        } catch (e) {}
        try {
            if (window.turnstile && typeof window.turnstile.reset === 'function') {
                document.querySelectorAll('.cf-turnstile').forEach(function(el) {
                    try { window.turnstile.reset(el); } catch (e) {}
                });
                try { window.turnstile.reset(); } catch (e) {}
            }
        } catch (e) {}
    };
    </script>
    <?php
    if (class_exists(\App\Core\SettingsRegistry::class)) {
        echo \App\Core\SettingsRegistry::renderCustomScripts('footer', !empty($isAdminSessionForScripts));
    }
    ?>
</body>
</html>
