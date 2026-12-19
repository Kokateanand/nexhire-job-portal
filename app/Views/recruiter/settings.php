<div class="dashboard-header">
    <div>
        <h1 class="dashboard-title">Recruiter Settings</h1>
        <p class="dashboard-subtitle">Manage your account authentication and system notification options.</p>
    </div>
</div>

<div class="grid grid-3 gap-3">
    <!-- Left Info Box -->
    <div class="grid-col-1">
        <div class="dashboard-card mb-3">
            <h3 style="margin-bottom:12px; font-family:var(--font-display)">Recruiter Account</h3>
            <div class="nh-fs-14">
                <p class="nh-mb-8"><strong>Full Name:</strong><br><span class="nh-c-muted"><?= e($user['full_name']) ?></span></p>
                <p class="nh-mb-8"><strong>Official Email:</strong><br><span class="nh-c-muted"><a href="mailto:<?= e($user['email']) ?>" class="nh-c-inherit nh-td-none"><?= e($user['email']) ?></a></span></p>
                <p class="nh-mb-8"><strong>Mobile Number:</strong><br><span class="nh-c-muted"><?php if (!empty($user['mobile'])): ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $user['mobile'])) ?>" class="nh-c-inherit nh-td-none"><i class="fas fa-phone-alt nh-fs-11"></i> <?= e($user['mobile']) ?></a><?php else: ?>Not provided<?php endif; ?></span></p>
                <p class="nh-mb-0"><strong>Registration Date:</strong><br><span class="nh-c-muted"><?= e(formatDate((string)$user['created_at'])) ?></span></p>
            </div>
        </div>
    </div>
    
    <!-- Right Form Box -->
    <div class="grid-col-2">
        <?php
        $secCfg = [
            'routePrefix'    => '/recruiter/settings',
            'tfaSubtitle'    => 'Protect sensitive candidate PII and company billing data with RFC 6238 TOTP.',
            'tfaEnabledCopy' => 'Your recruiter account requires a 6-digit verification code from your mobile Authenticator app (Google Authenticator, Microsoft Authenticator, or Authy) on every login.',
            'disableConfirm' => 'Are you sure you want to disable Two-Factor Authentication? Your account security level will decrease.',
            'disablePwdId'   => 'recruiterDisable2faPwd',
            'pwdFormId'      => 'recruiterPasswordForm',
            'totpInputId'    => 'totp_code_input',
            'otpBtnId'       => 'btnRecruiterSendOtp',
            'otpTimerId'     => 'recruiterOtpTimer',
            'otpMsgId'       => 'recruiterOtpMsg',
            'otpInputId'     => 'recruiter_otp_code',
            'otpActionName'  => 'sendRecruiterOtp',
        ];
        require APP_PATH . '/Views/shared/account_security_cards.php';
        ?>
        
        <div class="dashboard-card">
            <div class="dashboard-card-header">
                <h3 class="dashboard-card-title">Notification Channels</h3>
            </div>
            
            <form action="<?= url('/recruiter/settings/notifications') ?>" method="POST">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label class="nh-d-flex nh-ai-center nh-gap-12 nh-mb-12 nh-cur-pointer">
                        <input type="checkbox" name="notif_email_new_app" value="1" <?= (!isset($notifPrefs['email_new_application']) || !empty($notifPrefs['email_new_application'])) ? 'checked' : '' ?> style="width:20px; height:20px">
                        <div>
                            <strong>Email Alert for New Applications</strong>
                            <div class="nh-fs-12 nh-c-muted">Get an email immediately when a candidate submits an application.</div>
                        </div>
                    </label>
                </div>
                
                <div class="form-group">
                    <label class="nh-d-flex nh-ai-center nh-gap-12 nh-cur-pointer">
                        <input type="checkbox" name="notif_email_daily_digest" value="1" <?= (!isset($notifPrefs['email_daily_digest']) || !empty($notifPrefs['email_daily_digest'])) ? 'checked' : '' ?> style="width:20px; height:20px">
                        <div>
                            <strong>Daily Hiring Summary Digest</strong>
                            <div class="nh-fs-12 nh-c-muted">Get a daily report summarizing application counts and pending interviews.</div>
                        </div>
                    </label>
                </div>
                
                <button type="submit" class="btn btn-primary mt-2"><i class="fas fa-save"></i> Save Preferences</button>
            </form>
        </div>
    </div>
</div>
