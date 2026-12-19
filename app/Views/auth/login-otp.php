<div class="auth-card">
    <div class="auth-header">
        <div class="auth-icon-large"><i class="fas fa-user-shield" aria-hidden="true"></i></div>
        <h1 style="font-size:22px; font-weight:700; color:#0f172a; margin-bottom:8px;">Identity Verification</h1>
        <p class="nh-fs-14 nh-c-slate nh-lh-15 nh-m-0">
            A one-time 6-digit verification code was sent to:
        </p>
        <div style="margin-top:10px; display:inline-flex; flex-direction:column; gap:4px; font-size:13px; font-weight:600; color:#1e293b; background:#f8fafc; padding:8px 14px; border-radius:8px; border:1px solid #e2e8f0;">
            <span><i class="fas fa-envelope nh-c-indigo-d nh-mr-6"></i><?= htmlspecialchars($maskedEmail) ?></span>
            <?php if (!empty($maskedMobile)): ?>
                <span><i class="fas fa-phone-alt nh-c-green nh-mr-6"></i><?= htmlspecialchars($maskedMobile) ?></span>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($devOtp)): ?>
        <div style="margin-bottom:18px; padding:10px 14px; background:#eff6ff; border:1px dashed #3b82f6; border-radius:8px; font-size:12px; color:#1e40af; text-align:center;">
            <strong>Dev Simulation Code:</strong> <span style="font-family:monospace; font-weight:700; font-size:16px; letter-spacing:2px; color:#1d4ed8;"><?= htmlspecialchars($devOtp) ?></span>
        </div>
    <?php endif; ?>
    
    <form class="auth-form" method="POST" action="<?= url('/login/otp') ?>">
        <?= csrf_field() ?>
        
        <div class="form-group nh-ta-center nh-mb-20">
            <label for="otp" class="form-label" style="display:block; font-size:13px; font-weight:600; color:#334155; margin-bottom:8px;">Enter 6-Digit Code</label>
            <input type="text" name="otp" id="otp" class="form-control nh-maxw-240" maxlength="6" inputmode="numeric" pattern="[0-9]{6}" 
 autocomplete="one-time-code" placeholder="••••••" required 
 style="font-size:26px; letter-spacing:10px; text-align:center; font-family:monospace; font-weight:700; height:56px; margin:0 auto; border:2px solid #cbd5e1; border-radius:12px; transition:border-color 0.2s" autofocus>
        </div>

        <?= CaptchaService::renderWidget('login_otp') ?>
        
        <button type="submit" class="btn btn-primary btn-block btn-lg" style="width:100%; height:48px; font-size:15px; font-weight:600; border-radius:10px; background:#4f46e5; border:none; color:#fff; display:flex; align-items:center; justify-content:center; gap:8px; cursor:pointer;">
            <i class="fas fa-check-circle"></i> Verify & Sign In
        </button>
    </form>

    <div style="display:flex; justify-content:space-between; align-items:center; margin-top:20px; padding-top:16px; border-top:1px solid #f1f5f9; font-size:13px;">
        <form method="POST" action="<?= url('/login/otp/resend') ?>" class="nh-d-inline" id="resendOtpForm">
            <?= csrf_field() ?>
            <?= CaptchaService::renderWidget('login_otp_resend') ?>
            <button type="submit" id="resendOtpBtn" class="nh-bg-none nh-b-none nh-c-indigo-d nh-fw-600 nh-cur-pointer nh-p-0 nh-td-under">
                <i class="fas fa-redo-alt nh-fs-11"></i> Resend Code
            </button>
            <span id="countdownText" style="color:#94a3b8; display:none; font-size:12px; margin-left:6px;"></span>
        </form>

        <?php $adminLoginSlug = '/' . ltrim(getSetting('admin_login_path', 'admin-login'), '/'); ?>
        <a href="<?= !empty($isAdmin) ? url($adminLoginSlug) : url('/login') ?>" class="nh-c-slate nh-td-none">
            <i class="fas fa-arrow-left"></i> Back to Login
        </a>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
document.addEventListener('DOMContentLoaded', function() {
    const input = document.getElementById('otp');
    if (input) {
        input.focus();
        input.addEventListener('input', function() {
            this.value = this.value.replace(/\D/g, '').substring(0, 6);
        });
    }

    // Optional 60s cooldown display for Resend button
    const resendBtn = document.getElementById('resendOtpBtn');
    const cdText = document.getElementById('countdownText');
    let timeLeft = 60;
    resendBtn.style.opacity = '0.5';
    resendBtn.style.pointerEvents = 'none';
    cdText.style.display = 'inline';
    cdText.textContent = `(wait ${timeLeft}s)`;

    const timer = setInterval(() => {
        timeLeft--;
        if (timeLeft <= 0) {
            clearInterval(timer);
            resendBtn.style.opacity = '1';
            resendBtn.style.pointerEvents = 'auto';
            cdText.style.display = 'none';
        } else {
            cdText.textContent = `(wait ${timeLeft}s)`;
        }
    }, 1000);
});
</script>
