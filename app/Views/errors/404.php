<?php
$title = $pageTitle ?? 'Page Not Found';
$message = $errorMessage ?? "The page you are looking for doesn't exist, has been removed, or has been temporarily relocated.";
$reqUrl = $requested_url ?? $_SERVER['REQUEST_URI'] ?? '';
$cleanUrl = parse_url($reqUrl, PHP_URL_PATH) ?? '';
$currentRole = Session::get('user_role') ?? 'guest';
$isLoggedIn = Session::isLoggedIn();
$userName = Session::get('user_name') ?? 'User';
?>

<section class="error-404-section">
    <div class="container error-404-container">
        
        <!-- Animated 404 Badge & Visual Graphic -->
        <div class="error-visual-wrap">
            <div class="error-visual-halo"></div>
            <div class="error-visual-icon">
                <i class="fas fa-compass" aria-hidden="true"></i>
            </div>
            <div class="error-badge-pill">404 ERROR</div>
        </div>

        <!-- Headline & Target Notice -->
        <h1 class="error-title">
            <?= e($title) ?>
        </h1>

        <p class="error-subtitle">
            <?= e($message) ?>
        </p>

        <?php if (!empty($cleanUrl) && $cleanUrl !== '/' && $cleanUrl !== '/404'): ?>
        <div class="error-target-box">
            <span class="error-target-label"><i class="fas fa-link"></i> Missing path:</span>
            <code class="error-target-path"><?= e($cleanUrl) ?></code>
        </div>
        <?php endif; ?>

        <!-- Instant Job Search Bar -->
        <div class="error-search-wrapper">
            <form action="<?= url('/jobs') ?>" method="GET" class="error-search-form" role="search">
                <div class="error-search-input-group">
                    <i class="fas fa-search error-search-icon" aria-hidden="true"></i>
                    <input type="text" name="q" class="error-search-input" placeholder="Search thousands of active jobs, skills, or companies..." aria-label="Search jobs" autocomplete="off">
                    <button type="submit" class="btn btn-primary error-search-btn">
                        <i class="fas fa-search"></i>
                        <span>Search</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Primary Action Buttons -->
        <div class="error-actions-row">
            <a href="<?= url('/') ?>" class="btn btn-primary btn-lg">
                <i class="fas fa-home"></i> Go to Homepage
            </a>
            <button type="button" data-history-back="1" data-fallback-url="<?= e(url('/')) ?>" class="btn btn-outline btn-lg">
                <i class="fas fa-arrow-left"></i> Go Back
            </button>
            <a href="<?= url('/jobs') ?>" class="btn btn-secondary btn-lg">
                <i class="fas fa-briefcase"></i> Browse All Jobs
            </a>
        </div>

        <!-- Role-Specific Shortcuts (when logged in) -->
        <?php if ($isLoggedIn): ?>
        <div class="error-role-hub">
            <div class="error-hub-heading">
                <i class="fas fa-user-circle"></i> Quick Navigation for <?= e($userName) ?> (<?= e(ucfirst(e($currentRole))) ?>)
            </div>
            <div class="error-chips-row">
                <?php if ($currentRole === 'jobseeker'): ?>
                    <a href="<?= url('/seeker/dashboard') ?>" class="error-chip"><i class="fas fa-th-large"></i> Dashboard</a>
                    <a href="<?= url('/seeker/applications') ?>" class="error-chip"><i class="fas fa-paper-plane"></i> My Applications</a>
                    <a href="<?= url('/seeker/saved-jobs') ?>" class="error-chip"><i class="fas fa-bookmark"></i> Saved Jobs</a>
                    <a href="<?= url('/seeker/resume-builder') ?>" class="error-chip"><i class="fas fa-file-alt"></i> Resume Builder</a>
                    <a href="<?= url('/seeker/ai-tools') ?>" class="error-chip"><i class="fas fa-robot"></i> AI Career Suite</a>
                <?php elseif ($currentRole === 'recruiter'): ?>
                    <a href="<?= url('/recruiter/dashboard') ?>" class="error-chip"><i class="fas fa-th-large"></i> Dashboard</a>
                    <a href="<?= url('/recruiter/jobs/create') ?>" class="error-chip"><i class="fas fa-plus-circle"></i> Post a Job</a>
                    <a href="<?= url('/recruiter/jobs') ?>" class="error-chip"><i class="fas fa-briefcase"></i> Manage Jobs</a>
                    <a href="<?= url('/recruiter/talent-search') ?>" class="error-chip"><i class="fas fa-search"></i> Talent Search</a>
                    <a href="<?= url('/recruiter/analytics') ?>" class="error-chip"><i class="fas fa-chart-pie"></i> Analytics</a>
                <?php elseif ($currentRole === 'admin'): ?>
                    <a href="<?= url('/admin/dashboard') ?>" class="error-chip"><i class="fas fa-user-shield"></i> Admin Dashboard</a>
                    <a href="<?= url('/admin/jobs') ?>" class="error-chip"><i class="fas fa-briefcase"></i> Job Moderation</a>
                    <a href="<?= url('/admin/users') ?>" class="error-chip"><i class="fas fa-users"></i> Users</a>
                    <a href="<?= url('/admin/seo') ?>" class="error-chip"><i class="fas fa-sitemap"></i> SEO & Sitemaps</a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Useful Hub Cards -->
        <div class="error-discovery-hub">
            <div class="error-discovery-title">Popular Destinations You Might Be Looking For</div>
            <div class="error-discovery-grid">
                <a href="<?= url('/jobs') ?>" class="error-card-link">
                    <div class="error-card-icon-wrap" style="color: #6366f1; background: rgba(99, 102, 241, 0.1);">
                        <i class="fas fa-search"></i>
                    </div>
                    <div class="error-card-text">
                        <strong>Find Jobs</strong>
                        <span>Filter by skill, role, salary & location</span>
                    </div>
                </a>

                <a href="<?= url('/companies') ?>" class="error-card-link">
                    <div class="error-card-icon-wrap" style="color: #06b6d4; background: rgba(6, 182, 212, 0.1);">
                        <i class="fas fa-building"></i>
                    </div>
                    <div class="error-card-text">
                        <strong>Browse Companies</strong>
                        <span>Explore top hiring employers</span>
                    </div>
                </a>

                <a href="<?= url('/govt-jobs') ?>" class="error-card-link">
                    <div class="error-card-icon-wrap" style="color: #f59e0b; background: rgba(245, 158, 11, 0.1);">
                        <i class="fas fa-landmark"></i>
                    </div>
                    <div class="error-card-text">
                        <strong>Govt / Sarkari Jobs</strong>
                        <span>Verified public sector notifications</span>
                    </div>
                </a>

                <a href="<?= url('/tools') ?>" class="error-card-link">
                    <div class="error-card-icon-wrap" style="color: #10b981; background: rgba(16, 185, 129, 0.1);">
                        <i class="fas fa-tools"></i>
                    </div>
                    <div class="error-card-text">
                        <strong>Free Career Tools</strong>
                        <span>Resume builder & ATS analyzer</span>
                    </div>
                </a>

                <a href="<?= url('/blogs') ?>" class="error-card-link">
                    <div class="error-card-icon-wrap" style="color: #ec4899; background: rgba(236, 72, 153, 0.1);">
                        <i class="fas fa-newspaper"></i>
                    </div>
                    <div class="error-card-text">
                        <strong>Career Advice & Blogs</strong>
                        <span>Guides, interview tips & trends</span>
                    </div>
                </a>

                <a href="<?= url('/contact') ?>" class="error-card-link">
                    <div class="error-card-icon-wrap" style="color: #8b5cf6; background: rgba(139, 92, 246, 0.1);">
                        <i class="fas fa-headset"></i>
                    </div>
                    <div class="error-card-text">
                        <strong>Help & Support</strong>
                        <span>Get in touch with our team</span>
                    </div>
                </a>
            </div>
        </div>

    </div>
</section>

<link rel="stylesheet" href="<?= asset('css/error-404.css') ?>">
