<div class="auth-card">
    <div class="auth-header">
        <div class="auth-icon-large"><i class="fas fa-lock" aria-hidden="true"></i></div>
        <h1 class="auth-title">Two-Factor Authentication</h1>
        <p class="auth-subtitle">Enter the 6-digit TOTP code from your mobile Authenticator application to authenticate your session.</p>
    </div>
    
    <form class="auth-form" method="POST" action="<?= url('/login/2fa') ?>">
        <?= csrf_field() ?>
        
        <div class="form-group nh-ta-center">
            <label for="totp_code" class="form-label nh-d-block nh-fw-600 nh-mb-8">Security Code or Backup Recovery Code</label>
            <input type="text" name="totp_code" id="totp_code" class="form-control nh-maxw-320" maxlength="14" 
 autocomplete="one-time-code" placeholder="123456 or XXXX-XXXX-XX" required 
 style="font-size:20px; letter-spacing:4px; text-align:center; font-family:monospace; font-weight:700; height:54px; margin:0 auto" autofocus>
            <p style="font-size:12px; color:var(--text-muted); margin:8px 0 0;">Enter the 6-digit code from your authenticator app, or a one-time emergency backup recovery code.</p>
        </div>
        
        <button type="submit" class="btn btn-primary btn-block btn-lg nh-mt-20">
            <i class="fas fa-shield-alt"></i> Verify & Authenticate
        </button>
    </form>
    
    <div class="auth-footer nh-mt-24">
        <a href="<?= url('/login') ?>" class="auth-back"><i class="fas fa-arrow-left"></i> Cancel & Return to Login</a>
    </div>
</div>
