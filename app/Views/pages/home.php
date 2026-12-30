<?php
$orderedHomeSections = function_exists('normalizeHomepageSectionOrder')
    ? normalizeHomepageSectionOrder()
    : ['hero', 'hiring_banner', 'categories', 'featured_ads', 'featured_jobs', 'latest_jobs', 'faq', 'cta'];
foreach ($orderedHomeSections as $homeSectionKey):
    if (function_exists('isHomepageSectionEnabled') && !isHomepageSectionEnabled($homeSectionKey)) {
        continue;
    }
    switch ($homeSectionKey):
        case 'hero':
?>
<!-- Hero Section -->
<section class="hero-premium-section" data-home-section="hero">
    <!-- Seamless ambient radial glows (closest-side multi-stop gradient prevents hard edges) -->
    <div class="nh-ambient-760 hero-ambient-right"></div>
    <div class="nh-ambient-640 hero-ambient-left"></div>
    
    <div class="container">
        <div class="grid grid-2 gap-4 items-center hero-premium-grid nh-ai-center">
            <!-- Left Side: Copy, Search, Stats -->
            <div class="hero-left-column">
                <span class="premium-pill hero-pill">
                    <i class="fas fa-bolt hero-pill-icon"></i> <?= e(getSetting('hero_badge_text', getSetting('homepage_hero_badge', 'Next-Gen Automated Career Portal'))) ?>
                </span>
                
                <h1 class="hero-title">
                    <?php
                    $rawHeroTitle = getSetting('hero_title', getSetting('homepage_hero_title', "Find Your Dream Job\nBuild Your Future"));
                    $safeHeroTitle = e(trim((string) $rawHeroTitle));
                    $safeHeroTitle = str_replace('Dream Job Build Your Future', "Dream Job<br>Build Your Future", $safeHeroTitle);
                    $safeHeroTitle = nl2br($safeHeroTitle, false);
                    if (str_contains($safeHeroTitle, 'Dream Job')) {
                        $safeHeroTitle = preg_replace('/\bDream Job\b/', '<span class="highlight">Dream Job</span>', $safeHeroTitle, 1);
                    }
                    echo $safeHeroTitle;
                    ?>
                </h1>
                
                <p class="hero-subtitle nh-mw-580">
                    <?= e(getSetting('hero_subtitle', getSetting('homepage_hero_subtitle', __('common.hero_subtitle')))) ?>
                </p>
                
                <!-- Search Bar -->
                <form class="hero-search hero-search-elevated mb-4" action="<?= url('/jobs') ?>" method="GET" id="heroSearchForm">
                    <div class="input-icon search-input-wrapper nh-pos-rel">
                        <label for="heroJobSearchInput" class="sr-only">Job title, keywords, or company</label>
                        <i class="fas fa-search search-icon"></i>
                        <input type="text" name="search" id="heroJobSearchInput" autocomplete="off" class="search-input" placeholder="<?= e(getSetting('hero_search_keyword_placeholder', 'Job title, keywords, or company...')) ?>">
                        <div id="heroJobSuggestionsBox" class="nh-ac-dropdown"></div>
                    </div>
                    <div class="location-autocomplete">
                        <div class="nh-pos-rel">
                            <label for="heroLocationInput" class="sr-only">City, state, or pin</label>
                            <i class="fas fa-map-marker-alt hero-loc-icon"></i>
                            <input type="text" name="location" id="heroLocationInput" class="location-input hero-loc-input" autocomplete="off" placeholder="<?= e(getSetting('hero_search_location_placeholder', 'City, state, or pin...')) ?>">
                        </div>
                        <input type="hidden" name="state_id" id="heroStateId">
                        <input type="hidden" name="district_id" id="heroDistrictId">
                        <div id="heroLocationSuggestions" class="nh-minw-260 nh-mw-380 nh-ac-dropdown nh-ac-dropdown--loc"></div>
                    </div>
                    <button type="submit" class="search-btn"><i class="fas fa-search"></i> <?= htmlspecialchars(getSetting('hero_search_btn_text', __('common.search'))) ?></button>
                </form>
                
                <!-- Stats Counter (100% Dynamic Live DB Counts or Admin Custom Overrides) -->
                <?php $dynHome = $dynamicStats ?? getDynamicPortalStats(); ?>
                <div class="hero-stats hero-stats-row">
                    <div class="hero-stat nh-ta-left">
                        <div class="hero-stat-value" data-count="<?= (int) $dynHome['slots'][1]['count'] ?>"><?= e($dynHome['slots'][1]['val']) ?></div>
                        <div class="hero-stat-label nh-c-sec nh-fs-13 nh-tt-upper nh-ls-1 nh-mt-4"><?= e($dynHome['slots'][1]['lbl']) ?></div>
                    </div>
                    <div class="hero-stat nh-ta-left">
                        <div class="hero-stat-value hero-stat-val-accent" data-count="<?= (int) $dynHome['slots'][2]['count'] ?>"><?= e($dynHome['slots'][2]['val']) ?></div>
                        <div class="hero-stat-label nh-c-sec nh-fs-13 nh-tt-upper nh-ls-1 nh-mt-4"><?= e($dynHome['slots'][2]['lbl']) ?></div>
                    </div>
                    <div class="hero-stat nh-ta-left">
                        <div class="hero-stat-value hero-stat-val-primary" data-count="<?= (int) $dynHome['slots'][3]['count'] ?>"><?= e($dynHome['slots'][3]['val']) ?></div>
                        <div class="hero-stat-label nh-c-sec nh-fs-13 nh-tt-upper nh-ls-1 nh-mt-4"><?= e($dynHome['slots'][3]['lbl']) ?></div>
                    </div>
                </div>
            </div>
            <!-- Right Side: Premium Interactive Mockup Graphic with 3D Float Cards -->
            <div class="hero-right-column hero-right-stage">
                <!-- Smooth multi-stop radial ambient aura (zero blur-box compositor clipping) -->
                <div class="nh-ambient-620 hero-aura-primary"></div>
                <div class="nh-ambient-520 hero-aura-accent"></div>
                
                <!-- Floating Container that animates up/down and sizes the mockup -->
                <div class="hero-graphic-float-container nh-mw-400">
                    
                    <!-- Inner Wrapper that holds 3D tilt & hover effects -->
                    <div class="hero-graphic-3d-wrapper">
                        
                        <!-- Base Mockup Image with Glass Sheen micro-interaction -->
                        <div class="mockup-glass-card">
                            <?php 
                            $rawHero = getSetting('hero_image') ?: getSetting('homepage_hero_image') ?: 'images/hero_premium.webp';
                            $resolvedHeroRel = (str_starts_with($rawHero, 'images/') && file_exists(PUBLIC_PATH . '/' . $rawHero))
                                ? $rawHero
                                : (file_exists(PUBLIC_PATH . '/uploads/' . ltrim($rawHero, '/'))
                                    ? ('uploads/' . ltrim($rawHero, '/'))
                                    : (file_exists(PUBLIC_PATH . '/images/hero_premium.webp') ? 'images/hero_premium.webp' : 'images/hero_hiring_banner.webp'));
                            $heroMedia = function_exists('responsiveImageSources')
                                ? responsiveImageSources($resolvedHeroRel, [540, 768])
                                : ['avif_srcset' => '', 'webp_srcset' => '', 'fallback_url' => webpAsset($resolvedHeroRel)];
                            ?>
                            <picture>
                                <source media="(max-width: 768px)" srcset="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7">
                                <?php if (!empty($heroMedia['avif_srcset'])): ?>
                                <source srcset="<?= e($heroMedia['avif_srcset']) ?>" sizes="(max-width: 768px) 1px, 400px" type="image/avif">
                                <?php endif; ?>
                                <?php if (!empty($heroMedia['webp_srcset'])): ?>
                                <source srcset="<?= e($heroMedia['webp_srcset']) ?>" sizes="(max-width: 768px) 1px, 400px" type="image/webp">
                                <?php endif; ?>
                                <img loading="eager" decoding="async" src="<?= e($heroMedia['fallback_url']) ?>" alt="<?= e(getSetting('site_name', APP_NAME)) ?> Platform Dashboard Preview" width="1024" height="1024" fetchpriority="high" class="hero-preview-img">
                            </picture>
                            <div class="mockup-sheen"></div>
                        </div>

                        <!-- Overlay Card 1: Live Positions Counter (Top-Left) -->
                        <div class="floating-glass-card hover-lift hero-float-card hero-float-card--top">
                            <div class="hero-float-metric-accent">
                                <?= e($dynHome['slots'][1]['val']) ?>
                            </div>
                            <div>
                                <div class="hero-float-title"><?= e($dynHome['slots'][1]['lbl']) ?></div>
                                <div class="hero-float-sub">
                                    <span class="live-dot hero-live-dot"></span> <?= e(getSetting('hero_card1_label', 'Updated Live')) ?>
                                </div>
                            </div>
                        </div>

                        <!-- Overlay Card 2: Partner Companies (Bottom-Right) -->
                        <div class="floating-glass-card hover-lift hero-float-card hero-float-card--bottom">
                            <div class="hero-float-icon-primary">
                                <i class="fas fa-building nh-fs-14"></i>
                            </div>
                            <div>
                                <div class="hero-float-title-sm"><?= e($dynHome['slots'][2]['val']) ?> <?= e($dynHome['slots'][2]['lbl']) ?></div>
                                <div class="hero-float-sub-sm"><?= e(getSetting('hero_card2_label', 'Verified Hiring Portal')) ?></div>
                            </div>
                        </div>

                        <!-- Floating Badge: Applications / Seekers count -->
                        <div class="floating-glass-card hero-float-pill hero-float-pill--seekers">
                            <i class="fas fa-paper-plane nh-c-warning nh-fs-11"></i>
                            <span class="hero-float-pill-text"><?= e($dynHome['slots'][4]['val']) ?> <?= e($dynHome['slots'][4]['lbl']) ?></span>
                        </div>

                        <!-- Floating Badge: Video Interview badge -->
                        <div class="floating-glass-card hero-float-pill hero-float-pill--rtc">
                            <i class="fas fa-video hero-rtc-icon"></i>
                            <span class="hero-float-pill-text"><?= e(getSetting('hero_card3_label', 'WebRTC Rooms')) ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
<?php
            break;
        case 'hiring_banner':
?>

<!-- Styles moved to css/style.css for cacheability -->


<!-- Hiring Banner — "India's Largest Job Portal" -->
<section class="hiring-banner-section" data-home-section="hiring_banner">
    <!-- Subtle decorative floating icons -->
    <div class="hide-on-mobile hiring-deco-icon hiring-deco-1"><i class="fas fa-laptop-code"></i></div>
    <div class="hide-on-mobile hiring-deco-icon hiring-deco-2"><i class="fas fa-user-tie"></i></div>
    <div class="hide-on-mobile hiring-deco-icon hiring-deco-3"><i class="fas fa-briefcase"></i></div>

    <div class="container hiring-banner-container">
        <div class="hiring-banner-row">
            
            <!-- Left Side: Call to Actions & Cards -->
            <div class="hiring-left-col nh-flex-min-260 nh-mw-580">
                <span class="premium-pill hiring-pill">
                    <i class="fas fa-network-wired"></i> <?= e(getSetting('hub_badge_text', getSetting('placement_hub_pill', 'Dual Placement Hub'))) ?>
                </span>
                
                <h2 class="hiring-heading">
                    <?php
                    $rawHubTitle = e(getSetting('hub_title', getSetting('placement_hub_title', "India's Largest Job Portal")));
                    echo str_contains($rawHubTitle, 'Largest')
                        ? preg_replace('/\bLargest\b/', '<span class="highlight">Largest</span>', $rawHubTitle, 1)
                        : $rawHubTitle;
                    ?>
                </h2>
                
                <p class="hiring-subtitle">
                    <?= e(getSetting('hub_subtitle', getSetting('placement_hub_subtitle', "Connecting over 4Cr+ candidates with India's top employers. Select your path below to begin matching skills with real-time vacancies."))) ?>
                </p>

                <!-- Interactive Path Cards -->
                <div class="nh-d-flex nh-flex-col nh-gap-20">
                    
                    <!-- Card 1: Recruiters -->
                    <div class="hiring-path-card">
                        <div class="hiring-path-icon hiring-path-icon--emp">
                            <i class="fas fa-building"></i>
                        </div>
                        <div class="nh-flex-1">
                            <h3 class="hiring-path-title"><?= e(getSetting('hub_emp_title', getSetting('placement_hub_emp_title', 'For Employers'))) ?></h3>
                            <p class="hiring-path-desc"><?= e(getSetting('hub_emp_desc', getSetting('placement_hub_emp_desc', 'Post job openings, parse resume pools, and connect with top-tier talent within 48 hours.'))) ?></p>
                            <a href="<?= url('/register/recruiter') ?>" class="btn hiring-path-btn hiring-path-btn--emp"><?= e(getSetting('hub_emp_btn', getSetting('placement_hub_emp_btn', 'Hire now'))) ?> <i class="fas fa-chevron-right nh-fs-11 nh-ml-4"></i></a>
                        </div>
                    </div>

                    <!-- Card 2: Candidates -->
                    <div class="hiring-path-card hiring-path-card--seeker">
                        <div class="hiring-path-icon hiring-path-icon--seeker">
                            <i class="fas fa-user-graduate"></i>
                        </div>
                        <div class="nh-flex-1">
                            <h3 class="hiring-path-title"><?= e(getSetting('hub_seeker_title', getSetting('placement_hub_skr_title', 'For Job Seekers'))) ?></h3>
                            <p class="hiring-path-desc"><?= e(getSetting('hub_seeker_desc', getSetting('placement_hub_skr_desc', 'Build an AI-compatible resume, explore verified openings, and land your next role.'))) ?></p>
                            <a href="<?= url('/register') ?>" class="btn hiring-path-btn hiring-path-btn--seeker"><?= e(getSetting('hub_seeker_btn', getSetting('placement_hub_skr_btn', 'Get a job'))) ?> <i class="fas fa-chevron-right nh-fs-11 nh-ml-4"></i></a>
                        </div>
                    </div>

                </div>
            </div>

            <!-- Right Side: Graphic/Illustration -->
            <?php
            $hiringBannerPath = trim((string)getSetting('hiring_banner_image', ''));
            $isDefaultBanner = ($hiringBannerPath === '' || $hiringBannerPath === 'images/hero_hiring_banner.webp');
            $bannerMedia = $isDefaultBanner && function_exists('responsiveImageSources')
                ? responsiveImageSources('images/hero_hiring_banner.webp', [540, 768])
                : ['avif_srcset' => '', 'webp_srcset' => '', 'fallback_url' => ($isDefaultBanner ? asset('images/hero_hiring_banner.webp') : getSettingMediaUrl($hiringBannerPath))];
            $hiringBannerAlt = siteBrandName() . ' Hiring Hub';
            $bannerSizes = '(max-width: 768px) calc(100vw - 32px), 540px';
            ?>
            <div class="hiring-right-col nh-flex-min-260">
                <picture>
                    <?php if (!empty($bannerMedia['avif_srcset'])): ?>
                    <source srcset="<?= e($bannerMedia['avif_srcset']) ?>" sizes="<?= e($bannerSizes) ?>" type="image/avif">
                    <?php endif; ?>
                    <?php if (!empty($bannerMedia['webp_srcset'])): ?>
                    <source srcset="<?= e($bannerMedia['webp_srcset']) ?>" sizes="<?= e($bannerSizes) ?>" type="image/webp">
                    <?php elseif (str_ends_with(strtolower($bannerMedia['fallback_url']), '.webp')): ?>
                    <source srcset="<?= e($bannerMedia['fallback_url']) ?>" type="image/webp">
                    <?php endif; ?>
                    <img loading="lazy" decoding="async" 
                        class="hiring-banner-img"
                        src="<?= e($bannerMedia['fallback_url']) ?>" 
                        alt="<?= e($hiringBannerAlt) ?>" 
                        width="540" height="540"
                    >
                </picture>
            </div>

        </div>
    </div>
</section>
<?php
            break;
        case 'categories':
?>

<!-- Browse by Category -->
<section class="section" data-home-section="categories">
    <div class="container">
        <div class="text-center mb-4">
            <h2 class="fade-in-up home-section-title"><?= htmlspecialchars(getSetting('categories_title', __('common.categories_title'))) ?></h2>
            <p class="fade-in-up home-anim-delay-1 home-section-subtitle"><?= htmlspecialchars(getSetting('categories_subtitle', __('common.categories_subtitle'))) ?></p>
        </div>
        
        <div class="grid grid-4 gap-2 stagger-children">
            <?php foreach (array_slice($categories ?? [], 0, 8) as $cat): ?>
            <a href="<?= e(url('/jobs?category_id=' . $cat['id'])) ?>" class="category-card fade-in-up nh-bg-glass nh-b-border nh-br-16 nh-p-20 nh-tr-300">
                <div class="category-icon">
                    <i class="fas <?= e($cat['icon'] ?? 'fa-briefcase') ?>"></i>
                </div>
                <div>
                    <div class="category-name nh-fs-15 nh-fw-600"><?= e($cat['name']) ?></div>
                    <div class="category-count nh-fs-12 nh-c-muted nh-mt-4"><?= (int)($cat['job_count'] ?? 0) ?> open positions</div>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php
            break;
        case 'featured_ads':
?>
<!-- Featured Jobs -->
<?php if (!empty($homepageFeaturedAds) && (!function_exists('isModuleEnabled') || (isModuleEnabled('module_ads_enabled') && isModuleEnabled('advertising_enabled')))): ?>
<!-- Featured Opportunities -->
<section class="section home-section-pt0" data-home-section="featured_ads">
    <div class="container">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12 nh-mb-24">
            <h2 class="fade-in-up home-section-title home-section-title--ads"><?= htmlspecialchars(getSetting('featured_ads_title', 'Featured Opportunities')) ?></h2>
            <span class="badge badge-sm nh-bg-primary nh-c-white nh-fs-11 nh-fw-700 nh-br-12 nh-p-3-10"><?= htmlspecialchars(getSetting('featured_ads_badge', 'Promoted')) ?></span>
        </div>
        <div class="grid grid-4 gap-3">
            <?php foreach ($homepageFeaturedAds as $ad):
                $homeAdClickUrl = url('/ads/click/' . ($ad['id'] ?? $ad['booking_reference'] ?? '') . (empty($ad['is_house_ad']) ? '?type=marketplace' : ''));
            ?>
            <a href="<?= e($homeAdClickUrl) ?>" class="job-card nh-td-none nh-bg-card nh-b-border nh-br-16 nh-p-20 nh-d-block" target="_blank" rel="noopener">
                <div class="nh-fw-700 nh-fs-15 nh-mb-6 nh-c-text"><?= e($ad['headline'] ?? $ad['campaign_name'] ?? 'Opportunity') ?></div>
                <div class="nh-fs-12 nh-c-sec nh-mb-12"><?= e($ad['description'] ?? $ad['body'] ?? '') ?></div>
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-fs-11 nh-c-primary nh-fw-600">
                    <span>Learn More <i class="fas fa-external-link-alt"></i></span>
                    <span class="nh-fs-10 nh-c-muted nh-tt-upper">Sponsored</span>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>
<?php
            break;
        case 'featured_jobs':
?>
<?php if (!empty($featuredJobs)): ?>
<section class="section home-section-pt0" data-home-section="featured_jobs">
    <div class="container">
        <div class="home-section-header-row">
            <h2 class="fade-in-up home-section-title home-section-title--tight"><?= htmlspecialchars(getSetting('featured_jobs_title', __('common.featured_title'))) ?></h2>
            <a href="<?= url('/jobs') ?>" class="btn btn-outline btn-sm fade-in-up"><?= e(getSetting('featured_jobs_btn_text', 'View All')) ?> <i class="fas fa-arrow-right"></i></a>
        </div>
        
        <div class="grid grid-3 gap-3 stagger-children">
            <?php foreach ($featuredJobs as $job): ?>
            <a href="<?= e(jobUrl($job)) ?>" class="job-card fade-in-up home-featured-job-card">
                <div class="job-card-header nh-d-flex nh-ai-start nh-jc-between nh-gap-12 nh-mb-14">
                    <div class="nh-d-flex nh-ai-center nh-gap-12 nh-min-w-0 nh-flex-1">
                        <div class="job-card-logo home-card-logo">
                            <?php if ($job['company_logo']): ?>
                                <img loading="lazy" decoding="async" src="<?= e(webpAsset('uploads/' . $job['company_logo'])) ?>" alt="<?= e($job['company_name']) ?> logo" width="44" height="44" class="nh-obj-cover">
                            <?php else: ?>
                                <i class="fas fa-building nh-c-primary nh-fs-18"></i>
                            <?php endif; ?>
                        </div>
                        <div class="job-card-info nh-min-w-0 nh-flex-1">
                            <div class="job-card-title nh-fs-15 nh-fw-700 nh-c-text nh-ws-nowrap nh-ov-hidden nh-text-ellipsis" title="<?= e($job['title']) ?>"><?= e($job['title']) ?></div>
                            <div class="job-card-company nh-fs-12 nh-c-sec nh-d-flex nh-ai-center nh-gap-4 nh-mt-2 nh-ws-nowrap nh-ov-hidden nh-text-ellipsis">
                                <span><?= e($job['company_name']) ?></span>
                                <?php if ($job['company_verified']): ?>
                                    <i class="fas fa-check-circle nh-c-accent nh-fs-11" title="Verified Employer"></i>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <span class="badge-featured home-badge-featured-inline">Featured</span>
                </div>
                <div class="job-card-tags">
                    <?php if ($job['city']): ?>
                    <span class="job-tag nh-bg-input nh-b-border nh-fs-11 nh-c-sec"><i class="fas fa-map-marker-alt"></i> <?= e($job['city']) ?></span>
                    <?php endif; ?>
                    <span class="job-tag nh-bg-input nh-b-border nh-fs-11 nh-c-sec"><i class="fas fa-clock"></i> <?= e(ucfirst(str_replace('_', ' ', $job['work_type']))) ?></span>
                </div>
                <div class="job-card-meta home-job-meta-divider">
                    <span class="job-card-salary nh-c-accent nh-fw-700"><?= formatSalaryRange($job['salary_min'], $job['salary_max']) ?></span>
                    <span class="job-card-date nh-fs-11 nh-c-muted"><?= timeAgo($job['created_at']) ?></span>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>
<?php
            break;
        case 'latest_jobs':
?>
<!-- Latest Jobs -->
<?php if (!empty($latestJobs)): ?>
<section class="section home-section-pt0" data-home-section="latest_jobs">
    <div class="container">
        <div class="home-section-header-row">
            <h2 class="fade-in-up home-section-title home-section-title--tight"><?= htmlspecialchars(getSetting('latest_jobs_title', __('common.latest_jobs'))) ?></h2>
            <a href="<?= url('/jobs') ?>" class="btn btn-outline btn-sm fade-in-up"><?= htmlspecialchars(getSetting('latest_jobs_view_all_text', 'View All')) ?> <i class="fas fa-arrow-right"></i></a>
        </div>
        
        <div class="grid grid-4 gap-3 stagger-children">
            <?php foreach ($latestJobs as $job): ?>
            <a href="<?= e(jobUrl($job)) ?>" class="job-card fade-in-up nh-td-none nh-bg-card nh-b-border nh-br-16 nh-p-20 nh-tr-300">
                <div class="job-card-header">
                    <div class="job-card-logo home-card-logo home-card-logo--sm">
                        <?php if ($job['company_logo']): ?>
                            <img loading="lazy" decoding="async" src="<?= e(webpAsset('uploads/' . $job['company_logo'])) ?>" alt="<?= e($job['company_name']) ?> logo" width="40" height="40">
                        <?php else: ?>
                            <i class="fas fa-building nh-c-sec"></i>
                        <?php endif; ?>
                    </div>
                    <div class="job-card-info">
                        <div class="job-card-title nh-fs-15 nh-fw-600 nh-c-text"><?= e($job['title']) ?></div>
                        <div class="job-card-company nh-fs-12 nh-c-sec"><?= e($job['company_name']) ?></div>
                    </div>
                </div>
                <div class="job-card-tags">
                    <?php if ($job['city']): ?>
                    <span class="job-tag nh-bg-input nh-b-border nh-fs-11 nh-p-2-8 nh-c-sec"><i class="fas fa-map-marker-alt"></i> <?= e($job['city']) ?></span>
                    <?php endif; ?>
                    <span class="job-tag nh-bg-input nh-b-border nh-fs-11 nh-p-2-8 nh-c-sec"><i class="fas fa-laptop"></i> <?= e(ucfirst(str_replace('_', ' ', $job['work_type']))) ?></span>
                </div>
                <div class="job-card-meta nh-pt-12 nh-bt-border">
                    <span class="job-card-salary nh-c-accent nh-fw-600 nh-fs-13"><?= formatSalaryRange($job['salary_min'], $job['salary_max']) ?></span>
                    <span class="job-card-date nh-fs-11 nh-c-muted"><?= timeAgo($job['created_at']) ?></span>
                </div>
            </a>
            <?php endforeach; ?>
        </div>

        <!-- Center Action Button: See All Jobs -->
        <div class="fade-in-up home-see-all-wrap">
            <a href="<?= url('/jobs') ?>" class="btn btn-primary btn-lg home-see-all-btn">
                <i class="fas fa-briefcase"></i> <?= e(getSetting('latest_jobs_btn_text', 'See All Latest Jobs')) ?> <i class="fas fa-arrow-right"></i>
            </a>
        </div>
    </div>
</section>
<?php endif; ?>
<?php
            break;
        case 'faq':
?>
<!-- FAQ Section -->
<?php if (!empty($faqs) && (!function_exists('isModuleEnabled') || isModuleEnabled('module_faqs_enabled'))): ?>
<section class="section home-faq-section" data-home-section="faq">
    <div class="container">
        <div class="text-center mb-4">
            <span class="premium-pill home-faq-pill">
                <i class="fas fa-question-circle"></i> <?= e(getSetting('faq_badge_text', getSetting('homepage_faq_pill', 'Got Questions?'))) ?>
            </span>
            <h2 class="fade-in-up home-faq-heading"><?= e(getSetting('faq_title', getSetting('homepage_faq_title', 'Frequently Asked Questions'))) ?></h2>
            <p class="fade-in-up nh-mw-550 nh-mx-auto nh-c-sec home-anim-delay-1"><?= e(getSetting('faq_subtitle', getSetting('homepage_faq_subtitle', 'Quick answers to help you navigate our career platform and hiring tools.'))) ?></p>
        </div>
        
        <div class="nh-mw-820 nh-mx-auto nh-d-flex nh-flex-col nh-gap-14">
            <?php foreach ($faqs as $index => $faq): 
                $homeFaqId = $faq['id'] ?? ($index + 1);
            ?>
            <div class="faq-accordion-item <?= $index === 0 ? 'active' : '' ?>" id="home-faq-item-<?= (int)$homeFaqId ?>">
                <button type="button" 
                        class="faq-accordion-toggle" 
                        id="home-faq-toggle-<?= (int)$homeFaqId ?>"
                        aria-expanded="<?= $index === 0 ? 'true' : 'false' ?>"
                        aria-controls="home-faq-content-<?= (int)$homeFaqId ?>">
                    <span class="faq-question-text"><?= e($faq['question']) ?></span>
                    <div class="faq-icon-wrapper" aria-hidden="true">
                        <i class="fas fa-plus faq-accordion-icon"></i>
                    </div>
                </button>
                <div class="faq-accordion-content" 
                     id="home-faq-content-<?= (int)$homeFaqId ?>"
                     role="region"
                     aria-labelledby="home-faq-toggle-<?= (int)$homeFaqId ?>">
                    <div class="faq-answer-inner">
                        <?= nl2br(e($faq['answer'])) ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>
<?php
            break;
        case 'cta':
?>
<!-- CTA Section -->
<?php
$ctaBannerImg = trim((string)getSetting('cta_banner_image', ''));
$ctaBannerUrl = $ctaBannerImg !== '' ? getSettingMediaUrl($ctaBannerImg) : '';
?>
<section class="section home-cta-section" data-home-section="cta">
    <div class="container">
        <div class="glass-card text-center home-cta-card">
            <?php if ($ctaBannerUrl !== ''): ?>
                <div class="nh-mb-20">
                    <img loading="lazy" decoding="async" src="<?= e($ctaBannerUrl) ?>" alt="<?= e(siteBrandName()) ?>" width="320" height="160" class="home-cta-banner-img">
                </div>
            <?php endif; ?>
            <h2 class="fade-in-up home-cta-title">
                <?= htmlspecialchars(getSetting('footer_cta_title', getSetting('cta_box_title', __('common.cta_title')))) ?>
            </h2>
            <p class="fade-in-up nh-mw-500 nh-c-sec home-anim-delay-1 home-cta-subtitle">
                <?= htmlspecialchars(getSetting('footer_cta_subtitle', getSetting('cta_box_subtitle', __('common.cta_subtitle')))) ?>
            </p>
            <div class="flex justify-center gap-2 fade-in-up home-anim-delay-2 home-cta-actions">
                <a href="<?= htmlspecialchars(getSetting('cta_box_btn1_url', url('/register'))) ?>" class="btn btn-primary btn-lg">
                    <i class="fas fa-user-plus"></i> <?= htmlspecialchars(getSetting('footer_cta_btn_text', getSetting('cta_box_btn1_text', __('common.cta_btn_get_started')))) ?>
                </a>
                <a href="<?= htmlspecialchars(getSetting('cta_box_btn2_url', url('/jobs'))) ?>" class="btn btn-outline btn-lg">
                    <i class="fas fa-search"></i> <?= htmlspecialchars(getSetting('footer_cta_btn2_text', getSetting('cta_box_btn2_text', __('common.cta_btn_browse_jobs')))) ?>
                </a>
            </div>
        </div>
    </div>
</section>
<?php
            break;
    endswitch;
endforeach;
?>

<script nonce="<?= cspNonce() ?>">
// Home page location & keyword autocomplete
(function() {
    // 1. Location Autocomplete
    const input = document.getElementById('heroLocationInput');
    const sugBox = document.getElementById('heroLocationSuggestions');
    const stateInput = document.getElementById('heroStateId');
    const distInput = document.getElementById('heroDistrictId');
    if (input && sugBox) {
        let debounce = null;
        let locAbortCtrl = null;
        let lastLocQuery = '';
        const locCache = new Map();

        input.addEventListener('input', function() {
            clearTimeout(debounce);
            const q = this.value.trim();

            if (q === lastLocQuery && q.length >= 2) return;

            if (q.length < 2) {
                if (locAbortCtrl) {
                    locAbortCtrl.abort();
                    locAbortCtrl = null;
                }
                lastLocQuery = '';
                sugBox.classList.remove('is-open');
                sugBox.innerHTML = '';
                return;
            }

            if (locCache.has(q)) {
                lastLocQuery = q;
                renderLocationSuggestions(locCache.get(q));
                return;
            }

            debounce = setTimeout(() => {
                if (locAbortCtrl) {
                    locAbortCtrl.abort();
                }
                locAbortCtrl = new AbortController();

                // Display lightweight accessible skeleton suggestions while fetching
                sugBox.classList.add('is-open');
                if (window.NexHireSkeletons) {
                    sugBox.innerHTML = window.NexHireSkeletons.suggestions(3);
                }

                fetch('<?= url('/api/location-search') ?>?q=' + encodeURIComponent(q), {
                    signal: locAbortCtrl.signal
                })
                    .then(r => r.json())
                    .then(data => {
                        locCache.set(q, data);
                        lastLocQuery = q;
                        renderLocationSuggestions(data);
                    })
                    .catch(err => {
                        if (err && err.name === 'AbortError') return;
                        sugBox.classList.remove('is-open');
                    });
            }, 300);
        });

        function renderLocationSuggestions(data) {
            if (!data || !data.length) { sugBox.classList.remove('is-open'); return; }
            sugBox.innerHTML = '';
            data.forEach(item => {
                const div = document.createElement('div');
                const icon = item.type === 'state' ? 'fa-flag' : item.type === 'district' ? 'fa-city' : 'fa-map-pin';
                const badge = item.type.charAt(0).toUpperCase() + item.type.slice(1);
                div.className = 'nh-ac-item';
                div.innerHTML = `<i class="fas ${icon} nh-ac-loc-icon"></i> <span class="nh-ac-loc-label">${item.label}</span> <span class="nh-ac-loc-badge">${badge}</span>`;
                div.onclick = () => {
                    input.value = item.label;
                    if (stateInput) stateInput.value = item.state_id || '';
                    if (distInput) distInput.value = item.district_id || '';
                    sugBox.classList.remove('is-open');
                };
                sugBox.appendChild(div);
            });
            sugBox.classList.add('is-open');
        }
        
        document.addEventListener('click', (e) => {
            if (!input.contains(e.target) && !sugBox.contains(e.target)) {
                sugBox.classList.remove('is-open');
            }
        });
        
        input.addEventListener('change', function() {
            if (!this.value.trim()) {
                if (stateInput) stateInput.value = '';
                if (distInput) distInput.value = '';
            }
        });
    }

    // 2. Job Title & Company Autocomplete
    const jobInput = document.getElementById('heroJobSearchInput');
    const jobBox = document.getElementById('heroJobSuggestionsBox');
    const heroForm = document.getElementById('heroSearchForm');
    if (jobInput && jobBox) {
        let jobDebounce = null;
        let jobAbortCtrl = null;
        let lastHeroJobQuery = '';
        const heroJobCache = new Map();

        jobInput.addEventListener('input', function() {
            clearTimeout(jobDebounce);
            const q = this.value.trim();

            if (q === lastHeroJobQuery && q.length >= 1) return;

            if (q.length < 1) {
                if (jobAbortCtrl) {
                    jobAbortCtrl.abort();
                    jobAbortCtrl = null;
                }
                lastHeroJobQuery = '';
                jobBox.classList.remove('is-open');
                jobBox.innerHTML = '';
                return;
            }

            if (heroJobCache.has(q)) {
                lastHeroJobQuery = q;
                renderHeroJobSuggestions(heroJobCache.get(q));
                return;
            }

            jobDebounce = setTimeout(() => {
                if (jobAbortCtrl) {
                    jobAbortCtrl.abort();
                }
                jobAbortCtrl = new AbortController();

                // Display lightweight accessible skeleton suggestions while fetching
                jobBox.classList.add('is-open');
                if (window.NexHireSkeletons) {
                    jobBox.innerHTML = window.NexHireSkeletons.suggestions(3);
                }

                fetch('<?= url('/api/jobs/suggestions') ?>?q=' + encodeURIComponent(q), {
                    signal: jobAbortCtrl.signal
                })
                    .then(r => r.json())
                    .then(res => {
                        heroJobCache.set(q, res);
                        lastHeroJobQuery = q;
                        renderHeroJobSuggestions(res);
                    })
                    .catch(err => {
                        if (err && err.name === 'AbortError') return;
                        jobBox.classList.remove('is-open');
                    });
            }, 300);
        });

        function renderHeroJobSuggestions(res) {
            const titles = res.titles || [];
            const comps = res.companies || [];
            if (!titles.length && !comps.length) {
                jobBox.classList.remove('is-open');
                return;
            }
            jobBox.innerHTML = '';
            
            // Matching job titles (A05-BUG-01: safe DOM textContent to prevent HTML/XSS injection)
            titles.forEach(title => {
                const row = document.createElement('div');
                row.className = 'nh-ac-item nh-ac-item--start';
                const icon = document.createElement('i');
                icon.className = 'fas fa-search nh-ac-job-icon';
                const span = document.createElement('span');
                span.textContent = String(title ?? '');
                row.appendChild(icon);
                row.appendChild(document.createTextNode(' '));
                row.appendChild(span);
                row.onclick = () => {
                    jobInput.value = title;
                    jobBox.classList.remove('is-open');
                    if (heroForm) heroForm.submit();
                };
                jobBox.appendChild(row);
            });

            // Matching companies
            comps.forEach(c => {
                const row = document.createElement('div');
                row.className = 'nh-ac-item nh-ac-item--start nh-ac-item--company';
                const icon = document.createElement('i');
                icon.className = 'fas fa-building nh-ac-comp-icon';
                const strong = document.createElement('strong');
                strong.textContent = String(c.name ?? '');
                const tag = document.createElement('span');
                tag.className = 'nh-ac-comp-tag';
                tag.textContent = 'Company';
                row.appendChild(icon);
                row.appendChild(document.createTextNode(' '));
                row.appendChild(strong);
                row.appendChild(document.createTextNode(' '));
                row.appendChild(tag);
                row.onclick = () => {
                    window.location.href = '<?= url('/companies/') ?>' + encodeURIComponent(c.slug || c.name);
                };
                jobBox.appendChild(row);
            });

            jobBox.classList.add('is-open');
        }

        document.addEventListener('click', (e) => {
            if (!jobInput.contains(e.target) && !jobBox.contains(e.target)) {
                jobBox.classList.remove('is-open');
            }
        });
    }
})();
</script>
