<div class="auth-card">
    <div class="auth-header">
        <div class="auth-icon-large"><i class="fas fa-key" aria-hidden="true"></i></div>
        <h1 class="auth-title"><?= __('auth.forgot_title') ?></h1>
        <p class="auth-subtitle"><?= __('auth.forgot_subtitle') ?></p>
    </div>
    
    <form class="auth-form" method="POST" action="<?= url('/forgot-password') ?>" data-btn-loading="1">
        <?= csrf_field() ?>
        
        <div class="form-group">
            <label class="form-label" for="forgot_email"><?= __('auth.email') ?></label>
            <div class="input-icon">
                <i class="fas fa-envelope" aria-hidden="true"></i>
                <input type="email" name="email" id="forgot_email" class="form-control <?= Validator::hasError('email') ? 'is-invalid' : '' ?>" 
                       value="<?= Validator::old('email') ?>" autocomplete="email" inputmode="email" spellcheck="false" required autofocus <?= Validator::hasError('email') ? 'aria-invalid="true" aria-describedby="forgot_email_error"' : '' ?>>
            </div>
            <?php if (Validator::hasError('email')): ?>
            <div class="form-error" id="forgot_email_error" role="alert"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> <?= e(Validator::getError('email')) ?></div>
            <?php endif; ?>
        </div>
        
        <!-- Bot Protection & CAPTCHA -->
        <?= CaptchaService::renderWidget('forgot_password') ?>

        <button type="submit" class="btn btn-primary btn-block btn-lg" aria-label="<?= e(__('auth.send_otp_btn')) ?>">
            <i class="fas fa-paper-plane" aria-hidden="true"></i> <?= e(__('auth.send_otp_btn')) ?>
        </button>
    </form>
    
    <div class="auth-footer">
        <a href="<?= url('/login') ?>" class="auth-back"><i class="fas fa-arrow-left" aria-hidden="true"></i> <?= e(__('auth.back_to_login')) ?></a>
    </div>
</div>
