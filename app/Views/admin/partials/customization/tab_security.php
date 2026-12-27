<!-- ========================================== -->
<!-- TAB 12: CHANGE PASSWORD & SECURITY (Matches Screenshot 4) -->
<!-- ========================================== -->
<div class="cust-panel" id="panel_security" style="display:<?= $currentTab === 'security' ? 'block' : 'none' ?>;">
    <div class="cust-grid-2">
        <!-- Left Card: Change Administrator Password with Mandatory OTP -->
        <div class="cust-card">
            <div class="cust-card-title">
                <i class="fas fa-key nh-c-indigo-d"></i> Change Administrator Password
            </div>
            <p class="nh-fs-13 nh-c-muted nh-mb-18">
                To protect your portal, password change requires entering your current password followed by mandatory OTP verification to your registered contact.
            </p>

            <form id="adminPasswordChangeForm" data-csp-submit="submitAdminPasswordChange" data-csp-arg0-type="event" data-csp-prevent="1">
                <?= csrf_field() ?>

                <div class="form-group nh-mb-16">
                    <label class="cust-input-label" for="admin_curr_pwd">Current Password</label>
                    <input aria-label="Current Password" type="password" name="current_password" id="admin_curr_pwd" required class="form-control nh-br-8" placeholder="••••••••">
                </div>

                <div class="form-group nh-mb-16">
                    <label class="cust-input-label" for="admin_new_pwd">New Password</label>
                    <input aria-label="New Password" type="password" name="new_password" id="admin_new_pwd" required minlength="8" class="form-control nh-br-8" placeholder="At least 8 characters">
                </div>

                <div class="form-group nh-mb-18">
                    <label class="cust-input-label" for="admin_conf_pwd">Confirm New Password</label>
                    <input aria-label="Confirm Password" type="password" name="confirm_password" id="admin_conf_pwd" required minlength="8" class="form-control nh-br-8" placeholder="Re-type new password">
                </div>

                <!-- Channel Selector (Matches Screenshot 4) -->
                <div class="nh-bg-sec nh-b-border nh-br-10 nh-p-14-16 nh-mb-18">
                    <label class="cust-input-label nh-mb-10">Verification Delivery Channel:</label>
                    <div class="nh-d-flex nh-flex-col nh-gap-8">
                        <label class="nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer nh-fs-13 nh-c-text">
                            <input aria-label="Otp Channel" type="radio" name="otp_channel" value="email" checked style="width:16px; height:16px;">
                            <span>Email to <strong><?= htmlspecialchars($adminEmail) ?></strong></span>
                        </label>
                        <label class="nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer nh-fs-13 nh-c-text">
                            <input aria-label="Otp Channel" type="radio" name="otp_channel" value="mobile" style="width:16px; height:16px;">
                            <span>SMS to <strong><?= htmlspecialchars($adminMobile) ?></strong></span>
                        </label>
                    </div>

                    <div class="nh-mt-14 nh-d-flex nh-ai-center nh-gap-12">
                        <button type="button" class="btn btn-outline btn-sm nh-br-8 nh-fw-600 nh-p-8-16" id="btnSendAdminOtp" data-csp-click="sendAdminPasswordOtp">
                            <i class="fas fa-paper-plane"></i> Send Verification OTP
                        </button>
                        <span id="adminOtpCountdown" class="nh-fs-125 nh-c-muted"></span>
                    </div>
                    <div id="adminOtpMessage" style="margin-top:10px; font-size:12.5px; display:none; padding:8px 12px; border-radius:6px;"></div>
                </div>

                <!-- OTP Input Field -->
                <div class="form-group nh-mb-20">
                    <label class="cust-input-label" for="admin_otp_code">Enter 6-Digit OTP Code (Mandatory)</label>
                    <input aria-label="Otp Code" type="text" name="otp_code" id="admin_otp_code" maxlength="6" inputmode="numeric" required class="form-control nh-maxw-220" placeholder="123456" style="border-radius:8px; font-family:monospace; font-size:20px; letter-spacing:6px; font-weight:700">
                    <div class="cust-hint">Enter the 6-digit code received on your chosen delivery channel.</div>
                </div>

                <button type="submit" class="btn btn-primary" id="btnUpdatePassword" style="border-radius:10px; padding:11px 24px; font-weight:700; width:100%; display:flex; align-items:center; justify-content:center; gap:8px;">
                    <i class="fas fa-shield-alt"></i> Update Password
                </button>
            </form>
        </div>

        <!-- Right Card: System Information & Security Summary (Matches Screenshot 4) -->
        <div class="cust-card">
            <div class="cust-card-title">
                <i class="fas fa-info-circle" style="color:#0ea5e9;"></i> System Information & Security Summary
            </div>

            <div class="nh-d-flex nh-flex-col nh-gap-14 nh-fs-135">
                <div class="nh-d-flex nh-jc-between nh-pb-10 nh-bb-border">
                    <span class="nh-c-muted"><i class="fab fa-php"></i> PHP Version</span>
                    <strong class="nh-c-text"><?= htmlspecialchars(PHP_VERSION) ?></strong>
                </div>
                <div class="nh-d-flex nh-jc-between nh-pb-10 nh-bb-border">
                    <span class="nh-c-muted"><i class="fas fa-server"></i> Web Server</span>
                    <strong class="nh-c-text"><?= htmlspecialchars($_SERVER['SERVER_SOFTWARE'] ?? 'PHP CLI Server') ?></strong>
                </div>
                <div class="nh-d-flex nh-jc-between nh-pb-10 nh-bb-border">
                    <span class="nh-c-muted"><i class="fas fa-database"></i> Database Engine</span>
                    <strong class="nh-c-text">MySQL (PDO Secure Prepared)</strong>
                </div>
                <div class="nh-d-flex nh-jc-between nh-pb-10 nh-bb-border">
                    <span class="nh-c-muted"><i class="fas fa-user-shield"></i> Active Admin</span>
                    <strong class="nh-c-text"><?= htmlspecialchars($adminEmail) ?></strong>
                </div>
                <div class="nh-d-flex nh-jc-between nh-pb-10 nh-bb-border">
                    <span class="nh-c-muted"><i class="fas fa-phone-alt"></i> Registered Mobile</span>
                    <strong class="nh-c-text"><?= htmlspecialchars($adminMobile) ?></strong>
                </div>
                <div class="nh-d-flex nh-jc-between nh-pb-10 nh-bb-border">
                    <span class="nh-c-muted"><i class="fas fa-lock"></i> OTP Security Policy</span>
                    <span class="nh-c-green nh-fw-700"><i class="fas fa-check-circle"></i> Active & Enforced</span>
                </div>
                <div class="nh-d-flex nh-jc-between">
                    <span class="nh-c-muted"><i class="fas fa-history"></i> Current Time (<?= e(date('T') ?: date_default_timezone_get()) ?>)</span>
                    <strong class="nh-c-text"><?= e(formatDateTime(time())) ?></strong>
                </div>
            </div>

            <div style="margin-top:24px; padding:16px; background:rgba(16, 185, 129, 0.08); border:1px solid rgba(16, 185, 129, 0.2); border-radius:10px; font-size:12.5px; color:var(--text-secondary); line-height:1.5;">
                <strong class="nh-c-emerald nh-d-block nh-mb-4"><i class="fas fa-shield-virus"></i> Security Assurance:</strong>
                All password changes terminate older active sessions across all devices and require real-time 6-digit cryptographic verification.
                <div style="margin-top:10px; padding-top:10px; border-top:1px solid rgba(16, 185, 129, 0.2);">
                    Looking for Google reCAPTCHA v2 / Cloudflare Turnstile keys or lockout thresholds?
                    <a href="<?= url('/admin/security') ?>" class="nh-fw-700 nh-c-primary nh-td-under">Open Security Shield Settings &rarr;</a>
                </div>
            </div>
        </div>
    </div>
</div>
