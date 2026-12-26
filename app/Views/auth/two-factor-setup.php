<div class="auth-card auth-verify-card">
    <div class="auth-header">
        <div class="auth-icon-large"><i class="fas fa-shield-alt" aria-hidden="true"></i></div>
        <h1 class="auth-title">Mandatory Admin 2FA Setup</h1>
        <p class="auth-subtitle">Two-Factor Authentication is required once per administrator account. Scan the QR code below with your Authenticator app and confirm with a 6-digit code.</p>
    </div>

    <?php
    $totpQrCfg = [
        'secret'             => $secret ?? '',
        'qrUri'              => $qrUri ?? '',
        'title'              => '1. Scan QR Code with Authenticator App',
        'keyHeading'         => 'MANUAL SETUP SECRET KEY',
        'accountEmail'       => $accountEmail ?? '',
        'issuerLabel'        => $issuerLabel ?? ((function_exists('siteBrandName') ? siteBrandName() : 'Portal') . ' Admin'),
        'showOtpAuthDetails' => true,
        'secretId'           => 'totpSetupSecretCode',
        'copyBtnId'          => 'copyTotpSecretBtn',
    ];
    require APP_PATH . '/Views/shared/totp_qr_box.php';
    ?>

    <form class="auth-form" method="POST" action="<?= url('/login/2fa/setup') ?>">
        <?= csrf_field() ?>

        <div class="form-group nh-ta-center">
            <label for="totp_code" class="form-label nh-d-block nh-fw-600 nh-mb-8">2. Enter 6-Digit Verification Code</label>
            <input type="text" name="totp_code" id="totp_code" class="form-control nh-maxw-260" maxlength="6" minlength="6"
 pattern="[0-9]{6}" inputmode="numeric" autocomplete="one-time-code" placeholder="000000" required
 style="font-size:22px; letter-spacing:5px; text-align:center; font-family:monospace; font-weight:700; height:54px; margin:0 auto" autofocus>
            <p style="font-size:12px; color:var(--text-muted); margin:8px 0 0;">Once verified, future logins only ask for your 6-digit code. You will also receive 8 one-time recovery codes.</p>
        </div>

        <button type="submit" class="btn btn-primary btn-block btn-lg" style="margin-top:18px;">
            <i class="fas fa-check-circle"></i> Verify Code &amp; Activate Admin 2FA
        </button>
    </form>

    <div class="auth-footer nh-mt-20">
        <a href="<?= url('/logout') ?>" class="auth-back"><i class="fas fa-arrow-left"></i> Cancel Setup &amp; Sign Out</a>
    </div>
</div>
