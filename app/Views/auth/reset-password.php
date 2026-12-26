<div class="auth-card">
    <div class="auth-header">
        <div class="auth-icon-large"><i class="fas fa-lock-open" aria-hidden="true"></i></div>
        <h1 class="auth-title"><?= __('auth.reset_title') ?></h1>
        <p class="auth-subtitle"><?= __('auth.reset_subtitle') ?></p>
    </div>
    <form class="auth-form" method="POST" action="<?= url('/reset-password') ?>" data-btn-loading="1">
        <?= csrf_field() ?>
        <?php if (!empty($token)): ?>
        <input type="hidden" name="token" value="<?= htmlspecialchars((string)$token, ENT_QUOTES, 'UTF-8') ?>">
        <?php endif; ?>
        <div class="form-group">
            <label class="form-label" for="password"><?= __('auth.new_password') ?></label>
            <div class="input-icon nh-pos-rel">
                <i class="fas fa-lock" aria-hidden="true"></i>
                <input type="password" name="password" id="password" class="form-control <?= Validator::hasError('password') ? 'is-invalid' : '' ?>" 
                       autocomplete="new-password" required autofocus <?= Validator::hasError('password') ? 'aria-invalid="true" aria-describedby="password_error"' : '' ?>>
                <button type="button" class="password-toggle" data-toggle-password="password" aria-label="Toggle password visibility"><i class="fas fa-eye" aria-hidden="true"></i></button>
            </div>
            <?php if (Validator::hasError('password')): ?>
            <div class="form-error" id="password_error" role="alert"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> <?= e(Validator::getError('password')) ?></div>
            <?php endif; ?>
            <div class="password-strength" id="passwordStrength" data-strength="0">
                <div class="password-strength-bar"></div><div class="password-strength-bar"></div>
                <div class="password-strength-bar"></div><div class="password-strength-bar"></div>
            </div>
        </div>
        <div class="form-group">
            <label class="form-label" for="confirm_password"><?= __('auth.confirm_password') ?></label>
            <div class="input-icon nh-pos-rel">
                <i class="fas fa-lock" aria-hidden="true"></i>
                <input type="password" name="confirm_password" id="confirm_password" class="form-control <?= Validator::hasError('confirm_password') ? 'is-invalid' : '' ?>" 
                       autocomplete="new-password" required <?= Validator::hasError('confirm_password') ? 'aria-invalid="true" aria-describedby="confirm_password_error"' : '' ?>>
                <button type="button" class="password-toggle" data-toggle-password="confirm_password" aria-label="Toggle password visibility"><i class="fas fa-eye" aria-hidden="true"></i></button>
            </div>
            <div class="password-match-badge" id="passwordMatchBadge"></div>
            <?php if (Validator::hasError('confirm_password')): ?>
            <div class="form-error" id="confirm_password_error" role="alert"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> <?= e(Validator::getError('confirm_password')) ?></div>
            <?php endif; ?>
        </div>
        <button type="submit" class="btn btn-primary btn-block btn-lg" aria-label="<?= e(__('auth.reset_btn')) ?>">
            <i class="fas fa-check" aria-hidden="true"></i> <?= e(__('auth.reset_btn')) ?>
        </button>
    </form>
    <div class="auth-footer">
        <a href="<?= url('/login') ?>" class="auth-back"><i class="fas fa-arrow-left" aria-hidden="true"></i> <?= e(__('auth.back_to_login')) ?></a>
    </div>
</div>
