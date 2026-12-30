<div class="jobs-search-shell">
    <div class="container">

        <div class="search-grid-layout">
            
            <!-- LEFT COLUMN: Filters (Desktop only / sliding drawer on mobile) -->
            <aside class="filters-aside" id="filtersAside" aria-label="Job Filters">
                <div class="glass-card jobs-filters-card">
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-20">
                        <h3 class="nh-m-0"><i class="fas fa-filter"></i> Filters</h3>
                        <button type="button" class="btn-close-filters" data-csp-click="toggleMobileFilters" aria-label="Close"><i class="fas fa-times"></i></button>
                    </div>
                    
                    <form method="GET" action="<?= url('/jobs') ?>" id="filterForm">
                        <input type="hidden" name="search" value="<?= e($filters['search'] ?? '') ?>">
                        <input type="hidden" name="all_jobs" id="filterAllJobsInput" value="<?= !empty($allJobsMode) ? '1' : '' ?>">
                        <?php if (!empty($filters['is_urgent'])): ?><input type="hidden" name="is_urgent" value="1"><?php endif; ?>
                        <?php if (!empty($filters['is_walk_in'])): ?><input type="hidden" name="is_walk_in" value="1"><?php endif; ?>
                        
                        <div class="form-group">
                            <label for="filterCategorySelect" class="form-label">Category</label>
                            <select name="category_id" id="filterCategorySelect" aria-label="Category" class="form-control modern-select" data-csp-change="applyFiltersAjax">
                                <option value="">All Categories</option>
                                <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int)$cat['id'] ?>" <?= ($filters['category_id'] ?? '') == $cat['id'] ? 'selected' : '' ?>><?= e($cat['name']) ?> (<?= (int)$cat['job_count'] ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="filterStateSelect" class="form-label"><i class="fas fa-map-marker-alt nh-c-primary nh-mr-4"></i> State</label>
                            <select name="state_id" id="filterStateSelect" aria-label="State" class="form-control modern-select" data-csp-change="onFilterStateChange" data-csp-arg0-type="this">
                                <option value="">All States</option>
                                <?php foreach ($states as $st): ?>
                                <option value="<?= (int)$st['id'] ?>" <?= ($filters['state_id'] ?? '') == $st['id'] ? 'selected' : '' ?>><?= e($st['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="filterDistrictSelect" class="form-label"><i class="fas fa-city nh-c-primary nh-mr-4"></i> District</label>
                            <select name="district_id" id="filterDistrictSelect" aria-label="District" class="form-control modern-select" data-csp-change="applyFiltersAjax">
                                <option value="">All Districts</option>
                                <?php foreach ($districts as $dt): ?>
                                <option value="<?= (int)$dt['id'] ?>" <?= ($filters['district_id'] ?? '') == $dt['id'] ? 'selected' : '' ?>><?= e($dt['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Education Qualification Filter -->
                        <div class="form-group">
                            <label for="filterEducationSelect" class="form-label"><i class="fas fa-graduation-cap nh-c-primary nh-mr-4"></i> Education</label>
                            <select name="education" id="filterEducationSelect" aria-label="Education Qualification" class="form-control modern-select" data-csp-change="applyFiltersAjax">
                                <option value="">All Education</option>
                                <?php foreach (getEducationList() as $eduKey => $eduLabel): ?>
                                <option value="<?= e($eduKey) ?>" <?= ($filters['education'] ?? '') === $eduKey ? 'selected' : '' ?>><?= e($eduLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Salary Range Filter -->
                        <?php
                        $sCurSym = function_exists('currencySymbol') ? currencySymbol() : '₹';
                        $sCurCode = function_exists('currencyCode') ? currencyCode() : 'INR';
                        $fmtFilterLabel = static fn (string $txt): string => function_exists('applyCurrencySymbolPosition')
                            ? applyCurrencySymbolPosition($sCurSym, $txt)
                            : ($sCurSym . $txt);
                        $salaryFilterOptions = ($sCurCode === 'INR')
                            ? [300000 => '3 LPA+', 500000 => '5 LPA+', 800000 => '8 LPA+', 1200000 => '12 LPA+', 2000000 => '20 LPA+', 3500000 => '35 LPA+']
                            : [30000 => $fmtFilterLabel('30K+'), 50000 => $fmtFilterLabel('50K+'), 80000 => $fmtFilterLabel('80K+'), 120000 => $fmtFilterLabel('120K+'), 200000 => $fmtFilterLabel('200K+'), 350000 => $fmtFilterLabel('350K+')];
                        $salaryFilterUnit = ($sCurCode === 'INR') ? ($sCurSym . ' LPA') : ($sCurSym . ' / yr');
                        ?>
                        <div class="form-group">
                            <label for="filterSalaryMin" class="form-label">Min. Salary (<?= e($salaryFilterUnit) ?>)</label>
                            <select name="salary_min" id="filterSalaryMin" aria-label="Minimum Salary" class="form-control modern-select" data-csp-change="applyFiltersAjax">
                                <option value="">Any Salary</option>
                                <?php foreach ($salaryFilterOptions as $val => $lbl): ?>
                                <option value="<?= e($val) ?>" <?= ($filters['salary_min'] ?? '') == $val ? 'selected' : '' ?>><?= e($lbl) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Experience Filter -->
                        <div class="form-group">
                            <label for="filterExpMax" class="form-label">Max. Experience</label>
                            <select name="experience_max" id="filterExpMax" aria-label="Maximum Experience" class="form-control modern-select" data-csp-change="applyFiltersAjax">
                                <option value="">Any Experience</option>
                                <?php foreach ([0=>'Fresher (0 yrs)',1=>'Up to 1 yr',3=>'Up to 3 yrs',5=>'Up to 5 yrs',8=>'Up to 8 yrs',10=>'Up to 10 yrs'] as $val=>$lbl): ?>
                                <option value="<?= e($val) ?>" <?= ($filters['experience_max'] ?? '') == $val ? 'selected' : '' ?>><?= e($lbl) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label" id="work-mode-label">Work Mode</label>
                            <div role="group" aria-labelledby="work-mode-label">
                            <?php foreach (['remote'=>'🏠 Remote','onsite'=>'🏢 On-site','hybrid'=>'🔀 Hybrid'] as $val=>$label): ?>
                            <label class="form-check nh-mb-8">
                                <input type="radio" id="work_type_<?= e($val) ?>" name="work_type" value="<?= e($val) ?>" <?= ($filters['work_type'] ?? '') === $val ? 'checked' : '' ?> data-csp-change="applyFiltersAjax">
                                <?= e($label) ?>
                            </label>
                            <?php endforeach; ?>
                            <label class="form-check"><input type="radio" id="work_type_all" name="work_type" value="" <?= empty($filters['work_type']) ? 'checked' : '' ?> data-csp-change="applyFiltersAjax"> All Modes</label>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="filterJobType" class="form-label">Job Type</label>
                            <select name="job_type" id="filterJobType" aria-label="Job Type" class="form-control modern-select" data-csp-change="applyFiltersAjax">
                                <option value="">All Types</option>
                                <?php foreach (['full_time'=>'Full Time','part_time'=>'Part Time','contract'=>'Contract','internship'=>'Internship','freelance'=>'Freelance'] as $val=>$label): ?>
                                <option value="<?= e($val) ?>" <?= ($filters['job_type'] ?? '') === $val ? 'selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="nh-d-flex nh-flex-col nh-gap-8 nh-mt-16">
                            <button type="submit" class="btn btn-primary mobile-apply-btn">Apply Filters</button>
                            <a href="<?= url('/jobs') ?>" class="btn btn-ghost btn-block"><i class="fas fa-times"></i> Clear All Filters</a>
                        </div>
                    </form>
                </div>
            </aside>

            <!-- CENTER COLUMN: Search bar & Premium Job Cards -->
            <div class="jobs-main-content" role="region" aria-label="Job Search Results">
                <!-- SEO H1 — visually styled as page heading -->
                <h1 class="jobs-page-heading">
                    <?php
                    $searchTerm = trim($filters['search'] ?? '');
                    $catName = '';
                    if (!empty($filters['category_id'])) {
                        foreach ($categories as $c) { if ($c['id'] == $filters['category_id']) { $catName = $c['name']; break; } }
                    }
                    if ($searchTerm) echo 'Jobs matching "' . e($searchTerm) . '"';
                    elseif ($catName) echo e($catName) . ' Jobs';
                    else echo 'Find Your Next Job';
                    ?>
                </h1>
                <!-- Search bar -->
                <div class="glass-card jobs-search-bar-card">
                    <form method="GET" action="<?= url('/jobs') ?>" class="search-form-container nh-d-flex nh-gap-12 nh-ai-center nh-flex-wrap">
                        <div class="input-icon nh-flex-min-220 nh-pos-rel">
                            <i class="fas fa-search"></i>
                            <input type="text" name="search" id="jobsSearchInput" autocomplete="off" class="form-control" aria-label="<?= __('common.search_placeholder') ?>" placeholder="<?= __('common.search_placeholder') ?>" value="<?= e($filters['search'] ?? '') ?>">
                            <div id="jobsSearchSuggestionsBox" class="jobs-ac-dropdown"></div>
                        </div>
                        <div class="search-form-actions-wrapper">
                            <!-- Hidden Input kept for native form / AJAX serialization without triggering custom-select double render -->
                            <input type="hidden" name="sort" id="jobsSortSelect" value="<?= e($filters['sort'] ?? 'latest') ?>">

                            <!-- Modern UI Custom Dropdown for Sorting -->
                            <div class="custom-dropdown-wrap nh-pos-rel nh-mw-165 nh-shrink-0" id="jobsSortDropdownWrap">
                                <?php
                                $sortMap = [];
                                if (!empty($seekerContext)) {
                                    $sortMap['recommended'] = 'Recommended';
                                }
                                $sortMap += [
                                    'latest' => 'Latest First',
                                    'salary_high' => 'Highest Salary',
                                    'salary_low' => 'Lowest Salary',
                                ];
                                $activeSort = $filters['sort'] ?? (!empty($seekerContext) ? 'recommended' : 'latest');
                                $activeSortLabel = $sortMap[$activeSort] ?? 'Latest First';
                                ?>
                                <button type="button" class="custom-dropdown-btn jobs-sort-btn" id="jobsSortBtn" aria-haspopup="listbox" aria-expanded="false">
                                    <span class="nh-maxw-115 jobs-sort-label" id="jobsSortLabel"><?= e($activeSortLabel) ?></span>
                                    <i class="fas fa-chevron-down dropdown-chevron jobs-sort-chevron"></i>
                                </button>
                                <div class="custom-dropdown-menu jobs-sort-menu" id="jobsSortMenu" role="listbox">
                                    <?php foreach ($sortMap as $sKey => $sTitle): 
                                        $isCurActive = ($activeSort === $sKey);
                                    ?>
                                    <div class="custom-dropdown-item jobs-sort-item <?= $isCurActive ? 'active' : '' ?>" data-value="<?= e($sKey) ?>">
                                        <span><?= e($sTitle) ?></span>
                                        <?php if ($isCurActive): ?><i class="fas fa-check nh-fs-11 nh-c-primary"></i><?php endif; ?>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary jobs-search-submit-btn"><i class="fas fa-search"></i> Search</button>
                        </div>
                    </form>
                </div>

                <!-- Job Alert Notification Bar for Search Page -->
                <?php if (canViewSeekerCta()): ?>
                <div class="glass-card mb-3 jobs-alert-bar">
                    <div class="nh-d-flex nh-ai-center nh-gap-10">
                        <i class="fas fa-bell nh-c-primary nh-fs-16"></i>
                        <span class="nh-fs-135 nh-c-text">
                            <strong>Never miss an opening!</strong> Get instant alerts for jobs matching your current filters.
                        </span>
                    </div>
                    <a href="<?= url('/seeker/job-alerts') ?>" class="btn btn-outline btn-sm nh-br-20 nh-fw-700 nh-fs-12">
                        <i class="fas fa-plus-circle"></i> Manage / Create Alert
                    </a>
                </div>
                <?php endif; ?>

                <?php if (!empty($seekerContext)): 
                    $isStrictExpFilter = isset($filters['experience_max']) && $filters['experience_max'] !== '';
                    $isRecActive = ($activeSort === 'recommended' && !$isStrictExpFilter && empty($allJobsMode));
                    $isAllActive = (!empty($allJobsMode) && !$isStrictExpFilter);
                    $strictExpTarget = !empty($seekerContext['is_fresher']) ? 1 : (int)min(10, max(1, ceil((float)($seekerContext['exp_years'] ?? 1))));
                    if ($strictExpTarget > 1 && $strictExpTarget <= 3) $strictExpTarget = 3;
                    elseif ($strictExpTarget > 3 && $strictExpTarget <= 5) $strictExpTarget = 5;
                    elseif ($strictExpTarget > 5 && $strictExpTarget <= 8) $strictExpTarget = 8;
                    elseif ($strictExpTarget > 8) $strictExpTarget = 10;
                    $trackDesc = !empty($seekerContext['is_fresher'])
                        ? 'Fresher Profile (0 Yrs)'
                        : ('Experienced (' . e((string)$seekerContext['exp_years']) . ' Yrs)');
                    if (!empty($seekerContext['city'])) {
                        $trackDesc .= ' · ' . e($seekerContext['city']);
                    }
                ?>
                <div class="glass-card mb-3 jobs-personalization-bar" id="seekerPersonalizationBar">
                    <div class="jobs-personalization-summary">
                        <strong>Tailored for:</strong> <?= $trackDesc ?>
                        <span class="nh-c-slate nh-ml-6 nh-fs-12">(You can browse &amp; apply to any role)</span>
                    </div>
                    <div class="nh-d-flex nh-ai-center nh-gap-8 nh-flex-wrap">
                        <button type="button" data-csp-click="applyQuickSeekerFilter" data-csp-arg0="recommended" class="jobs-quick-pill <?= $isRecActive ? 'is-active' : '' ?>">
                            For You
                        </button>
                        <button type="button" data-csp-click="applyQuickSeekerFilter" data-csp-arg0="exp_strict" data-csp-arg1="<?= (int)$strictExpTarget ?>" data-csp-arg1-type="number" class="jobs-quick-pill <?= $isStrictExpFilter ? 'is-active' : '' ?>">
                            <?= !empty($seekerContext['is_fresher']) ? 'Fresher Only (0–1 Yr)' : ('Up to ' . (int)$strictExpTarget . ' Yrs') ?>
                        </button>
                        <?php if (!empty($seekerContext['city'])):
                            $hasMappedIds = (!empty($seekerContext['state_id']) && !empty($seekerContext['district_id']));
                            $isCityFilterActive = $hasMappedIds
                                ? ((int)($filters['district_id'] ?? 0) === (int)$seekerContext['district_id'])
                                : (strtolower(trim((string)($filters['search'] ?? ''))) === strtolower(trim((string)$seekerContext['city'])));
                        ?>
                        <button type="button" <?php if ($hasMappedIds): ?>data-csp-click="applyQuickCityFilter" data-csp-arg0="<?= (int)$seekerContext['state_id'] ?>" data-csp-arg0-type="number" data-csp-arg1="<?= (int)$seekerContext['district_id'] ?>" data-csp-arg1-type="number"<?php else: ?>data-csp-click="applyQuickCitySearchFilter" data-csp-arg0="<?= e((string)$seekerContext['city']) ?>"<?php endif; ?> class="jobs-quick-pill <?= $isCityFilterActive ? 'is-active' : '' ?>">
                            <?= e($seekerContext['city']) ?>
                        </button>
                        <?php endif; ?>
                        <?php if (!empty($seekerContext['work_types'][0])):
                            $prefWt = $seekerContext['work_types'][0];
                            $isWtFilterActive = (strtolower((string)($filters['work_type'] ?? '')) === $prefWt);
                        ?>
                        <button type="button" data-csp-click="applyQuickWorkModeFilter" data-csp-arg0="<?= e($prefWt) ?>" class="jobs-quick-pill <?= $isWtFilterActive ? 'is-active' : '' ?>">
                            <?= e(ucfirst($prefWt)) ?>
                        </button>
                        <?php endif; ?>
                        <button type="button" data-csp-click="applyQuickSeekerFilter" data-csp-arg0="all" class="jobs-quick-pill <?= $isAllActive ? 'is-active' : '' ?>">
                            All Jobs
                        </button>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Shimmer Skeleton Loading Placeholder Container -->
                <div id="jobs-skeleton-loader" class="jobs-skeleton-loader" aria-hidden="true">
                    <?php for ($sk = 0; $sk < 3; $sk++): ?>
                    <div class="skeleton-card">
                        <div class="skeleton-header">
                            <div class="skeleton-avatar skeleton"></div>
                            <div class="skeleton-title-group">
                                <div class="skeleton-title skeleton"></div>
                                <div class="skeleton-subtitle skeleton"></div>
                            </div>
                        </div>
                        <div class="skeleton-body">
                            <div class="skeleton-line skeleton"></div>
                            <div class="skeleton-line short skeleton"></div>
                        </div>
                        <div class="skeleton-badges">
                            <div class="skeleton-badge skeleton"></div>
                            <div class="skeleton-badge skeleton"></div>
                            <div class="skeleton-badge skeleton"></div>
                        </div>
                        <div class="skeleton-footer">
                            <div class="skeleton-line skeleton nh-mw-100"></div>
                            <div class="skeleton-btn skeleton"></div>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>

                <?php if (empty($jobs['data'])): ?>
                <div class="glass-card">
                    <div class="empty-state">
                        <div class="empty-state-icon"><i class="fas fa-search"></i></div>
                        <?php if (!empty($jobs['total_pages']) && (int)$jobs['current_page'] > (int)$jobs['total_pages']): ?>
                        <h2 class="empty-state-title jobs-empty-title">Page Out of Range</h2>
                        <p class="empty-state-text">Page <?= (int)$jobs['current_page'] ?> exceeds the available <?= (int)$jobs['total_pages'] ?> page(s) of results.</p>
                        <a href="?<?= e(http_build_query(array_merge($filters, ['page' => 1]))) ?>" class="btn btn-primary mt-2">Back to Page 1</a>
                        <?php else: ?>
                        <h2 class="empty-state-title jobs-empty-title">No Jobs Found</h2>
                        <p class="empty-state-text">Try adjusting your filters or search terms.</p>
                        <a href="<?= url('/jobs') ?>" class="btn btn-primary mt-2">Clear Search Filters</a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php else: ?>
                <h2 class="sr-only sr-only-clip">Job Listings</h2>
                <div class="stagger-children" id="jobsListContainer">
                    <!-- Pinned Sponsored Top-of-Search Placements (Self-Service Ads Marketplace) -->
                    <?php if (!empty($topPinnedAds)): ?>
                        <div class="jobs-sponsored-wrap">
                            <div class="nh-d-flex nh-ai-center nh-jc-between nh-mb-12">
                                <div class="nh-d-flex nh-ai-center nh-gap-8">
                                    <span class="jobs-sponsored-pin-icon">
                                        <i class="fas fa-thumbtack"></i>
                                    </span>
                                    <span class="jobs-sponsored-title">
                                        Sponsored Top Placements
                                    </span>
                                </div>
                                <span class="jobs-sponsored-tag">
                                    <i class="fas fa-star nh-c-amber nh-fs-10"></i> Featured Listings
                                </span>
                            </div>

                            <div class="nh-d-flex nh-flex-col nh-gap-14">
                                <?php foreach ($topPinnedAds as $pJob): 
                                    $adUrl = url('/ads/click/' . $pJob['id'] . (empty($pJob['is_house_ad']) ? '?type=marketplace' : ''));
                                    $pCompany = $pJob['company_name'] ?? ((function_exists('siteBrandName') ? siteBrandName() : 'Featured') . ' Partner');
                                    $pTitle = $pJob['job_title'] ?? ($pJob['headline'] ?? 'Promoted Listing');
                                    $pExp = !empty($pJob['experience_text']) ? $pJob['experience_text'] : '0-5 Yrs / All Levels';
                                    $pLoc = !empty($pJob['location_text']) ? $pJob['location_text'] : 'Pan India / Remote';
                                    $pSal = (!empty($pJob['salary_min']) || !empty($pJob['salary_max'])) 
                                        ? formatSalaryRange($pJob['salary_min'] ?? null, $pJob['salary_max'] ?? null) 
                                        : 'Best in Industry / Competitive';
                                    $pDesc = !empty($pJob['description_text']) 
                                        ? $pJob['description_text'] 
                                        : 'Verified premier placement with high hiring priority. Direct fast-track candidate consideration through partner employer network.';
                                ?>
                                    <div class="premium-job-card sponsored-job-card" 
                                         data-sponsored-href="<?= e($adUrl) ?>" 
                                         role="link" 
                                         tabindex="0"
                                         data-csp-click="openSponsoredCard"
                                         data-csp-keydown="openSponsoredCard"
                                         data-csp-enter="1"
                                         data-csp-args='["__THIS__"]'>
                                        
                                        <!-- Header Row: Title, Company, Badges & Logo -->
                                        <div class="card-header-row nh-d-flex nh-jc-between nh-ai-start nh-mb-12">
                                            <div class="header-left">
                                                <h3 class="job-title"><?= e($pTitle) ?></h3>
                                                <div class="company-row">
                                                    <span class="company-name"><?= e($pCompany) ?></span>
                                                    <i class="fas fa-check-circle verified-icon" title="Verified Partner Employer"></i>
                                                    <?php if (!empty($pJob['company_rating']) && (float)$pJob['company_rating'] > 0): ?>
                                                    <span class="rating-badge">
                                                        <i class="fas fa-star nh-c-amber nh-fs-10"></i> <?= number_format((float)$pJob['company_rating'], 1) ?>
                                                    </span>
                                                    <?php endif; ?>
                                                    <span class="badge jobs-badge-spotlight">
                                                        <i class="fas fa-bolt nh-fs-10"></i> Spotlight
                                                    </span>
                                                    <span class="badge jobs-badge-top-pinned">
                                                        <i class="fas fa-thumbtack nh-fs-9"></i> TOP PINNED
                                                    </span>
                                                </div>
                                            </div>
                                            
                                            <!-- Company Logo / Initials Avatar -->
                                            <div class="company-logo-badge">
                                                <?php if (!empty($pJob['company_logo'])): ?>
                                                    <img loading="lazy" decoding="async" src="<?= e(webpAsset('uploads/' . $pJob['company_logo'])) ?>" alt="<?= e($pCompany) ?> Logo" width="48" height="48" class="nh-w-100 nh-h-100 nh-obj-contain nh-p-4">
                                                <?php else: ?>
                                                    <span class="nh-fs-20 nh-fw-800 nh-c-indigo-d"><?= e(mb_substr((string)$pCompany, 0, 1)) ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <!-- Job Stats Row with clear icons & pipe separators -->
                                        <div class="info-row">
                                            <span class="info-item nh-d-iflex nh-ai-center">
                                                <i class="fas fa-briefcase nh-c-slate nh-mr-6 nh-fs-12"></i>
                                                <?= e($pExp) ?>
                                            </span>
                                            <span class="info-sep">|</span>
                                            <span class="info-item nh-d-iflex nh-ai-center">
                                                <i class="fas fa-wallet nh-c-slate nh-mr-6 nh-fs-12"></i>
                                                <?= e($pSal) ?>
                                            </span>
                                            <span class="info-sep">|</span>
                                            <span class="info-item nh-d-iflex nh-ai-center">
                                                <i class="fas fa-map-marker-alt nh-c-slate nh-mr-6 nh-fs-12"></i>
                                                <?= e($pLoc) ?>
                                            </span>
                                        </div>

                                        <!-- Description preview snippet with document icon (Zero exposed code) -->
                                        <div class="desc-row nh-d-flex nh-ai-start nh-gap-8 nh-mb-12">
                                            <i class="fas fa-file-alt desc-icon"></i>
                                            <p class="desc-text">
                                                <?= e(cleanSnippet($pDesc, 160)) ?>
                                            </p>
                                        </div>

                                        <!-- Skills & Highlights row -->
                                        <div class="skills-row nh-fs-12 nh-c-slate nh-mb-14">
                                            Priority Hiring • Immediate Joiner • Verified Partner • Accelerated Hiring
                                        </div>

                                        <!-- Footer row: Active Status on Left, Call to Action on Right -->
                                        <div class="card-footer-row">
                                            <span class="posted-date">
                                                <i class="far fa-clock nh-fs-11"></i> Active Sponsored Placement
                                            </span>
                                            <span class="sponsored-apply-btn">
                                                Apply via Sponsored Listing <i class="fas fa-external-link-alt nh-fs-11"></i>
                                            </span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php foreach ($jobs['data'] as $job): ?>
                        <?php 
                        $hasApplied = !empty($appliedJobIds) ? in_array($job['id'], $appliedJobIds) : false;
                        $isSaved = !empty($savedJobIds) ? in_array($job['id'], $savedJobIds) : false;
                        $compReviews = (int)($job['company_reviews_count'] ?? 0);
                        $compRating = ($compReviews > 0 && isset($job['company_rating'])) ? number_format((float)$job['company_rating'], 1) : null;
                        $jobUrl = jobUrl($job);
                        ?>
                        <div class="premium-job-card nh-cur-pointer" data-href="<?= e($jobUrl) ?>">
                            <!-- Card Top Row: Title, Company, Rating & Logo -->
                            <div class="card-header-row">
                                <div class="header-left">
                                    <h3 class="job-title"><a href="<?= e($jobUrl) ?>" class="nh-c-inherit nh-td-none"><?= e($job['title']) ?></a></h3>
                                    <div class="company-row">
                                        <span class="company-name"><?= e($job['company_name']) ?></span>
                                        <?php if ($job['company_verified'] ?? false): ?>
                                            <i class="fas fa-check-circle verified-icon" title="Verified Employer"></i>
                                        <?php endif; ?>
                                        <?php if ($compReviews > 0 && $compRating !== null): ?>
                                        <span class="rating-badge">
                                            <i class="fas fa-star nh-fs-11"></i> <?= (float)$compRating ?>
                                        </span>
                                        <span class="info-sep">|</span>
                                        <span class="reviews-count"><?= (int)$compReviews ?> Reviews</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <!-- Company Logo Box on Top Right -->
                                <?php $compIdentifier = !empty($job['company_slug']) ? $job['company_slug'] : (!empty($job['company_name']) ? slugify($job['company_name']) : ($job['company_id'] ?? null));
                                      $hasPublicCompany = !empty($compIdentifier) && ($job['company_status'] ?? 'active') === 'active' && (int)($job['company_is_active'] ?? 1) === 1;
                                      $cUrl = $hasPublicCompany ? url('/companies/' . $compIdentifier) : $jobUrl; ?>
                                <a href="<?= e($cUrl) ?>" class="company-logo-badge nh-td-none nh-d-flex" title="<?= e($job['company_name']) ?>">
                                    <?php if ($job['company_logo']): ?>
                                        <img loading="lazy" decoding="async" src="<?= e(webpAsset('uploads/' . $job['company_logo'])) ?>" alt="<?= e($job['company_name']) ?> Logo" width="48" height="48">
                                    <?php else: ?>
                                        <span><?= e(mb_substr((string)$job['company_name'], 0, 1)) ?></span>
                                    <?php endif; ?>
                                </a>
                            </div>
                            
                            <!-- Job Stats Row with vertical pipe separators -->
                            <div class="info-row">
                                <span class="info-item">
                                    <i class="fas fa-briefcase"></i> 
                                    <?= $job['experience_min'] !== null ? e($job['experience_min'] . '-' . ($job['experience_max'] ?? $job['experience_min']) . ' Yrs') : 'Not specified' ?>
                                </span>
                                <span class="info-sep">|</span>
                                <span class="info-item">
                                    <i class="fas fa-wallet"></i> 
                                    <?= ($job['salary_min'] || $job['salary_max']) ? e(formatSalaryRange($job['salary_min'], $job['salary_max'])) : 'Not disclosed' ?>
                                </span>
                                <span class="info-sep">|</span>
                                <span class="info-item">
                                    <i class="fas fa-map-marker-alt"></i> 
                                    <?php
                                    $locCity = trim((string)($job['city'] ?? ''));
                                    $locState = trim((string)($job['state'] ?? ''));
                                    if ($locCity !== '') {
                                        echo e($locCity) . ($locState !== '' ? ', ' . e($locState) : '');
                                    } elseif ($locState !== '') {
                                        echo e($locState);
                                    } else {
                                        echo ($job['work_type'] ?? '') === 'remote' ? 'Remote' : 'Location not specified';
                                    }
                                    ?>
                                </span>
                            </div>
                            
                            <!-- Description preview snippet with document icon (Zero exposed code) -->
                            <div class="desc-row">
                                <i class="fas fa-file-alt desc-icon"></i>
                                <p class="desc-text">
                                    <?= e(cleanSnippet($job['description'], 150)) ?>
                                </p>
                            </div>
                            
                            <!-- Skills list separated by dots -->
                            <div class="skills-row">
                                <?php 
                                $rawSkills = $job['skills'] ?? '';
                                $decodedSkills = is_string($rawSkills) && str_starts_with(trim($rawSkills), '[') ? json_decode($rawSkills, true) : null;
                                $skillsArr = is_array($decodedSkills) ? $decodedSkills : (is_array($rawSkills) ? $rawSkills : explode(',', (string)$rawSkills));
                                $cleanSkills = array_filter(array_map(fn($s) => trim(strip_tags((string)$s)), $skillsArr));
                                if (!empty($cleanSkills)) {
                                    echo e(implode(' • ', array_slice($cleanSkills, 0, 5)));
                                } else {
                                    $fallbackTags = array_filter([
                                        !empty($job['job_type']) ? ucwords(str_replace('_', ' ', $job['job_type'])) : null,
                                        !empty($job['work_type']) ? ucfirst($job['work_type']) : null,
                                        !empty($job['category_name']) ? $job['category_name'] : null,
                                        !empty($job['qualification']) ? $job['qualification'] : null,
                                    ]);
                                    echo e(!empty($fallbackTags) ? implode(' • ', array_slice($fallbackTags, 0, 4)) : 'Open Position');
                                }
                                ?>
                            </div>
                            
                            <!-- Footer row: Posted Date on Left, Hide & Save on Right (NO Apply button) -->
                            <div class="card-footer-row">
                                <span class="posted-date"><?= timeAgo($job['created_at']) ?></span>
                                <div class="nh-d-flex nh-gap-14 nh-ai-center">
                                    <button type="button" class="card-action-btn btn-hide-job" data-csp-click="hideJobCard" data-csp-stop="1" data-csp-arg0-type="this" data-csp-arg1="<?= (int)$job['id'] ?>" data-csp-arg1-type="number">
                                        <i class="fas fa-eye-slash"></i>
                                        <span>Hide</span>
                                    </button>
                                    <button type="button" class="card-action-btn btn-save-job btn-save-ajax <?= $isSaved ? 'saved' : '' ?>" data-job-id="<?= (int)$job['id'] ?>" data-csp-click="toggleSaveJob" data-csp-stop="1" data-csp-arg0-type="this" data-csp-arg1="<?= (int)$job['id'] ?>" data-csp-arg1-type="number">
                                        <i class="far fa-bookmark icon-unsaved"></i>
                                        <i class="fas fa-bookmark icon-saved text-primary"></i>
                                        <span><?= $isSaved ? 'Saved' : 'Save' ?></span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Strict 3-Number Window Pagination (No Total Count / No Last Page Number) -->
                <?php if ($jobs['total_pages'] > 1): ?>
                <div class="jobs-pagination">
                    <?php if ($jobs['has_prev']): ?>
                    <a href="?<?= e(http_build_query(array_merge($filters, ['page' => $jobs['current_page'] - 1]))) ?>" class="btn btn-outline btn-sm" aria-label="Previous Page" title="Previous Page"><i class="fas fa-chevron-left"></i> Previous</a>
                    <?php endif; ?>
                    <?php
                    $cp = (int)$jobs['current_page'];
                    $tp = (int)$jobs['total_pages'];
                    if ($cp <= 2) {
                        $startP = 1;
                        $endP = min($tp, 3);
                    } elseif ($cp >= $tp) {
                        $startP = max(1, $tp - 2);
                        $endP = $tp;
                    } else {
                        $startP = $cp - 1;
                        $endP = min($tp, $cp + 1);
                    }
                    for ($i = $startP; $i <= $endP; $i++): ?>
                    <a href="?<?= e(http_build_query(array_merge($filters, ['page' => $i]))) ?>" class="btn <?= $i === $cp ? 'btn-primary jobs-page-btn-active' : 'btn-outline' ?> btn-sm"><?= (int)$i ?></a>
                    <?php endfor; ?>
                    <?php if ($jobs['has_next']): ?>
                    <a href="?<?= e(http_build_query(array_merge($filters, ['page' => $jobs['current_page'] + 1]))) ?>" class="btn btn-outline btn-sm" aria-label="Next Page" title="Next Page">Next <i class="fas fa-chevron-right"></i></a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                <?php endif; ?>
            </div>

            <!-- RIGHT COLUMN: Advertisement (Desktop only) -->
            <aside class="ads-aside">
                <div class="ads-sticky-panel">
                    <div class="nh-fs-11 nh-fw-700 nh-c-muted nh-tt-upper nh-ls-1 nh-mb-12 nh-ta-left nh-d-flex nh-ai-center nh-gap-6">
                        <i class="fas fa-bullhorn nh-c-primary nh-fs-12"></i> Sponsored
                    </div>
                    <?php 
                    $sidebarAdsList = [];
                    $seenAdKeys = [];
                    
                    // 1. House ads explicitly marked for sidebar (or general fallback)
                    if (!empty($activeAds)) {
                        foreach ($activeAds as $ad) {
                            if (in_array($ad['placement'] ?? '', ['sidebar', 'jobs_sidebar'], true)) {
                                $key = 'house_' . ($ad['id'] ?? uniqid());
                                if (!isset($seenAdKeys[$key])) {
                                    $seenAdKeys[$key] = true;
                                    $sidebarAdsList[] = $ad;
                                }
                            }
                        }
                    }
                    
                    // 2. Paid / Marketplace ads booked for sidebar
                    if (!empty($sidebarMarketplaceAds)) {
                        foreach ($sidebarMarketplaceAds as $mAd) {
                            $key = !empty($mAd['is_house_ad']) ? ('house_' . $mAd['id']) : ('mkt_' . $mAd['id']);
                            if (!isset($seenAdKeys[$key])) {
                                $seenAdKeys[$key] = true;
                                $sidebarAdsList[] = $mAd;
                            }
                        }
                    }
                    
                    // 3. Dynamic fallback: If fewer than 2 ads found, include other active house ads dynamically so admin can add 1, 2, 3+ ads
                    if (count($sidebarAdsList) < 2 && !empty($activeAds)) {
                        foreach ($activeAds as $ad) {
                            $key = 'house_' . ($ad['id'] ?? uniqid());
                            if (!isset($seenAdKeys[$key])) {
                                $seenAdKeys[$key] = true;
                                $sidebarAdsList[] = $ad;
                                if (count($sidebarAdsList) >= 4) break;
                            }
                        }
                    }
                    ?>
                    <?php if (!empty($sidebarAdsList)): ?>
                        <div class="nh-d-flex nh-flex-col nh-gap-16">
                            <?php foreach ($sidebarAdsList as $sAd): 
                                $sAdId = (int)($sAd['id'] ?? 0);
                                $isMarketplace = empty($sAd['is_house_ad']) && (isset($sAd['booking_reference']) || !empty($sAd['placement_slug']));
                                
                                // Destination link resolution
                                $rawLink = trim((string)($sAd['link_url'] ?? ($sAd['destination_url'] ?? ($sAd['target_url'] ?? ''))));
                                if ($rawLink === '') {
                                    $rawLink = url('/jobs');
                                }
                                $clickUrl = $isMarketplace 
                                    ? url('/ads/click/' . $sAdId . '?type=marketplace')
                                    : (!empty($sAdId) ? url('/ads/click/' . $sAdId) : $rawLink);
                                
                                $headline = $sAd['headline'] ?? ($sAd['job_title'] ?? ($sAd['title'] ?? 'Featured Opportunity'));
                                $companyName = $sAd['company_name'] ?? ((function_exists('siteBrandName') ? siteBrandName() : 'Featured') . ' Partner');
                                
                                // Robust image path resolution (supports ads/filename, uploads/ads/filename, full URL, or /uploads)
                                $rawImg = !empty($sAd['image_path']) ? $sAd['image_path'] : (!empty($sAd['creative_path']) ? $sAd['creative_path'] : null);
                                $adImgUrl = null;
                                if (!empty($rawImg)) {
                                    $imgTrimmed = trim($rawImg);
                                    if (str_starts_with($imgTrimmed, 'http://') || str_starts_with($imgTrimmed, 'https://')) {
                                        $adImgUrl = $imgTrimmed;
                                    } elseif (str_starts_with($imgTrimmed, 'uploads/')) {
                                        $adImgUrl = webpAsset($imgTrimmed);
                                    } elseif (str_starts_with($imgTrimmed, '/')) {
                                        $adImgUrl = webpAsset(ltrim($imgTrimmed, '/'));
                                    } else {
                                        $adImgUrl = webpAsset('uploads/' . $imgTrimmed);
                                    }
                                }
                            ?>
                                <div class="glass-card advertisement-container sponsored-sidebar-card" 
                                     data-ad-id="<?= (int)$sAdId ?>" 
                                     data-sponsored-href="<?= e($clickUrl) ?>" 
                                     role="link" 
                                     tabindex="0"
                                     data-csp-click="openSponsoredCard"
                                     data-csp-keydown="openSponsoredCard"
                                     data-csp-enter="1"
                                     data-csp-args='["__THIS__"]'>
                                    
                                    <?php if (($sAd['ad_type'] ?? '') === 'code' && !empty($sAd['ad_code'])): ?>
                                        <div class="ad-code-wrapper nh-ov-hidden" data-stop-prop="1">
                                            <?= sanitizeHtml($sAd['ad_code']) ?>
                                        </div>
                                    <?php elseif (!empty($adImgUrl)): ?>
                                        <!-- Image Banner Advertisement with Click Link -->
                                        <a href="<?= e($clickUrl) ?>" target="_blank" rel="noopener noreferrer" data-csp-click="trackAdClick" data-csp-stop="1" data-csp-arg0="<?= (int)$sAdId ?>" data-csp-arg0-type="number" class="nh-d-block nh-td-none nh-c-inherit">
                                            <div class="jobs-sidebar-ad-frame">
                                                <img loading="lazy" decoding="async" src="<?= e($adImgUrl) ?>" alt="<?= e($headline) ?>"
                                                     width="228" height="142"
                                                     class="jobs-sidebar-ad-img">
                                                <span class="badge jobs-sidebar-ad-pill">
                                                    <i class="fas fa-bullhorn nh-fs-9"></i> AD
                                                </span>
                                            </div>
                                            <div class="jobs-sidebar-ad-title">
                                                <?= e($headline) ?>
                                            </div>
                                            <div class="jobs-sidebar-ad-footer">
                                                <span class="jobs-sidebar-ad-company">
                                                    <?= e($companyName) ?>
                                                </span>
                                                <span class="btn btn-outline btn-xs sponsored-view-btn">
                                                    Visit Link <i class="fas fa-external-link-alt nh-fs-10"></i>
                                                </span>
                                            </div>
                                        </a>
                                    <?php else: ?>
                                        <!-- Text Listing Advertisement with Click Link -->
                                        <a href="<?= e($clickUrl) ?>" target="_blank" rel="noopener noreferrer" data-csp-click="trackAdClick" data-csp-stop="1" data-csp-arg0="<?= (int)$sAdId ?>" data-csp-arg0-type="number" class="nh-td-none nh-d-block nh-c-inherit">
                                            <div class="nh-d-flex nh-ai-center nh-jc-between nh-gap-6 nh-mb-8">
                                                <span class="badge jobs-sidebar-sponsored-tag">
                                                    <i class="fas fa-bolt nh-fs-9"></i> SPONSORED
                                                </span>
                                                <span class="jobs-sidebar-ad-company-sm"><?= e($companyName) ?></span>
                                            </div>
                                            <div class="jobs-sidebar-ad-title jobs-sidebar-ad-title--text">
                                                <?= e($headline) ?>
                                            </div>
                                            <div class="jobs-sidebar-ad-footer jobs-sidebar-ad-footer--text">
                                                <span class="jobs-sidebar-verified">
                                                    <i class="fas fa-check-circle nh-fs-11"></i> Verified Partner
                                                </span>
                                                <span class="btn btn-outline btn-xs sponsored-view-btn sponsored-view-btn--xs">
                                                    Learn More <i class="fas fa-external-link-alt nh-fs-9"></i>
                                                </span>
                                            </div>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <!-- High Fidelity Fallback Placement Promotion -->
                        <div class="glass-card jobs-ad-fallback-card">
                            <i class="fas fa-bullhorn nh-fs-24 nh-c-primary nh-mb-12"></i>
                            <h4 class="nh-fs-14 nh-fw-700 nh-mb-8">Advertise Here</h4>
                            <p class="nh-fs-12 nh-c-muted nh-mb-16">Reach thousands of job seekers and hiring managers daily.</p>
                            <a href="<?= url('/contact') ?>" class="btn btn-primary btn-sm nh-fs-11 nh-p-6-12 nh-br-20">Get in Touch</a>
                        </div>
                    <?php endif; ?>
                </div>
            </aside>

        </div>
    </div>
</div>

<!-- Mobile Drawer Overlay -->
<div class="filters-overlay" id="filtersOverlay" data-csp-click="toggleMobileFilters"></div>

<!-- Floating Filter Trigger Button (Mobile Only) -->
<button type="button" class="mobile-filter-trigger btn btn-primary" data-csp-click="toggleMobileFilters">
    <i class="fas fa-filter"></i> Filter Jobs
</button>

<div class="jobs-bottom-spacer"></div>



<script nonce="<?= cspNonce() ?>">
function showToast(msg, type = 'success', title = '') {
    if (typeof window.showToast === 'function' && window.showToast !== showToast) {
        window.showToast(msg, type, title);
        return;
    }
    const t = document.createElement('div');
    t.className = `toast alert-${type}`;
    t.innerHTML = `<i class="fas fa-${type === 'success' ? 'check-circle' : 'info-circle'} nh-mr-8"></i><span>${msg}</span>`;
    t.style.cssText = 'position:fixed;bottom:24px;right:24px;background:' + (type === 'success' ? '#10b981' : 'var(--primary,#6c63ff)') + ';color:#fff;padding:12px 20px;border-radius:12px;font-weight:600;z-index:9999;animation:fadeIn 0.3s;box-shadow:0 4px 18px rgba(0,0,0,0.18);display:flex;align-items:center;';
    document.body.appendChild(t);
    setTimeout(()=>t.remove(), 3000);
}

function toggleMobileFilters() {
    const aside = document.getElementById('filtersAside');
    const overlay = document.getElementById('filtersOverlay');
    
    if (aside.classList.contains('open')) {
        aside.classList.remove('open');
        overlay.classList.remove('open');
        document.body.style.overflow = '';
    } else {
        aside.classList.add('open');
        overlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        if (!window._modernSelectAutoInit) {
            window._modernSelectAutoInit = true;
            if (typeof upgradeAllSelects === 'function') {
                upgradeAllSelects(aside);
            } else if (typeof window.upgradeAllSelects === 'function') {
                window.upgradeAllSelects(aside);
            }
        }
    }
}

function getSearchCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        || document.querySelector('input[name="csrf_token"]')?.value
        || document.querySelector('input[name="_csrf_token"]')?.value
        || '';
}

function trackAdClick(adId, isMarketplace) {
    const csrf = getSearchCsrfToken();
    const qs = isMarketplace ? '?type=marketplace' : '';
    const body = (csrf ? 'csrf_token=' + encodeURIComponent(csrf) : '')
        + (isMarketplace ? (csrf ? '&' : '') + 'type=marketplace' : '');
    fetch(`/api/ads/click/${adId}${qs}`, {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
            'Content-Type': 'application/x-www-form-urlencoded'
        },
        body
    }).catch(err => console.error('Ad click logging failed', err));
}

function hideJobCard(btn, jobId) {
    const card = btn.closest('.premium-job-card');
    if (!card) return;
    card.style.transition = 'opacity 0.25s ease, transform 0.25s ease';
    card.style.opacity = '0';
    card.style.transform = 'scale(0.98)';
    setTimeout(() => {
        card.style.display = 'none';
        try {
            let hidden = JSON.parse(sessionStorage.getItem('nexhire_hidden_jobs') || '[]');
            hidden.push(jobId);
            sessionStorage.setItem('nexhire_hidden_jobs', JSON.stringify(hidden));
        } catch(e){}
        showToast('Job hidden from search results', 'info');
    }, 250);
}

function toggleSaveJob(btn, jobId) {
    if (typeof window.isLoggedIn !== 'undefined' && !window.isLoggedIn) {
        if (typeof window.showAuthPromptModal === 'function') {
            window.showAuthPromptModal(
                'Sign In to Bookmark Jobs',
                'Create a free account or sign in to bookmark opportunities, track interviews, and receive personalized job alerts.'
            );
        } else {
            window.location.href = '<?= url("/login") ?>?intended=' + encodeURIComponent(window.location.pathname + window.location.search);
        }
        return;
    }

    const isSaved = btn.classList.contains('saved');
    const url = isSaved ? `/seeker/unsave-job/${jobId}` : `/seeker/save-job/${jobId}`;
    const csrf = getSearchCsrfToken();
    
    fetch(url, {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrf,
            'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: 'csrf_token=' + encodeURIComponent(csrf)
    })
    .then(res => {
        if (res.status === 401) {
            if (typeof window.showAuthPromptModal === 'function') {
                window.showAuthPromptModal('Sign In Required', 'Your session has expired. Please log in to bookmark jobs.');
            } else {
                window.location.href = '<?= url("/login") ?>';
            }
            throw new Error('Unauthorized');
        }
        return res.json();
    })
    .then(data => {
        if (data.success) {
            const unsavedIcon = btn.querySelector('.icon-unsaved');
            const savedIcon = btn.querySelector('.icon-saved');
            const textSpan = btn.querySelector('span');

            if (isSaved) {
                btn.classList.remove('saved');
                if (unsavedIcon) unsavedIcon.style.display = 'inline-block';
                if (savedIcon) savedIcon.style.display = 'none';
                if (textSpan) textSpan.textContent = 'Save';
                showToast(data.message || 'Job removed from bookmarks.', 'info');
            } else {
                btn.classList.add('saved');
                if (unsavedIcon) unsavedIcon.style.display = 'none';
                if (savedIcon) savedIcon.style.display = 'inline-block';
                if (textSpan) textSpan.textContent = 'Saved';
                showToast(data.message || 'Job bookmarked successfully!', 'success');
            }
        } else {
            showToast(data.error || 'Failed to update job status.', 'error');
        }
    })
    .catch(err => {
        if (err.message !== 'Unauthorized') {
            showToast('Connection error. Please try again.', 'error');
        }
    });
}

function applyQuickSeekerFilter(mode, expTarget = 1) {
    const expSel = document.getElementById('filterExpMax');
    const allJobsInput = document.getElementById('filterAllJobsInput');
    const sortInput = document.getElementById('jobsSortSelect');
    const sortLabel = document.getElementById('jobsSortLabel');

    if (mode === 'recommended') {
        if (expSel) expSel.value = '';
        if (allJobsInput) allJobsInput.value = '';
        if (sortInput) sortInput.value = 'recommended';
        if (sortLabel) sortLabel.textContent = 'Recommended';
    } else if (mode === 'exp_strict') {
        if (expSel) expSel.value = String(expTarget);
        if (allJobsInput) allJobsInput.value = '';
        if (sortInput) sortInput.value = 'recommended';
        if (sortLabel) sortLabel.textContent = 'Recommended';
    } else if (mode === 'all') {
        if (expSel) expSel.value = '';
        if (allJobsInput) allJobsInput.value = '1';
        if (sortInput) sortInput.value = 'latest';
        if (sortLabel) sortLabel.textContent = 'Latest First';
    }
    if (expSel && expSel._rebuildModernSelect) expSel._rebuildModernSelect();
    applyFiltersAjax(true);
}

function applyQuickCityFilter(stateId, districtId) {
    const stSel = document.getElementById('filterStateSelect');
    const dtSel = document.getElementById('filterDistrictSelect');
    if (!stSel || !dtSel) return;

    if (String(dtSel.value) === String(districtId)) {
        stSel.value = '';
        dtSel.innerHTML = '<option value="">All Districts</option>';
        dtSel.value = '';
        if (stSel._rebuildModernSelect) stSel._rebuildModernSelect();
        if (dtSel._rebuildModernSelect) dtSel._rebuildModernSelect();
        applyFiltersAjax(true);
        return;
    }

    stSel.value = String(stateId);
    if (stSel._rebuildModernSelect) stSel._rebuildModernSelect();
    fetch('/api/districts?state_id=' + encodeURIComponent(stateId))
        .then(r => r.json())
        .then(data => {
            dtSel.innerHTML = '<option value="">All Districts</option>';
            data.forEach(d => {
                const opt = document.createElement('option');
                opt.value = d.id;
                opt.textContent = d.name;
                if (String(d.id) === String(districtId)) opt.selected = true;
                dtSel.appendChild(opt);
            });
            dtSel.value = String(districtId);
            if (dtSel._rebuildModernSelect) dtSel._rebuildModernSelect();
            applyFiltersAjax(true);
        })
        .catch(() => applyFiltersAjax(true));
}

function applyQuickWorkModeFilter(mode) {
    const targetRadio = document.getElementById('work_type_' + mode);
    if (!targetRadio) return;
    if (targetRadio.checked) {
        const allRadio = document.querySelector('input[name="work_type"][value=""]');
        if (allRadio) allRadio.checked = true;
        else targetRadio.checked = false;
    } else {
        targetRadio.checked = true;
    }
    applyFiltersAjax(true);
}

function applyQuickCitySearchFilter(cityName) {
    const searchInput = document.querySelector('.search-form-container input[name="search"], input[name="search"]');
    if (!searchInput) return;
    searchInput.value = (searchInput.value.trim().toLowerCase() === cityName.trim().toLowerCase()) ? '' : cityName;
    applyFiltersAjax(true);
}

// ── Smooth AJAX Filter Engine (Eliminates Page Reload & Full-Screen FOUC Glitch) ──
let filterAbortCtrl = null;

function applyFiltersAjax(resetPage = true) {
    const filterForm = document.getElementById('filterForm');
    const searchForm = document.querySelector('.search-form-container');
    const params = new URLSearchParams();

    if (filterForm) {
        new FormData(filterForm).forEach((val, key) => {
            if (val !== '') params.set(key, val);
        });
    }
    if (searchForm) {
        new FormData(searchForm).forEach((val, key) => {
            // A05-BUG-05: Always overwrite stale hidden inputs in #filterForm with active search bar value
            if (val === '') {
                params.delete(key);
            } else {
                params.set(key, val);
            }
        });
    }

    if (resetPage) {
        params.delete('page');
    }

    const newUrl = window.location.pathname + (params.toString() ? '?' + params.toString() : '');
    window.history.pushState(null, '', newUrl);

    // Cancel any in-flight filter request
    if (filterAbortCtrl) {
        filterAbortCtrl.abort();
    }
    filterAbortCtrl = new AbortController();

    const loader = document.getElementById('jobs-skeleton-loader');
    const list = document.getElementById('jobsListContainer');
    const emptyCard = document.querySelector('.jobs-main-content .glass-card:has(.empty-state)');
    if (loader) loader.style.display = 'block';
    if (list) list.style.opacity = '0.35';
    if (emptyCard) emptyCard.style.opacity = '0.35';

    fetch(newUrl, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        signal: filterAbortCtrl.signal
    })
    .then(res => res.text())
    .then(html => {
        const parser = new DOMParser();
        // Strip <head> and <style> before DOMParser to prevent Chromium style-src-elem CSP violations (BUG-A07-06)
        const safeHtml = html.replace(/<head\b[^>]*>[\s\S]*?<\/head>/gi, '').replace(/<style\b[^>]*>[\s\S]*?<\/style>/gi, '');
        const doc = parser.parseFromString(safeHtml, 'text/html');

        const newMain = doc.querySelector('.jobs-main-content');
        const curMain = document.querySelector('.jobs-main-content');
        if (newMain && curMain) {
            // Keep search input value intact if currently typing
            const newSearchInput = newMain.querySelector('#jobsSearchInput');
            const curSearchInput = curMain.querySelector('#jobsSearchInput');
            if (newSearchInput && curSearchInput && !document.activeElement?.isSameNode(curSearchInput)) {
                curSearchInput.value = newSearchInput.value;
            }

            curMain.innerHTML = newMain.innerHTML;
            bindJobSearchAutocomplete();
            bindJobsSortDropdown();
        }

        syncJobsScrollHeight();
    })
    .catch(err => {
        if (err.name === 'AbortError') return;
        console.error('Filter AJAX error, submitting form as fallback:', err);
        filterForm?.submit();
    })
    .finally(() => {
        if (loader) loader.style.display = 'none';
        const listNow = document.getElementById('jobsListContainer');
        if (listNow) listNow.style.opacity = '1';
    });
}

// Cascading District update when State changes in Filter
function onFilterStateChange(stateSelect) {
    const stateId = stateSelect.value;
    const distSel = document.getElementById('filterDistrictSelect');
    if (distSel) {
        distSel.innerHTML = '<option value="">All Districts</option>';
        if (stateId) {
            fetch('/api/districts?state_id=' + encodeURIComponent(stateId))
                .then(r => r.json())
                .then(data => {
                    const frag = document.createDocumentFragment();
                    data.forEach(d => {
                        const opt = document.createElement('option');
                        opt.value = d.id;
                        opt.textContent = d.name;
                        frag.appendChild(opt);
                    });
                    distSel.appendChild(frag);
                    if (distSel._rebuildModernSelect) distSel._rebuildModernSelect();
                })
                .catch(e => console.error('District load error', e));
        } else {
            if (distSel._rebuildModernSelect) distSel._rebuildModernSelect();
        }
    }
    applyFiltersAjax(true);
}

// Live Autocomplete for Job Search input (Title, Skills & Companies)
let jobSearchAbortCtrl = null;
let lastJobQuery = '';
const jobSearchCache = new Map();

function bindJobSearchAutocomplete() {
    const jobInput = document.getElementById('jobsSearchInput');
    const jobBox = document.getElementById('jobsSearchSuggestionsBox');
    if (!jobInput || !jobBox) return;

    let debounceTimer = null;
    jobInput.oninput = function() {
        clearTimeout(debounceTimer);
        const q = this.value.trim();

        // Prevent duplicate network calls for unchanged query
        if (q === lastJobQuery && q.length >= 1) return;

        // Immediate feedback & cancellation on empty input
        if (q.length < 1) {
            if (jobSearchAbortCtrl) {
                jobSearchAbortCtrl.abort();
                jobSearchAbortCtrl = null;
            }
            lastJobQuery = '';
            jobBox.style.display = 'none';
            jobBox.innerHTML = '';
            return;
        }

        // Check in-memory cache to prevent redundant API calls
        if (jobSearchCache.has(q)) {
            lastJobQuery = q;
            renderJobSuggestions(jobSearchCache.get(q), q);
            return;
        }

        debounceTimer = setTimeout(() => {
            // Cancel previous in-flight request to prevent race conditions
            if (jobSearchAbortCtrl) {
                jobSearchAbortCtrl.abort();
            }
            jobSearchAbortCtrl = new AbortController();

            // Display lightweight accessible skeleton suggestions while fetching
            jobBox.style.display = 'block';
            if (window.NexHireSkeletons) {
                jobBox.innerHTML = window.NexHireSkeletons.suggestions(3);
            }

            fetch('<?= url('/api/jobs/suggestions') ?>?q=' + encodeURIComponent(q), {
                signal: jobSearchAbortCtrl.signal
            })
                .then(r => r.json())
                .then(res => {
                    jobSearchCache.set(q, res);
                    lastJobQuery = q;
                    renderJobSuggestions(res, q);
                })
                .catch(err => {
                    if (err && err.name === 'AbortError') return; // Outdated request ignored
                    jobBox.style.display = 'none';
                });
        }, 300);
    };

    function renderJobSuggestions(res, currentQ) {
        const titles = res.titles || [];
        const comps = res.companies || [];
        if (!titles.length && !comps.length) {
            jobBox.style.display = 'none';
            jobBox.innerHTML = '';
            return;
        }

        jobBox.innerHTML = '';

        // Matching Job Titles (A05-BUG-01: safe DOM textContent to prevent HTML/XSS injection)
        titles.forEach(title => {
            const row = document.createElement('div');
            row.className = 'jobs-ac-item';
            const icon = document.createElement('i');
            icon.className = 'fas fa-search jobs-ac-icon-primary';
            const span = document.createElement('span');
            span.textContent = String(title ?? '');
            row.appendChild(icon);
            row.appendChild(document.createTextNode(' '));
            row.appendChild(span);
            row.onclick = () => {
                jobInput.value = title;
                jobBox.style.display = 'none';
                applyFiltersAjax(true);
            };
            jobBox.appendChild(row);
        });

        // Matching Companies
        comps.forEach(c => {
            const row = document.createElement('div');
            row.className = 'jobs-ac-item jobs-ac-item--company';
            const icon = document.createElement('i');
            icon.className = 'fas fa-building jobs-ac-icon-accent';
            const strong = document.createElement('strong');
            strong.textContent = String(c.name ?? '');
            const tag = document.createElement('span');
            tag.className = 'jobs-ac-comp-label';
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

        jobBox.style.display = 'block';
    }
}

document.addEventListener('click', function(e) {
    const jobInput = document.getElementById('jobsSearchInput');
    const jobBox = document.getElementById('jobsSearchSuggestionsBox');
    if (jobInput && jobBox && !jobInput.contains(e.target) && !jobBox.contains(e.target)) {
        jobBox.style.display = 'none';
    }
});

// Modern UI Custom Dropdown for Sorting
function bindJobsSortDropdown() {
    const wrap = document.getElementById('jobsSortDropdownWrap');
    const btn = document.getElementById('jobsSortBtn');
    const menu = document.getElementById('jobsSortMenu');
    const label = document.getElementById('jobsSortLabel');
    const select = document.getElementById('jobsSortSelect');

    if (!wrap || !btn || !menu) return;

    btn.onclick = function(e) {
        e.stopPropagation();
        const isOpen = wrap.classList.contains('open');
        if (isOpen) {
            wrap.classList.remove('open');
            menu.style.display = 'none';
            btn.setAttribute('aria-expanded', 'false');
        } else {
            wrap.classList.add('open');
            menu.style.display = 'block';
            btn.setAttribute('aria-expanded', 'true');
        }
    };

    menu.querySelectorAll('.custom-dropdown-item').forEach(item => {
        item.onclick = function(e) {
            e.stopPropagation();
            const val = this.getAttribute('data-value');
            if (select) {
                select.value = val;
            }
            const allJobsInput = document.getElementById('filterAllJobsInput');
            if (allJobsInput && val === 'recommended') {
                allJobsInput.value = '';
            }
            if (label) {
                label.innerText = this.querySelector('span') ? this.querySelector('span').innerText : this.innerText;
            }
            menu.querySelectorAll('.custom-dropdown-item').forEach(el => {
                el.classList.remove('active');
                const chk = el.querySelector('.fa-check');
                if (chk) chk.remove();
            });
            this.classList.add('active');
            if (!this.querySelector('.fa-check')) {
                const chk = document.createElement('i');
                chk.className = 'fas fa-check';
                chk.style.cssText = 'font-size:11px; color:var(--primary);';
                this.appendChild(chk);
            }
            wrap.classList.remove('open');
            menu.style.display = 'none';
            btn.setAttribute('aria-expanded', 'false');
            applyFiltersAjax(true);
        };
    });

    if (!window._jobsSortGlobalClickBound) {
        window._jobsSortGlobalClickBound = true;
        document.addEventListener('click', function(e) {
            const w = document.getElementById('jobsSortDropdownWrap');
            const m = document.getElementById('jobsSortMenu');
            const b = document.getElementById('jobsSortBtn');
            if (w && m && b && !w.contains(e.target)) {
                w.classList.remove('open');
                m.style.display = 'none';
                b.setAttribute('aria-expanded', 'false');
            }
        });
    }
}

// Wire forms and back/forward navigation
document.addEventListener('DOMContentLoaded', function() {
    bindJobSearchAutocomplete();
    bindJobsSortDropdown();
    if (window.innerWidth >= 992) {
        requestAnimationFrame(function() {
            setTimeout(function() {
                if (!window._modernSelectAutoInit) {
                    window._modernSelectAutoInit = true;
                    if (typeof upgradeAllSelects === 'function') {
                        upgradeAllSelects(document.getElementById('filtersAside'));
                    } else if (typeof window.upgradeAllSelects === 'function') {
                        window.upgradeAllSelects(document.getElementById('filtersAside'));
                    }
                }
            }, 0);
        });
    }
    const filterForm = document.getElementById('filterForm');
    if (filterForm) {
        filterForm.addEventListener('submit', function(e) {
            e.preventDefault();
            applyFiltersAjax(true);
        });
    }

    const searchForm = document.querySelector('.search-form-container');
    if (searchForm) {
        searchForm.addEventListener('submit', function(e) {
            e.preventDefault();
            applyFiltersAjax(true);
        });
    }

    if (window.innerWidth >= 992) {
        requestAnimationFrame(syncJobsScrollHeight);
    }
});

window.addEventListener('popstate', function() {
    window.location.reload();
});

// Sync Middle Jobs Section height to match Filter Bar height on desktop only
function syncJobsScrollHeight() {
    const jobsMain = document.querySelector('.jobs-main-content');
    const filtersAside = document.getElementById('filtersAside');
    if (!jobsMain) return;
    
    if (window.innerWidth >= 992 && filtersAside) {
        const filterHeight = filtersAside.offsetHeight;
        if (filterHeight > 300) {
            jobsMain.style.maxHeight = filterHeight + 'px';
            jobsMain.style.overflowY = 'auto';
        }
    } else if (jobsMain.style.maxHeight) {
        jobsMain.style.maxHeight = 'none';
        jobsMain.style.overflowY = 'visible';
    }
}
window.addEventListener('resize', syncJobsScrollHeight, { passive: true });
function openSponsoredCard(el) {
    const dest = el ? (el.getAttribute('data-sponsored-href') || el.getAttribute('data-href')) : '';
    if (dest) window.open(dest, '_blank', 'noopener');
}
if (window.NexHireActions) {
    window.NexHireActions.register({
        toggleMobileFilters: toggleMobileFilters,
        trackAdClick: trackAdClick,
        hideJobCard: hideJobCard,
        toggleSaveJob: toggleSaveJob,
        applyQuickSeekerFilter: applyQuickSeekerFilter,
        applyQuickCityFilter: applyQuickCityFilter,
        applyQuickCitySearchFilter: applyQuickCitySearchFilter,
        applyQuickWorkModeFilter: applyQuickWorkModeFilter,
        applyFiltersAjax: applyFiltersAjax,
        onFilterStateChange: onFilterStateChange,
        openSponsoredCard: openSponsoredCard
    });
}
</script>
