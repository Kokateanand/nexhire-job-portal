<div class="auth-card" style="border-top: 3px solid #dc3545;">
    <div class="auth-header">
        <div class="auth-icon-large auth-icon-danger"><i class="fas fa-shield-alt" aria-hidden="true"></i></div>
        <h1 class="auth-title">Secure Portal</h1>
        <p class="auth-subtitle">Restricted Administrative Gateway</p>
    </div>
    
    <div class="alert alert-warning nh-mb-20 nh-fs-13 nh-d-flex nh-ai-center nh-gap-8">
        <i class="alert-icon fas fa-user-shield"></i>
        <span>This portal is reserved for authorized administrators. All activities are monitored.</span>
    </div>
    
    <form class="auth-form" id="adminLoginForm" method="POST" action="<?= url('/' . getSetting('admin_login_path', 'admin-login')) ?>">
        <?= csrf_field() ?>
        
        <div class="form-group">
            <label class="form-label" for="admin-identifier">Admin Email or Mobile</label>
            <div class="input-icon">
                <i class="fas fa-envelope"></i>
                <input type="text" name="identifier" id="admin-identifier" class="form-control <?= Validator::hasError('identifier') ? 'is-invalid' : '' ?>" 
                       value="<?= Validator::old('identifier') ?>" required autofocus>
            </div>
            <?php if (Validator::hasError('identifier')): ?>
            <div class="form-error"><i class="fas fa-exclamation-circle"></i> <?= e(Validator::getError('identifier')) ?></div>
            <?php endif; ?>
        </div>
        
        <div class="form-group">
            <label class="form-label" for="password">Password</label>
            <div class="input-icon nh-pos-rel">
                <i class="fas fa-lock"></i>
                <input type="password" name="password" id="password" class="form-control" required>
                <button type="button" class="password-toggle" data-toggle-password="password" aria-label="Toggle password visibility">
                    <i class="fas fa-eye"></i>
                </button>
            </div>
        </div>
        
        <!-- Anti-Bot Security Verification -->
        <?= CaptchaService::renderWidget('admin_login') ?>

        <button type="submit" id="adminLoginSubmitBtn" class="btn btn-primary btn-block btn-lg" style="background: linear-gradient(135deg, #e43a15, #e65245); border: none; margin-top: 10px;">
            <i class="fas fa-lock-open"></i> Authenticate & Enter
        </button>
    </form>

    <div class="auth-footer">
        Looking for the general login? <a href="<?= url('/login') ?>">Go Back</a>
    </div>
</div>
