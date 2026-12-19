<?php
$siteName = getSetting('site_name', APP_NAME);
$benefitVariant = 'login';
$benefitTitle   = 'With your ' . $siteName . ' account';
$benefitItems   = [
    'Track live status updates on every submitted application',
    'Get AI resume match scores and role alerts delivered to you',
    'Attend scheduled recruiter video interviews cleanly in-browser',
];
?>
<div class="auth-two-col">
    <?php include __DIR__ . '/_benefit_card.php'; ?>

    <div class="auth-main-card">
        <div class="auth-card-head">
            <h1 class="auth-title">Login to <?= e($siteName) ?></h1>
            <p class="auth-subtitle">Welcome back — enter your credentials to continue</p>
        </div>

        <form class="auth-form auth-form-col" id="userLoginForm" method="POST" action="<?= url('/login') ?>">
            <?= csrf_field() ?>

            <div class="form-group">
                <label class="form-label" for="login-identifier"><?= __('auth.email_or_mobile') ?> <span class="req-star">*</span></label>
                <div class="auth-input-wrap">
                    <input type="text" name="identifier" id="login-identifier"
                           class="auth-input <?= Validator::hasError('identifier') ? 'is-invalid' : '' ?>"
                           value="<?= Validator::old('identifier') ?>"
                           placeholder="Enter Email ID or 10-digit mobile number"
                           autocomplete="username" required autofocus>
                </div>
                <?php if (Validator::hasError('identifier')): ?>
                <div class="form-error"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> <?= e(Validator::getError('identifier')) ?></div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <div class="auth-label-row">
                    <label class="form-label" for="password"><?= __('auth.password') ?> <span class="req-star">*</span></label>
                    <a href="<?= url('/forgot-password') ?>" class="auth-inline-link"><?= __('auth.forgot_password') ?></a>
                </div>
                <div class="auth-input-wrap">
                    <input type="password" name="password" id="password"
                           class="auth-input auth-input-pwd <?= Validator::hasError('password') ? 'is-invalid' : '' ?>"
                           placeholder="Enter your password"
                           autocomplete="current-password" required>
                    <button type="button" class="password-toggle" data-toggle-password="password" aria-label="Toggle password visibility">
                        <i class="fas fa-eye" aria-hidden="true"></i>
                    </button>
                </div>
                <?php if (Validator::hasError('password')): ?>
                <div class="form-error"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> <?= e(Validator::getError('password')) ?></div>
                <?php endif; ?>
            </div>

            <label class="form-check auth-remember-row" for="remember-me">
                <input type="checkbox" name="remember" id="remember-me">
                <span>Keep me signed in on this device</span>
            </label>

            <!-- Anti-Bot Security Verification & Bot Traps -->
            <?= CaptchaService::renderWidget('login') ?>

            <div class="auth-submit-row">
                <button type="submit" class="btn-auth-pill" aria-label="<?= e(__('auth.login_btn')) ?>">
                    <?= __('auth.login_btn') ?>
                </button>
            </div>
        </form>

        <div class="auth-card-switch">
            <span>New to <?= e($siteName) ?>?</span>
            <a href="<?= url('/register') ?>">Register as Candidate</a>
            <span class="auth-dot-sep" aria-hidden="true">&bull;</span>
            <a href="<?= url('/register/recruiter') ?>">Register as Employer</a>
        </div>
    </div>
</div>
