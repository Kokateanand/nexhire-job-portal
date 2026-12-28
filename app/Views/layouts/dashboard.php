<!DOCTYPE html>
<html lang="<?= e(class_exists('Lang') ? Lang::getLocale() : 'en') ?>" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <!-- iPadOS & iOS Web App Capabilities -->
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="format-detection" content="telephone=no">
    <?php
    $siteName = getSetting('site_name', APP_NAME);
    $rawTitle = $pageTitle ?? $title ?? $headerTitle ?? 'Dashboard';
    $displayTitle = formatPageTitle($rawTitle, 'Dashboard');
    $customFavicon = getSetting('site_favicon');
    $faviconUrl = !empty($customFavicon) ? getSettingMediaUrl($customFavicon) : asset('images/favicon.svg');
    $dashMetaDesc = $metaDescription ?? ($displayTitle . ' - Manage your account, applications, and career profile on ' . $siteName . '.');
    $dashCanonical = rtrim(BASE_URL, '/') . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $dashShareImg = getSetting('site_og_image') ? getSettingMediaUrl(getSetting('site_og_image')) : asset('images/og-share.webp');
    if (!empty($dashShareImg) && !str_starts_with($dashShareImg, 'http://') && !str_starts_with($dashShareImg, 'https://')) {
        $dashShareImg = (str_starts_with($dashShareImg, '/') ? rtrim(BASE_URL, '/') . $dashShareImg : rtrim(BASE_URL, '/') . '/' . $dashShareImg);
    }
    $dashShareImgSecure = str_replace('http://', 'https://', $dashShareImg);
    ?>
    <title><?= e($displayTitle) ?></title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="description" content="<?= e($dashMetaDesc) ?>">
    <link rel="canonical" href="<?= e($dashCanonical) ?>">
    
    <!-- Open Graph / Facebook -->
    <meta property="og:site_name" content="<?= e($siteName) ?>">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="<?= e(function_exists('siteOpenGraphLocale') ? siteOpenGraphLocale() : 'en_US') ?>">
    <meta property="og:url" content="<?= e($dashCanonical) ?>">
    <meta property="og:title" content="<?= e($displayTitle) ?>">
    <meta property="og:description" content="<?= e($dashMetaDesc) ?>">
    <meta property="og:image" content="<?= e($dashShareImg) ?>">
    <meta property="og:image:secure_url" content="<?= e($dashShareImgSecure) ?>">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:type" content="image/png">
    
    <!-- Twitter -->
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="<?= e($displayTitle) ?>">
    <meta name="twitter:description" content="<?= e($dashMetaDesc) ?>">
    <meta name="twitter:image" content="<?= e($dashShareImg) ?>">
    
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
    </style>
    
    <!-- Theme Initializer script (avoid page flash) -->
    <script nonce="<?= cspNonce() ?>">
        (function() {
            var savedTheme = 'light';
            try { savedTheme = localStorage.getItem('nexhire_theme') || 'light'; } catch(e){}
            document.documentElement.setAttribute('data-theme', savedTheme);
        })();
    </script>
    <?= renderInitialStateScript() ?>

    <!-- Core Stylesheets First; Non-Critical Icon/Widget/Webfont Sheets Load Non-Blocking -->
    <style id="critical-css" nonce="<?= cspNonce() ?>">.fas,.far,.fab,.fa{display:inline-block;min-width:1em}</style>
    <link rel="stylesheet" href="<?= asset('css/style.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/dashboard.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/responsive.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/utilities.css') ?>">
    <?php if (!empty($extraCss)): foreach ($extraCss as $css): ?>
    <link rel="stylesheet" href="<?= e(asset('css/' . $css)) ?>">
    <?php endforeach; endif; ?>
    <link rel="stylesheet" href="<?= asset('css/fa-core.css') ?>" media="print" data-async-style="font" data-fa-core="1" data-full-fa-href="<?= e(asset('vendor/fontawesome/css/all.min.css')) ?>">
    <link rel="stylesheet" href="<?= asset('css/ui-deferred.css') ?>" media="print" data-async-style="font">
    <?php if (canShowWidget('chatbot') || canShowWidget('site_search_modal')): ?>
    <link rel="stylesheet" href="<?= asset('css/widgets.css') ?>" media="print" data-async-style="font">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= asset('css/print.css') ?>" media="print">
    <noscript>
        <link rel="stylesheet" href="<?= asset('vendor/fontawesome/css/all.min.css') ?>">
        <link rel="stylesheet" href="<?= asset('css/ui-deferred.css') ?>">
        <?php if (canShowWidget('chatbot') || canShowWidget('site_search_modal')): ?>
        <link rel="stylesheet" href="<?= asset('css/widgets.css') ?>">
        <?php endif; ?>
    </noscript>

    <!-- Self-Hosted Core Typography (Zero External Render-Block, Zero FOUT CLS) -->
    <?= function_exists('renderDynamicGoogleFontsLink') ? renderDynamicGoogleFontsLink(true, 'swap', 'webfont') : '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Outfit:wght@400;500;600;700;800&display=swap" media="print" data-async-style="webfont">' ?>
    <meta name="csrf-token" content="<?= csrf_token() ?>">
    <meta name="base-url" content="<?= BASE_URL ?>">
    <?php
    $isAdminDash = class_exists('Session') && Session::userRole() === ROLE_ADMIN;
    $consent = $_COOKIE['cookie_consent_accepted'] ?? '';
    $activeClarityId = getSetting('clarity_project_id') ?: getSetting('seo_clarity_project_id', '');
    if (!$isAdminDash && !empty($activeClarityId)):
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
    <script nonce="<?= cspNonce() ?>">window._nhActionQueue=window._nhActionQueue||[];window.NexHireActions=window.NexHireActions||{register:function(n,f){window._nhActionQueue.push([n,f]);},has:function(){return false;}};</script>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/csp-delegated.js') ?>"></script>
    <?php
    $isAdminSessionForScripts = class_exists('Session') && Session::isLoggedIn() && strtolower((string)(Session::userRole() ?? Session::get('role') ?? '')) === 'admin';
    if (class_exists(\App\Core\SettingsRegistry::class)) {
        echo \App\Core\SettingsRegistry::renderCustomScripts('header', $isAdminSessionForScripts);
    }
    ?>
</head>
<body>
    <?php include VIEWS_PATH . '/shared/loading_bar.php'; ?>
    <?php include VIEWS_PATH . '/shared/scroll_progress_bar.php'; ?>
    <a href="#main-dashboard-content" class="skip-to-content">Skip to main content</a>
    <div id="a11y-status-announcer" class="sr-only" role="status" aria-live="polite" aria-atomic="true"></div>
<?php
// Profile completeness defaults (authoritatively prepared by Controller)
$showCompletenessWarning = $showCompletenessWarning ?? false;
$completenessPct = $completenessPct ?? 100;
$completenessLink = $completenessLink ?? '';
?>
    <script nonce="<?= cspNonce() ?>">
        (function() {
            const collapsed = localStorage.getItem('nexhire_sidebar_collapsed') === '1';
            if (collapsed && window.innerWidth > 768) {
                document.body.classList.add('sidebar-collapsed');
            }
        })();
    </script>
    <!-- Universal Top Navbar -->
    <?php $layoutContext = 'dashboard'; include VIEWS_PATH . '/shared/header.php'; ?>
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <div class="dashboard-layout">
        <!-- Sidebar -->
        <aside class="sidebar" id="sidebar">
            <?php
            $role = Session::userRole() ?: Session::get('user_role') ?: Session::get('role');
            if (empty($role)) {
                if (!empty($isRecruiter) || !empty($isRecruiterView) || ($userRole ?? '') === ROLE_RECRUITER) {
                    $role = ROLE_RECRUITER;
                } elseif (!empty($isSeeker) || !empty($isSeekerView) || ($userRole ?? '') === ROLE_JOBSEEKER) {
                    $role = ROLE_JOBSEEKER;
                } else {
                    $role = ROLE_JOBSEEKER;
                }
            }
            ?>
            <div class="sidebar-profile">
                <button type="button" class="sidebar-close-btn hide-on-desktop" id="sidebarCloseBtn" aria-label="Close sidebar">
                    <i class="fas fa-times"></i>
                </button>
                <div class="sidebar-avatar">
                    <?php if (Session::get('user_photo')): ?>
                        <img loading="lazy" decoding="async" src="<?= asset('uploads/' . Session::get('user_photo')) ?>" alt="<?= e(Session::get('user_name', 'User')) ?> profile photo" width="48" height="48">
                    <?php else: ?>
                        <?= e(getInitials(Session::get('user_name', 'U'))) ?>
                    <?php endif; ?>
                </div>
                <div class="sidebar-name"><?= e(Session::get('user_name', 'User')) ?></div>
                <?php
                $displayRoleLabel = ucfirst($role ?: 'User');
                if ($role === ROLE_ADMIN && class_exists('AdminScopeService')) {
                    $aCtx = AdminScopeService::getAdminContext();
                    $displayRoleLabel = ucwords(str_replace('_', ' ', (string)($aCtx['role'] ?? 'super_admin')));
                } elseif ($role === ROLE_RECRUITER && class_exists('TeamAccessService') && TeamAccessService::isEnabled() && Session::userId()) {
                    $tCtx = TeamAccessService::getMemberContext((int)Session::userId());
                    if ($tCtx && !empty($tCtx['team_role']) && $tCtx['team_role'] !== 'owner') {
                        $displayRoleLabel = 'Recruiter · ' . TeamAccessService::getRoleLabel((string)$tCtx['team_role']);
                    }
                }
                ?>
                <div class="sidebar-role"><?= e($displayRoleLabel) ?></div>
            </div>
            
            <nav class="sidebar-nav">
                <?php if ($role === ROLE_JOBSEEKER): ?>
                    <?php foreach (getMenusByGroup('seeker_dashboard') as $menu): ?>
                        <?php if (strpos($menu['link_path'], '#section:') === 0): ?>
                            <div class="sidebar-section-title"><?= e($menu['label']) ?></div>
                        <?php else: ?>
                            <a href="<?= e(url($menu['link_path'])) ?>" class="sidebar-link <?= isActive($menu['link_path']) ? 'active' : '' ?>">
                                <?php if (!empty($menu['icon_class'])): ?><i class="<?= e($menu['icon_class']) ?>"></i> <?php endif; ?><?= e($menu['label']) ?>
                                <?php if (str_contains($menu['link_path'], '/messages')): ?><span class="badge badge-primary messages-unread-badge nh-sidebar-msg-badge">0</span><?php endif; ?>
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    
                <?php elseif ($role === ROLE_RECRUITER): ?>
                    <?php foreach (getMenusByGroup('recruiter_dashboard') as $menu): ?>
                        <?php if (strpos($menu['link_path'], '#section:') === 0): ?>
                            <div class="sidebar-section-title"><?= e($menu['label']) ?></div>
                        <?php else: ?>
                            <a href="<?= e(url($menu['link_path'])) ?>" class="sidebar-link <?= isActive($menu['link_path']) ? 'active' : '' ?>">
                                <?php if (!empty($menu['icon_class'])): ?><i class="<?= e($menu['icon_class']) ?>"></i> <?php endif; ?><?= e($menu['label']) ?>
                                <?php if (str_contains($menu['link_path'], '/messages')): ?><span class="badge badge-primary messages-unread-badge nh-sidebar-msg-badge">0</span><?php endif; ?>
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    
                <?php elseif ($role === ROLE_ADMIN): ?>
                    <?php
                    $canAdminSee = static function (string $path, string|array|null $modules = null): bool {
                        if (function_exists('canViewSidebarLink')) {
                            return canViewSidebarLink($path, $modules, 'all', 'admin_dashboard');
                        }
                        if ($modules === null || !class_exists('AdminScopeService', false)) {
                            return true;
                        }
                        foreach ((array)$modules as $m) {
                            if (AdminScopeService::canAccessModule((string)$m)) {
                                return true;
                            }
                        }
                        return false;
                    };
                    $showMgmtSection = $canAdminSee('/admin/users', 'users')
                        || $canAdminSee('/admin/jobs', 'jobs')
                        || $canAdminSee('/admin/jobs/create', 'jobs')
                        || $canAdminSee('/admin/scrapers', 'scrapers')
                        || $canAdminSee('/admin/companies', ['companies', 'verification'])
                        || $canAdminSee('/admin/teams', ['companies', 'verification'])
                        || $canAdminSee('/admin/categories', ['cms', 'jobs'])
                        || $canAdminSee('/admin/locations', 'locations')
                        || $canAdminSee('/admin/reviews', 'reviews')
                        || $canAdminSee('/admin/fraud-reports', 'fraud')
                        || $canAdminSee('/admin/ads', 'ads');
                    $showCmsSection = $canAdminSee('/admin/cms/blogs', 'cms')
                        || $canAdminSee('/admin/cms/faqs', 'cms')
                        || $canAdminSee('/admin/menus', 'cms')
                        || $canAdminSee('/admin/cms/pages', 'cms')
                        || $canAdminSee('/admin/seo/dashboard', ['seo', 'cms'])
                        || $canAdminSee('/admin/media', 'media')
                        || $canAdminSee('/admin/communities', 'cms')
                        || $canAdminSee('/admin/interview-questions', 'cms');
                    $showCommSection = $canAdminSee('/messages', ['contacts', 'users'])
                        || $canAdminSee('/admin/chatbot-feedback', 'chatbot')
                        || $canAdminSee('/admin/email-queue', ['system', 'settings'])
                        || $canAdminSee('/admin/job-alerts', ['jobs', 'users'])
                        || $canAdminSee('/admin/messages-monitor', ['contacts', 'fraud']);
                    $showInsightsSection = $canAdminSee('/admin/reports', 'reports')
                        || $canAdminSee('/admin/reports?tab=financial', 'reports')
                        || $canAdminSee('/admin/hiring-reports', 'hiring')
                        || $canAdminSee('/admin/subscriptions', ['subscriptions', 'billing'])
                        || $canAdminSee('/admin/activity-log', ['system', 'reports', 'users']);
                    $showSystemSection = $canAdminSee('/admin/llm', ['llm', 'settings'])
                        || $canAdminSee('/admin/data-exchange', ['system', 'maintenance'])
                        || $canAdminSee('/admin/customization', ['settings', 'cms'])
                        || $canAdminSee('/admin/maintenance', ['maintenance', 'system'])
                        || $canAdminSee('/admin/profile', null)
                        || $canAdminSee('/admin/security', ['system', 'settings']);
                    ?>
                    <?php if ($canAdminSee('/admin/dashboard', 'dashboard')): ?>
                    <div class="sidebar-section-title">Overview</div>
                    <a href="<?= url('/admin/dashboard') ?>" class="sidebar-link <?= isActive('/admin/dashboard') ? 'active' : '' ?>"><i class="fas fa-th-large"></i> Dashboard</a>
                    <?php endif; ?>

                    <?php if ($showMgmtSection): ?>
                    <div class="sidebar-section-title">Management</div>
                    <?php if ($canAdminSee('/admin/users', 'users')): ?>
                    <a href="<?= url('/admin/users') ?>" class="sidebar-link <?= isActive('/admin/users') ? 'active' : '' ?>"><i class="fas fa-users"></i> Users</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/jobs', 'jobs')): ?>
                    <a href="<?= url('/admin/jobs') ?>" class="sidebar-link <?= isActive('/admin/jobs') ? 'active' : '' ?>"><i class="fas fa-briefcase"></i> Jobs</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/jobs/create', 'jobs')): ?>
                    <a href="<?= url('/admin/jobs/create') ?>" class="sidebar-link nh-sidebar-sublink <?= isActive('/admin/jobs/create') ? 'active' : '' ?>"><i class="fas fa-plus-circle"></i> Post Job</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/scrapers', 'scrapers')): ?>
                    <a href="<?= url('/admin/scrapers') ?>" class="sidebar-link nh-sidebar-sublink <?= isActive('/admin/scrapers') ? 'active' : '' ?>"><i class="fas fa-spider"></i> Job Scrapers</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/companies', ['companies', 'verification'])): ?>
                    <a href="<?= url('/admin/companies') ?>" class="sidebar-link <?= isActive('/admin/companies') ? 'active' : '' ?>"><i class="fas fa-building"></i> Companies &amp; KYC</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/teams', ['companies', 'verification'])): ?>
                    <a href="<?= url('/admin/teams') ?>" class="sidebar-link <?= isActive('/admin/teams') ? 'active' : '' ?>"><i class="fas fa-users-cog"></i> Company Teams</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/categories', ['cms', 'jobs'])): ?>
                    <a href="<?= url('/admin/categories') ?>" class="sidebar-link <?= isActive('/admin/categories') ? 'active' : '' ?>"><i class="fas fa-tags"></i> Categories</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/locations', 'locations')): ?>
                    <a href="<?= url('/admin/locations') ?>" class="sidebar-link <?= isActive('/admin/locations') ? 'active' : '' ?>"><i class="fas fa-map-marker-alt"></i> Locations</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/reviews', 'reviews')): ?>
                    <a href="<?= url('/admin/reviews') ?>" class="sidebar-link <?= isActive('/admin/reviews') ? 'active' : '' ?>"><i class="fas fa-star"></i> Company Reviews</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/fraud-reports', 'fraud')): ?>
                    <a href="<?= url('/admin/fraud-reports') ?>" class="sidebar-link <?= isActive('/admin/fraud-reports') ? 'active' : '' ?>"><i class="fas fa-shield-virus"></i> Fraud Reports</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/ads', 'ads')): ?>
                    <a href="<?= url('/admin/ads') ?>" class="sidebar-link <?= isActive('/admin/ads') ? 'active' : '' ?>"><i class="fas fa-ad"></i> Ads &amp; Promotions</a>
                    <?php endif; ?>
                    <?php endif; ?>

                    <?php if ($showCmsSection): ?>
                    <div class="sidebar-section-title">CMS &amp; Campaigns</div>
                    <?php if ($canAdminSee('/admin/cms/blogs', 'cms')): ?>
                    <div class="sidebar-dropdown">
                        <a href="#" data-csp-click="toggleSidebarSubmenu" data-csp-prevent="1" data-csp-args='["__THIS__"]' class="sidebar-link sidebar-link-with-sub <?= isActiveGroup(['/admin/cms/blogs', '/admin/cms/blogs/create', '/admin/cms/blogs/categories']) ? 'active open' : '' ?>">
                            <span class="nh-d-flex nh-ai-center nh-gap-12">
                                <i class="fas fa-blog"></i> Blogs &amp; Posts
                            </span>
                            <i class="fas fa-chevron-right submenu-arrow"></i>
                        </a>
                        <div class="sidebar-submenu<?= isActiveGroup(['/admin/cms/blogs', '/admin/cms/blogs/create', '/admin/cms/blogs/categories']) ? ' is-open' : '' ?>">
                            <a href="<?= url('/admin/cms/blogs') ?>" class="sidebar-submenu-link <?= isActive('/admin/cms/blogs') ? 'active' : '' ?>"><i class="fas fa-list"></i> All Posts</a>
                            <a href="<?= url('/admin/cms/blogs/create') ?>" class="sidebar-submenu-link <?= isActive('/admin/cms/blogs/create') ? 'active' : '' ?>"><i class="fas fa-plus"></i> Write Post</a>
                            <a href="<?= url('/admin/cms/blogs/categories') ?>" class="sidebar-submenu-link <?= isActive('/admin/cms/blogs/categories') ? 'active' : '' ?>"><i class="fas fa-tags"></i> Categories</a>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($canAdminSee('/admin/cms/faqs', 'cms')): ?>
                    <div class="sidebar-dropdown">
                        <a href="#" data-csp-click="toggleSidebarSubmenu" data-csp-prevent="1" data-csp-args='["__THIS__"]' class="sidebar-link sidebar-link-with-sub <?= isActiveGroup(['/admin/cms/faqs', '/admin/cms/faqs/create', '/admin/cms/faqs/categories']) ? 'active open' : '' ?>">
                            <span class="nh-d-flex nh-ai-center nh-gap-12">
                                <i class="fas fa-question-circle"></i> FAQs Help Desk
                            </span>
                            <i class="fas fa-chevron-right submenu-arrow"></i>
                        </a>
                        <div class="sidebar-submenu<?= isActiveGroup(['/admin/cms/faqs', '/admin/cms/faqs/create', '/admin/cms/faqs/categories']) ? ' is-open' : '' ?>">
                            <a href="<?= url('/admin/cms/faqs') ?>" class="sidebar-submenu-link <?= isActive('/admin/cms/faqs') ? 'active' : '' ?>"><i class="fas fa-list"></i> All FAQs</a>
                            <a href="<?= url('/admin/cms/faqs/create') ?>" class="sidebar-submenu-link <?= isActive('/admin/cms/faqs/create') ? 'active' : '' ?>"><i class="fas fa-plus"></i> Add FAQ</a>
                            <a href="<?= url('/admin/cms/faqs/categories') ?>" class="sidebar-submenu-link <?= isActive('/admin/cms/faqs/categories') ? 'active' : '' ?>"><i class="fas fa-tags"></i> Categories</a>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/menus', 'cms')): ?>
                    <a href="<?= url('/admin/menus') ?>" class="sidebar-link <?= isActive('/admin/menus') ? 'active' : '' ?>"><i class="fas fa-bars"></i> Navigation Menus</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/cms/pages', 'cms')): ?>
                    <a href="<?= url('/admin/cms/pages') ?>" class="sidebar-link <?= isActiveGroup(['/admin/cms/pages', '/admin/cms/pages/create', '/admin/cms/pages/edit']) ? 'active' : '' ?>"><i class="fas fa-file-signature"></i> Pages &amp; Legal CMS</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/seo/dashboard', ['seo', 'cms'])): ?>
                    <div class="sidebar-dropdown">
                        <a href="#" data-csp-click="toggleSidebarSubmenu" data-csp-prevent="1" data-csp-args='["__THIS__"]' class="sidebar-link sidebar-link-with-sub <?= isActiveGroup(['/admin/seo', '/admin/seo/dashboard', '/admin/seo/pages', '/admin/seo/sitemap', '/admin/seo/robots', '/admin/seo/schema', '/admin/seo/report', '/admin/seo/redirects']) ? 'active open' : '' ?>">
                            <span class="nh-d-flex nh-ai-center nh-gap-12">
                                <i class="fas fa-search-location"></i> SEO Management
                            </span>
                            <i class="fas fa-chevron-right submenu-arrow"></i>
                        </a>
                        <div class="sidebar-submenu<?= isActiveGroup(['/admin/seo', '/admin/seo/dashboard', '/admin/seo/pages', '/admin/seo/sitemap', '/admin/seo/robots', '/admin/seo/schema', '/admin/seo/report', '/admin/seo/indexing', '/admin/seo/integrations', '/admin/seo/search-engines', '/admin/seo/audit', '/admin/seo/performance', '/admin/seo/analytics', '/admin/seo/keywords', '/admin/seo/competitors', '/admin/seo/local', '/admin/seo/alerts', '/admin/seo/reports', '/admin/seo/redirects']) ? ' is-open' : '' ?>">
                            <a href="<?= url('/admin/seo/dashboard') ?>" class="sidebar-submenu-link <?= (isActive('/admin/seo') || isActive('/admin/seo/dashboard')) ? 'active' : '' ?>"><i class="fas fa-tachometer-alt"></i> SEO Dashboard</a>
                            <a href="<?= url('/admin/seo/pages') ?>" class="sidebar-submenu-link <?= (isActive('/admin/seo/pages') || isActive('/admin/seo/pages/edit')) ? 'active' : '' ?>"><i class="fas fa-file-alt"></i> Page SEO Manager</a>
                            <a href="<?= url('/admin/seo/redirects') ?>" class="sidebar-submenu-link <?= isActive('/admin/seo/redirects') ? 'active' : '' ?>"><i class="fas fa-random"></i> 404s &amp; Redirects</a>
                            <a href="<?= url('/admin/seo/search-engines') ?>" class="sidebar-submenu-link <?= isActive('/admin/seo/search-engines') ? 'active' : '' ?>"><i class="fas fa-network-wired"></i> Multi-Search Engines (16)</a>
                            <a href="<?= url('/admin/seo/alerts') ?>" class="sidebar-submenu-link <?= isActive('/admin/seo/alerts') ? 'active' : '' ?>"><i class="fas fa-bell"></i> Alerts &amp; Automation</a>
                            <a href="<?= url('/admin/seo/reports') ?>" class="sidebar-submenu-link <?= isActive('/admin/seo/reports') ? 'active' : '' ?>"><i class="fas fa-file-export"></i> Executive Reports (PDF/CSV)</a>
                            <a href="<?= url('/admin/seo/keywords') ?>" class="sidebar-submenu-link <?= isActive('/admin/seo/keywords') ? 'active' : '' ?>"><i class="fas fa-key"></i> Keywords &amp; SERP</a>
                            <a href="<?= url('/admin/seo/competitors') ?>" class="sidebar-submenu-link <?= isActive('/admin/seo/competitors') ? 'active' : '' ?>"><i class="fas fa-users-slash"></i> Competitor Gaps</a>
                            <a href="<?= url('/admin/seo/local') ?>" class="sidebar-submenu-link <?= isActive('/admin/seo/local') ? 'active' : '' ?>"><i class="fas fa-map-marker-alt"></i> Local SEO &amp; NAP</a>
                            <a href="<?= url('/admin/seo/performance') ?>" class="sidebar-submenu-link <?= isActive('/admin/seo/performance') ? 'active' : '' ?>"><i class="fas fa-tachometer-alt"></i> Performance &amp; Vitals</a>
                            <a href="<?= url('/admin/seo/analytics') ?>" class="sidebar-submenu-link <?= isActive('/admin/seo/analytics') ? 'active' : '' ?>"><i class="fas fa-chart-pie"></i> Search &amp; Traffic Analytics</a>
                            <a href="<?= url('/admin/seo/audit') ?>" class="sidebar-submenu-link <?= isActive('/admin/seo/audit') ? 'active' : '' ?>"><i class="fas fa-stethoscope"></i> Technical SEO Audit</a>
                            <a href="<?= url('/admin/seo/indexing') ?>" class="sidebar-submenu-link <?= isActive('/admin/seo/indexing') ? 'active' : '' ?>"><i class="fas fa-paper-plane"></i> Indexing Queue &amp; Inspect</a>
                            <a href="<?= url('/admin/seo/sitemap') ?>" class="sidebar-submenu-link <?= isActive('/admin/seo/sitemap') ? 'active' : '' ?>"><i class="fas fa-sitemap"></i> XML Sitemap</a>
                            <a href="<?= url('/admin/seo/robots') ?>" class="sidebar-submenu-link <?= isActive('/admin/seo/robots') ? 'active' : '' ?>"><i class="fas fa-robot"></i> Robots.txt</a>
                            <a href="<?= url('/admin/seo/schema') ?>" class="sidebar-submenu-link <?= isActive('/admin/seo/schema') ? 'active' : '' ?>"><i class="fas fa-code"></i> Schema.org (JSON-LD)</a>
                            <a href="<?= url('/admin/seo/integrations') ?>" class="sidebar-submenu-link <?= isActive('/admin/seo/integrations') ? 'active' : '' ?>"><i class="fas fa-plug"></i> API Integrations</a>
                            <a href="<?= url('/admin/seo/report') ?>" class="sidebar-submenu-link <?= isActive('/admin/seo/report') ? 'active' : '' ?>"><i class="fas fa-chart-line"></i> Google SERP Reports</a>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/media', 'media')): ?>
                    <a href="<?= url('/admin/media') ?>" class="sidebar-link <?= isActive('/admin/media') ? 'active' : '' ?>"><i class="fas fa-images"></i> Media Library</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/communities', 'cms')): ?>
                    <a href="<?= url('/admin/communities') ?>" class="sidebar-link <?= isActive('/admin/communities') ? 'active' : '' ?>"><i class="fas fa-users"></i> Communities</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/interview-questions', 'cms')): ?>
                    <a href="<?= url('/admin/interview-questions') ?>" class="sidebar-link <?= isActive('/admin/interview-questions') ? 'active' : '' ?>"><i class="fas fa-question-circle"></i> Interview Q&amp;A</a>
                    <?php endif; ?>
                    <?php endif; ?>

                    <?php if ($showCommSection): ?>
                    <div class="sidebar-section-title">Communication</div>
                    <?php if ($canAdminSee('/messages', ['contacts', 'users'])): ?>
                    <a href="<?= url('/messages') ?>" class="sidebar-link <?= isActive('/messages') ? 'active' : '' ?>"><i class="fas fa-comments"></i> Admin-Recruiter Chat <span class="badge badge-primary messages-unread-badge nh-sidebar-msg-badge" id="sidebarMsgBadge">0</span></a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/chatbot-feedback', 'chatbot')): ?>
                    <a href="<?= url('/admin/chatbot-feedback') ?>" class="sidebar-link <?= isActive('/admin/chatbot-feedback') ? 'active' : '' ?>"><i class="fas fa-comment-dots"></i> Chatbot Feedback</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/email-queue', ['system', 'settings'])): ?>
                    <a href="<?= url('/admin/email-queue') ?>" class="sidebar-link <?= isActive('/admin/email-queue') ? 'active' : '' ?>"><i class="fas fa-paper-plane"></i> Email Queue</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/job-alerts', ['jobs', 'users'])): ?>
                    <a href="<?= url('/admin/job-alerts') ?>" class="sidebar-link <?= isActive('/admin/job-alerts') ? 'active' : '' ?>"><i class="fas fa-bell"></i> Job Alerts</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/messages-monitor', ['contacts', 'fraud'])): ?>
                    <a href="<?= url('/admin/messages-monitor') ?>" class="sidebar-link <?= isActive('/admin/messages-monitor') ? 'active' : '' ?>"><i class="fas fa-comments"></i> Messages Monitor</a>
                    <?php endif; ?>
                    <?php endif; ?>

                    <?php if ($showInsightsSection): ?>
                    <div class="sidebar-section-title">Insights &amp; Analytics</div>
                    <?php if ($canAdminSee('/admin/reports', 'reports')): ?>
                    <a href="<?= url('/admin/reports') ?>" class="sidebar-link <?= (isActive('/admin/reports') && (!isset($_GET['tab']) || $_GET['tab'] !== 'financial')) ? 'active' : '' ?>"><i class="fas fa-chart-line"></i> Reports &amp; Analytics Hub</a>
                    <a href="<?= url('/admin/reports?tab=financial') ?>" class="sidebar-link <?= (isset($_GET['tab']) && $_GET['tab'] === 'financial') ? 'active' : '' ?>"><i class="fas fa-wallet"></i> Financial Reports</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/hiring-reports', 'hiring')): ?>
                    <a href="<?= url('/admin/hiring-reports') ?>" class="sidebar-link <?= isActive('/admin/hiring-reports') ? 'active' : '' ?>"><i class="fas fa-user-check"></i> Hiring Statistics</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/subscriptions', ['subscriptions', 'billing'])): ?>
                    <a href="<?= url('/admin/subscriptions') ?>" class="sidebar-link <?= isActive('/admin/subscriptions') ? 'active' : '' ?>"><i class="fas fa-file-invoice-dollar"></i> Subscriptions &amp; Plans</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/payments/attention', ['billing', 'refunds'])): ?>
                    <a href="<?= url('/admin/payments/attention') ?>" class="sidebar-link <?= isActive('/admin/payments/attention') ? 'active' : '' ?>"><i class="fas fa-exclamation-triangle"></i> Payments Attention</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/activity-log', ['system', 'reports', 'users'])): ?>
                    <a href="<?= url('/admin/activity-log') ?>" class="sidebar-link <?= isActive('/admin/activity-log') ? 'active' : '' ?>"><i class="fas fa-history"></i> Activity Log</a>
                    <?php endif; ?>
                    <?php endif; ?>

                    <?php if ($showSystemSection): ?>
                    <div class="sidebar-section-title">System &amp; Settings</div>
                    <?php if ($canAdminSee('/admin/llm', ['llm', 'settings'])): ?>
                    <a href="<?= url('/admin/llm') ?>" class="sidebar-link <?= (isActive('/admin/llm') || isActive('/admin/llm/dashboard')) ? 'active' : '' ?>"><i class="fas fa-brain"></i> LLM &amp; AI Engine</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/data-exchange', ['system', 'maintenance'])): ?>
                    <a href="<?= url('/admin/data-exchange') ?>" class="sidebar-link <?= isActive('/admin/data-exchange') ? 'active' : '' ?>"><i class="fas fa-exchange-alt"></i> Data Import &amp; Export</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/customization', ['settings', 'cms'])): ?>
                    <a href="<?= url('/admin/customization') ?>" class="sidebar-link <?= (isActive('/admin/customization') || isActive('/admin/settings')) ? 'active' : '' ?>"><i class="fas fa-sliders-h"></i> Site Customizer &amp; Settings</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/maintenance', ['maintenance', 'system'])): ?>
                    <a href="<?= url('/admin/maintenance') ?>" class="sidebar-link <?= isActive('/admin/maintenance') ? 'active' : '' ?>"><i class="fas fa-tools"></i> System Maintenance</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/updates', ['maintenance', 'system'])): ?>
                    <a href="<?= url('/admin/updates') ?>" class="sidebar-link <?= isActive('/admin/updates') ? 'active' : '' ?>"><i class="fas fa-cloud-upload-alt"></i> System Updates</a>
                    <?php endif; ?>
                    <?php if ($canAdminSee('/admin/system-logs', ['maintenance', 'system'])): ?>
                    <a href="<?= url('/admin/system-logs') ?>" class="sidebar-link <?= isActive('/admin/system-logs') ? 'active' : '' ?>"><i class="fas fa-file-medical-alt"></i> System Error Logs</a>
                    <?php endif; ?>
                    <a href="<?= url('/admin/profile') ?>" class="sidebar-link <?= isActive('/admin/profile') ? 'active' : '' ?>"><i class="fas fa-user-circle"></i> My Profile</a>
                    <?php if ($canAdminSee('/admin/security', ['system', 'settings'])): ?>
                    <a href="<?= url('/admin/security') ?>" class="sidebar-link <?= isActive('/admin/security') ? 'active' : '' ?>"><i class="fas fa-shield-alt"></i> Security Shield</a>
                    <?php endif; ?>
                    <?php endif; ?>
                <?php endif; ?>
                
                <div class="nh-mt-20 nh-pt-16 nh-bt-border">
                    <div class="sidebar-section-title nh-pt-0">Help & Support</div>
                    <?php if (Session::isRole(ROLE_ADMIN)): ?>
                        <?php if (!isset($canAdminSee) || $canAdminSee('/admin/contact-messages', 'contacts')): ?>
                        <a href="<?= url('/admin/contact-messages') ?>" class="sidebar-link <?= isActive('/admin/contact-messages') ? 'active' : '' ?>"><i class="fas fa-headset"></i> Support Inbox</a>
                        <?php endif; ?>
                    <?php elseif (canShowWidget('support_modal')): ?>
                        <a href="#" data-csp-click="openSupportModal" data-csp-prevent="1" data-csp-args='["ticket"]' class="sidebar-link"><i class="fas fa-ticket-alt"></i> Raise Support Ticket</a>
                        <a href="#" data-csp-click="openSupportModal" data-csp-prevent="1" data-csp-args='["feedback"]' class="sidebar-link"><i class="fas fa-comment-dots"></i> Share Feedback</a>
                    <?php endif; ?>
                    <a href="<?= url('/logout') ?>" data-submit-form="globalLogoutForm" class="sidebar-link nh-sidebar-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
                </div>
                

            </nav>
        </aside>

        <!-- Main Content -->
        <main class="dashboard-content" id="main-dashboard-content" tabindex="-1" aria-label="Workspace main content">
            <!-- Flash Alerts (Toasts) -->
            <?php if (Session::hasFlash()): ?>
            <div class="toast-container" id="toastContainer" role="region" aria-label="Notifications" aria-live="polite" aria-atomic="true">
                <?php foreach (Session::getFlash() as $type => $messages): ?>
                    <?php foreach ($messages as $msg): ?>
                    <div class="toast alert-<?= e($type) ?> nh-d-flex nh-ai-center nh-jc-between nh-gap-12" role="<?= $type === 'error' ? 'alert' : 'status' ?>" tabindex="0" data-escape-dismiss="1">
                        <div class="nh-d-flex nh-ai-center nh-gap-10">
                            <i class="alert-icon fas <?= match($type) { 'success' => 'fa-check-circle', 'error' => 'fa-exclamation-circle', 'warning' => 'fa-exclamation-triangle', default => 'fa-info-circle' } ?>"></i>
                            <span><?= e($msg) ?></span>
                        </div>
                        <button type="button" class="btn-ghost nh-p-2-6 nh-b-none nh-bg-none nh-cur-pointer nh-c-inherit nh-fs-16 nh-br-4" data-dismiss-closest=".toast" aria-label="Close notification">&times;</button>
                    </div>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- KYC Pending Banner for Recruiters (Suppressed on dashboard & approval pages which already render dedicated KYC status modules) -->
            <?php
            $currentDashPath = '/' . trim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
            $hideGlobalKycBanner = in_array($currentDashPath, ['/recruiter/dashboard', '/recruiter/approval'], true);
            if (Session::isRole(ROLE_RECRUITER) && !$hideGlobalKycBanner && isset($kycStatus) && $kycStatus !== 'approved'):
                $kycBannerMod = match($kycStatus) {
                    'pending' => 'pending',
                    'rejected' => 'rejected',
                    'changes_requested' => 'changes',
                    default => 'default'
                };
            ?>
                <div class="kyc-banner nh-maxw-1080 nh-kyc-banner nh-kyc-banner--<?= e($kycBannerMod) ?>" id="globalKycBanner">
                    <div class="nh-d-flex nh-ai-center nh-gap-12">
                        <div class="nh-kyc-banner-icon">
                            <i class="fas <?= match($kycStatus) {
                                'pending' => 'fa-hourglass-half fa-spin',
                                'rejected' => 'fa-times-circle',
                                'changes_requested' => 'fa-exclamation-triangle',
                                default => 'fa-user-shield'
                            } ?>"></i>
                        </div>
                        <div>
                            <strong class="nh-kyc-banner-title">
                                <?= match($kycStatus) {
                                    'pending' => 'KYC Verification In Progress',
                                    'rejected' => 'KYC Document Rejected',
                                    'changes_requested' => 'KYC Correction Needed',
                                    default => 'KYC Verification Pending'
                                } ?>
                            </strong>
                            <span class="nh-kyc-banner-desc">
                                <?= match($kycStatus) {
                                    'pending' => 'Our moderation team is reviewing your documents (typically takes 2-4 hours). You can draft jobs in the meantime.',
                                    'rejected' => 'The uploaded document did not pass verification. Please upload a valid document to activate your account.',
                                    'changes_requested' => 'Correction is required to complete verification. Please check notes and upload corrected documents.',
                                    default => 'Complete your identity/business verification to publish jobs and contact candidates.'
                                } ?>
                            </span>
                        </div>
                    </div>
                    <a href="<?= url('/recruiter/approval') ?>" class="btn kyc-banner-cta nh-kyc-banner-cta">
                        <?= match($kycStatus) {
                            'pending' => 'Check Status',
                            'rejected' => 'Resubmit ID',
                            'changes_requested' => 'Fix Issues',
                            default => 'Complete KYC Now'
                        } ?> <i class="fas fa-arrow-right nh-ml-6 nh-fs-11"></i>
                    </a>
                </div>
            <?php endif; ?>

            <!-- Admin CAPTCHA / Bot Protection Warning Banner across Admin Modules -->
            <?php
            $hideAdminCaptchaBanner = in_array($currentDashPath, ['/admin', '/admin/dashboard', '/admin/security'], true);
            $globalAdminCaptchaWarn = (Session::isRole(ROLE_ADMIN) && !$hideAdminCaptchaBanner && class_exists('CaptchaService'))
                ? CaptchaService::getAdminWarning()
                : null;
            if ($globalAdminCaptchaWarn):
                $isGlobalCapCrit = ($globalAdminCaptchaWarn['severity'] ?? '') === 'critical';
                $capAlertMod = $isGlobalCapCrit ? 'crit' : 'warn';
                $canManageCapSettings = !class_exists('AdminScopeService', false)
                    || AdminScopeService::canAccessModule('settings')
                    || AdminScopeService::canAccessModule('system');
            ?>
                <div class="alert <?= $isGlobalCapCrit ? 'alert-danger' : 'alert-warning' ?> nh-admin-top-alert nh-admin-top-alert--<?= e($capAlertMod) ?>" id="globalAdminCaptchaBanner" role="alert">
                    <div class="nh-d-flex nh-ai-center nh-gap-12 nh-min-w-0">
                        <i class="fas fa-shield-alt nh-admin-top-alert-icon"></i>
                        <div>
                            <div class="nh-fw-700 nh-fs-135 nh-mb-2"><?= e($globalAdminCaptchaWarn['title']) ?></div>
                            <div class="nh-admin-top-alert-desc"><?= e($globalAdminCaptchaWarn['message']) ?></div>
                        </div>
                    </div>
                    <?php if ($canManageCapSettings): ?>
                    <a href="<?= url('/admin/security?tab=recaptcha') ?>" class="btn btn-sm nh-admin-top-alert-btn">
                        <i class="fas fa-cog"></i> Configure CAPTCHA
                    </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <!-- Admin Demo Email Accounts Warning Banner -->
            <?php
            $globalDemoAccountWarn = (Session::isRole(ROLE_ADMIN) && class_exists('AdminScopeService'))
                ? AdminScopeService::getDemoAccountsWarning()
                : null;
            if ($globalDemoAccountWarn):
                $canManageUsersDemo = !class_exists('AdminScopeService', false) || AdminScopeService::canAccessModule('users');
            ?>
                <div class="alert alert-danger nh-admin-top-alert nh-admin-top-alert--demo" id="globalAdminDemoAccountBanner" role="alert">
                    <div class="nh-d-flex nh-ai-center nh-gap-12 nh-min-w-0">
                        <i class="fas fa-user-shield nh-admin-top-alert-icon"></i>
                        <div>
                            <div class="nh-fw-700 nh-fs-135 nh-mb-2"><?= e($globalDemoAccountWarn['title']) ?></div>
                            <div class="nh-admin-top-alert-desc nh-admin-top-alert-desc--demo"><?= e($globalDemoAccountWarn['message']) ?></div>
                        </div>
                    </div>
                    <?php if ($canManageUsersDemo): ?>
                    <a href="<?= url('/admin/users') ?>" class="btn btn-sm nh-admin-top-alert-btn">
                        <i class="fas fa-users-cog"></i> Review Users
                    </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            
            <!-- Instant Tab Top Progress Indicator -->
            <div id="tab-progress-bar"></div>

            <div id="dashboard-tab-content" aria-live="polite" aria-atomic="true" role="region" aria-label="Dashboard Content">
                <?= $content ?>
            </div>
            <footer class="dashboard-footer" role="contentinfo">
                <div class="dashboard-footer-inner">
                    <p class="dashboard-footer-copy"><?= renderCopyrightText() ?></p>
                    <nav class="dashboard-footer-links" aria-label="Workspace quick links">
                        <a href="<?= url('/jobs') ?>">Browse Jobs</a>
                        <a href="<?= url('/companies') ?>">Companies</a>
                        <a href="<?= url('/faqs') ?>">FAQs</a>
                        <a href="<?= url('/contact') ?>">Support</a>
                        <a href="<?= url('/privacy-policy') ?>">Privacy</a>
                        <a href="<?= url('/terms-of-service') ?>">Terms</a>
                    </nav>
                </div>
            </footer>
        </main>
    </div>

    <?php if (!empty($disableModernSelect) || !empty($disableLazyloadJs)): ?>
    <script nonce="<?= cspNonce() ?>">window.NEXHIRE_DISABLE_MODERN_SELECT = <?= !empty($disableModernSelect) ? 'true' : 'false' ?>; window.NEXHIRE_DISABLE_LAZYLOAD = <?= !empty($disableLazyloadJs) ? 'true' : 'false' ?>;</script>
    <?php endif; ?>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/app.js') ?>" defer></script>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/modules/modals.js') ?>" data-chunk="modals" defer></script>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/modules/realtime.js') ?>" defer></script>
    <?php
    $coreDashScripts = ['app.js', 'modules/modals.js', 'modules/realtime.js', 'location-selector.js', 'dashboard.js', 'modules/dashboard-tabs.js', 'modules/pwa.js'];
    if (!empty($extraJs)): foreach (array_unique($extraJs) as $js):
        if (in_array(ltrim((string)$js, '/'), $coreDashScripts, true)) continue;
    ?>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/' . $js) ?>" defer></script>
    <?php endforeach; endif; ?>
    <?php if (empty($disableLocationJs)): ?>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/location-selector.js') ?>" defer></script>
    <?php endif; ?>
    <?php if (empty($disableDashboardJs)): ?>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/dashboard.js') ?>" defer></script>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/modules/dashboard-tabs.js') ?>" defer></script>
    <?php endif; ?>
    <script nonce="<?= cspNonce() ?>">window.NEXHIRE_PWA_ENABLED = <?= (!class_exists('WebPushService') || WebPushService::isPwaEnabled()) ? 'true' : 'false' ?>; window.NEXHIRE_PWA_OFFLINE_CACHE = <?= (!class_exists('WebPushService') || WebPushService::isOfflineCacheEnabled()) ? 'true' : 'false' ?>; window.NEXHIRE_PUSH_ENABLED = <?= (!class_exists('WebPushService') || WebPushService::isEnabled()) ? 'true' : 'false' ?>; window.APP_SITE_NAME = <?= json_encode(getSetting('site_name', APP_NAME)) ?>; window.APP_PWA_THEME_COLOR = <?= json_encode($pwaThemeColor) ?>; window.APP_PWA_ICON = <?= json_encode(class_exists('WebPushService') ? WebPushService::getDefaultPushIcon() : asset('android-chrome-192x192.png')) ?>;</script>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/modules/pwa.js') ?>" defer></script>
    <?php if (empty($disableWidgets)): ?>
    <?php if (Session::isLoggedIn() && Session::isRole(ROLE_JOBSEEKER)): ?>
        <?php include VIEWS_PATH . '/shared/tailor_modal.php'; ?>
    <?php endif; ?>
    <?php if (canShowWidget('floating_contact')): ?>
        <?php include VIEWS_PATH . '/shared/floating_contact.php'; ?>
    <?php endif; ?>
    <?php if (canShowWidget('chatbot')): ?>
        <?php include VIEWS_PATH . '/shared/chatbot.php'; ?>
    <?php endif; ?>
    <?php if (canShowWidget('support_modal')): ?>
        <?php include VIEWS_PATH . '/shared/support_modal.php'; ?>
    <?php endif; ?>
    <?php endif; ?>
    <?php if (canShowWidget('cookie_banner')): ?>
        <?php include VIEWS_PATH . '/shared/cookie_consent.php'; ?>
    <?php endif; ?>
    <?php if (canShowWidget('site_search_modal')): ?>
        <?php include VIEWS_PATH . '/shared/site_search_modal.php'; ?>
    <?php endif; ?>
    <?php if (canShowWidget('back_to_top')): ?>
        <?php include VIEWS_PATH . '/shared/back_to_top.php'; ?>
    <?php endif; ?>
    <?php if (canShowWidget('mobile_bottom_nav')): ?>
        <?php include VIEWS_PATH . '/shared/mobile_bottom_nav.php'; ?>
    <?php endif; ?>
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
