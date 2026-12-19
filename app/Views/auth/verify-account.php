<div class="auth-card auth-verify-card">
    <div class="nh-ta-center nh-mb-24">
        <div class="auth-verify-shield">
            <i class="fas fa-shield-alt"></i>
        </div>
        <h1 class="auth-verify-heading">
            Complete Account Verification
        </h1>
        <p class="auth-verify-sub">
            For platform safety and trust, <?= e(getSetting('site_name', APP_NAME)) ?> requires independent verification of both your official email address and mobile number.
        </p>
    </div>

    <!-- Overall Verification Progress -->
    <?php 
        $doneCount = ($emailVerified ? 1 : 0) + ($mobileVerified ? 1 : 0);
        $fillMod = $doneCount === 2 ? 'auth-progress-fill--100' : ($doneCount === 1 ? 'auth-progress-fill--50' : 'auth-progress-fill--0');
    ?>
    <div class="auth-progress-box">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-8">
            <span class="auth-progress-title">Verification Status</span>
            <span class="auth-progress-count <?= $doneCount === 2 ? 'is-done' : '' ?>">
                <?= (int)$doneCount ?> of 2 Completed
            </span>
        </div>
        <div class="auth-progress-track">
            <div class="auth-progress-fill <?= e($fillMod) ?>"></div>
        </div>
    </div>

    <?php if ((function_exists('isDebug') ? isDebug() : (defined('APP_DEBUG') && APP_DEBUG === true && (!defined('APP_ENV') || !in_array(strtolower(APP_ENV), ['production', 'prod', 'live'], true)))) && (Session::get('dev_email_otp') || Session::get('dev_mobile_otp'))): ?>
        <div class="auth-dev-otp-box">
            <strong><i class="fas fa-bug"></i> Local Dev Helper (APP_DEBUG=true):</strong><br>
            <?php if (Session::get('dev_email_otp')): ?>
                Email OTP: <code class="auth-dev-otp-code"><?= htmlspecialchars((string)Session::get('dev_email_otp')) ?></code>&nbsp;&nbsp;
            <?php endif; ?>
            <?php if (Session::get('dev_mobile_otp')): ?>
                Mobile OTP: <code class="auth-dev-otp-code"><?= htmlspecialchars((string)Session::get('dev_mobile_otp')) ?></code>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="nh-d-flex nh-flex-col nh-gap-24">
        
        <!-- ================= EMAIL VERIFICATION CARD ================= -->
        <div class="auth-verify-channel <?= $emailVerified ? 'is-verified' : '' ?>">
            <div class="nh-d-flex nh-jc-between nh-ai-start nh-mb-12">
                <div>
                    <div class="auth-channel-title">
                        <i class="fas fa-envelope auth-channel-icon-email"></i> Email Address
                    </div>
                    <div class="auth-channel-val">
                        <?= htmlspecialchars($user['email'] ?? '') ?>
                    </div>
                </div>
                <div>
                    <?php if ($emailVerified): ?>
                        <span class="badge auth-verify-badge auth-verify-badge--ok">
                            <i class="fas fa-check-circle"></i> Verified
                        </span>
                    <?php else: ?>
                        <span class="badge auth-verify-badge auth-verify-badge--req">
                            <i class="fas fa-clock"></i> Action Required
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!$emailVerified): ?>
                <form action="<?= url('/verify-account/submit') ?>" method="POST" class="nh-mt-16">
                    <?= csrf_field() ?>
                    <input type="hidden" name="channel" value="email">
                    <label for="verifyEmailOtpInput" class="auth-otp-label">
                        Enter 6-Digit Email Code
                    </label>
                    <div class="nh-d-flex nh-flex-wrap nh-gap-10 nh-ai-center nh-mb-14">
                        <input id="verifyEmailOtpInput" type="text" name="otp" maxlength="6" pattern="\d{6}" placeholder="123456" required autocomplete="one-time-code"
                               class="nh-mw-160 auth-otp-input">
                        <button type="submit" class="btn btn-primary auth-verify-submit-btn">
                            Verify Email
                        </button>
                    </div>
                    <?= CaptchaService::renderWidget('verify_account_email') ?>
                </form>

                <form action="<?= url('/verify-account/resend') ?>" method="POST" class="nh-d-iblock nh-mt-4">
                    <?= csrf_field() ?>
                    <input type="hidden" name="channel" value="email">
                    <?= CaptchaService::renderWidget('resend_account_email') ?>
                    <button type="submit" class="btn-resend auth-resend-link" id="btn-resend-email">
                        Didn't receive email code? Resend Code
                    </button>
                </form>
            <?php else: ?>
                <div class="auth-verified-msg">
                    <i class="fas fa-shield-check"></i> Email verified and secured.
                </div>
            <?php endif; ?>
        </div>

        <!-- ================= MOBILE VERIFICATION CARD ================= -->
        <div class="auth-verify-channel <?= $mobileVerified ? 'is-verified' : '' ?>">
            <div class="nh-d-flex nh-jc-between nh-ai-start nh-mb-12">
                <div>
                    <div class="auth-channel-title">
                        <i class="fas fa-mobile-alt nh-c-emerald"></i> Mobile Number
                    </div>
                    <div class="auth-channel-val">
                        +91 <?= htmlspecialchars($user['mobile'] ?? '') ?>
                        <?php if (!$mobileVerified): ?>
                            <button type="button" data-toggle-display="edit-mobile-box" class="auth-change-mobile-btn">
                                Change number
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
                <div>
                    <?php if ($mobileVerified): ?>
                        <span class="badge auth-verify-badge auth-verify-badge--ok">
                            <i class="fas fa-check-circle"></i> Verified
                        </span>
                    <?php else: ?>
                        <span class="badge auth-verify-badge auth-verify-badge--req">
                            <i class="fas fa-clock"></i> Action Required
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Optional Mobile Number Correction Box -->
            <?php if (!$mobileVerified): ?>
                <div id="edit-mobile-box" class="auth-edit-mobile-box">
                    <form action="<?= url('/verify-account/update-mobile') ?>" method="POST">
                        <?= csrf_field() ?>
                        <label for="verifyNewMobileInput" class="auth-edit-mobile-label">
                            Correct Mobile Number:
                        </label>
                        <div class="nh-d-flex nh-flex-wrap nh-gap-8">
                            <span class="auth-prefix-91">+91</span>
                            <input id="verifyNewMobileInput" type="tel" name="new_mobile" maxlength="10" placeholder="9876543210" pattern="[6-9][0-9]{9}" required
                                   class="nh-mw-160 auth-new-mobile-input">
                            <button type="submit" class="btn btn-sm btn-secondary auth-new-mobile-btn">
                                Update &amp; Send New Code
                            </button>
                        </div>
                    </form>
                </div>

                <form action="<?= url('/verify-account/submit') ?>" method="POST" class="nh-mt-16">
                    <?= csrf_field() ?>
                    <input type="hidden" name="channel" value="mobile">
                    <label for="verifyMobileOtpInput" class="auth-otp-label">
                        Enter 6-Digit Mobile SMS Code
                    </label>
                    <div class="nh-d-flex nh-flex-wrap nh-gap-10 nh-ai-center nh-mb-14">
                        <input id="verifyMobileOtpInput" type="text" name="otp" maxlength="6" pattern="\d{6}" placeholder="123456" required autocomplete="one-time-code"
                               class="nh-mw-160 auth-otp-input">
                        <button type="submit" class="btn btn-primary auth-verify-submit-btn auth-verify-submit-btn--mobile">
                            Verify Mobile
                        </button>
                    </div>
                    <?= CaptchaService::renderWidget('verify_account_mobile') ?>
                </form>

                <form action="<?= url('/verify-account/resend') ?>" method="POST" class="nh-d-iblock nh-mt-4">
                    <?= csrf_field() ?>
                    <input type="hidden" name="channel" value="mobile">
                    <?= CaptchaService::renderWidget('resend_account_mobile') ?>
                    <button type="submit" class="btn-resend nh-bg-none nh-b-none nh-c-emerald nh-fs-12 nh-fw-600 nh-cur-pointer nh-p-0 nh-td-under" id="btn-resend-mobile">
                        Didn't receive SMS code? Resend SMS Code
                    </button>
                </form>
            <?php else: ?>
                <div class="auth-verified-msg">
                    <i class="fas fa-shield-check"></i> Mobile number verified and secured.
                </div>
            <?php endif; ?>
        </div>

    </div>

    <!-- Sign Out / Exit Option -->
    <div class="auth-verify-signout-row">
        <span class="auth-verify-signout-copy">Need to sign in with a different account?</span>
        <a href="<?= url('/logout') ?>" class="nh-fs-13 nh-c-red nh-fw-700 nh-ml-8 nh-td-none">
            <i class="fas fa-sign-out-alt"></i> Sign Out
        </a>
    </div>
</div>
