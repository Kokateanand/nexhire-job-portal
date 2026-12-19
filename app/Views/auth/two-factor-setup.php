<div class="auth-card">
    <div class="auth-header">
        <div class="auth-icon-large"><i class="fas fa-shield-alt" aria-hidden="true"></i></div>
        <h1 class="auth-title">Mandatory Admin 2FA Setup</h1>
        <p class="auth-subtitle">Two-Factor Authentication is required for every administrator account. Scan or enter the key below in your Authenticator app and confirm with a 6-digit code.</p>
    </div>

    <div class="auth-notice-box nh-bg-sec nh-b-border nh-br-12 nh-p-16 nh-mb-20">
        <div style="font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:0.6px; color:var(--text-muted); margin-bottom:8px;">
            1. Add Account to Authenticator App (<?= e($accountEmail ?? '') ?>)
        </div>
        <div class="nh-d-flex nh-ai-center nh-jc-between nh-gap-10 nh-flex-wrap nh-mb-10">
            <code id="totpSetupSecretCode" style="font-family:monospace; font-size:16px; font-weight:800; color:var(--primary); background:rgba(108,99,255,0.08); padding:8px 12px; border-radius:8px; letter-spacing:2px; word-break:break-all;"><?= e($secret ?? '') ?></code>
            <button type="button" id="copyTotpSecretBtn" class="btn btn-outline btn-sm nh-ws-nowrap">
                <i class="fas fa-copy"></i> Copy Key
            </button>
        </div>
        <div class="nh-fs-115 nh-c-muted nh-lh-15">
            Account Label: <strong><?= e($issuerLabel ?? ((function_exists('siteBrandName') ? siteBrandName() : 'Portal') . ' Admin')) ?></strong> &bull; Type: Time-based (TOTP) &bull; Digits: 6 &bull; Interval: 30s
        </div>
        <details class="nh-mt-10 nh-fs-12 nh-c-sec">
            <summary class="nh-cur-pointer nh-fw-600">Show otpauth:// provisioning URI</summary>
            <code style="display:block; margin-top:6px; padding:8px; background:var(--bg-card); border:1px solid var(--border-color); border-radius:6px; word-break:break-all; font-size:11px;"><?= e($qrUri ?? '') ?></code>
        </details>
    </div>

    <form class="auth-form" method="POST" action="<?= url('/login/2fa/setup') ?>">
        <?= csrf_field() ?>

        <div class="form-group nh-ta-center">
            <label for="totp_code" class="form-label nh-d-block nh-fw-600 nh-mb-8">2. Enter 6-Digit Verification Code</label>
            <input type="text" name="totp_code" id="totp_code" class="form-control nh-maxw-260" maxlength="6" minlength="6"
 pattern="[0-9]{6}" inputmode="numeric" autocomplete="one-time-code" placeholder="000000" required
 style="font-size:22px; letter-spacing:5px; text-align:center; font-family:monospace; font-weight:700; height:54px; margin:0 auto" autofocus>
            <p style="font-size:12px; color:var(--text-muted); margin:8px 0 0;">Once verified, you will receive 8 SHA-256 protected one-time recovery codes.</p>
        </div>

        <button type="submit" class="btn btn-primary btn-block btn-lg" style="margin-top:18px;">
            <i class="fas fa-check-circle"></i> Verify Code &amp; Activate Admin 2FA
        </button>
    </form>

    <div class="auth-footer nh-mt-20">
        <a href="<?= url('/logout') ?>" class="auth-back"><i class="fas fa-arrow-left"></i> Cancel Setup &amp; Sign Out</a>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
document.addEventListener('DOMContentLoaded', function() {
    const copyBtn = document.getElementById('copyTotpSecretBtn');
    const codeEl = document.getElementById('totpSetupSecretCode');
    if (copyBtn && codeEl && navigator.clipboard) {
        copyBtn.addEventListener('click', function() {
            navigator.clipboard.writeText(codeEl.textContent.trim()).then(function() {
                copyBtn.innerHTML = '<i class="fas fa-check"></i> Copied';
                setTimeout(function() {
                    copyBtn.innerHTML = '<i class="fas fa-copy"></i> Copy Key';
                }, 2000);
            }).catch(function() {});
        });
    }
});
</script>
