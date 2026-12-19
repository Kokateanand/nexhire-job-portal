<?php
/**
 * NexHire - Menu Cache, Dynamic Navigation, Sidebar Filtering & Match Helpers
 */

/**
 * Clear cached navigation menus across cache tiers and session
 */
if (!function_exists('clearMenuCache')) {
function clearMenuCache(?string $group = null): void {
    if (!class_exists('Cache')) {
        require_once dirname(__DIR__) . '/Cache.php';
    }
    if ($group) {
        Cache::forget('menus_' . $group);
        Cache::forget('disabled_menus_list');
        unset($GLOBALS['_nexhire_menu_mem_cache'][$group]);
    } else {
        Cache::forget('disabled_menus_list');
        $commonGroups = [
            'public_header',
            'public_footer_seekers',
            'public_footer_employers',
            'public_footer_company',
            'public_tools',
            'seeker_dashboard',
            'recruiter_dashboard',
            'admin_dashboard'
        ];
        foreach ($commonGroups as $g) {
            Cache::forget('menus_' . $g);
        }
        $GLOBALS['_nexhire_menu_mem_cache'] = [];
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        unset($_SESSION['_menu_cache']);
    }
    if (class_exists('CacheInvalidator')) {
        CacheInvalidator::onMenuMutated($group);
    }
}
}

/**
 * Fetch navigation menus dynamically with Tier-1 in-memory and Tier-3 file caching (1 hour TTL),
 * then evaluate per-viewer role/team/user visibility and module toggles at runtime.
 */
if (!function_exists('getMenusByGroup')) {
function getMenusByGroup(string $group): array {
    if (!isset($GLOBALS['_nexhire_menu_mem_cache']) || !is_array($GLOBALS['_nexhire_menu_mem_cache'])) {
        $GLOBALS['_nexhire_menu_mem_cache'] = [];
    }
    $menus =& $GLOBALS['_nexhire_menu_mem_cache'];

    if (isset($menus[$group])) {
        return function_exists('filterMenusByModuleAvailability')
            ? filterMenusByModuleAvailability($menus[$group], $group)
            : $menus[$group];
    }

    if (!class_exists('Cache')) {
        require_once dirname(__DIR__) . '/Cache.php';
    }

    $cached = Cache::remember('menus_' . $group, 3600, function() use ($group) {
        try {
            $db = getDB();
            $stmt = $db->prepare("SELECT * FROM menus WHERE menu_group = :grp AND is_active = 1 ORDER BY sort_order ASC");
            $stmt->execute(['grp' => $group]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return !empty($rows) ? $rows : null;
        } catch (Exception $e) {
            error_log("[getMenusByGroup DB Error] " . $e->getMessage());
            return null;
        }
    });

    if (!empty($cached)) {
        $menus[$group] = $cached;
        return function_exists('filterMenusByModuleAvailability')
            ? filterMenusByModuleAvailability($menus[$group], $group)
            : $menus[$group];
    }

    // Resilient Fallback Defaults if DB table is empty or missing group rows
    if (empty($menus[$group])) {
            if ($group === 'recruiter_dashboard') {
                $menus[$group] = [
                    ['label' => 'Main', 'link_path' => '#section:Main', 'icon_class' => ''],
                    ['label' => 'Dashboard', 'link_path' => '/recruiter/dashboard', 'icon_class' => 'fas fa-th-large'],
                    ['label' => 'My Profile', 'link_path' => '/recruiter/profile', 'icon_class' => 'fas fa-user-tie'],
                    ['label' => 'Company Profile', 'link_path' => '/recruiter/company', 'icon_class' => 'fas fa-building'],
                    ['label' => 'Team & Roles', 'link_path' => '/recruiter/team', 'icon_class' => 'fas fa-users-cog'],
                    ['label' => 'KYC Verification', 'link_path' => '/recruiter/approval', 'icon_class' => 'fas fa-id-card'],
                    ['label' => 'Jobs', 'link_path' => '#section:Jobs', 'icon_class' => ''],
                    ['label' => 'Post a Job', 'link_path' => '/recruiter/jobs/create', 'icon_class' => 'fas fa-plus-circle'],
                    ['label' => 'Manage Jobs', 'link_path' => '/recruiter/jobs', 'icon_class' => 'fas fa-briefcase'],
                    ['label' => 'Talent & Pipeline', 'link_path' => '#section:Talent & Pipeline', 'icon_class' => ''],
                    ['label' => 'Talent Search', 'link_path' => '/recruiter/talent-search', 'icon_class' => 'fas fa-search'],
                    ['label' => 'Interviews Hub', 'link_path' => '/recruiter/interviews', 'icon_class' => 'fas fa-video'],
                    ['label' => 'Analytics', 'link_path' => '/recruiter/analytics', 'icon_class' => 'fas fa-chart-bar'],
                    ['label' => 'Performance Reports', 'link_path' => '/recruiter/reports', 'icon_class' => 'fas fa-chart-line'],
                    ['label' => 'Messages', 'link_path' => '/messages', 'icon_class' => 'fas fa-envelope'],
                    ['label' => 'Monetization', 'link_path' => '#section:Monetization', 'icon_class' => ''],
                    ['label' => 'Upgrade Pricing Plans', 'link_path' => '/recruiter/plans', 'icon_class' => 'fas fa-rocket'],
                    ['label' => 'Promote / Ads', 'link_path' => '/recruiter/ads', 'icon_class' => 'fas fa-bullhorn'],
                    ['label' => 'Billing & Invoices', 'link_path' => '/recruiter/billing', 'icon_class' => 'fas fa-credit-card'],
                    ['label' => 'Referrals & Credits', 'link_path' => '/recruiter/referrals', 'icon_class' => 'fas fa-gift'],
                    ['label' => 'Activity & Account', 'link_path' => '#section:Activity & Account', 'icon_class' => ''],
                    ['label' => 'Notifications', 'link_path' => '/notifications', 'icon_class' => 'fas fa-bell'],
                    ['label' => 'Settings', 'link_path' => '/recruiter/settings', 'icon_class' => 'fas fa-cog']
                ];
            } elseif ($group === 'seeker_dashboard') {
                $menus[$group] = [
                    ['label' => 'Main', 'link_path' => '#section:Main', 'icon_class' => ''],
                    ['label' => 'Dashboard', 'link_path' => '/seeker/dashboard', 'icon_class' => 'fas fa-th-large'],
                    ['label' => 'My Profile', 'link_path' => '/seeker/profile', 'icon_class' => 'fas fa-user'],
                    ['label' => 'Find Jobs', 'link_path' => '/jobs', 'icon_class' => 'fas fa-search'],
                    ['label' => 'Companies', 'link_path' => '/companies', 'icon_class' => 'fas fa-building'],
                    ['label' => 'AI Career Suite', 'link_path' => '#section:AI Career Suite', 'icon_class' => ''],
                    ['label' => 'Boost My Profile', 'link_path' => '/seeker/boost-profile', 'icon_class' => 'fas fa-bolt'],
                    ['label' => 'AI Tools Suite', 'link_path' => '/seeker/ai-tools', 'icon_class' => 'fas fa-robot'],
                    ['label' => 'AI Resume Tailor', 'link_path' => '/seeker/ai-tailor-wizard', 'icon_class' => 'fas fa-magic'],
                    ['label' => 'ATS Resume Builder', 'link_path' => '/seeker/resume-builder', 'icon_class' => 'fas fa-file-alt'],
                    ['label' => 'Skill Assessments', 'link_path' => '/seeker/assessments', 'icon_class' => 'fas fa-clipboard-check'],
                    ['label' => 'Activity & Pipeline', 'link_path' => '#section:Activity & Pipeline', 'icon_class' => ''],
                    ['label' => 'My Applications', 'link_path' => '/seeker/applications', 'icon_class' => 'fas fa-paper-plane'],
                    ['label' => 'My Interviews', 'link_path' => '/seeker/interviews', 'icon_class' => 'fas fa-video'],
                    ['label' => 'Saved Jobs', 'link_path' => '/seeker/saved-jobs', 'icon_class' => 'fas fa-bookmark'],
                    ['label' => 'Job Alerts', 'link_path' => '/seeker/job-alerts', 'icon_class' => 'fas fa-bell'],
                    ['label' => 'Profile Insights', 'link_path' => '/seeker/profile-views', 'icon_class' => 'fas fa-eye'],
                    ['label' => 'Job Preferences & Alerts', 'link_path' => '/seeker/preferences', 'icon_class' => 'fas fa-sliders-h'],
                    ['label' => 'Messages', 'link_path' => '/messages', 'icon_class' => 'fas fa-envelope'],
                    ['label' => 'Notifications', 'link_path' => '/notifications', 'icon_class' => 'fas fa-bell'],
                    ['label' => 'Referrals & Credits', 'link_path' => '/seeker/referrals', 'icon_class' => 'fas fa-gift'],
                    ['label' => 'Account & Privacy', 'link_path' => '#section:Account & Privacy', 'icon_class' => ''],
                    ['label' => 'Settings', 'link_path' => '/seeker/settings', 'icon_class' => 'fas fa-cog'],
                    ['label' => 'Blocked Companies', 'link_path' => '/seeker/blocked-companies', 'icon_class' => 'fas fa-ban'],
                    ['label' => 'My Fraud Reports', 'link_path' => '/seeker/fraud-reports', 'icon_class' => 'fas fa-flag']
                ];
            } elseif ($group === 'public_footer_seekers') {
                $menus[$group] = [
                    ['label' => 'Browse Jobs', 'link_path' => '/jobs', 'icon_class' => 'fas fa-search'],
                    ['label' => 'Govt / Sarkari Jobs', 'link_path' => '/govt-jobs', 'icon_class' => 'fas fa-landmark'],
                    ['label' => 'Internships & Freshers', 'link_path' => '/internships', 'icon_class' => 'fas fa-graduation-cap'],
                    ['label' => 'Remote Jobs', 'link_path' => '/jobs?work_type=remote', 'icon_class' => 'fas fa-laptop-house'],
                    ['label' => 'Salary Insights', 'link_path' => '/salary-insights', 'icon_class' => 'fas fa-chart-line'],
                    ['label' => 'Free Career Tools', 'link_path' => '/tools', 'icon_class' => 'fas fa-tools'],
                    ['label' => 'Job Alerts', 'link_path' => '/seeker/job-alerts', 'icon_class' => 'fas fa-bell'],
                    ['label' => 'Create Account', 'link_path' => '/register', 'icon_class' => 'fas fa-user-plus'],
                ];
            } elseif ($group === 'public_footer_employers') {
                $menus[$group] = [
                    ['label' => 'Post a Job', 'link_path' => '/recruiter/jobs/create', 'icon_class' => 'fas fa-plus-circle'],
                    ['label' => 'Search Talent Pool', 'link_path' => '/recruiter/talent-search', 'icon_class' => 'fas fa-search'],
                    ['label' => 'Pricing & Plans', 'link_path' => '/pricing', 'icon_class' => 'fas fa-tags'],
                    ['label' => 'Hiring Analytics', 'link_path' => '/recruiter/analytics', 'icon_class' => 'fas fa-chart-pie'],
                    ['label' => 'Employer Register', 'link_path' => '/register?role=recruiter', 'icon_class' => 'fas fa-building'],
                    ['label' => 'Browse Companies', 'link_path' => '/companies', 'icon_class' => 'fas fa-city'],
                ];
            } elseif ($group === 'public_footer_company') {
                $menus[$group] = [
                    ['label' => 'About Us', 'link_path' => '/about', 'icon_class' => 'fas fa-info-circle'],
                    ['label' => 'Contact & Support', 'link_path' => '/contact', 'icon_class' => 'fas fa-headset'],
                    ['label' => 'Career Blogs', 'link_path' => '/blogs', 'icon_class' => 'fas fa-newspaper'],
                    ['label' => 'Frequently Asked Questions', 'link_path' => '/faqs', 'icon_class' => 'fas fa-question-circle'],
                    ['label' => 'XML Sitemap', 'link_path' => '/sitemap.xml', 'icon_class' => 'fas fa-sitemap'],
                ];
            } elseif ($group === 'public_header') {
                $menus[$group] = [
                    ['label' => 'Jobs', 'link_path' => '/jobs', 'icon_class' => 'fas fa-briefcase'],
                    ['label' => 'Companies', 'link_path' => '/companies', 'icon_class' => 'fas fa-building'],
                    ['label' => 'Community', 'link_path' => '/communities', 'icon_class' => 'fas fa-users'],
                ];
            }
        }
        $rawMenus = $menus[$group] ?? [];
        return function_exists('filterMenusByModuleAvailability')
            ? filterMenusByModuleAvailability($rawMenus, $group)
            : $rawMenus;
    }
}

/**
 * Dynamically hide menu items based on platform modules, visibility_scope,
 * recruiter team permissions, role-wide hidden links, and per-user overrides.
 */
if (!function_exists('filterMenusByModuleAvailability')) {
function filterMenusByModuleAvailability(array $items, string $menuGroup = ''): array {
    $preFiltered = [];
    foreach ($items as $item) {
        $lp = (string)($item['link_path'] ?? '');
        $visScope = (string)($item['visibility_scope'] ?? 'all');
        if (str_starts_with($lp, '#section:')) {
            $preFiltered[] = $item;
            continue;
        }
        if (canViewSidebarLink($lp, null, $visScope, $menuGroup)) {
            $preFiltered[] = $item;
        }
    }

    // Prune orphan #section: headers that have zero visible child links following them
    $final = [];
    $count = count($preFiltered);
    for ($i = 0; $i < $count; $i++) {
        $curr = $preFiltered[$i];
        $lp = (string)($curr['link_path'] ?? '');
        if (str_starts_with($lp, '#section:')) {
            $hasChild = false;
            for ($j = $i + 1; $j < $count; $j++) {
                $nextLp = (string)($preFiltered[$j]['link_path'] ?? '');
                if (str_starts_with($nextLp, '#section:')) {
                    break;
                }
                $hasChild = true;
                break;
            }
            if (!$hasChild) {
                continue;
            }
        }
        $final[] = $curr;
    }
    return $final;
}
}

/**
 * Calculate multi-factor ATS match score between job and job seeker
 * (Delegated to JobMatchService)
 */
if (!function_exists('calculateJobMatchScore')) {
function calculateJobMatchScore(int $jobId, ?int $userId = null, bool $forceRefresh = false, ?array $jobData = null): array {
    return JobMatchService::calculate($jobId, $userId, $forceRefresh, $jobData);
}
}

/**
 * Extract text from a PDF file using multiple strategies (Delegated to DocumentParserService)
 */
if (!function_exists('pdf_to_text')) {
function pdf_to_text(string $filename): string {
    return DocumentParserService::pdfToText($filename);
}
}

/**
 * Extract text from a DOCX file (Delegated to DocumentParserService)
 */
if (!function_exists('docx_to_text')) {
function docx_to_text(string $filename): string {
    return DocumentParserService::docxToText($filename);
}
}

// Note: safeHttpRequest, callAI, isSafeUrl, isSafeRemoteUrl, safeHttpFetch, and cspNonce
// have been modularized into app/Core/Helpers/SecurityHelpers.php and app/Core/Helpers/AiHelpers.php
// and are loaded automatically at the top of this file.

/**
 * Service Container Helper
 * Resolves an instance from the Container or returns the Container instance.
 */
if (!function_exists('app')) {
    function app(?string $abstract = null): mixed {
        if (!class_exists('Container')) {
            require_once APP_PATH . '/Core/Container.php';
        }
        $container = Container::getInstance();
        if ($abstract === null) {
            return $container;
        }
        return $container->get($abstract);
    }
}

/**
 * UTM Campaign Share URL Generator Helper
 */
if (!function_exists('utm_share_url')) {
    function utm_share_url(string $url, string $channel, string $campaign = 'social_share'): string {
        if (class_exists('UtmTrackingService')) {
            return UtmTrackingService::getShareUrl($url, $channel, $campaign);
        }
        return $url;
    }
}

/**
 * Get active UTM marketing attribution helper
 */
if (!function_exists('utm_attribution')) {
    function utm_attribution(): array {
        if (class_exists('UtmTrackingService')) {
            return UtmTrackingService::getAttribution();
        }
        return ['first_touch' => null, 'last_touch' => null];
    }
}

if (!function_exists('getMenuVisibilityOptions')) {
function getMenuVisibilityOptions(): array {
    return [
        'all'                   => 'Everyone (Guests & All Users)',
        'guest'                 => 'Guests Only (Logged Out)',
        'authenticated'         => 'Logged-In Users Only',
        'jobseeker'             => 'Job Seekers Only',
        'recruiter'             => 'Recruiters (All Team Seats)',
        'recruiter_owner_admin' => 'Recruiter Owner & Team Admin',
        'recruiter_hiring'      => 'Recruiter Owner, Admin & Hiring Mgr',
    ];
}
}

if (!function_exists('clearUserSidebarCache')) {
function clearUserSidebarCache(?int $userId = null): void {
    if ($userId !== null && $userId > 0) {
        unset($GLOBALS['_nexhire_user_hidden_sidebar'][$userId]);
    } else {
        $GLOBALS['_nexhire_user_hidden_sidebar'] = [];
    }
}
}

if (!function_exists('getRoleHiddenSidebarLinks')) {
function getRoleHiddenSidebarLinks(string $role): array {
    $normRole = strtolower(trim($role));
    if (!in_array($normRole, ['jobseeker', 'recruiter'], true)) {
        return [];
    }
    $raw = trim((string) getSetting('role_sidebar_hidden_' . $normRole, '[]'));
    if ($raw === '' || $raw === '[]') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        $decoded = array_filter(array_map('trim', explode(',', $raw)));
    }
    $protected = ['/seeker/dashboard', '/recruiter/dashboard'];
    $out = [];
    foreach ($decoded as $item) {
        $p = strtolower(trim((string) $item));
        if ($p !== '' && !in_array($p, $protected, true)) {
            $out[] = $p;
        }
    }
    return array_values(array_unique($out));
}
}

if (!function_exists('getUserSidebarHiddenLinks')) {
function getUserSidebarHiddenLinks(?int $userId = null): array {
    if ($userId === null) {
        $userId = (class_exists('Session') && Session::isLoggedIn()) ? (int) Session::userId() : 0;
    }
    if ($userId <= 0 || !function_exists('getDB')) {
        return [];
    }
    if (!isset($GLOBALS['_nexhire_user_hidden_sidebar']) || !is_array($GLOBALS['_nexhire_user_hidden_sidebar'])) {
        $GLOBALS['_nexhire_user_hidden_sidebar'] = [];
    }
    if (isset($GLOBALS['_nexhire_user_hidden_sidebar'][$userId])) {
        return $GLOBALS['_nexhire_user_hidden_sidebar'][$userId];
    }
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT sidebar_hidden_links, role FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || empty($row['sidebar_hidden_links'])) {
            return $GLOBALS['_nexhire_user_hidden_sidebar'][$userId] = [];
        }
        $decoded = json_decode((string) $row['sidebar_hidden_links'], true);
        if (!is_array($decoded)) {
            return $GLOBALS['_nexhire_user_hidden_sidebar'][$userId] = [];
        }
        $protected = ['/admin/dashboard', '/admin/users', '/admin/customization', '/admin/profile', '/seeker/dashboard', '/recruiter/dashboard'];
        $out = [];
        foreach ($decoded as $p) {
            $norm = strtolower(trim((string) $p));
            if ($norm !== '' && !in_array($norm, $protected, true)) {
                $out[] = $norm;
            }
        }
        return $GLOBALS['_nexhire_user_hidden_sidebar'][$userId] = array_values(array_unique($out));
    } catch (\Throwable $e) {
        if (class_exists('\\App\\Core\\ErrorHandler')) {
            \App\Core\ErrorHandler::logWarningThrowable($e, 'MenuNavigationHelpers::hiddenSidebar');
        } else {
            error_log('[MenuNavigationHelpers] ' . $e->getMessage());
        }
        return $GLOBALS['_nexhire_user_hidden_sidebar'][$userId] = [];
    }
}
}

if (!function_exists('isPathAllowedForRecruiterTeam')) {
function isPathAllowedForRecruiterTeam(string $path, int $userId): bool {
    if ($userId <= 0) {
        return true;
    }
    if (!class_exists('TeamAccessService', false)) {
        $svcFile = (defined('APP_PATH') ? APP_PATH : dirname(__DIR__, 2)) . '/Services/TeamAccessService.php';
        if (file_exists($svcFile)) {
            require_once $svcFile;
        }
    }
    if (!class_exists('TeamAccessService', false)) {
        return true;
    }

    if ($path === '/recruiter/company' || $path === '/recruiter/approval') {
        return TeamAccessService::hasPermission($userId, 'manage_company');
    }
    if ($path === '/recruiter/team' || str_starts_with($path, '/recruiter/team/')) {
        return TeamAccessService::hasPermission($userId, 'manage_team');
    }
    if ($path === '/recruiter/jobs/create') {
        return TeamAccessService::hasPermission($userId, 'manage_jobs');
    }
    if ($path === '/recruiter/jobs' || $path === '/recruiter/talent-search') {
        return TeamAccessService::hasPermission($userId, 'manage_jobs')
            || TeamAccessService::hasPermission($userId, 'manage_applicants');
    }
    if ($path === '/recruiter/interviews') {
        return TeamAccessService::hasPermission($userId, 'conduct_interviews')
            || TeamAccessService::hasPermission($userId, 'manage_applicants');
    }
    if ($path === '/recruiter/analytics' || $path === '/recruiter/reports') {
        return TeamAccessService::hasPermission($userId, 'manage_jobs')
            || TeamAccessService::hasPermission($userId, 'manage_billing')
            || TeamAccessService::hasPermission($userId, 'manage_company');
    }
    if ($path === '/recruiter/ads' || str_starts_with($path, '/recruiter/ads/')) {
        return TeamAccessService::hasPermission($userId, 'manage_ads');
    }
    if ($path === '/recruiter/plans' || $path === '/recruiter/billing' || $path === '/recruiter/referrals') {
        return TeamAccessService::hasPermission($userId, 'manage_billing');
    }
    return true;
}
}

if (!function_exists('disabledGlobalModuleForPath')) {
function disabledGlobalModuleForPath(string $path): ?array {
    $norm = strtolower((string)(parse_url(trim($path), PHP_URL_PATH) ?: trim($path)));
    if ($norm === '' || str_starts_with($norm, '#')) {
        return null;
    }

    // 1. AI Suite & Tools (Master AI switch)
    $isAiOnlyPath = str_starts_with($norm, '/seeker/ai-')
        || $norm === '/seeker/resume-builder'
        || $norm === '/resume-builder'
        || $norm === '/seeker/save-gemini-key'
        || str_starts_with($norm, '/seeker/resumes/')
        || str_starts_with($norm, '/api/resumes/')
        || str_starts_with($norm, '/api/v1/seeker/ai-')
        || str_starts_with($norm, '/api/v1/seeker/resumes/')
        || $norm === '/api/v1/seeker/save-gemini-key'
        || str_starts_with($norm, '/tools/resume-checker')
        || str_starts_with($norm, '/tools/linkedin-optimizer')
        || str_starts_with($norm, '/tools/mock-interview')
        || $norm === '/tools/ats-checker'
        || $norm === '/tools/interview-practice'
        || str_starts_with($norm, '/api/v1/tools/')
        || $norm === '/admin/seo/ai-suggest'
        || $norm === '/admin/llm'
        || str_starts_with($norm, '/admin/llm/');
    if ($isAiOnlyPath && !isModuleEnabled('module_ai_enabled')) {
        return ['setting' => 'module_ai_enabled', 'label' => 'AI Career Tools'];
    }

    // Online Career Tools hub & AI Tools
    if ($norm === '/tools' || str_starts_with($norm, '/tools/') || str_starts_with($norm, '/api/v1/tools/') || str_starts_with($norm, '/seeker/ai-tools') || str_starts_with($norm, '/api/v1/seeker/ai-tools')) {
        if (!isModuleEnabled('module_tools_enabled')) {
            return ['setting' => 'module_tools_enabled', 'label' => 'Career Tools'];
        }
    }

    // ATS Resume Builder & Tailor Wizard
    if ($norm === '/resume-builder' || $norm === '/seeker/resume-builder' || $norm === '/seeker/ai-tailor-wizard' || str_starts_with($norm, '/seeker/resumes/') || str_starts_with($norm, '/api/resumes/') || str_starts_with($norm, '/api/v1/seeker/resumes/')) {
        if (!isModuleEnabled('module_resume_builder_enabled')) {
            return ['setting' => 'module_resume_builder_enabled', 'label' => 'ATS Resume Builder'];
        }
    }

    // 2. Professional Communities
    if ($norm === '/communities' || str_starts_with($norm, '/communities/') || str_starts_with($norm, '/api/communities/') || $norm === '/admin/communities' || str_starts_with($norm, '/admin/communities/')) {
        if (!isModuleEnabled('module_communities_enabled')) {
            return ['setting' => 'module_communities_enabled', 'label' => 'Communities'];
        }
    }

    // 3. Advertising Marketplace (Recruiter / Public Ads vs Admin Ads Master Switch)
    if ($norm === '/admin/ads' || str_starts_with($norm, '/admin/ads/') || str_starts_with($norm, '/api/admin/ads/')) {
        if (!isModuleEnabled('module_ads_enabled')) {
            return ['setting' => 'module_ads_enabled', 'label' => 'Advertising Marketplace'];
        }
    }
    if ($norm === '/recruiter/ads' || str_starts_with($norm, '/recruiter/ads/') || str_starts_with($norm, '/api/recruiter/ads/') || str_starts_with($norm, '/ads/click') || str_starts_with($norm, '/api/ads/')) {
        if (!isModuleEnabled('module_ads_enabled') || !isModuleEnabled('advertising_enabled')) {
            return ['setting' => 'module_ads_enabled', 'label' => 'Advertising Marketplace'];
        }
    }

    // 4. Job Scrapers
    if ($norm === '/admin/scrapers' || str_starts_with($norm, '/admin/scrapers/') || str_starts_with($norm, '/api/scrapers/') || str_starts_with($norm, '/api/v1/scrapers/')) {
        if (!isModuleEnabled('module_scrapers_enabled')) {
            return ['setting' => 'module_scrapers_enabled', 'label' => 'Job Scrapers'];
        }
    }

    // 5. Video Interviews & Scheduling (Note: does not collide with /interview-questions)
    if ($norm === '/recruiter/interviews' || str_starts_with($norm, '/recruiter/interview/') || $norm === '/seeker/interviews' || $norm === '/interview' || str_starts_with($norm, '/interview/')) {
        if (!isModuleEnabled('module_interviews_enabled')) {
            return ['setting' => 'module_interviews_enabled', 'label' => 'Video Interviews'];
        }
    }

    // 6. AI Chatbot
    if (str_starts_with($norm, '/api/chatbot/') || str_starts_with($norm, '/api/v1/chatbot/') || $norm === '/admin/chatbot-feedback' || str_starts_with($norm, '/admin/chatbot-feedback/')) {
        if (!isModuleEnabled('module_chatbot_enabled')) {
            return ['setting' => 'module_chatbot_enabled', 'label' => 'AI Chatbot'];
        }
    }

    // 7. Referral & Wallet Credits
    if ($norm === '/recruiter/referrals' || $norm === '/seeker/referrals' || $norm === '/admin/referrals' || str_starts_with($norm, '/admin/referrals/')) {
        if (!isModuleEnabled('module_referrals_enabled')) {
            return ['setting' => 'module_referrals_enabled', 'label' => 'Referral Program'];
        }
    }

    // 8. Candidate Profile Boosts
    if ($norm === '/seeker/boost-profile' || str_starts_with($norm, '/seeker/boost-profile/')) {
        if (!isModuleEnabled('module_boosts_enabled')) {
            return ['setting' => 'module_boosts_enabled', 'label' => 'Candidate Profile Boosts'];
        }
    }

    // Additional Content & Feature Modules
    if ($norm === '/blogs' || $norm === '/blog' || str_starts_with($norm, '/blogs/') || str_starts_with($norm, '/blog/')) {
        if (!isModuleEnabled('module_blogs_enabled')) {
            return ['setting' => 'module_blogs_enabled', 'label' => 'Career Blogs'];
        }
    }
    if ($norm === '/faqs' || $norm === '/faq' || $norm === '/help') {
        if (!isModuleEnabled('module_faqs_enabled')) {
            return ['setting' => 'module_faqs_enabled', 'label' => 'FAQ Help Center'];
        }
    }
    if ($norm === '/interview-questions' || str_starts_with($norm, '/interview-questions/')) {
        if (!isModuleEnabled('module_interview_questions_enabled')) {
            return ['setting' => 'module_interview_questions_enabled', 'label' => 'Interview Questions'];
        }
    }
    if ($norm === '/salary-insights') {
        if (!isModuleEnabled('module_salary_insights_enabled')) {
            return ['setting' => 'module_salary_insights_enabled', 'label' => 'Salary Insights'];
        }
    }
    if ($norm === '/govt-jobs') {
        if (!isModuleEnabled('module_govt_jobs_enabled')) {
            return ['setting' => 'module_govt_jobs_enabled', 'label' => 'Government Jobs Directory'];
        }
    }
    if ($norm === '/internships') {
        if (!isModuleEnabled('module_internships_enabled')) {
            return ['setting' => 'module_internships_enabled', 'label' => 'Internships Directory'];
        }
    }
    if ($norm === '/recruiter/team' || str_starts_with($norm, '/recruiter/team/')) {
        if (!isModuleEnabled('company_teams_enabled')) {
            return ['setting' => 'company_teams_enabled', 'label' => 'Company Teams'];
        }
    }

    return null;
}
}

if (!function_exists('isPathEnabledByGlobalModules')) {
function isPathEnabledByGlobalModules(string $path): bool {
    return disabledGlobalModuleForPath($path) === null;
}
}

if (!function_exists('canViewSidebarLink')) {
function canViewSidebarLink(
    string $linkPath,
    string|array|null $requiredAdminModules = null,
    ?string $visibilityScope = 'all',
    string $menuGroup = ''
): bool {
    $rawLower = strtolower(trim($linkPath));
    $path = strtolower((string)(parse_url($linkPath, PHP_URL_PATH) ?: $linkPath));

    // 1. Admin module checks apply only for admin sidebar / admin routes
    $isAdminPath = str_starts_with($path, '/admin/') || $menuGroup === 'admin_dashboard';
    if ($isAdminPath && $requiredAdminModules !== null) {
        if (!class_exists('AdminScopeService', false)) {
            $scopeFile = (defined('APP_PATH') ? APP_PATH : dirname(__DIR__, 2)) . '/Services/AdminScopeService.php';
            if (file_exists($scopeFile)) {
                require_once $scopeFile;
            }
        }
        if (class_exists('AdminScopeService', false)) {
            $mods = is_array($requiredAdminModules) ? $requiredAdminModules : [$requiredAdminModules];
            $hasAny = false;
            foreach ($mods as $mod) {
                if (AdminScopeService::canAccessModule((string) $mod)) {
                    $hasAny = true;
                    break;
                }
            }
            if (!$hasAny) {
                return false;
            }
        }
    }

    // 2. Global feature module checks across public, dashboard, and module admin links
    if (!isPathEnabledByGlobalModules($path)) {
        return false;
    }

    // Resolve current session viewer context
    $isLoggedIn = class_exists('Session', false) && Session::isLoggedIn();
    $role = $isLoggedIn ? (string) (Session::userRole() ?: '') : '';
    $userId = $isLoggedIn ? (int) (Session::userId() ?: 0) : 0;

    // 3. Explicit visibility_scope rules from menus table
    $scope = strtolower(trim((string) ($visibilityScope ?: 'all')));
    if ($scope !== '' && $scope !== 'all') {
        if ($scope === 'guest' && $isLoggedIn) {
            return false;
        }
        if ($scope === 'authenticated' && !$isLoggedIn) {
            return false;
        }
        if ($scope === 'jobseeker' && $role !== 'jobseeker') {
            return false;
        }
        if (in_array($scope, ['recruiter', 'recruiter_owner_admin', 'recruiter_hiring'], true)) {
            if ($role !== 'recruiter') {
                return false;
            }
            if ($scope !== 'recruiter') {
                if (!class_exists('TeamAccessService', false)) {
                    $svcFile = (defined('APP_PATH') ? APP_PATH : dirname(__DIR__, 2)) . '/Services/TeamAccessService.php';
                    if (file_exists($svcFile)) require_once $svcFile;
                }
                if (class_exists('TeamAccessService', false) && $userId > 0) {
                    $ctx = TeamAccessService::getMemberContext($userId);
                    $seatRole = $ctx['team_role'] ?? 'owner';
                    if ($scope === 'recruiter_owner_admin' && !in_array($seatRole, ['owner', 'admin'], true)) {
                        return false;
                    }
                    if ($scope === 'recruiter_hiring' && !in_array($seatRole, ['owner', 'admin', 'hiring_manager'], true)) {
                        return false;
                    }
                }
            }
        }
    }

    // 4. Recruiter multi-user team permission filtering
    if ($isLoggedIn && $role === 'recruiter' && $userId > 0) {
        if (!isPathAllowedForRecruiterTeam($path, $userId)) {
            return false;
        }
    }

    // 5. Role-level global hidden links (seeker_dashboard / recruiter_dashboard)
    if ($isLoggedIn && in_array($menuGroup, ['seeker_dashboard', 'recruiter_dashboard'], true) && in_array($role, ['jobseeker', 'recruiter'], true)) {
        $roleHidden = getRoleHiddenSidebarLinks($role);
        if (in_array($path, $roleHidden, true) || in_array($rawLower, $roleHidden, true)) {
            return false;
        }
    }

    // 6. Per-user hidden links override (users.sidebar_hidden_links)
    if ($isLoggedIn && $userId > 0) {
        $userHidden = getUserSidebarHiddenLinks($userId);
        if (!empty($userHidden) && (in_array($path, $userHidden, true) || in_array($rawLower, $userHidden, true))) {
            return false;
        }
    }

    return true;
}
}

