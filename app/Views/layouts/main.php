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
    $siteTagline = getSetting('site_tagline', 'Your Next Career Starts Here');
    $seoTitle = getSetting('seo_meta_title', $siteName . ' - ' . $siteTagline);
    $seoDescription = getSetting('seo_meta_description', $siteName . ' - ' . $siteTagline . '. Find jobs, hire talent, and grow your career.');
    $seoKeywords = getSetting('seo_meta_keywords', 'jobs, careers, recruitment, resume builder, AI interview prep, employer hiring');
    
    $rawTitle = $pageTitle ?? $title ?? '';
    $displayTitle = formatPageTitle($rawTitle);
    
    $customFavicon = getSetting('site_favicon');
    $faviconUrl = !empty($customFavicon) ? getSettingMediaUrl($customFavicon) : asset('images/favicon.svg');
    $customLogo = getSetting('site_logo');
    $shareImgUrl = !empty($customLogo) ? getSettingMediaUrl($customLogo) : asset('images/og-share.webp');
    $currentRequestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

    // On-Page Custom SEO Metadata Resolver (Delegated to Core\SeoService)
    if (!class_exists('SeoService', false) && file_exists(dirname(__DIR__, 2) . '/Core/SeoService.php')) {
        require_once dirname(__DIR__, 2) . '/Core/SeoService.php';
    }
    if (class_exists('SeoService', false)) {
        $pageSeoMeta = \SeoService::resolveMetadata();
        $seoTags = \SeoService::computeHeadTags(
            $pageSeoMeta,
            $displayTitle,
            $metaDescription ?? null,
            $seoKeywords ?? '',
            $shareImgUrl
        );
        $displayTitle = formatPageTitle($seoTags['title']);
        $metaDescription = $seoTags['description'];
        $seoKeywords = $seoTags['keywords'];
        $shareImgUrl = $seoTags['share_image'];
    }

    // Ensure paginated directory pages (?page=2+) have unique <title> and <meta description>
    $listingPageNum = (isset($_GET['page']) && is_numeric($_GET['page'])) ? (int)$_GET['page'] : 1;
    if ($listingPageNum > 1 && !str_starts_with($currentRequestPath, '/admin') && !str_starts_with($currentRequestPath, '/recruiter') && !str_starts_with($currentRequestPath, '/seeker')) {
        if (!preg_match('/\bpage\s+' . $listingPageNum . '\b/i', (string)$displayTitle)) {
            $siteNameForPage = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;
            $basePageTitle = trim((string)preg_replace('/\s*\|\s*' . preg_quote($siteNameForPage, '/') . '\s*$/i', '', (string)$displayTitle));
            $pageSuffix = ' - Page ' . $listingPageNum;
            $fullPagedTitle = $basePageTitle . $pageSuffix . ' | ' . $siteNameForPage;
            if (mb_strlen($fullPagedTitle) <= 65) {
                $displayTitle = $fullPagedTitle;
            } elseif (mb_strlen($basePageTitle . $pageSuffix) <= 65) {
                $displayTitle = $basePageTitle . $pageSuffix;
            } else {
                $displayTitle = rtrim(mb_substr($basePageTitle, 0, max(12, 62 - mb_strlen($pageSuffix)))) . '...' . $pageSuffix;
            }
        }
        $descForPage = (string)($metaDescription ?? ($seoDescription ?? ''));
        if ($descForPage !== '' && !preg_match('/\bpage\s+' . $listingPageNum . '\b/i', $descForPage)) {
            $metaDescription = rtrim($descForPage, ". \t\n\r") . ' (Page ' . $listingPageNum . ').';
        }
    }

    // Dynamic entity-level keyword synthesis if not explicitly passed
    if (empty($metaKeywords)) {
        if (!empty($job) && is_array($job)) {
            $skillsKws = [];
            if (!empty($job['skills_required'])) {
                foreach (explode(',', (string)$job['skills_required']) as $s) {
                    $ts = trim($s);
                    if (!empty($ts)) {
                        $skillsKws[] = $ts . ' jobs';
                    }
                }
            }
            $jobKws = array_merge([
                $job['title'] ?? null,
                $job['company_name'] ?? null,
                !empty($job['title']) ? ($job['title'] . ' jobs') : null,
                $job['category_name'] ?? null,
                $job['city'] ?? ($job['location_text'] ?? null),
                $job['state_name'] ?? null,
                $job['work_type'] ?? null,
                $job['job_type'] ?? null,
                'jobs in India',
                'apply online',
                'hiring vacancy'
            ], $skillsKws);
            $metaKeywords = implode(', ', array_unique(array_filter($jobKws)));
        } elseif (!empty($blog) && is_array($blog)) {
            $blogKws = array_filter([
                $blog['title'] ?? null,
                $blog['category_name'] ?? null,
                $blog['tags'] ?? null,
                'career advice',
                'interview preparation',
                'resume tips',
                'job search guide'
            ]);
            $metaKeywords = implode(', ', array_unique($blogKws));
        } elseif (!empty($company) && is_array($company)) {
            $compKws = array_filter([
                $company['name'] ?? null,
                !empty($company['name']) ? ($company['name'] . ' careers') : null,
                !empty($company['name']) ? ($company['name'] . ' jobs') : null,
                !empty($company['name']) ? ($company['name'] . ' reviews') : null,
                $company['industry'] ?? null,
                $company['city'] ?? null,
                'company culture',
                'hiring'
            ]);
            $metaKeywords = implode(', ', array_unique($compKws));
        }
    }
    $metaDescription = trim((string)($metaDescription ?? '')) !== '' ? $metaDescription : null;
    $metaKeywords = trim((string)($metaKeywords ?? '')) !== '' ? $metaKeywords : null;
    ?>
    <meta name="description" content="<?= e($metaDescription ?? $seoDescription) ?>">
    <meta name="keywords" content="<?= e($metaKeywords ?? $seoKeywords) ?>">
    <title><?= e($displayTitle) ?></title>
    
    <?= renderFaviconTags() ?>
    
    <!-- Theme Color -->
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
    
    <?php
    // Detect active search / filter / sort query parameters before canonical and robots resolution
    $filterQueryKeys = [
        'sort', 'q', 'filter', 'search', 'keyword', 'order', 'by',
        'salary_min', 'salary_max', 'salary', 'exp_level', 'experience_max', 'experience',
        'work_type', 'work_mode', 'job_type', 'employment_type', 'category', 'category_id',
        'location', 'state_id', 'state', 'district_id', 'district', 'city',
        'education', 'all_jobs', 'is_urgent', 'is_walk_in', 'industry', 'letter',
        'tag', 'level', 'tab', 'type', 'remote'
    ];
    $hasFilterParams = false;
    foreach ($filterQueryKeys as $filterKey) {
        if (isset($_GET[$filterKey]) && $_GET[$filterKey] !== '') {
            $hasFilterParams = true;
            break;
        }
    }

    $rawCanonical = $canonicalUrl ?? ($_SERVER['REQUEST_URI'] ?? '/');
    $parsedCanonical = parse_url($rawCanonical);
    $canonicalPath = $parsedCanonical['path'] ?? '/';
    $canonicalQuery = '';
    if (!empty($parsedCanonical['query'])) {
        parse_str($parsedCanonical['query'], $queryParams);
        $trackingParams = [
            'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content',
            'gclid', 'fbclid', 'msclkid', 'twclid', 'ref', 'source', 'campaign',
            'trk', 'mc_eid', '_hsenc', '_hsmi'
        ];
        foreach ($trackingParams as $param) {
            unset($queryParams[$param]);
        }
        $allowedParams = [];
        if (!$hasFilterParams && !empty($queryParams['page']) && is_numeric($queryParams['page']) && (int)$queryParams['page'] > 1) {
            $allowedParams['page'] = (int)$queryParams['page'];
        }
        if (!empty($allowedParams)) {
            $canonicalQuery = '?' . http_build_query($allowedParams);
        }
    }
    $portSuffix = (!empty($parsedCanonical['port']) && !in_array((int)$parsedCanonical['port'], [80, 443], true)) ? ':' . $parsedCanonical['port'] : '';
    $cleanPath = '/' . ltrim($canonicalPath, '/');
    $cleanCanonicalUrl = (str_starts_with($rawCanonical, 'http://') || str_starts_with($rawCanonical, 'https://'))
        ? ($parsedCanonical['scheme'] . '://' . $parsedCanonical['host'] . $portSuffix . $cleanPath . $canonicalQuery)
        : (rtrim(BASE_URL, '/') . $cleanPath . $canonicalQuery);
    ?>
    <!-- SEO Optimization -->
    <?php
    $robotsDirective = (getSetting('seo_robots_index', '1') == '0' || getSetting('seo_robots_indexing', '') === 'noindex, nofollow')
        ? 'noindex, nofollow'
        : 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';

    $googleVerification = getSetting('seo_google_verification', '');
    $bingVerification = getSetting('seo_bing_verification', '');
    $gaId = function_exists('getConfiguredGa4Id') ? getConfiguredGa4Id() : '';
    $customShareImage = getSetting('seo_share_image');
    if (!empty($customShareImage)) {
        $shareImgUrl = getSettingMediaUrl($customShareImage);
    }
    if (!empty($pageSeoMeta['canonical_url']) && empty($canonicalUrl) && !$hasFilterParams) {
        $cleanCanonicalUrl = $pageSeoMeta['canonical_url'];
    }
    if (!empty($pageSeoMeta['meta_robots'])) {
        $robotsDirective = $pageSeoMeta['meta_robots'];
    }
    if (!empty($metaRobots)) {
        $robotsDirective = (string)$metaRobots;
    }
    // Filtered / sorted parameter pages must never be indexed (prevent parameter bloat & duplicate content)
    if ($hasFilterParams) {
        $robotsDirective = 'noindex, follow';
    }
    // Disallow indexing on authenticated dashboards, auth screens, and private application paths
    $isPrivateSeoPath = false;
    foreach (['/admin', '/seeker', '/jobseeker', '/recruiter', '/user', '/checkout', '/payment', '/messages', '/notifications', '/interview', '/account', '/resume-builder'] as $privPrefix) {
        if ($currentRequestPath === $privPrefix || str_starts_with($currentRequestPath, $privPrefix . '/')) {
            $isPrivateSeoPath = true;
            break;
        }
    }
    if (!$isPrivateSeoPath && in_array($currentRequestPath, ['/login', '/login/otp', '/login/2fa', '/register', '/register/recruiter', '/admin-login', '/verify-account', '/verify-otp', '/reset-password', '/forgot-password'], true)) {
        $isPrivateSeoPath = true;
    }
    if ($isPrivateSeoPath || (int) http_response_code() >= 400 || !empty($isErrorPage)) {
        $robotsDirective = 'noindex, nofollow';
    }
    if (!headers_sent() && str_starts_with($robotsDirective, 'noindex')) {
        header('X-Robots-Tag: ' . $robotsDirective);
    }
?>
    <link rel="canonical" href="<?= e($cleanCanonicalUrl) ?>">
<?php

    // Local SEO Geo Metadata
    $geoRegion = getSetting('seo_geo_region', 'IN-MH');
    $geoPlacename = getSetting('seo_geo_placename', 'Mumbai');
    $geoPosition = getSetting('seo_geo_position', '19.0760;72.8777');
    $icbm = getSetting('seo_icbm', '19.0760, 72.8777');
    // Entity-aware Open Graph metadata resolution (Jobs, Blogs, Companies)
    $explicitOgTitle = trim((string)($ogTitle ?? ''));
    $explicitOgDesc = trim((string)($ogDescription ?? ''));
    $ogType = 'website';
    $ogTitle = $explicitOgTitle !== ''
        ? $explicitOgTitle
        : (!empty($pageSeoMeta['og_title']) ? $pageSeoMeta['og_title'] : $displayTitle);
    $ogDescription = $explicitOgDesc !== ''
        ? $explicitOgDesc
        : (!empty($pageSeoMeta['og_description']) ? $pageSeoMeta['og_description'] : ($metaDescription ?? ($seoTags['description'] ?? $seoDescription)));

    $isSingleBlogRoute = (bool) preg_match('#^/blogs?/[^/]+$#', $currentRequestPath);
    $isSingleJobRoute = (bool) preg_match('#^/jobs?/(?:id/\d+|(?!(?:search|page|category|location|type|company|saved|apply|alerts)(?:/|$))[^/]+)$#', $currentRequestPath);
    $isSingleCompanyRoute = (bool) preg_match('#^/compan(?:ies|y)/[^/]+$#', $currentRequestPath);

    if ($explicitOgTitle === '') {
        if ($isSingleBlogRoute && !empty($blog) && is_array($blog)) {
            $ogType = 'article';
            if (!empty($blog['title'])) {
                $ogTitle = $blog['title'] . ' | ' . $siteName;
            }
            if (!empty($blog['excerpt'])) {
                $ogDescription = function_exists('cleanSnippet') ? cleanSnippet($blog['excerpt'], 160) : $blog['excerpt'];
            } elseif (!empty($blog['content'])) {
                $ogDescription = function_exists('cleanSnippet') ? cleanSnippet($blog['content'], 160) : (mb_substr(trim(strip_tags($blog['content'])), 0, 160) . '...');
            }
            $blogImg = trim((string)($blog['image_path'] ?? ($blog['featured_image'] ?? '')));
            if ($blogImg !== '') {
                $shareImgUrl = str_starts_with($blogImg, 'http://') || str_starts_with($blogImg, 'https://') ? $blogImg : getSettingMediaUrl($blogImg);
            }
        } elseif ($isSingleJobRoute && !empty($job) && is_array($job)) {
            $jobCompany = !empty($job['company_name']) ? (' at ' . $job['company_name']) : '';
            $jobLoc = !empty($job['city']) ? (' in ' . $job['city']) : (!empty($job['location_text']) ? (' in ' . $job['location_text']) : '');
            if (!empty($job['title'])) {
                $ogTitle = $job['title'] . $jobCompany . $jobLoc . ' | ' . $siteName;
            }
            if (!empty($job['description'])) {
                $ogDescription = function_exists('cleanSnippet') ? cleanSnippet($job['description'], 160) : (mb_substr(trim(strip_tags($job['description'])), 0, 160) . '...');
            }
            if (!empty($job['company_logo'])) {
                $shareImgUrl = getSettingMediaUrl($job['company_logo']);
            }
        } elseif ($isSingleCompanyRoute && !empty($company) && is_array($company)) {
            $compLoc = !empty($company['city']) ? (' in ' . $company['city']) : '';
            if (!empty($company['name'])) {
                $ogTitle = $company['name'] . ' - Careers, Culture & Reviews' . $compLoc . ' | ' . $siteName;
            }
            if (!empty($company['description'])) {
                $ogDescription = function_exists('cleanSnippet') ? cleanSnippet($company['description'], 160) : (mb_substr(trim(strip_tags($company['description'])), 0, 160) . '...');
            }
            if (!empty($company['logo_path'])) {
                $shareImgUrl = getSettingMediaUrl($company['logo_path']);
            }
        }
    }

    // Ensure share image is absolute URL with protocol
    if (!empty($shareImgUrl) && !str_starts_with($shareImgUrl, 'http://') && !str_starts_with($shareImgUrl, 'https://')) {
        $shareImgUrl = (str_starts_with($shareImgUrl, '/') ? rtrim(BASE_URL, '/') . $shareImgUrl : rtrim(BASE_URL, '/') . '/' . $shareImgUrl);
    }
    $shareImgSecureUrl = str_replace('http://', 'https://', $shareImgUrl);

    // Detect MIME type from extension
    $imgExt = strtolower(pathinfo(parse_url($shareImgUrl, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION));
    $ogImageType = match ($imgExt) {
        'jpg', 'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        'svg' => 'image/svg+xml',
        default => 'image/png',
    };

    $ogLocale = function_exists('siteOpenGraphLocale') ? siteOpenGraphLocale() : getSetting('site_locale', 'en_US');
    $twitterRaw = getSetting('twitter_handle', getSetting('seo_twitter_handle', ''));
    $twitterHandle = !empty($twitterRaw) ? ('@' . ltrim($twitterRaw, '@')) : '';
    ?>
    <meta name="robots" content="<?= htmlspecialchars($robotsDirective) ?>">
    <!-- Local SEO Geo Meta Tags -->
    <meta name="geo.region" content="<?= e($geoRegion) ?>">
    <meta name="geo.placename" content="<?= e($geoPlacename) ?>">
    <meta name="geo.position" content="<?= e($geoPosition) ?>">
    <meta name="ICBM" content="<?= e($icbm) ?>">
    <?php
    require_once APP_PATH . '/Core/MultiSearchEngineService.php';
    echo MultiSearchEngineService::renderVerificationMetaTags();
    ?>
    
    <!-- Open Graph / Facebook / LinkedIn / WhatsApp / Discord -->
    <meta property="og:site_name" content="<?= e($siteName) ?>">
    <meta property="og:type" content="<?= e($ogType) ?>">
    <meta property="og:locale" content="<?= e($ogLocale) ?>">
    <meta property="og:url" content="<?= e($cleanCanonicalUrl) ?>">
    <meta property="og:title" content="<?= e($ogTitle) ?>">
    <meta property="og:description" content="<?= e($ogDescription) ?>">
    <meta property="og:image" content="<?= e($shareImgUrl) ?>">
    <meta property="og:image:secure_url" content="<?= e($shareImgSecureUrl) ?>">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:type" content="<?= e($ogImageType) ?>">
    <meta property="og:image:alt" content="<?= e($ogTitle) ?>">
    
    <?php if ($ogType === 'article' && !empty($blog) && is_array($blog)): ?>
    <!-- Open Graph Article Metadata -->
    <?php if (!empty($blog['published_at']) || !empty($blog['created_at'])): ?>
    <meta property="article:published_time" content="<?= date('c', strtotime($blog['published_at'] ?? $blog['created_at'])) ?>">
    <?php endif; ?>
    <?php if (!empty($blog['updated_at'])): ?>
    <meta property="article:modified_time" content="<?= date('c', strtotime($blog['updated_at'])) ?>">
    <?php endif; ?>
    <?php if (!empty($blog['author_name'])): ?>
    <meta property="article:author" content="<?= e($blog['author_name']) ?>">
    <?php endif; ?>
    <?php if (!empty($blog['category_name'])): ?>
    <meta property="article:section" content="<?= e($blog['category_name']) ?>">
    <?php endif; ?>
    <?php if (!empty($blog['tags'])): ?>
        <?php foreach (array_map('trim', explode(',', $blog['tags'])) as $tag): if ($tag !== ''): ?>
    <meta property="article:tag" content="<?= e($tag) ?>">
        <?php endif; endforeach; ?>
    <?php endif; ?>
    <?php endif; ?>
    
    <!-- Twitter Cards (X) -->
    <meta name="twitter:card" content="summary_large_image">
    <?php if (!empty($twitterHandle)): ?>
    <meta name="twitter:site" content="<?= e($twitterHandle) ?>">
    <meta name="twitter:creator" content="<?= e($twitterHandle) ?>">
    <?php endif; ?>
    <meta name="twitter:url" content="<?= e($cleanCanonicalUrl) ?>">
    <meta name="twitter:title" content="<?= e($ogTitle) ?>">
    <meta name="twitter:description" content="<?= e($ogDescription) ?>">
    <meta name="twitter:image" content="<?= e($shareImgUrl) ?>">
    <meta name="twitter:image:alt" content="<?= e($ogTitle) ?>">
    
    <!-- BreadcrumbList Structured Data (SEO) -->
    <?php
    require_once APP_PATH . '/Core/SchemaService.php';
    $breadcrumbItems = [['name' => 'Home', 'url' => url('/')]];
    $breadcrumbSegs = array_filter(explode('/', trim((string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'), '/')));
    $breadcrumbAccum = '';
    foreach ($breadcrumbSegs as $seg) {
        $breadcrumbAccum .= '/' . $seg;
        $breadcrumbItems[] = [
            'name' => ucwords(str_replace(['-', '_'], ' ', $seg)),
            'url'  => url($breadcrumbAccum),
        ];
    }
    echo SchemaService::renderHtml(SchemaService::getBreadcrumbSchema($breadcrumbItems));
    ?>

    <!-- Schema.org Dynamic JSON-LD Structured Data -->
    <?php
    // WebSite and Organization on ALL public pages
    if (SchemaService::isEnabled('website')) {
        echo SchemaService::renderHtml(SchemaService::getWebSiteSchema());
    }
    if (SchemaService::isEnabled('organization')) {
        echo SchemaService::renderHtml(SchemaService::getOrganizationSchema());
    }
    // JobPosting ONLY on active, non-expired, non-closed job details pages (/jobs/{slug})
    $isJobDetailPage = preg_match('#^/jobs/[a-zA-Z0-9_-]+$#i', $currentRequestPath) && !in_array($currentRequestPath, ['/jobs/search', '/jobs/create'], true);
    $jobIsActive = $isJobDetailPage 
        && !empty($job) && is_array($job) 
        && empty($isExpired) 
        && empty($isClosed) 
        && ($job['status'] ?? '') === 'active' 
        && (empty($job['deadline']) || $job['deadline'] >= date('Y-m-d'));
    if ($jobIsActive && SchemaService::isEnabled('job_posting')) {
        echo SchemaService::renderHtml(SchemaService::getJobPostingSchema($job));
    }

    // Article schema ONLY on single blog article pages (/blogs/{slug})
    $isBlogDetailPage = preg_match('#^/blogs?/[a-zA-Z0-9_-]+$#i', $currentRequestPath);
    if ($isBlogDetailPage && !empty($blog) && is_array($blog) && SchemaService::isEnabled('article')) {
        echo SchemaService::renderHtml(SchemaService::getArticleSchema($blog));
    }

    // FAQPage schema on FAQ & Help pages (/faqs, /faq, /help)
    $isFaqPage = preg_match('#^/(faqs?|help)$#i', $currentRequestPath);
    $faqSchemaRows = $faqs ?? ($faqList ?? []);
    if ($isFaqPage && empty($faqSchemaRows)) {
        $brandNameFaq = function_exists('siteBrandName') ? siteBrandName() : 'the portal';
        $faqSchemaRows = [[
            'question' => 'How do I apply for jobs on ' . $brandNameFaq . '?',
            'answer' => 'Simply create a free job seeker profile, upload your resume, browse available vacancies in the Jobs section, and click "Apply Now".'
        ]];
    }
    if ($isFaqPage && !empty($faqSchemaRows) && is_array($faqSchemaRows) && SchemaService::isEnabled('faq')) {
        $faqSchema = SchemaService::getFaqSchema($faqSchemaRows);
        if (!empty($faqSchema)) {
            echo SchemaService::renderHtml($faqSchema);
        }
    }
    if (!empty($pageSeoMeta['custom_schema_json'])) {
        $customDecoded = json_decode($pageSeoMeta['custom_schema_json'], true);
        if ($customDecoded) {
            echo SchemaService::renderHtml($customDecoded);
        }
    }
    ?>
    
    <!-- Theme Initializer script (avoid page flash) -->
    <script nonce="<?= cspNonce() ?>">
        (function() {
            var savedTheme = 'light';
            try { savedTheme = localStorage.getItem('nexhire_theme') || 'light'; } catch(e){}
            document.documentElement.setAttribute('data-theme', savedTheme);
            window.isLoggedIn = <?= Session::isLoggedIn() ? 'true' : 'false' ?>;
        })();
    </script>
    <?= renderInitialStateScript() ?>

    <?php
    $isAdminVisitor = false;
    if (class_exists('\\Session') && \Session::isLoggedIn()) {
        $userRole = strtolower((string)(\Session::get('user_role') ?? \Session::get('role') ?? ''));
        $isAdminVisitor = in_array($userRole, ['admin', 'superadmin', 'administrator'], true);
    }
    ?>
    <!-- Inline Critical Above-the-Fold CSS + Per-Page Bundle; Defer Full Core, Icon, Widget & Webfont Sheets -->
    <?= renderCriticalCssStyleTag() ?>
    <script nonce="<?= cspNonce() ?>">window._nhActionQueue=window._nhActionQueue||[];window.NexHireActions=window.NexHireActions||{register:function(n,f){window._nhActionQueue.push([n,f]);},has:function(){return false;}};</script>
    <link rel="stylesheet" href="<?= asset('css/style.css') ?>">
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
        <link rel="stylesheet" href="<?= asset('css/style.css') ?>">
        <link rel="stylesheet" href="<?= asset('css/responsive.css') ?>">
        <link rel="stylesheet" href="<?= asset('vendor/fontawesome/css/all.min.css') ?>">
        <link rel="stylesheet" href="<?= asset('css/ui-deferred.css') ?>">
        <?php if (canShowWidget('chatbot') || canShowWidget('site_search_modal')): ?>
        <link rel="stylesheet" href="<?= asset('css/widgets.css') ?>">
        <?php endif; ?>
    </noscript>

    <!-- Self-Hosted Core Typography (Zero External Render-Block, Zero FOUT CLS) -->
    <?php if (!$isAdminVisitor): ?>
    <link rel="dns-prefetch" href="https://www.googletagmanager.com">
    <?php endif; ?>
    <?= function_exists('renderDynamicGoogleFontsLink') ? renderDynamicGoogleFontsLink(true, 'swap', 'webfont') : '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Outfit:wght@400;500;600;700;800&display=swap" media="print" data-async-style="webfont">' ?>
    
    <meta name="base-url" content="<?= BASE_URL ?>">
    <meta name="csrf-token" content="<?= csrf_token() ?>">
    
    <?php if (!empty($preloadHeroImage)): ?>
    <!-- Preload desktop LCP hero image without contending against mobile 4G critical CSS -->
    <?php
        $preloadTypeAttr = !empty($preloadHeroType) ? ' type="' . e($preloadHeroType) . '"' : (str_contains($preloadHeroImage, '.webp') ? ' type="image/webp"' : '');
        $preloadSrcsetAttr = !empty($preloadHeroSrcset)
            ? ' imagesrcset="' . e($preloadHeroSrcset) . '" imagesizes="' . e($preloadHeroSizes ?? '(max-width: 768px) 1px, 400px') . '"'
            : '';
    ?>
    <link rel="preload" as="image" href="<?= e($preloadHeroImage) ?>"<?= $preloadTypeAttr ?><?= $preloadSrcsetAttr ?> media="(min-width: 769px)" fetchpriority="high">
    <?php endif; ?>
    
    <?php 
    $activeGaId = function_exists('getConfiguredGa4Id') ? getConfiguredGa4Id() : '';
    $consent = $_COOKIE['cookie_consent_accepted'] ?? '';
    if (!$isAdminVisitor):
    if (!empty($activeGaId)): 
    ?>
    <script nonce="<?= cspNonce() ?>">window.nexhireGaId = '<?= e($activeGaId) ?>';</script>
    <?php if ($consent === 'all' && canShowWidget('analytics')): ?>
    <!-- Google Tag (gtag.js) - Google Analytics 4 -->
    <script nonce="<?= cspNonce() ?>" async src="https://www.googletagmanager.com/gtag/js?id=<?= e($activeGaId) ?>"></script>
    <script nonce="<?= cspNonce() ?>">
      window.dataLayer = window.dataLayer || [];
      function gtag(){dataLayer.push(arguments);}
      gtag('js', new Date());
      gtag('config', '<?= e($activeGaId) ?>');
      window.gtagLoaded = true;
    </script>
    <?php endif; endif; ?>

    <?php 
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
    <!-- GA4 Client-Side Custom Event Tracker -->
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/analytics.js') ?>" defer></script>
    <?php endif; ?>
    <?php if (!Session::isLoggedIn()): ?>
    <script type="speculationrules" nonce="<?= cspNonce() ?>">
    {"prerender":[{"where":{"and":[{"href_matches":"/*"},{"not":{"href_matches":["/logout*","/login*","/register*","/api/*","/admin/*","/recruiter/*","/seeker/*","/messages*","/notifications*","/checkout*","/payment*","/interview/*"]}},{"not":{"selector_matches":".no-prerender, [target='_blank'], [download]"}}]},"eagerness":"moderate"}]}
    </script>
    <?php endif; ?>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/csp-delegated.js') ?>" defer></script>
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
    <a href="#main-content" class="skip-to-content">Skip to main content</a>
    <!-- Screen reader status announcer for accessible dynamic updates -->
    <div id="a11y-status-announcer" class="sr-only" role="status" aria-live="polite" aria-atomic="true"></div>

    <?php $layoutContext = 'main'; include VIEWS_PATH . '/shared/header.php'; ?>

    <!-- Flash Alerts -->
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

    <!-- Page Content -->
    <main id="main-content" tabindex="-1">
        <?= $content ?>
    </main>

    <?php include VIEWS_PATH . '/shared/footer.php'; ?>

    <!-- Scripts -->
    <?php if (!empty($disableModernSelect) || !empty($disableLazyloadJs)): ?>
    <script nonce="<?= cspNonce() ?>"><?php if (!empty($disableModernSelect)): ?>window.NEXHIRE_DISABLE_MODERN_SELECT = true;<?php endif; ?><?php if (!empty($disableLazyloadJs)): ?>window.NEXHIRE_DISABLE_LAZYLOAD = true;<?php endif; ?></script>
    <?php endif; ?>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/app.js') ?>" defer></script>
    <?php if (Session::isLoggedIn()): ?>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/modules/realtime.js') ?>" defer></script>
    <?php endif; ?>
    <script nonce="<?= cspNonce() ?>">window.NEXHIRE_PWA_ENABLED = <?= (!class_exists('WebPushService') || WebPushService::isPwaEnabled()) ? 'true' : 'false' ?>; window.NEXHIRE_PWA_OFFLINE_CACHE = <?= (!class_exists('WebPushService') || WebPushService::isOfflineCacheEnabled()) ? 'true' : 'false' ?>; window.NEXHIRE_PUSH_ENABLED = <?= (!class_exists('WebPushService') || WebPushService::isEnabled()) ? 'true' : 'false' ?>; window.APP_SITE_NAME = <?= json_encode(getSetting('site_name', APP_NAME)) ?>; window.APP_PWA_THEME_COLOR = <?= json_encode($pwaThemeColor) ?>; window.APP_PWA_ICON = <?= json_encode(class_exists('WebPushService') ? WebPushService::getDefaultPushIcon() : asset('android-chrome-192x192.png')) ?>;</script>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/modules/pwa.js') ?>" defer></script>
    <?php
    $coreMainScripts = ['app.js', 'modules/realtime.js', 'modules/pwa.js'];
    if (!empty($extraJs)): foreach (array_unique($extraJs) as $js):
        if (in_array(ltrim((string)$js, '/'), $coreMainScripts, true)) continue;
    ?>
    <script nonce="<?= cspNonce() ?>" src="<?= asset('js/' . $js) ?>" defer></script>
    <?php endforeach; endif; ?>
    
    <?php if (Session::isLoggedIn() && Session::isRole(ROLE_JOBSEEKER)): ?>
        <?php include VIEWS_PATH . '/shared/tailor_modal.php'; ?>
    <?php endif; ?>
    <?php include VIEWS_PATH . '/shared/auth_prompt_modal.php'; ?>
    <?php if (canShowWidget('floating_contact')): ?>
        <?php include VIEWS_PATH . '/shared/floating_contact.php'; ?>
    <?php endif; ?>
    <?php if (canShowWidget('chatbot')): ?>
        <?php include VIEWS_PATH . '/shared/chatbot.php'; ?>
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
