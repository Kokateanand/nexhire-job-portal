<div class="auth-card">
    <div class="auth-header">
        <div class="auth-icon-large"><i class="fas fa-shield-alt"></i></div>
        <h1 class="auth-title"><?= __('auth.otp_title') ?></h1>
        <p class="auth-subtitle"><?= __('auth.otp_subtitle') ?> <strong><?= e($email ?? '') ?></strong></p>
    </div>
    
    <?php if ((function_exists('isDebug') ? isDebug() : (defined('APP_DEBUG') && APP_DEBUG === true && (!defined('APP_ENV') || !in_array(strtolower(APP_ENV), ['production', 'prod', 'live'], true)))) && Session::get('dev_otp')): ?>
    <div id="dev-otp-banner" data-otp="<?= htmlspecialchars((string)Session::get('dev_otp')) ?>" style="margin-bottom: 20px; padding: 12px 16px; background: #ecfdf5; border: 1px dashed #10b981; border-radius: 10px; font-size: 13px; color: #065f46; text-align: center;">
        <strong><i class="fas fa-bug"></i> Local Dev Helper (APP_DEBUG=true):</strong><br>
        Verification Code: <code style="background: #fff; padding: 2px 8px; border-radius: 4px; font-weight: 700; font-size: 15px; letter-spacing: 2px;"><?= htmlspecialchars((string)Session::get('dev_otp')) ?></code>
    </div>
    <?php endif; ?>
    
    <form class="auth-form" method="POST" action="<?= url('/verify-otp') ?>">
        <?= csrf_field() ?>
        
        <div class="otp-inputs">
            <?php for ($i = 1; $i <= OTP_LENGTH; $i++): ?>
            <input type="text" name="otp_<?= (int)$i ?>" class="otp-input" maxlength="1" inputmode="numeric" pattern="[0-9]" 
                   autocomplete="one-time-code" data-index="<?= (int)$i ?>" aria-label="OTP Digit <?= (int)$i ?> of <?= OTP_LENGTH ?>" required>
            <?php endfor; ?>
        </div>

        <?= CaptchaService::renderWidget('otp_verify') ?>
        
        <button type="submit" class="btn btn-primary btn-block btn-lg" aria-label="<?= e(__('auth.verify_btn')) ?>">
            <i class="fas fa-check-circle" aria-hidden="true"></i> <?= __('auth.verify_btn') ?>
        </button>
    </form>
    
    <div class="otp-timer" id="otpTimer">
        <?= __('auth.resend_in') ?> <span class="timer-value" id="timerValue">60</span>s
    </div>
    
    <div class="otp-resend-wrap">
        <form action="<?= url('/resend-otp') ?>" method="POST" id="resendForm" class="nh-d-inline">
            <?= csrf_field() ?>
            <?= CaptchaService::renderWidget('otp_resend') ?>
            <button type="submit" id="resendBtn" class="resend-link" style="display:none; background:none; border:none; color:var(--primary); cursor:pointer; font-size:14px; text-decoration:underline" aria-label="<?= e(__('auth.resend_otp')) ?>">
                <?= __('auth.resend_otp') ?>
            </button>
        </form>
    </div>
    
    <div class="auth-footer">
        <a href="<?= url('/login') ?>" class="auth-back"><i class="fas fa-arrow-left" aria-hidden="true"></i> Back to Login</a>
    </div>
</div>
