<?php
/**
 * Shared Two-Factor Authentication (2FA) & OTP-Verified Password Change Cards.
 * Reused across Job Seeker and Recruiter Settings views.
 *
 * Expected variable: $secCfg = [
 *   'routePrefix'     => '/seeker/settings' | '/recruiter/settings',
 *   'tfaSubtitle'     => string,
 *   'tfaEnabledCopy'  => string,
 *   'disableConfirm'  => string,
 *   'pwdFormId'       => string,
 *   'totpInputId'     => string,
 *   'otpBtnId'        => string,
 *   'otpTimerId'      => string,
 *   'otpMsgId'        => string,
 *   'otpInputId'      => string,
 *   'otpActionName'   => string,
 * ]
 */
$secPrefix     = $secCfg['routePrefix'] ?? '/seeker/settings';
$pwdFormId     = $secCfg['pwdFormId'] ?? 'accountPasswordForm';
$totpInputId   = $secCfg['totpInputId'] ?? 'totp_code_input';
$otpBtnId      = $secCfg['otpBtnId'] ?? 'btnSendOtp';
$otpTimerId    = $secCfg['otpTimerId'] ?? 'otpTimer';
$otpMsgId      = $secCfg['otpMsgId'] ?? 'otpMsg';
$otpInputId    = $secCfg['otpInputId'] ?? 'account_otp_code';
$otpActionName = $secCfg['otpActionName'] ?? 'sendAccountOtp';
$disablePwdId  = $secCfg['disablePwdId'] ?? '';
?>
        <!-- Two-Factor Authentication (2FA/TOTP) Security Card -->
        <div class="dashboard-card mb-3" style="border: 1px solid rgba(108,99,255,0.25);">
            <div class="dashboard-card-header nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-10">
                <div class="nh-d-flex nh-ai-center nh-gap-10">
                    <div style="width:36px; height:36px; border-radius:10px; background:rgba(108,99,255,0.12); color:var(--primary); display:flex; align-items:center; justify-content:center; font-size:16px;">
                        <i class="fas fa-shield-alt"></i>
                    </div>
                    <div>
                        <h3 class="dashboard-card-title nh-m-0">Two-Factor Authentication (2FA)</h3>
                        <p style="margin:2px 0 0; font-size:12px; color:var(--text-muted);"><?= e($secCfg['tfaSubtitle'] ?? '') ?></p>
                    </div>
                </div>
                <div>
                    <?php if (!empty($user['two_factor_enabled'])): ?>
                        <span style="background:rgba(16,185,129,0.12); color:#047857; font-weight:700; font-size:12px; padding:4px 12px; border-radius:20px; border:1px solid rgba(16,185,129,0.25);">
                            <i class="fas fa-check-circle"></i> Active &amp; Protected
                        </span>
                    <?php else: ?>
                        <span style="background:rgba(239,68,68,0.1); color:#b91c1c; font-weight:700; font-size:12px; padding:4px 12px; border-radius:20px; border:1px solid rgba(239,68,68,0.2);">
                            <i class="fas fa-exclamation-circle"></i> Disabled
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (Session::has('new_2fa_backup_codes')): $backupCodesPlain = Session::get('new_2fa_backup_codes'); Session::remove('new_2fa_backup_codes'); ?>
                <?php if (is_array($backupCodesPlain) && !empty($backupCodesPlain)): ?>
                <div style="background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.3); border-radius:10px; padding:14px; margin-top:12px;">
                    <strong style="font-size:13px; color:#065f46; display:block; margin-bottom:6px;"><i class="fas fa-key"></i> Save Your One-Time Recovery Codes</strong>
                    <div class="nh-d-flex nh-flex-wrap nh-gap-8 nh-ff-mono nh-fs-125">
                        <?php foreach ($backupCodesPlain as $rc): ?>
                            <code class="nh-bg-card nh-p-4-8 nh-br-6 nh-b-border nh-c-text"><?= e($rc) ?></code>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            <?php endif; ?>

            <div class="nh-pt-16 nh-bt-border nh-mt-14">
                <?php if (!empty($user['two_factor_enabled'])): ?>
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-16">
                        <div>
                            <p class="nh-m-0 nh-fs-135 nh-c-sec nh-lh-15">
                                <?= e($secCfg['tfaEnabledCopy'] ?? '') ?>
                            </p>
                        </div>
                        <form action="<?= url($secPrefix . '/2fa/disable') ?>" method="POST" class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap" data-confirm="<?= e($secCfg['disableConfirm'] ?? 'Are you sure you want to disable Two-Factor Authentication?') ?>">
                            <?= csrf_field() ?>
                            <?php if ($disablePwdId !== ''): ?>
                                <label for="<?= e($disablePwdId) ?>" class="sr-only">Current password to disable 2FA</label>
                            <?php endif; ?>
                            <input type="password"<?= $disablePwdId !== '' ? ' id="' . e($disablePwdId) . '"' : '' ?> name="password" aria-label="Confirm current password" placeholder="Confirm current password" required class="form-control nh-mw-200 nh-p-6-12 nh-fs-13">
                            <button type="submit" class="btn btn-outline btn-sm" style="color:var(--danger); border-color:rgba(239,68,68,0.3);">
                                <i class="fas fa-lock-open"></i> Disable 2FA
                            </button>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="nh-fs-13 nh-c-sec">
                        <p class="nh-mb-12">Scan the QR code (or enter the key manually) in your preferred Authenticator app (Google Authenticator, Microsoft Authenticator, or Authy), then enter the 6-digit code to activate.</p>
                        <?php
                        $totpQrCfg = [
                            'secret'       => $secret ?? '',
                            'qrUri'        => $qrUri ?? '',
                            'title'        => '1. Scan QR Code with Authenticator App',
                            'keyHeading'   => 'MANUAL SETUP SECRET KEY',
                            'accountEmail' => $user['email'] ?? '',
                            'secretId'     => $totpInputId . '_secret',
                            'copyBtnId'    => $totpInputId . '_copy_btn',
                        ];
                        require APP_PATH . '/Views/shared/totp_qr_box.php';
                        ?>
                        <form action="<?= url($secPrefix . '/2fa/enable') ?>" method="POST" class="nh-d-flex nh-gap-12 nh-ai-end nh-flex-wrap">
                            <?= csrf_field() ?>
                            <input type="hidden" name="secret" value="<?= e($secret ?? '') ?>">
                            <div class="nh-flex-min-200">
                                <label for="<?= e($totpInputId) ?>" class="nh-fw-600 nh-fs-13 nh-d-block nh-mb-6">Enter 6-Digit Authenticator Code</label>
                                <input type="text" name="code" id="<?= e($totpInputId) ?>" required maxlength="6" pattern="[0-9]{6}" inputmode="numeric" placeholder="e.g. 481920" class="form-control" style="height:42px; font-family:monospace; font-size:16px; font-weight:700; letter-spacing:3px;">
                            </div>
                            <button type="submit" class="btn btn-primary" style="height:42px; padding:0 20px;">
                                <i class="fas fa-check-circle"></i> Verify &amp; Activate 2FA
                            </button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="dashboard-card mb-3">
            <div class="dashboard-card-header">
                <h3 class="dashboard-card-title"><i class="fas fa-lock nh-c-primary nh-mr-8"></i> Change Password (OTP Verified)</h3>
            </div>

            <form action="<?= url($secPrefix . '/password') ?>" method="POST" id="<?= e($pwdFormId) ?>">
                <?= csrf_field() ?>

                <div class="form-group">
                    <label for="currentPassword">Current Password <span class="nh-c-danger">*</span></label>
                    <input type="password" name="current_password" id="currentPassword" required placeholder="Enter current password" class="form-control">
                </div>

                <div class="grid grid-2 gap-2">
                    <div class="form-group">
                        <label for="newPassword">New Password <span class="nh-c-danger">*</span></label>
                        <input type="password" name="new_password" id="newPassword" required placeholder="Min 8 characters, letters/numbers" class="form-control">
                    </div>

                    <div class="form-group">
                        <label for="confirmPassword">Confirm New Password <span class="nh-c-danger">*</span></label>
                        <input type="password" name="confirm_password" id="confirmPassword" required placeholder="Re-enter new password" class="form-control">
                    </div>
                </div>

                <!-- OTP Verification Channel & Code -->
                <div class="nh-bg-sec nh-b-border nh-br-10 nh-p-14-16 nh-mb-16">
                    <label class="nh-fw-600 nh-fs-13 nh-d-block nh-mb-8">Mandatory OTP Verification:</label>
                    <div class="nh-d-flex nh-flex-col nh-gap-6 nh-fs-13 nh-mb-10">
                        <label class="nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer">
                            <input type="radio" name="otp_channel" value="email" checked>
                            <span>Send OTP to registered Email (<strong><?= htmlspecialchars($user['email'] ?? '') ?></strong>)</span>
                        </label>
                        <?php if (!empty($user['mobile'])): ?>
                            <label class="nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer">
                                <input type="radio" name="otp_channel" value="mobile">
                                <span>Send OTP to registered Mobile (<strong><?= htmlspecialchars($user['mobile']) ?></strong>)</span>
                            </label>
                        <?php endif; ?>
                    </div>

                    <div class="nh-d-flex nh-ai-center nh-gap-12 nh-mb-8">
                        <button type="button" class="btn btn-outline btn-sm" id="<?= e($otpBtnId) ?>" data-csp-click="<?= e($otpActionName) ?>">
                            <i class="fas fa-paper-plane"></i> Send OTP Code
                        </button>
                        <span id="<?= e($otpTimerId) ?>" class="nh-fs-12 nh-c-muted"></span>
                    </div>
                    <div id="<?= e($otpMsgId) ?>" style="font-size:12.5px; display:none; padding:8px 12px; border-radius:6px; margin-top:8px;"></div>
                </div>

                <div class="form-group">
                    <label for="<?= e($otpInputId) ?>">Enter 6-Digit OTP Code <span class="nh-c-danger">*</span></label>
                    <input type="text" name="otp_code" id="<?= e($otpInputId) ?>" maxlength="6" inputmode="numeric" required placeholder="123456" class="form-control nh-maxw-200" style="font-family:monospace; font-size:18px; letter-spacing:4px; font-weight:700">
                    <small class="nh-c-muted nh-d-block nh-mt-4">Mandatory security verification before password change.</small>
                </div>

                <button type="submit" class="btn btn-primary"><i class="fas fa-key"></i> Verify OTP & Update Password</button>
            </form>
        </div>

        <script nonce="<?= cspNonce() ?>">
        async function <?= e($otpActionName) ?>() {
            const btn = document.getElementById(<?= json_encode($otpBtnId) ?>);
            const timer = document.getElementById(<?= json_encode($otpTimerId) ?>);
            const msg = document.getElementById(<?= json_encode($otpMsgId) ?>);
            const channel = document.querySelector('input[name="otp_channel"]:checked')?.value || 'email';

            btn.disabled = true;
            msg.style.display = 'block';
            msg.style.background = 'rgba(79, 70, 229, 0.1)';
            msg.style.color = 'var(--primary)';
            msg.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending OTP...';

            try {
                const res = await fetch(<?= json_encode(url($secPrefix . '/password/send-otp')) ?>, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
                    body: '<?= CSRF_TOKEN_NAME ?>=<?= csrf_token() ?>&channel=' + encodeURIComponent(channel)
                });
                const data = await res.json();
                if (data.success) {
                    msg.style.background = 'rgba(16, 185, 129, 0.1)';
                    msg.style.color = '#059669';
                    msg.textContent = '';
                    const icon = document.createElement('i');
                    icon.className = 'fas fa-check-circle';
                    msg.appendChild(icon);
                    msg.appendChild(document.createTextNode(' ' + (data.message || 'OTP sent successfully!')));
                    if (data.dev_otp) {
                        msg.appendChild(document.createTextNode(' [DEV CODE: '));
                        const strong = document.createElement('strong');
                        strong.textContent = String(data.dev_otp);
                        msg.appendChild(strong);
                        msg.appendChild(document.createTextNode(']'));
                    }
                    let left = 60;
                    timer.textContent = `(Resend in ${left}s)`;
                    const cd = setInterval(() => {
                        left--;
                        if (left <= 0) { clearInterval(cd); timer.textContent = ''; btn.disabled = false; }
                        else { timer.textContent = `(Resend in ${left}s)`; }
                    }, 1000);
                } else {
                    msg.style.background = 'rgba(239, 68, 68, 0.1)';
                    msg.style.color = '#dc2626';
                    msg.textContent = '';
                    const icon = document.createElement('i');
                    icon.className = 'fas fa-exclamation-triangle';
                    msg.appendChild(icon);
                    msg.appendChild(document.createTextNode(' ' + (data.error || 'Failed to dispatch OTP')));
                    btn.disabled = false;
                }
            } catch (e) {
                msg.style.background = 'rgba(239, 68, 68, 0.1)';
                msg.style.color = '#dc2626';
                msg.textContent = '';
                const icon = document.createElement('i');
                icon.className = 'fas fa-times-circle';
                msg.appendChild(icon);
                msg.appendChild(document.createTextNode(' Error: ' + e.message));
                btn.disabled = false;
            }
        }
        if (window.NexHireActions) {
            window.NexHireActions.register({ <?= e($otpActionName) ?>: <?= e($otpActionName) ?> });
        }
        </script>
