<?php
/**
 * NexHire - Universal Site Header Component
 * Shared identically across Public pages (main.php), Dashboards (dashboard.php), and Auth flows (auth.php)
 */
$headerLayoutContext = $layoutContext ?? 'main';
$isDashboardHeader = ($headerLayoutContext === 'dashboard');
$adminLoginRoute = '/' . ltrim((string)getSetting('admin_login_path', 'admin-login'), '/');
$isOnLoginPage = isActive('/login') || isActive($adminLoginRoute);
$isOnRegisterPage = isActive('/register');
$explorePaths = ['/govt-jobs', '/internships', '/salary-insights', '/blogs', '/faqs'];
$isExploreActive = isActiveGroup($explorePaths);
?>
    <?php if (getSetting('header_announcement_enabled', '0') == '1' && !empty(getSetting('header_announcement_text'))): ?>
    <div class="site-announcement-bar" style="background:var(--primary); color:#ffffff; padding:10px 16px; font-size:13.5px; font-weight:600; text-align:center; position:relative; z-index:1001; box-shadow:0 2px 8px rgba(0,0,0,0.1);">
        <div class="container nh-d-flex nh-ai-center nh-jc-center nh-gap-10 nh-flex-wrap">
            <span><i class="fas fa-bullhorn nh-mr-6"></i> <?= e(getSetting('header_announcement_text')) ?></span>
            <?php if (!empty(getSetting('header_announcement_link'))): ?>
                <a href="<?= e(getSetting('header_announcement_link')) ?>" class="nh-c-white nh-td-under nh-fw-700 nh-d-iflex nh-ai-center nh-gap-4">
                    Learn More <i class="fas fa-arrow-right nh-fs-11"></i>
                </a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Universal Navigation Header -->
    <nav class="navbar<?= $isDashboardHeader ? ' dashboard-navbar' : '' ?>" id="navbar" aria-label="Primary Navigation">
        <div class="navbar-inner">
            <div class="nav-brand-group">
                <?php if ($isDashboardHeader): ?>
                <button type="button" id="sidebarCollapseBtn" class="btn btn-ghost no-print hide-on-mobile nav-sidebar-collapse-btn" data-csp-click="toggleSidebarCollapse" title="Toggle Sidebar Menu" aria-label="Toggle Sidebar Menu">
                    <i class="fas fa-bars"></i>
                </button>
                <button type="button" id="sidebarNavToggle" class="btn btn-ghost no-print hide-on-desktop nav-sidebar-mobile-btn" aria-label="Toggle workspace sidebar" aria-expanded="false">
                    <i class="fas fa-columns"></i>
                </button>
                <?php endif; ?>
                <a href="<?= url('/') ?>" class="nav-brand">
                    <?= renderSiteLogo('nav') ?>
                </a>
            </div>

            <div class="nav-menu" id="navMenu">
                <!-- Mobile Drawer Header -->
                <div class="mobile-nav-header hide-on-desktop">
                    <a href="<?= url('/') ?>" class="nav-brand mobile-nav-brand">
                        <?= renderSiteLogo('nav') ?>
                    </a>
                    <button type="button" class="mobile-nav-close" id="mobileNavClose" aria-label="Close navigation menu">
                        <i class="fas fa-times"></i>
                    </button>
                </div>

                <?php if (Session::isLoggedIn()): ?>
                    <!-- Mobile User Quick Profile -->
                    <div class="mobile-user-card hide-on-desktop">
                        <div class="mobile-user-avatar">
                            <?php if (Session::get('user_photo')): ?>
                                <img loading="lazy" decoding="async" src="<?= asset('uploads/' . Session::get('user_photo')) ?>" alt="<?= e(Session::get('user_name', 'User')) ?>" width="44" height="44" class="nh-br-50">
                            <?php else: ?>
                                <?= e(getInitials(Session::get('user_name', 'U'))) ?>
                            <?php endif; ?>
                        </div>
                        <div class="mobile-user-info">
                            <div class="mobile-user-name"><?= e(Session::get('user_name', 'User')) ?></div>
                            <span class="mobile-user-role-badge"><i class="fas fa-shield-alt"></i> <?= e(ucfirst(Session::get('user_role', 'Member'))) ?></span>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Mobile Drawer Search Trigger -->
                <div class="mobile-drawer-search hide-on-desktop">
                    <button type="button" class="mobile-drawer-search-btn" data-csp-click="openMobileSiteSearch" aria-label="Search jobs, companies, guides...">
                        <i class="fas fa-search"></i>
                        <span>Search jobs, companies...</span>
                        <kbd class="mobile-search-kbd">Ctrl+K</kbd>
                    </button>
                </div>

                <div class="nav-menu-scroll-body">
                    <div class="mobile-drawer-section-title hide-on-desktop">Main Navigation</div>
                    <?php
                    $publicHeaderMenus = getMenusByGroup('public_header');
                    $topHeaderPaths = [];
                    foreach ($publicHeaderMenus as $menu):
                        $rawLp = trim((string)($menu['link_path'] ?? ''));
                        $normLp = '/' . trim((string)parse_url($rawLp, PHP_URL_PATH), '/');
                        if ($normLp !== '') {
                            $topHeaderPaths[$normLp] = true;
                        }
                        $isExternal = str_starts_with($rawLp, 'http://') || str_starts_with($rawLp, 'https://');
                    ?>
                        <a href="<?= e(url($rawLp)) ?>" class="nav-link <?= isActive($rawLp) ? 'active' : '' ?>" <?= $isExternal ? 'target="_blank" rel="noopener noreferrer"' : '' ?>>
                            <?php if (!empty($menu['icon_class'])): ?><i class="<?= e($menu['icon_class']) ?>"></i><?php endif; ?>
                            <?= e($menu['label']) ?>
                        </a>
                    <?php endforeach; ?>
                    <?php if (getSetting('header_explore_dropdown_enabled', '1') == '1'): ?>
                    <div class="mobile-drawer-section-title hide-on-desktop nh-mt-10">Explore Opportunities</div>
                    <!-- Explore Dropdown -->
                    <div class="dropdown nh-d-iblock">
                        <a class="nav-link dropdown-toggle <?= $isExploreActive ? 'active' : '' ?> nh-cur-pointer nh-d-iflex nh-ai-center nh-gap-6" role="button" aria-haspopup="true" aria-expanded="false" data-toggle-dropdown="1">
                            <span><i class="fas fa-compass hide-on-desktop nh-mr-6"></i>Explore</span> <i class="fas fa-chevron-down nh-fs-10"></i>
                        </a>
                        <div class="dropdown-menu nh-minw-240" style="left:0; right:auto;">
                            <?php if (isModuleEnabled('module_govt_jobs_enabled') && empty($topHeaderPaths['/govt-jobs'])): ?>
                            <a href="<?= url('/govt-jobs') ?>" class="dropdown-item"><i class="fas fa-landmark nh-c-accent nh-w-18 nh-ta-center"></i> Govt / Sarkari Jobs</a>
                            <?php endif; ?>
                            <?php if (isModuleEnabled('module_internships_enabled') && empty($topHeaderPaths['/internships'])): ?>
                            <a href="<?= url('/internships') ?>" class="dropdown-item"><i class="fas fa-graduation-cap nh-c-primary nh-w-18 nh-ta-center"></i> Internships</a>
                            <?php endif; ?>
                            <?php if (isModuleEnabled('module_salary_insights_enabled') && empty($topHeaderPaths['/salary-insights'])): ?>
                            <a href="<?= url('/salary-insights') ?>" class="dropdown-item"><i class="fas fa-chart-pie nh-c-green nh-w-18 nh-ta-center"></i> Salary Insights</a>
                            <?php endif; ?>
                            <a href="<?= url('/jobs?work_type=remote') ?>" class="dropdown-item"><i class="fas fa-laptop-house nh-c-blue nh-w-18 nh-ta-center"></i> Remote Jobs</a>
                            <a href="<?= url('/jobs?is_urgent=1') ?>" class="dropdown-item"><i class="fas fa-bolt nh-c-amber nh-w-18 nh-ta-center"></i> Urgent Hiring</a>
                            <?php
                            $showSecondaryExplore = (isModuleEnabled('module_tools_enabled') && empty($topHeaderPaths['/tools']))
                                || (isModuleEnabled('module_blogs_enabled') && empty($topHeaderPaths['/blogs']))
                                || (isModuleEnabled('module_faqs_enabled') && empty($topHeaderPaths['/faqs']));
                            if ($showSecondaryExplore): ?>
                            <div class="dropdown-divider"></div>
                            <?php if (isModuleEnabled('module_tools_enabled') && empty($topHeaderPaths['/tools'])): ?>
                            <a href="<?= url('/tools') ?>" class="dropdown-item"><i class="fas fa-toolbox nh-c-primary nh-w-18 nh-ta-center"></i> Free Career Tools</a>
                            <?php endif; ?>
                            <?php if (isModuleEnabled('module_blogs_enabled') && empty($topHeaderPaths['/blogs'])): ?>
                            <a href="<?= url('/blogs') ?>" class="dropdown-item"><i class="fas fa-newspaper" style="color:#8b5cf6; width:18px; text-align:center;"></i> Career Blogs</a>
                            <?php endif; ?>
                            <?php if (isModuleEnabled('module_faqs_enabled') && empty($topHeaderPaths['/faqs'])): ?>
                            <a href="<?= url('/faqs') ?>" class="dropdown-item"><i class="fas fa-question-circle nh-c-muted nh-w-18 nh-ta-center"></i> FAQs</a>
                            <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if (Session::isLoggedIn()): ?>
                        <!-- Mobile Quick Account Links -->
                        <div class="mobile-drawer-section-title hide-on-desktop nh-mt-10">Account &amp; Tools</div>
                        <div class="hide-on-desktop" style="margin-top:4px; padding-top:4px; border-top:1px solid var(--border-color);">
                            <a href="<?= url('/dashboard') ?>" class="nav-link"><i class="fas fa-th-large"></i> Dashboard</a>
                            <?php if (Session::isRole(ROLE_ADMIN)): ?>
                                <a href="<?= url('/admin/profile') ?>" class="nav-link"><i class="fas fa-user-circle"></i> My Profile</a>
                                <a href="<?= url('/admin/users') ?>" class="nav-link"><i class="fas fa-users"></i> Users</a>
                            <?php elseif (Session::isRole(ROLE_JOBSEEKER)): ?>
                                <?php if (canViewSidebarLink('/seeker/profile', null, 'jobseeker', 'seeker_dashboard')): ?><a href="<?= url('/seeker/profile') ?>" class="nav-link"><i class="fas fa-user"></i> <?= __('common.profile') ?></a><?php endif; ?>
                                <?php if (canViewSidebarLink('/seeker/applications', null, 'jobseeker', 'seeker_dashboard')): ?><a href="<?= url('/seeker/applications') ?>" class="nav-link"><i class="fas fa-file-alt"></i> <?= __('common.applications') ?></a><?php endif; ?>
                                <?php if (canViewSidebarLink('/seeker/saved-jobs', null, 'jobseeker', 'seeker_dashboard')): ?><a href="<?= url('/seeker/saved-jobs') ?>" class="nav-link"><i class="fas fa-heart"></i> Saved Jobs</a><?php endif; ?>
                                <?php if (canViewSidebarLink('/seeker/job-alerts', null, 'jobseeker', 'seeker_dashboard')): ?><a href="<?= url('/seeker/job-alerts') ?>" class="nav-link"><i class="fas fa-bell"></i> Job Alerts</a><?php endif; ?>
                                <?php if (canViewSidebarLink('/messages', null, 'jobseeker', 'seeker_dashboard')): ?><a href="<?= url('/messages') ?>" class="nav-link"><i class="fas fa-comments"></i> Messages <span class="badge badge-primary messages-unread-badge" style="margin-left:auto; font-size:10px; font-weight:700; padding:2px 6px; border-radius:999px; background:var(--primary); color:#fff; display:none;">0</span></a><?php endif; ?>
                            <?php elseif (Session::isRole(ROLE_RECRUITER)): ?>
                                <?php if (canViewSidebarLink('/recruiter/jobs/create', null, 'recruiter', 'recruiter_dashboard')): ?><a href="<?= url('/recruiter/jobs/create') ?>" class="nav-link"><i class="fas fa-plus"></i> Post a Job</a><?php endif; ?>
                                <?php if (canViewSidebarLink('/recruiter/jobs', null, 'recruiter', 'recruiter_dashboard')): ?><a href="<?= url('/recruiter/jobs') ?>" class="nav-link"><i class="fas fa-briefcase"></i> Manage Jobs</a><?php endif; ?>
                                <?php if (canViewSidebarLink('/recruiter/talent-search', null, 'recruiter', 'recruiter_dashboard')): ?><a href="<?= url('/recruiter/talent-search') ?>" class="nav-link"><i class="fas fa-users"></i> Talent Search</a><?php endif; ?>
                                <?php if (canViewSidebarLink('/recruiter/analytics', null, 'recruiter', 'recruiter_dashboard')): ?><a href="<?= url('/recruiter/analytics') ?>" class="nav-link"><i class="fas fa-chart-line"></i> Analytics</a><?php endif; ?>
                                <?php if (canViewSidebarLink('/messages', null, 'recruiter', 'recruiter_dashboard')): ?><a href="<?= url('/messages') ?>" class="nav-link"><i class="fas fa-comments"></i> Messages <span class="badge badge-primary messages-unread-badge" style="margin-left:auto; font-size:10px; font-weight:700; padding:2px 6px; border-radius:999px; background:var(--primary); color:#fff; display:none;">0</span></a><?php endif; ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php
                    $resumeBtnEnabled = getSetting('header_resume_button_enabled', '0');
                    $resumeLabel = getSetting('header_resume_button_label', 'Download Resume');
                    $resumeUrl = getSetting('header_resume_url', '');
                    $resumeFile = getSetting('header_resume_file', '');
                    $targetHref = !empty($resumeFile) ? getSettingMediaUrl($resumeFile) : (!empty($resumeUrl) ? $resumeUrl : '#');
                    if ($resumeBtnEnabled === '1' || $resumeBtnEnabled === 'true'):
                    ?>
                        <div class="hide-on-desktop nh-mt-10">
                            <a href="<?= htmlspecialchars($targetHref) ?>" target="_blank" class="btn btn-outline btn-sm nh-d-flex nh-jc-center nh-ai-center nh-gap-6 nh-p-10 nh-fw-600 nh-w-100">
                                <i class="fas fa-file-download"></i> <?= htmlspecialchars($resumeLabel) ?>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Mobile Drawer Theme Switcher -->
                <div class="mobile-drawer-theme-row hide-on-desktop">
                    <div class="mobile-drawer-theme-info">
                        <i class="fas fa-moon" id="mobileDrawerThemeIcon"></i>
                        <span id="mobileDrawerThemeLabel">Dark Theme</span>
                    </div>
                    <button type="button" class="mobile-theme-switch-btn" id="mobileThemeToggleBtn" data-csp-click="toggleTheme" aria-label="Toggle dark/light theme">
                        <span class="mobile-theme-switch-slider"></span>
                    </button>
                </div>

                <!-- Mobile Drawer Bottom Actions -->
                <div class="mobile-auth-btns hide-on-desktop">
                    <?php if (Session::isLoggedIn()): ?>
                        <button type="button" data-submit-form="globalLogoutForm" class="btn btn-danger btn-sm mobile-auth-btn nh-w-100">
                            <i class="fas fa-sign-out-alt"></i> Logout
                        </button>
                    <?php else: ?>
                        <?php if (!$isOnLoginPage): ?>
                        <a href="<?= url('/login') ?>" class="btn btn-ghost btn-sm mobile-auth-btn" style="border:1px solid var(--border-color);<?= $isOnRegisterPage ? ' width:100%;' : '' ?>">
                            <i class="fas fa-sign-in-alt"></i> <?= e(getSetting('header_cta_login_text', 'Log In')) ?>
                        </a>
                        <?php endif; ?>
                        <?php if (!$isOnRegisterPage): ?>
                        <a href="<?= url('/register') ?>" class="btn btn-primary btn-sm mobile-auth-btn"<?= $isOnLoginPage ? ' style="width:100%;"' : '' ?>>
                            <i class="fas fa-user-plus"></i> <?= e(getSetting('header_cta_register_text', __('common.register'))) ?>
                        </a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="nav-actions">
                <!-- Universal Global Search Trigger (Ctrl+K) -->
                <button type="button" class="nav-icon-btn nav-search-icon-btn" data-csp-click="openSiteSearch" id="siteSearchTrigger" title="Quick Search (Ctrl+K)" aria-label="Search site (Ctrl+K)">
                    <i class="fas fa-search"></i>
                </button>

                <?php if ($resumeBtnEnabled === '1' || $resumeBtnEnabled === 'true'): ?>
                    <a href="<?= htmlspecialchars($targetHref) ?>" target="_blank" class="btn btn-outline btn-sm hide-on-mobile nh-d-iflex nh-ai-center nh-gap-6 nh-fw-600">
                        <i class="fas fa-file-download"></i> <?= htmlspecialchars($resumeLabel) ?>
                    </a>
                <?php endif; ?>

                <?php if ($isDashboardHeader && !empty($showCompletenessWarning)): ?>
                    <a href="<?= e($completenessLink ?? '') ?>" class="hide-on-mobile nav-completeness-pill" title="Click to complete your profile!">
                        <i class="fas fa-exclamation-circle"></i> <?= (int)($completenessPct ?? 0) ?>%
                    </a>
                <?php endif; ?>

                <?php if (Session::isLoggedIn()): ?>
                    <!-- Global Hidden Logout Form for navigation dropdowns -->
                    <form id="globalLogoutForm" action="<?= url('/logout') ?>" method="POST" style="display:none;">
                        <?= csrf_field() ?>
                    </form>

                    <!-- Notification Bell -->
                    <?php include VIEWS_PATH . '/components/notification-dropdown.php'; ?>

                    <!-- User Dropdown (Hidden on Mobile) -->
                    <div class="dropdown hide-on-mobile" id="userDropdown">
                        <div class="nav-user" role="button" tabindex="0" aria-haspopup="true" aria-expanded="false" data-toggle-dropdown="1">
                            <div class="nav-user-avatar">
                                <?php if (Session::get('user_photo')): ?>
                                    <img loading="lazy" decoding="async" src="<?= asset('uploads/' . Session::get('user_photo')) ?>" alt="<?= e(Session::get('user_name', 'User')) ?> profile photo" width="36" height="36">
                                <?php else: ?>
                                    <?= e(getInitials(Session::get('user_name', 'U'))) ?>
                                <?php endif; ?>
                            </div>
                            <span class="nav-user-name"><?= e(Session::get('user_name', 'User')) ?></span>
                            <i class="fas fa-chevron-down nh-fs-10 nh-c-muted"></i>
                        </div>
                        <div class="dropdown-menu">
                            <a href="<?= url('/dashboard') ?>" class="dropdown-item"><i class="fas fa-th-large"></i> <?= __('common.dashboard') ?></a>
                            <?php if (Session::isRole(ROLE_ADMIN)): ?>
                            <a href="<?= url('/admin/profile') ?>" class="dropdown-item"><i class="fas fa-user-circle"></i> My Profile</a>
                            <a href="<?= url('/admin/customization') ?>" class="dropdown-item"><i class="fas fa-sliders-h"></i> Site Customizer</a>
                            <a href="<?= url('/admin/seo/dashboard') ?>" class="dropdown-item"><i class="fas fa-chart-line"></i> SEO Hub</a>
                            <a href="<?= url('/admin/maintenance') ?>" class="dropdown-item"><i class="fas fa-tools"></i> System Maintenance</a>
                            <a href="<?= url('/admin/security') ?>" class="dropdown-item"><i class="fas fa-shield-alt"></i> Security Shield</a>
                            <?php elseif (Session::isRole(ROLE_JOBSEEKER)): ?>
                            <?php if (canViewSidebarLink('/seeker/profile', null, 'jobseeker', 'seeker_dashboard')): ?><a href="<?= url('/seeker/profile') ?>" class="dropdown-item"><i class="fas fa-user"></i> <?= __('common.profile') ?></a><?php endif; ?>
                            <?php if (canViewSidebarLink('/seeker/applications', null, 'jobseeker', 'seeker_dashboard')): ?><a href="<?= url('/seeker/applications') ?>" class="dropdown-item"><i class="fas fa-file-alt"></i> <?= __('common.applications') ?></a><?php endif; ?>
                            <?php if (canViewSidebarLink('/seeker/saved-jobs', null, 'jobseeker', 'seeker_dashboard')): ?><a href="<?= url('/seeker/saved-jobs') ?>" class="dropdown-item"><i class="fas fa-heart"></i> Saved Jobs</a><?php endif; ?>
                            <?php if (canViewSidebarLink('/seeker/job-alerts', null, 'jobseeker', 'seeker_dashboard')): ?><a href="<?= url('/seeker/job-alerts') ?>" class="dropdown-item"><i class="fas fa-bell"></i> Job Alerts</a><?php endif; ?>
                            <?php if (canViewSidebarLink('/messages', null, 'jobseeker', 'seeker_dashboard')): ?><a href="<?= url('/messages') ?>" class="dropdown-item"><i class="fas fa-comments"></i> Messages <span class="badge badge-primary messages-unread-badge" style="margin-left:auto; font-size:10px; font-weight:700; padding:2px 6px; border-radius:999px; background:var(--primary); color:#fff; display:none;">0</span></a><?php endif; ?>
                            <?php if (canViewSidebarLink('/seeker/ai-tools', null, 'jobseeker', 'seeker_dashboard')): ?>
                            <a href="<?= url('/seeker/ai-tools') ?>" class="dropdown-item"><i class="fas fa-robot"></i> AI Tools</a>
                            <?php endif; ?>
                            <?php if (canViewSidebarLink('/seeker/ai-tailor-wizard', null, 'jobseeker', 'seeker_dashboard')): ?>
                            <a href="<?= url('/seeker/ai-tailor-wizard') ?>" class="dropdown-item"><i class="fas fa-magic"></i> AI Resume Tailor</a>
                            <?php endif; ?>
                            <?php if (canViewSidebarLink('/seeker/boost-profile', null, 'jobseeker', 'seeker_dashboard')): ?>
                            <a href="<?= url('/seeker/boost-profile') ?>" class="dropdown-item"><i class="fas fa-bolt nh-c-accent"></i> Boost My Profile</a>
                            <?php endif; ?>
                            <?php elseif (Session::isRole(ROLE_RECRUITER)): ?>
                            <?php if (canViewSidebarLink('/recruiter/company', null, 'recruiter', 'recruiter_dashboard')): ?><a href="<?= url('/recruiter/company') ?>" class="dropdown-item"><i class="fas fa-building"></i> Company Profile</a><?php endif; ?>
                            <?php if (canViewSidebarLink('/recruiter/jobs/create', null, 'recruiter', 'recruiter_dashboard')): ?><a href="<?= url('/recruiter/jobs/create') ?>" class="dropdown-item"><i class="fas fa-plus"></i> Post a Job</a><?php endif; ?>
                            <?php if (canViewSidebarLink('/recruiter/jobs', null, 'recruiter', 'recruiter_dashboard')): ?><a href="<?= url('/recruiter/jobs') ?>" class="dropdown-item"><i class="fas fa-briefcase"></i> Manage Jobs</a><?php endif; ?>
                            <?php if (canViewSidebarLink('/recruiter/talent-search', null, 'recruiter', 'recruiter_dashboard')): ?><a href="<?= url('/recruiter/talent-search') ?>" class="dropdown-item"><i class="fas fa-users"></i> Talent Search</a><?php endif; ?>
                            <?php if (canViewSidebarLink('/recruiter/ads', null, 'recruiter', 'recruiter_dashboard')): ?>
                            <a href="<?= url('/recruiter/ads') ?>" class="dropdown-item"><i class="fas fa-bullhorn nh-c-primary"></i> Promote / Ads</a>
                            <?php endif; ?>
                            <?php if (canViewSidebarLink('/recruiter/analytics', null, 'recruiter', 'recruiter_dashboard')): ?><a href="<?= url('/recruiter/analytics') ?>" class="dropdown-item"><i class="fas fa-chart-line"></i> Analytics</a><?php endif; ?>
                            <?php if (canViewSidebarLink('/messages', null, 'recruiter', 'recruiter_dashboard')): ?><a href="<?= url('/messages') ?>" class="dropdown-item"><i class="fas fa-comments"></i> Messages <span class="badge badge-primary messages-unread-badge" style="margin-left:auto; font-size:10px; font-weight:700; padding:2px 6px; border-radius:999px; background:var(--primary); color:#fff; display:none;">0</span></a><?php endif; ?>
                            <?php endif; ?>
                            <div class="dropdown-divider"></div>
                            <a href="<?= url('/logout') ?>" data-submit-form="globalLogoutForm" class="dropdown-item nh-c-danger"><i class="fas fa-sign-out-alt"></i> <?= __('common.logout') ?></a>
                        </div>
                    </div>
                <?php else: ?>
                    <?php if (!$isOnLoginPage): ?>
                    <a href="<?= url('/login') ?>" class="btn btn-ghost hide-on-mobile"><?= e(getSetting('header_cta_login_text', __('common.login'))) ?></a>
                    <?php endif; ?>
                    <?php if (!$isOnRegisterPage): ?>
                    <a href="<?= url('/register') ?>" class="btn btn-primary btn-sm hide-on-mobile"><?= e(getSetting('header_cta_register_text', __('common.register'))) ?></a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <!-- Mobile Toggle -->
            <div class="nav-toggle" id="navToggle" role="button" aria-label="Toggle navigation menu" aria-expanded="false" aria-controls="navMenu" tabindex="0">
                <span></span><span></span><span></span>
            </div>
        </div>
    </nav>
    <div class="mobile-nav-backdrop" id="navBackdrop"></div>
