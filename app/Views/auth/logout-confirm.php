<div class="auth-card">
    <div class="auth-header">
        <div class="auth-icon-large auth-icon-danger"><i class="fas fa-sign-out-alt" aria-hidden="true"></i></div>
        <h1 class="auth-title">Sign Out</h1>
        <p class="auth-subtitle">Are you sure you want to log out of your <?= e(getSetting('site_name', APP_NAME)) ?> account?</p>
    </div>
    
    <form class="auth-form" method="POST" action="<?= url('/logout') ?>">
        <?= csrf_field() ?>
        
        <button type="submit" class="btn btn-danger btn-block btn-lg" style="margin-top:10px; background:var(--danger); border-color:var(--danger); color:#fff;">
            <i class="fas fa-sign-out-alt"></i> Confirm & Sign Out
        </button>
    </form>
    
    <div class="auth-footer nh-mt-20">
        <a href="<?= url('/dashboard') ?>" class="auth-back"><i class="fas fa-arrow-left"></i> Cancel and Stay Logged In</a>
    </div>
</div>
