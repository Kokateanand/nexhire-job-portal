<?php
/**
 * Shared Two-Factor Authentication (TOTP) Scannable QR Code + Manual Setup Key Box.
 * Generates the QR code strictly locally via pure PHP (TwoFactorService / QrCode) with zero external API leaks.
 *
 * Optional config via $totpQrCfg:
 * - secret: string
 * - qrUri: string
 * - title: string
 * - keyHeading: string
 * - accountEmail: string
 * - issuerLabel: string
 * - note: string
 * - showOtpAuthDetails: bool
 * - secretId: string
 * - copyBtnId: string
 */
$qrCfg         = $totpQrCfg ?? [];
$plainSecret   = trim((string)($qrCfg['secret'] ?? ($secret ?? '')));
$otpAuthUri    = trim((string)($qrCfg['qrUri'] ?? ($qrUri ?? '')));
$acctEmail     = trim((string)($qrCfg['accountEmail'] ?? ($accountEmail ?? ($user['email'] ?? ''))));
$issuerText    = trim((string)($qrCfg['issuerLabel'] ?? ($issuerLabel ?? '')));
if ($otpAuthUri === '' && $plainSecret !== '' && class_exists('TwoFactorService')) {
    $fallbackIssuer = $issuerText !== '' ? $issuerText : (function_exists('getSetting') ? (string)getSetting('site_name', APP_NAME) : APP_NAME);
    $otpAuthUri = TwoFactorService::getOtpAuthUri($fallbackIssuer, $acctEmail !== '' ? $acctEmail : 'account', $plainSecret);
}

$qrDataUri = '';
if ($otpAuthUri !== '' && class_exists('TwoFactorService')) {
    try {
        $qrDataUri = TwoFactorService::getQrCodeDataUri($otpAuthUri, 176);
    } catch (\Throwable $e) {
        error_log('[totp_qr_box] QR render error: ' . $e->getMessage());
        $qrDataUri = '';
    }
}

$boxTitle      = (string)($qrCfg['title'] ?? '1. Scan QR Code with Authenticator App');
$keyHeading    = (string)($qrCfg['keyHeading'] ?? 'MANUAL SETUP SECRET KEY');
$noteText      = (string)($qrCfg['note'] ?? 'Type: Time-based (TOTP) · Algorithm: SHA-1 · Digits: 6 · Interval: 30s');
$showUriDetail = !empty($qrCfg['showOtpAuthDetails']);
$secretElemId  = (string)($qrCfg['secretId'] ?? 'totpSetupSecretCode');
$copyElemId    = (string)($qrCfg['copyBtnId'] ?? 'copyTotpSecretBtn');
?>
<div class="auth-notice-box nh-bg-sec nh-b-border nh-br-12 nh-p-16 nh-mb-16">
    <div style="font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:0.6px; color:var(--text-muted); margin-bottom:12px;">
        <?= e($boxTitle) ?><?= $acctEmail !== '' ? ' (' . e($acctEmail) . ')' : '' ?>
    </div>
    <div class="nh-d-flex nh-ai-center nh-gap-16 nh-flex-wrap">
        <?php if ($qrDataUri !== ''): ?>
        <div style="flex:0 0 auto; background:#ffffff; padding:10px; border:1px solid #cbd5e1; border-radius:12px; box-shadow:0 2px 6px rgba(15,23,42,0.06); margin:0 auto;">
            <img src="<?= e($qrDataUri) ?>" alt="Scan this 2FA QR code with Google Authenticator, Microsoft Authenticator, or Authy" width="176" height="176" style="display:block; width:176px; height:176px; max-width:100%;">
        </div>
        <?php endif; ?>
        <div style="flex:1 1 210px; min-width:0;">
            <p class="nh-fs-125 nh-c-sec nh-mt-0 nh-mb-10 nh-lh-15">
                Open <strong>Google Authenticator</strong>, <strong>Microsoft Authenticator</strong>, or <strong>Authy</strong>, tap <strong>+</strong> &rarr; <strong>Scan a QR code</strong>, or enter the setup key manually:
            </p>
            <div class="nh-fw-700 nh-fs-11 nh-c-muted nh-mb-4" style="letter-spacing:0.5px;"><?= e($keyHeading) ?></div>
            <div class="nh-d-flex nh-ai-center nh-gap-8 nh-flex-wrap nh-mb-10">
                <code<?= $secretElemId !== '' ? ' id="' . e($secretElemId) . '"' : '' ?> style="font-family:monospace; font-size:15px; font-weight:800; color:var(--primary); background:rgba(108,99,255,0.08); padding:7px 10px; border-radius:8px; letter-spacing:1.8px; word-break:break-all;"><?= e($plainSecret) ?></code>
                <button type="button"<?= $copyElemId !== '' ? ' id="' . e($copyElemId) . '"' : '' ?> class="btn btn-outline btn-sm nh-ws-nowrap" data-copy-text="<?= e($plainSecret) ?>" data-copied-label="Copied" style="height:34px; padding:0 12px; font-size:12px;">
                    <i class="fas fa-copy" aria-hidden="true"></i> Copy Key
                </button>
            </div>
            <?php if ($issuerText !== ''): ?>
            <div class="nh-fs-115 nh-c-muted nh-mb-4">Account Label: <strong><?= e($issuerText) ?></strong></div>
            <?php endif; ?>
            <div class="nh-fs-115 nh-c-muted nh-lh-15"><?= e($noteText) ?></div>
        </div>
    </div>
    <?php if ($showUriDetail && $otpAuthUri !== ''): ?>
    <details class="nh-mt-12 nh-fs-12 nh-c-sec">
        <summary class="nh-cur-pointer nh-fw-600">Show otpauth:// provisioning URI</summary>
        <code style="display:block; margin-top:6px; padding:8px; background:var(--bg-card); border:1px solid var(--border-color); border-radius:6px; word-break:break-all; font-size:11px;"><?= e($otpAuthUri) ?></code>
    </details>
    <?php endif; ?>
</div>
