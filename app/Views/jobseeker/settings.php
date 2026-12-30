<div class="dashboard-header">
    <div>
        <h1 class="dashboard-title">Account Settings</h1>
        <p class="dashboard-subtitle">Manage your account security, notifications, and privacy preferences.</p>
    </div>
</div>

<div class="grid grid-3 gap-3">
    <!-- Left column: Quick summaries -->
    <div class="grid-col-1">
        <div class="dashboard-card mb-3">
            <h2 class="nh-fs-17 nh-fw-700" style="margin-bottom:12px; font-family:var(--font-display)">Security Profile</h2>
            <div class="nh-fs-14">
                <p class="nh-mb-8"><strong>Email Address:</strong><br><span class="nh-c-muted"><a href="mailto:<?= e($user['email']) ?>" class="nh-c-inherit nh-td-none"><?= e($user['email']) ?></a></span></p>
                <p class="nh-mb-8"><strong>Mobile Number:</strong><br><span class="nh-c-muted"><?php if (!empty($user['mobile'])): ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $user['mobile'])) ?>" class="nh-c-inherit nh-td-none"><i class="fas fa-phone-alt nh-fs-11"></i> <?= e($user['mobile']) ?></a><?php else: ?>Not provided<?php endif; ?></span></p>
                <p class="nh-mb-8"><strong>Account Status:</strong><br><span class="badge success nh-tt-upper"><?= e($user['status']) ?></span></p>
                <p class="nh-mb-0"><strong>Joined On:</strong><br><span class="nh-c-muted"><?= e(formatDate((string)$user['created_at'])) ?></span></p>
            </div>
        </div>

        <div class="dashboard-card mb-3">
            <h2 class="nh-fs-17 nh-fw-700" style="margin-bottom:12px; font-family:var(--font-display);"><i class="fas fa-shield-alt nh-c-primary nh-mr-6"></i> Privacy &amp; Data</h2>
            <p class="nh-fs-13 nh-c-muted nh-mb-14">Manage employer visibility, review blocked companies, and download your data.</p>
            <div class="nh-d-flex nh-flex-col nh-gap-8">
                <a href="<?= url('/seeker/blocked-companies') ?>" class="btn btn-outline btn-sm nh-ta-left nh-jc-start nh-fs-125">
                    <i class="fas fa-ban nh-c-danger nh-w-18"></i> Manage Blocked Companies
                </a>
                <a href="<?= url('/seeker/fraud-reports') ?>" class="btn btn-outline btn-sm nh-ta-left nh-jc-start nh-fs-125">
                    <i class="fas fa-flag nh-c-warning nh-w-18"></i> My Fraud &amp; Scam Reports
                </a>
                <a href="<?= url('/seeker/export-data') ?>" class="btn btn-outline btn-sm nh-ta-left nh-jc-start nh-fs-125">
                    <i class="fas fa-download nh-c-accent nh-w-18"></i> Export My Account Data (JSON)
                </a>
            </div>
        </div>
        
        <div class="dashboard-card">
            <h2 class="nh-fs-17 nh-fw-700" style="margin-bottom:12px; font-family:var(--font-display); color:#b91c1c">Danger Zone</h2>
            <p class="nh-fs-13 nh-c-muted nh-mb-16">Deleting your account is permanent. All profile data, resumes, applications, and saved jobs will be lost.</p>
            <form action="<?= url('/seeker/settings/delete') ?>" method="POST" data-confirm="WARNING: Are you absolutely sure you want to delete your account? This action is permanent and cannot be undone.">
                <?= csrf_field() ?>
                <div class="form-group nh-mb-12">
                    <label for="deleteAccountPassword" class="form-label nh-fs-12 nh-fw-600">Confirm Current Password</label>
                    <input type="password" id="deleteAccountPassword" name="current_password" class="form-control" placeholder="Enter your current password" required autocomplete="current-password">
                </div>
                <button type="submit" class="btn btn-danger btn-block"><i class="fas fa-trash-alt"></i> Delete My Account</button>
            </form>
        </div>
    </div>
    
    <!-- Right column: Forms -->
    <div class="grid-col-2">
        <?php
        $secCfg = [
            'routePrefix'    => '/seeker/settings',
            'tfaSubtitle'    => 'Protect your job applications, resumes, and personal data with RFC 6238 TOTP.',
            'tfaEnabledCopy' => 'Your candidate account requires a 6-digit verification code from your mobile Authenticator app on every login.',
            'disableConfirm' => 'Are you sure you want to disable Two-Factor Authentication?',
            'disablePwdId'   => 'seekerDisable2faPwd',
            'pwdFormId'      => 'seekerPasswordForm',
            'totpInputId'    => 'seeker_totp_code_input',
            'otpBtnId'       => 'btnSeekerSendOtp',
            'otpTimerId'     => 'seekerOtpTimer',
            'otpMsgId'       => 'seekerOtpMsg',
            'otpInputId'     => 'seeker_otp_code',
            'otpActionName'  => 'sendSeekerOtp',
        ];
        require APP_PATH . '/Views/shared/account_security_cards.php';
        ?>
        
        <div class="dashboard-card">
            <div class="dashboard-card-header">
                <h2 class="dashboard-card-title">Notification Settings</h2>
            </div>
            
            <form action="<?= url('/seeker/settings/notifications') ?>" method="POST">
                <?= csrf_field() ?>
                
                <div class="form-group">
                    <label class="nh-d-flex nh-ai-center nh-gap-12 nh-mb-12 nh-cur-pointer">
                        <input type="checkbox" name="notif_email_jobs" value="1" <?= (!isset($notifPrefs['email_jobs']) || $notifPrefs['email_jobs']) ? 'checked' : '' ?> style="width:20px; height:20px">
                        <div>
                            <strong>Email Alerts for Job Matches</strong>
                            <div class="nh-fs-12 nh-c-muted">Get notified when new jobs match your skills and location.</div>
                        </div>
                    </label>
                </div>
                
                <div class="form-group">
                    <label class="nh-d-flex nh-ai-center nh-gap-12 nh-mb-12 nh-cur-pointer">
                        <input type="checkbox" name="notif_email_apps" value="1" <?= (!isset($notifPrefs['email_apps']) || $notifPrefs['email_apps']) ? 'checked' : '' ?> style="width:20px; height:20px">
                        <div>
                            <strong>Email Alerts for Application Status</strong>
                            <div class="nh-fs-12 nh-c-muted">Get instant updates when recruiters review or update your application.</div>
                        </div>
                    </label>
                </div>
                
                <div class="form-group">
                    <label class="nh-d-flex nh-ai-center nh-gap-12 nh-cur-pointer">
                        <input type="checkbox" name="notif_email_marketing" value="1" <?= (!empty($notifPrefs['email_marketing'])) ? 'checked' : '' ?> style="width:20px; height:20px">
                        <div>
                            <strong>Marketing & Recommendations</strong>
                            <div class="nh-fs-12 nh-c-muted">Receive weekly newsletter and profile enhancement recommendations.</div>
                        </div>
                    </label>
                </div>
                
                <button type="submit" class="btn btn-primary mt-2"><i class="fas fa-save"></i> Save Preferences</button>
            </form>
        </div>
    </div>
</div>
