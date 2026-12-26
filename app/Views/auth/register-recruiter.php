<?php
/**
 * NexHire - Employer / Recruiter Registration (Step 1)
 * Clean, human-centered 2-card job portal onboarding layout
 */
$siteName = getSetting('site_name', APP_NAME);
$s1 = Session::get('reg_step1') ?: [];
$benefitVariant = 'recruiter';
$benefitTitle   = 'On registering as Employer';
$benefitItems   = [
    'Post verified job openings in under 2 minutes',
    'Shortlist top talent with automated AI ATS matching',
    'Conduct direct in-browser video screenings & track pipeline',
];
?>
<div class="auth-two-col">
    <?php include __DIR__ . '/_benefit_card.php'; ?>

    <div class="auth-main-card">
        <div class="auth-role-tabs" role="tablist" aria-label="Account Type">
            <a href="<?= url('/register') ?>" class="auth-role-pill" role="tab" aria-selected="false">
                Candidate / Job Seeker
            </a>
            <a href="<?= url('/register/recruiter') ?>" class="auth-role-pill active" role="tab" aria-selected="true">
                Employer / Recruiter
            </a>
        </div>

        <div class="auth-step-indicator">
            <span class="auth-step-badge active">1. Basic Details</span>
            <span class="auth-step-sep" aria-hidden="true">&rarr;</span>
            <span class="auth-step-badge"><?= ($s1['account_type'] ?? 'company') === 'individual' ? '2. Business Details' : '2. Company Details' ?></span>
        </div>

        <div class="auth-card-head">
            <h1 class="auth-title">Create your Employer account</h1>
            <p class="auth-subtitle">Step 1 of 2: Set up your recruiter credentials to start hiring</p>
        </div>

        <form class="auth-form auth-form-col" method="POST" action="<?= url('/register/recruiter/step1') ?>" id="recruiterStep1Form" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="_reg_form_ui" value="1">

            <!-- Account Type -->
            <div class="form-group">
                <label class="form-label">You are creating an account as <span class="req-star">*</span></label>
                <div class="account-type-cards">
                    <label class="account-type-card <?= (Validator::old('account_type', $s1['account_type'] ?? 'company') === 'company') ? 'selected' : '' ?>" for="typeCompany">
                        <input type="radio" name="account_type" id="typeCompany" value="company"
                               <?= (Validator::old('account_type', $s1['account_type'] ?? 'company') === 'company') ? 'checked' : '' ?> required>
                        <div class="type-card-content">
                            <i class="fas fa-building" aria-hidden="true"></i>
                            <span>Company / Business</span>
                        </div>
                    </label>
                    <label class="account-type-card <?= (Validator::old('account_type', $s1['account_type'] ?? '') === 'individual') ? 'selected' : '' ?>" for="typeIndividual">
                        <input type="radio" name="account_type" id="typeIndividual" value="individual"
                               <?= (Validator::old('account_type', $s1['account_type'] ?? '') === 'individual') ? 'checked' : '' ?>>
                        <div class="type-card-content">
                            <i class="fas fa-user-tie" aria-hidden="true"></i>
                            <span>Individual / Proprietor</span>
                        </div>
                    </label>
                </div>
            </div>

            <!-- Full Name -->
            <div class="form-group">
                <label class="form-label" for="fullName">Full name <span class="req-star">*</span> <span class="auth-opt-tag">(As per PAN / Aadhaar)</span></label>
                <div class="auth-input-wrap">
                    <input type="text" name="full_name" id="fullName"
                           class="auth-input <?= Validator::hasError('full_name') ? 'is-invalid' : '' ?>"
                           value="<?= Validator::old('full_name', $s1['full_name'] ?? '') ?>"
                           placeholder="Enter your full name"
                           required autocomplete="name" autofocus>
                </div>
                <?php if (Validator::hasError('full_name')): ?>
                <div class="form-error"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> <?= e(Validator::getError('full_name')) ?></div>
                <?php endif; ?>
            </div>

            <!-- Official Email -->
            <div class="form-group">
                <label class="form-label" for="email">Official work email <span class="req-star">*</span></label>
                <div class="auth-input-wrap">
                    <input type="email" name="email" id="email"
                           class="auth-input <?= Validator::hasError('email') ? 'is-invalid' : '' ?>"
                           value="<?= Validator::old('email', $s1['email'] ?? '') ?>"
                           placeholder="hr@company.com"
                           required autocomplete="email">
                </div>
                <div class="auth-field-hint">We'll verify your hiring account on this email</div>
                <?php if (Validator::hasError('email')): ?>
                <div class="form-error"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> <?= e(Validator::getError('email')) ?></div>
                <?php endif; ?>
            </div>

            <!-- Mobile Number -->
            <div class="form-group">
                <label class="form-label" for="mobile">Mobile number <span class="req-star">*</span></label>
                <div class="auth-mobile-wrap">
                    <span class="auth-mobile-prefix">+91</span>
                    <input type="tel" name="mobile" id="mobile"
                           class="auth-input auth-input-mobile <?= Validator::hasError('mobile') ? 'is-invalid' : '' ?>"
                           value="<?= Validator::old('mobile', $s1['mobile'] ?? '') ?>"
                           placeholder="Enter your mobile number"
                           maxlength="10" inputmode="numeric" required autocomplete="tel">
                    <span class="mobile-char-count" id="mobileCount">0/10</span>
                </div>
                <div class="auth-field-hint">Candidates &amp; account alerts sync to this number</div>
                <?php if (Validator::hasError('mobile')): ?>
                <div class="form-error"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> <?= e(Validator::getError('mobile')) ?></div>
                <?php endif; ?>
            </div>

            <!-- Create Password -->
            <div class="form-group">
                <label class="form-label" for="pwdField">Password <span class="req-star">*</span></label>
                <div class="auth-input-wrap">
                    <input type="password" name="password" id="pwdField"
                           class="auth-input auth-input-pwd <?= Validator::hasError('password') ? 'is-invalid' : '' ?>"
                           placeholder="(Minimum 8 characters)"
                           required autocomplete="new-password" minlength="8" maxlength="40">
                    <button type="button" class="password-toggle" data-toggle-password="pwdField" title="Show or hide password" aria-label="Toggle password visibility">
                        <i class="fas fa-eye" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="auth-field-hint">Use letters, numbers &amp; symbols to protect your account</div>
                <?php if (Validator::hasError('password')): ?>
                <div class="form-error"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> <?= e(Validator::getError('password')) ?></div>
                <?php endif; ?>

                <div class="pwd-strength-drawer<?= Validator::hasError('password') ? ' is-visible' : '' ?>" id="pwdStrengthDrawer">
                    <div class="password-strength-container" id="pwdStrengthWrap">
                        <div class="password-strength-bars">
                            <div class="strength-bar"></div>
                            <div class="strength-bar"></div>
                            <div class="strength-bar"></div>
                            <div class="strength-bar"></div>
                        </div>
                        <div class="password-strength-meta">
                            <span>Strength: <span class="password-strength-label" id="passwordStrengthLabel"></span></span>
                            <span>8+ chars, upper, lower, number/symbol</span>
                        </div>
                    </div>
                    <div class="pwd-checklist-pills">
                        <span class="pwd-rule-pill" id="ruleLen"><i class="far fa-circle"></i> 8+ chars</span>
                        <span class="pwd-rule-pill" id="ruleUpper"><i class="far fa-circle"></i> Uppercase</span>
                        <span class="pwd-rule-pill" id="ruleLower"><i class="far fa-circle"></i> Lowercase</span>
                        <span class="pwd-rule-pill" id="ruleNumOrSpec"><i class="far fa-circle"></i> Number / Symbol</span>
                    </div>
                </div>
            </div>

            <!-- Confirm Password -->
            <div class="form-group">
                <label class="form-label" for="confirmPassword">Confirm password <span class="req-star">*</span></label>
                <div class="auth-input-wrap">
                    <input type="password" name="confirm_password" id="confirmPassword"
                           class="auth-input auth-input-pwd <?= Validator::hasError('confirm_password') ? 'is-invalid' : '' ?>"
                           placeholder="Re-enter your password"
                           required autocomplete="new-password" minlength="8">
                    <button type="button" class="password-toggle" data-toggle-password="confirmPassword" title="Show or hide password" aria-label="Toggle password visibility">
                        <i class="fas fa-eye" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="password-match-badge" id="passwordMatchBadge"></div>
                <?php if (Validator::hasError('confirm_password')): ?>
                <div class="form-error"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> <?= e(Validator::getError('confirm_password')) ?></div>
                <?php endif; ?>
            </div>

            <!-- Bot Protection -->
            <?= CaptchaService::renderWidget('recruiter_register') ?>

            <div class="auth-submit-row">
                <button type="submit" class="btn-auth-pill" id="continueBtn">
                    Continue to Company Details &rarr;
                </button>
            </div>
        </form>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
document.querySelectorAll('.account-type-card').forEach(card => {
    const radio = card.querySelector('input[type="radio"]');
    if (!radio) return;
    radio.addEventListener('change', function () {
        document.querySelectorAll('.account-type-card').forEach(c => c.classList.remove('selected'));
        if (this.checked) card.classList.add('selected');
    });
});
</script>
