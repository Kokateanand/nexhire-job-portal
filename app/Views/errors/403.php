<?php
$currentRole = $current_role ?? Session::get('user_role') ?? 'guest';
$userName = $user_name ?? Session::get('user_name') ?? 'User';
$reqUrl = $requested_url ?? $_SERVER['REQUEST_URI'] ?? '';
$cleanUrl = parse_url($reqUrl, PHP_URL_PATH) ?? '';
$rolesNeeded = $required_roles ?? [];

$isJobSeekerToRecruiter = ($currentRole === 'jobseeker' && (str_contains($cleanUrl, '/recruiter') || in_array('recruiter', $rolesNeeded)));
$isRecruiterToSeeker = ($currentRole === 'recruiter' && (str_contains($cleanUrl, '/seeker') || in_array('jobseeker', $rolesNeeded)));
$isAdminArea = str_contains($cleanUrl, '/admin');
$isCsrf = str_contains(strtolower($errorMessage ?? ''), 'csrf') || str_contains(strtolower($errorMessage ?? ''), 'token');
$refCode = 'SEC-' . strtoupper(substr(md5(($cleanUrl ?: 'access') . date('YmdH')), 0, 8));
?>

<section class="hero" style="min-height:75vh; display:flex; align-items:center; padding:40px 0;">
    <div class="container text-center nh-maxw-760" style="margin:0 auto">
        
        <!-- Icon badge -->
        <div class="nh-pos-rel nh-d-iblock nh-mb-24">
            <div class="nh-square-100 nh-br-50 nh-d-flex nh-ai-center nh-jc-center nh-mx-auto" style="background:rgba(239, 68, 68, 0.1); border:2px solid rgba(239, 68, 68, 0.25);">
                <i class="fas <?= $isCsrf ? 'fa-shield-virus' : 'fa-user-lock' ?>" style="font-size:3rem; color:#b91c1c;"></i>
            </div>
            <span style="position:absolute; bottom:-4px; right:-4px; background:#b91c1c; color:#fff; font-size:11px; font-weight:800; padding:4px 8px; border-radius:12px; letter-spacing:0.5px; text-transform:uppercase;">
                403
            </span>
        </div>

        <!-- Role Context Badge -->
        <?php if ($isJobSeekerToRecruiter): ?>
            <div class="nh-mb-16">
                <span class="badge" style="background:rgba(245, 158, 11, 0.15); color:#92400e; border:1px solid rgba(146, 64, 14, 0.3); padding:6px 14px; font-weight:600; font-size:13px; border-radius:20px;">
                    <i class="fas fa-exclamation-triangle"></i> Role Mismatch: Recruiter Portal Area
                </span>
            </div>
            <h1 class="hero-title" style="font-size:2.4rem; margin-bottom:12px;">
                Recruiter Access <span class="highlight nh-c-red">Required</span>
            </h1>
            <p class="hero-subtitle nh-maxw-620" style="font-size:16px; line-height:1.6; margin:0 auto 28px; color:var(--text-secondary)">
                You are currently signed in as <strong><?= e($userName) ?></strong> with a <strong>Job Seeker (Candidate)</strong> account. The destination page (<code><?= e($cleanUrl) ?></code>) is reserved exclusively for <strong>Employers & Recruiters</strong>.
            </p>

            <div class="flex justify-center gap-2 nh-flex-wrap nh-mb-32">
                <a href="<?= url('/seeker/dashboard') ?>" class="btn btn-primary btn-lg" style="box-shadow:0 4px 14px rgba(99, 102, 241, 0.3);">
                    <i class="fas fa-user-circle"></i> Candidate Dashboard
                </a>
                <a href="<?= url('/logout') ?>" class="btn btn-outline btn-lg">
                    <i class="fas fa-exchange-alt"></i> Switch / Log in as Recruiter
                </a>
                <a href="<?= url('/register/recruiter') ?>" class="btn btn-secondary btn-lg">
                    <i class="fas fa-building"></i> Register as Employer
                </a>
            </div>

        <?php elseif ($isRecruiterToSeeker): ?>
            <div class="nh-mb-16">
                <span class="badge" style="background:rgba(245, 158, 11, 0.15); color:#92400e; border:1px solid rgba(146, 64, 14, 0.3); padding:6px 14px; font-weight:600; font-size:13px; border-radius:20px;">
                    <i class="fas fa-exclamation-triangle"></i> Role Mismatch: Candidate Area
                </span>
            </div>
            <h1 class="hero-title" style="font-size:2.4rem; margin-bottom:12px;">
                Candidate Access <span class="highlight nh-c-red">Required</span>
            </h1>
            <p class="hero-subtitle nh-maxw-620" style="font-size:16px; line-height:1.6; margin:0 auto 28px; color:var(--text-secondary)">
                You are currently signed in with a <strong>Recruiter / Employer</strong> account. This page is tailored specifically for <strong>Job Seekers</strong>.
            </p>

            <div class="flex justify-center gap-2 nh-flex-wrap nh-mb-32">
                <a href="<?= url('/recruiter/dashboard') ?>" class="btn btn-primary btn-lg">
                    <i class="fas fa-briefcase"></i> Recruiter Dashboard
                </a>
                <a href="<?= url('/logout') ?>" class="btn btn-outline btn-lg">
                    <i class="fas fa-exchange-alt"></i> Switch Account
                </a>
            </div>

        <?php elseif ($isAdminArea): ?>
            <div class="nh-mb-16">
                <span class="badge" style="background:rgba(239, 68, 68, 0.15); color:#b91c1c; border:1px solid rgba(185, 28, 28, 0.3); padding:6px 14px; font-weight:600; font-size:13px; border-radius:20px;">
                    <i class="fas fa-shield-alt"></i> Restricted Management Console
                </span>
            </div>
            <h1 class="hero-title" style="font-size:2.4rem; margin-bottom:12px;">
                Administrator Access <span class="highlight nh-c-red">Required</span>
            </h1>
            <p class="hero-subtitle nh-maxw-620" style="font-size:16px; line-height:1.6; margin:0 auto 28px; color:var(--text-secondary)">
                This administrative console requires verified platform administrator credentials.
            </p>

            <div class="flex justify-center gap-2 nh-flex-wrap nh-mb-32">
                <a href="<?= url('/') ?>" class="btn btn-primary btn-lg">
                    <i class="fas fa-home"></i> Go Home
                </a>
                <a href="<?= url('/' . getSetting('admin_login_path', 'admin-login')) ?>" class="btn btn-outline btn-lg">
                    <i class="fas fa-lock"></i> Admin Sign In
                </a>
            </div>

        <?php elseif ($isCsrf): ?>
            <div class="nh-mb-16">
                <span class="badge" style="background:rgba(239, 68, 68, 0.15); color:#b91c1c; border:1px solid rgba(185, 28, 28, 0.3); padding:6px 14px; font-weight:600; font-size:13px; border-radius:20px;">
                    <i class="fas fa-clock"></i> Session Security Token Expired
                </span>
            </div>
            <h1 class="hero-title" style="font-size:2.4rem; margin-bottom:12px;">
                Security Token <span class="highlight nh-c-red">Expired</span>
            </h1>
            <p class="hero-subtitle nh-maxw-620" style="font-size:16px; line-height:1.6; margin:0 auto 28px; color:var(--text-secondary)">
                <?= e($errorMessage ?? '') ?>
            </p>

            <div class="flex justify-center gap-2 nh-flex-wrap nh-mb-32">
                <button type="button" data-reload="1" class="btn btn-primary btn-lg">
                    <i class="fas fa-sync-alt"></i> Refresh & Retry
                </button>
                <a href="<?= url('/') ?>" class="btn btn-outline btn-lg">
                    <i class="fas fa-home"></i> Go Home
                </a>
            </div>

        <?php else: ?>
            <h1 class="hero-title" style="font-size:2.4rem; margin-bottom:12px;">
                Access <span class="highlight nh-c-red">Denied</span>
            </h1>
            <p class="hero-subtitle nh-maxw-620" style="font-size:16px; line-height:1.6; margin:0 auto 28px; color:var(--text-secondary)">
                <?= e(($errorMessage ?? '') ?: "You don't have permission to access this page. If you believe this is an error, please contact the administrator.") ?>
            </p>

            <div class="flex justify-center gap-2 nh-flex-wrap nh-mb-32">
                <a href="<?= url('/') ?>" class="btn btn-primary btn-lg">
                    <i class="fas fa-home"></i> Go Home
                </a>
                <a href="<?= url('/contact') ?>" class="btn btn-outline btn-lg">
                    <i class="fas fa-envelope"></i> Contact Support
                </a>
            </div>
        <?php endif; ?>

        <!-- Security & Diagnostic Audit Card -->
        <div class="nh-maxw-640" style="background:var(--bg-secondary, #f8fafc); border:1px solid var(--border-color, #e2e8f0); border-radius:12px; padding:16px 20px; text-align:left; margin:0 auto; font-size:13px; color:var(--text-muted, #64748b)">
            <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid var(--border-color, #e2e8f0); padding-bottom:8px; margin-bottom:8px;">
                <span style="font-weight:700; color:var(--text-primary, #1e293b); font-size:12px; text-transform:uppercase; letter-spacing:0.5px;">
                    <i class="fas fa-clipboard-check" style="color:#10b981; margin-right:5px;"></i> Security Audit Reference
                </span>
                <span style="font-family:monospace; background:rgba(0,0,0,0.05); padding:2px 6px; border-radius:4px; font-size:12px;">
                    <?= e($refCode) ?>
                </span>
            </div>
            <div class="nh-grid-fit-180 nh-gap-8 nh-mb-8">
                <div><strong>Current Account:</strong> <?= e($userName) ?> (<code><?= e($currentRole) ?></code>)</div>
                <div><strong>Target Path:</strong> <code><?= e($cleanUrl) ?></code></div>
                <div><strong>Response Code:</strong> <code>HTTP 403 Forbidden</code></div>
                <div><strong>Timestamp:</strong> <?= e(function_exists('formatDateTime') ? formatDateTime(time()) : date('d M Y, H:i:s')) ?></div>
            </div>
            <p class="nh-m-0 nh-fs-12 nh-lh-15 nh-c-muted">
                <i class="fas fa-info-circle"></i> This incident has been recorded in the platform security audit log. If you are an administrator or need your account role updated to <strong>Recruiter</strong> or <strong>Job Seeker</strong>, this can be updated directly inside the <strong>Admin Panel &rarr; User Management</strong> without losing any account history.
            </p>
        </div>

    </div>
</section>
