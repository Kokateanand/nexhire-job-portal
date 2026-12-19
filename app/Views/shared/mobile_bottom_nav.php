<?php
/**
 * NexHire - Modern App-Style Mobile Bottom Navigation Bar
 * Active on screens <= 768px
 * Role-aware operational navigation matrix for Guest, Seeker, Recruiter, and Admin
 */
if (function_exists('canShowWidget') && !canShowWidget('mobile_bottom_nav')) {
    return;
}

$reqUri = $_SERVER['REQUEST_URI'] ?? '/';
$parsedPath = parse_url($reqUri, PHP_URL_PATH) ?? '/';
$userRole = (class_exists('\\Session') && \Session::isLoggedIn()) ? \Session::userRole() : null;
$isDashboard = str_contains($parsedPath, '/seeker/') || str_contains($parsedPath, '/recruiter/') || str_contains($parsedPath, '/admin/') || $parsedPath === '/dashboard';
?>


<?php
$navRoleConfig = match ($userRole) {
    ROLE_ADMIN => [
        'menuAction' => 'toggleMobileOrDashboardNav',
        'items' => [
            ['href' => url('/admin/dashboard'), 'active' => ($parsedPath === '/admin/dashboard' || $parsedPath === '/dashboard'), 'label' => 'Dashboard', 'aria' => 'Admin Dashboard', 'icon' => 'fas fa-tachometer-alt'],
            ['href' => url('/admin/users'), 'active' => str_starts_with($parsedPath, '/admin/users'), 'label' => 'Users', 'aria' => 'Users - User Management', 'icon' => 'fas fa-user-shield'],
            null,
            ['href' => url('/admin/jobs'), 'active' => str_starts_with($parsedPath, '/admin/jobs'), 'label' => 'Jobs', 'aria' => 'Jobs - Job Moderation', 'icon' => 'fas fa-briefcase'],
        ],
    ],
    ROLE_RECRUITER => [
        'menuAction' => 'toggleMobileOrDashboardNav',
        'items' => [
            ['href' => url('/recruiter/dashboard'), 'active' => ($parsedPath === '/recruiter/dashboard' || $parsedPath === '/dashboard'), 'label' => 'Dashboard', 'aria' => 'Recruiter Dashboard', 'icon' => 'fas fa-tachometer-alt'],
            ['href' => url('/recruiter/jobs/create'), 'active' => ($parsedPath === '/recruiter/jobs/create'), 'label' => 'Post Job', 'aria' => 'Post Job Vacancy', 'icon' => 'fas fa-plus-circle'],
            null,
            ['href' => url('/recruiter/applicants'), 'active' => str_starts_with($parsedPath, '/recruiter/applicants'), 'label' => 'Applicants', 'aria' => 'Candidate Applicants', 'icon' => 'fas fa-users'],
        ],
    ],
    ROLE_JOBSEEKER => [
        'menuAction' => 'toggleMobileOrDashboardNav',
        'items' => [
            ['href' => url('/seeker/dashboard'), 'active' => ($parsedPath === '/seeker/dashboard' || $parsedPath === '/dashboard'), 'label' => 'Home', 'aria' => 'Home - Candidate Dashboard', 'icon' => 'fas fa-home'],
            ['href' => url('/jobs'), 'active' => str_starts_with($parsedPath, '/jobs'), 'label' => 'Jobs', 'aria' => 'Browse Jobs', 'icon' => 'fas fa-briefcase'],
            null,
            ['href' => url('/seeker/applications'), 'active' => str_starts_with($parsedPath, '/seeker/applications'), 'label' => 'Applied', 'aria' => 'Applied - My Applications', 'icon' => 'fas fa-file-alt'],
        ],
    ],
    default => [
        'menuAction' => 'toggleMobileNav',
        'items' => [
            ['href' => url('/'), 'active' => ($parsedPath === '/'), 'label' => 'Home', 'aria' => 'Home', 'icon' => 'fas fa-home'],
            ['href' => url('/jobs'), 'active' => str_starts_with($parsedPath, '/jobs'), 'label' => 'Jobs', 'aria' => 'Find Jobs', 'icon' => 'fas fa-briefcase'],
            null,
            ['href' => url('/companies'), 'active' => str_starts_with($parsedPath, '/companies'), 'label' => 'Companies', 'aria' => 'Browse Companies', 'icon' => 'fas fa-building'],
        ],
    ],
};
?>

<nav class="mobile-bottom-nav" id="mobileBottomNav" aria-label="Mobile Bottom Navigation">
    <?php foreach ($navRoleConfig['items'] as $navItem): ?>
        <?php if ($navItem === null): ?>
            <button type="button" class="mobile-bottom-nav-item mobile-bottom-nav-search-btn" data-csp-click="openSiteSearch" aria-label="Quick Search">
                <div class="mobile-bottom-nav-icon-circle"><i class="fas fa-search"></i></div>
                <span class="mobile-bottom-nav-label">Search</span>
            </button>
        <?php else: ?>
            <a href="<?= e($navItem['href']) ?>" class="mobile-bottom-nav-item <?= $navItem['active'] ? 'active' : '' ?>" aria-label="<?= e($navItem['aria']) ?>">
                <div class="mobile-bottom-nav-icon"><i class="<?= e($navItem['icon']) ?>"></i></div>
                <span class="mobile-bottom-nav-label"><?= e($navItem['label']) ?></span>
            </a>
        <?php endif; ?>
    <?php endforeach; ?>
    <button type="button" class="mobile-bottom-nav-item" data-csp-click="<?= e($navRoleConfig['menuAction']) ?>" id="mobileBottomNavMenuBtn" aria-label="Navigation Menu" aria-expanded="false">
        <div class="mobile-bottom-nav-icon"><i class="fas fa-bars"></i></div>
        <span class="mobile-bottom-nav-label">Menu</span>
    </button>
</nav>
