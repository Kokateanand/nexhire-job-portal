<?php
/**
 * NexHire - Candidate Registration View
 * Calm, human-centered 2-card job portal registration with sticky benefits card,
 * work status segmentation (Experienced / Fresher), resume upload, city suggestions,
 * and automatic job preference initialization.
 */
$siteName = getSetting('site_name', APP_NAME);
$benefitVariant = 'candidate';
$benefitTitle   = 'On registering, you can';
$benefitItems   = [
    'Build your profile and let verified recruiters find you',
    'Get relevant job postings delivered right to your email',
    'Find a job and grow your career tailored to your experience',
];

$oldWorkStatus = strtolower(trim((string)Validator::old('work_status', '')));
if (!in_array($oldWorkStatus, ['experienced', 'fresher'], true)) {
    $oldWorkStatus = '';
}
$oldExpYears    = (string)Validator::old('experience_years', '1');
$oldCity        = (string)Validator::old('current_city', '');
$oldOutsideInd  = (string)Validator::old('outside_india', '') === '1';
$oldWorkMode    = strtolower(trim((string)Validator::old('work_mode_preference', 'any')));
if (!in_array($oldWorkMode, ['any', 'remote', 'hybrid', 'onsite'], true)) {
    $oldWorkMode = 'any';
}

$suggestedCities = $suggestedCities ?? (
    class_exists('SeekerPreferenceService')
        ? SeekerPreferenceService::getRegistrationSuggestedCities()
        : ['New Delhi', 'Bengaluru', 'Mumbai', 'Pune', 'Chennai', 'Hyderabad', 'Gurugram', 'Noida', 'Ahmedabad', 'Kolkata']
);
$registerCategories = $registerCategories ?? [];
$maxResumeMb = function_exists('getMaxResumeMb') ? getMaxResumeMb() : 5;
?>
<div class="auth-two-col">
    <?php include __DIR__ . '/_benefit_card.php'; ?>

    <div class="auth-main-card">
        <div class="auth-role-tabs" role="tablist" aria-label="Account Type">
            <a href="<?= url('/register') ?>" class="auth-role-pill active" role="tab" aria-selected="true">
                Candidate / Job Seeker
            </a>
            <a href="<?= url('/register/recruiter') ?>" class="auth-role-pill" role="tab" aria-selected="false">
                Employer / Recruiter
            </a>
        </div>

        <div class="auth-card-head">
            <h1 class="auth-title">Create your <?= e($siteName) ?> profile</h1>
            <p class="auth-subtitle">Search &amp; apply to jobs tailored to your career stage and preferences</p>
        </div>

        <form class="auth-form auth-form-col" method="POST" action="<?= url('/register') ?>" id="candidateRegisterForm" enctype="multipart/form-data" novalidate>
            <?= csrf_field() ?>

            <!-- Full Name -->
            <div class="form-group">
                <label for="fullName" class="form-label">Full name <span class="req-star">*</span></label>
                <div class="auth-input-wrap">
                    <input type="text" name="full_name" id="fullName"
                           class="auth-input <?= Validator::hasError('full_name') ? 'is-invalid' : '' ?>"
                           value="<?= Validator::old('full_name') ?>"
                           placeholder="What is your name?"
                           required autocomplete="name" autofocus>
                </div>
                <?php if (Validator::hasError('full_name')): ?>
                <div class="form-error"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> <?= e(Validator::getError('full_name')) ?></div>
                <?php endif; ?>
            </div>

            <!-- Email ID -->
            <div class="form-group">
                <label for="email" class="form-label">Email ID <span class="req-star">*</span></label>
                <div class="auth-input-wrap">
                    <input type="email" name="email" id="email"
                           class="auth-input <?= Validator::hasError('email') ? 'is-invalid' : '' ?>"
                           value="<?= Validator::old('email') ?>"
                           placeholder="Tell us your Email ID"
                           required autocomplete="email">
                </div>
                <div class="auth-field-hint">We'll send relevant jobs and updates to this email</div>
                <?php if (Validator::hasError('email')): ?>
                <div class="form-error"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> <?= e(Validator::getError('email')) ?></div>
                <?php endif; ?>
            </div>

            <!-- Mobile Number -->
            <div class="form-group">
                <label for="mobile" class="form-label">Mobile number <span class="req-star">*</span></label>
                <div class="auth-mobile-wrap">
                    <span class="auth-mobile-prefix">+91</span>
                    <input type="tel" name="mobile" id="mobile"
                           class="auth-input auth-input-mobile <?= Validator::hasError('mobile') ? 'is-invalid' : '' ?>"
                           value="<?= Validator::old('mobile') ?>"
                           placeholder="Enter your mobile number"
                           maxlength="10" inputmode="numeric" required autocomplete="tel">
                    <span class="mobile-char-count" id="mobileCount">0/10</span>
                </div>
                <div class="auth-field-hint">Recruiters will contact you on this number</div>
                <?php if (Validator::hasError('mobile')): ?>
                <div class="form-error"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> <?= e(Validator::getError('mobile')) ?></div>
                <?php endif; ?>
            </div>

            <!-- Password -->
            <div class="form-group">
                <label for="password" class="form-label">Password <span class="req-star">*</span></label>
                <div class="auth-input-wrap">
                    <input type="password" name="password" id="password"
                           class="auth-input auth-input-pwd <?= Validator::hasError('password') ? 'is-invalid' : '' ?>"
                           placeholder="(Minimum 8 characters)"
                           required autocomplete="new-password">
                    <button type="button" class="password-toggle" data-toggle-password="password" title="Show or hide password" aria-label="Toggle password visibility">
                        <i class="fas fa-eye" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="auth-field-hint">This helps your account stay protected</div>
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
                <label for="confirmPassword" class="form-label">Confirm password <span class="req-star">*</span></label>
                <div class="auth-input-wrap">
                    <input type="password" name="confirm_password" id="confirmPassword"
                           class="auth-input auth-input-pwd <?= Validator::hasError('confirm_password') ? 'is-invalid' : '' ?>"
                           placeholder="Re-enter your password"
                           required autocomplete="new-password">
                    <button type="button" class="password-toggle" data-toggle-password="confirmPassword" title="Show or hide password" aria-label="Toggle password visibility">
                        <i class="fas fa-eye" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="password-match-badge" id="passwordMatchBadge"></div>
                <?php if (Validator::hasError('confirm_password')): ?>
                <div class="form-error"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> <?= e(Validator::getError('confirm_password')) ?></div>
                <?php endif; ?>
            </div>

            <!-- Work Status Selector Cards -->
            <div class="form-group">
                <span class="form-label" id="workStatusGroupLabel">Work status <span class="req-star">*</span></span>
                <div class="auth-work-status-grid" role="radiogroup" aria-labelledby="workStatusGroupLabel">
                    <label class="auth-work-card<?= $oldWorkStatus === 'experienced' ? ' is-selected' : '' ?>" for="workStatusExperienced">
                        <input type="radio" name="work_status" id="workStatusExperienced" value="experienced"<?= $oldWorkStatus === 'experienced' ? ' checked' : '' ?>>
                        <span class="auth-work-copy">
                            <span class="auth-work-title nh-d-block">I'm experienced</span>
                            <span class="auth-work-desc nh-d-block">I have work experience (excluding internships)</span>
                        </span>
                        <span class="auth-work-illus" aria-hidden="true">
                            <svg width="38" height="38" viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <circle cx="30" cy="11" r="6" fill="#e0e7ff"/>
                                <rect x="6" y="13" width="24" height="17" rx="3.5" fill="#ffffff" stroke="#1e293b" stroke-width="1.6"/>
                                <path d="M13 13V10.5C13 9.4 13.9 8.5 15 8.5H21C22.1 8.5 23 9.4 23 10.5V13" stroke="#1e293b" stroke-width="1.6" stroke-linecap="round"/>
                                <path d="M6.5 20.5H29.5" stroke="#4f46e5" stroke-width="1.4"/>
                                <rect x="15.5" y="18.5" width="5" height="4" rx="1" fill="#ffffff" stroke="#4f46e5" stroke-width="1.3"/>
                            </svg>
                        </span>
                    </label>

                    <label class="auth-work-card<?= $oldWorkStatus === 'fresher' ? ' is-selected' : '' ?>" for="workStatusFresher">
                        <input type="radio" name="work_status" id="workStatusFresher" value="fresher"<?= $oldWorkStatus === 'fresher' ? ' checked' : '' ?>>
                        <span class="auth-work-copy">
                            <span class="auth-work-title nh-d-block">I'm a fresher</span>
                            <span class="auth-work-desc nh-d-block">I am a student / haven't worked after graduation</span>
                        </span>
                        <span class="auth-work-illus" aria-hidden="true">
                            <svg width="38" height="38" viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <circle cx="29" cy="12" r="6" fill="#e0e7ff"/>
                                <path d="M8 14L20 10L32 14L20 18L8 14Z" fill="#ffffff" stroke="#1e293b" stroke-width="1.6" stroke-linejoin="round"/>
                                <path d="M12.5 16V24.5C12.5 26.8 15.8 28.5 20 28.5C24.2 28.5 27.5 26.8 27.5 24.5V16" stroke="#1e293b" stroke-width="1.6" stroke-linecap="round"/>
                                <path d="M30 15.2V23" stroke="#4f46e5" stroke-width="1.6" stroke-linecap="round"/>
                                <circle cx="30" cy="24.5" r="1.6" fill="#4f46e5"/>
                            </svg>
                        </span>
                    </label>
                </div>
                <div class="auth-field-hint" id="workStatusHint">Saves to your profile &amp; tailors matching jobs right away</div>
                <div class="form-error" id="workStatusError" hidden><i class="fas fa-exclamation-circle" aria-hidden="true"></i> <span>Please choose whether you're experienced or a fresher</span></div>
                <?php if (Validator::hasError('work_status')): ?>
                <div class="form-error"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> <?= e(Validator::getError('work_status')) ?></div>
                <?php endif; ?>
            </div>

            <!-- Contextual Details Revealed by Work Status -->
            <div id="workStatusDetailsWrap"<?= $oldWorkStatus === '' ? ' hidden' : '' ?>>
                <!-- Experience Years (Experienced only) -->
                <div class="form-group" id="expYearsGroup"<?= $oldWorkStatus === 'experienced' ? '' : ' hidden' ?>>
                    <label for="experienceYearsSelect" class="form-label">Total work experience <span class="req-star">*</span></label>
                    <select name="experience_years" id="experienceYearsSelect" class="auth-input">
                        <?php
                        $expOptions = [
                            '0.5' => 'Less than 1 year',
                            '1'   => '1 Year',
                            '2'   => '2 Years',
                            '3'   => '3 Years',
                            '4'   => '4 Years',
                            '5'   => '5 Years',
                            '7'   => '6 – 9 Years',
                            '10'  => '10+ Years',
                        ];
                        foreach ($expOptions as $val => $lbl):
                        ?>
                        <option value="<?= e($val) ?>" <?= $oldExpYears === $val ? 'selected' : '' ?>><?= e($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Resume Upload (Primary for Experienced, collapsible optional for Fresher) -->
                <div class="form-group" id="resumeFieldGroup"<?= $oldWorkStatus === 'experienced' ? '' : ' hidden' ?>>
                    <label for="candidateResumeInput" class="form-label">
                        Resume <span class="auth-opt-tag" id="resumeOptLabel">(Optional — boosts recruiter calls)</span>
                    </label>
                    <label for="candidateResumeInput" class="auth-resume-capsule">
                        <span class="auth-resume-btn">Upload Resume</span>
                        <span class="auth-resume-spec">PDF, DOC, DOCX | Max: <?= (int)$maxResumeMb ?> MB</span>
                    </label>
                    <input type="file" name="resume" id="candidateResumeInput" class="sr-only-file"
                           accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document">
                    <div class="auth-resume-chip" id="resumeSelectedChip" hidden>
                        <i class="far fa-file-alt" aria-hidden="true"></i>
                        <span class="auth-resume-chip-name" id="resumeSelectedName"></span>
                        <button type="button" class="auth-resume-clear" id="resumeClearBtn" title="Remove selected file" aria-label="Remove selected file">&times;</button>
                    </div>
                    <div class="auth-field-hint">Recruiters prefer candidates who have a resume on their profile</div>
                    <div class="form-error" id="resumeClientError" hidden><i class="fas fa-exclamation-circle" aria-hidden="true"></i> <span></span></div>
                    <?php if (Validator::hasError('resume')): ?>
                    <div class="form-error"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> <?= e(Validator::getError('resume')) ?></div>
                    <?php endif; ?>
                </div>

                <!-- Optional Resume Link for Freshers -->
                <div class="auth-optional-toggle-wrap" id="fresherResumeToggleWrap"<?= $oldWorkStatus === 'fresher' ? '' : ' hidden' ?>>
                    <button type="button" class="auth-optional-toggle" id="toggleFresherResume">
                        <span>+ Have a resume? Attach CV (Optional)</span>
                    </button>
                </div>

                <!-- Current City & Outside India (Required* for Fresher, Optional for Experienced) -->
                <div class="form-group" id="cityFieldGroup">
                    <div class="auth-label-row">
                        <label for="currentCityInput" class="form-label nh-mb-6">
                            Current city
                            <span class="req-star" id="cityReqStar"<?= $oldWorkStatus === 'fresher' ? '' : ' hidden' ?>>*</span>
                            <span class="auth-opt-tag" id="cityOptTag"<?= $oldWorkStatus === 'fresher' ? ' hidden' : '' ?>>(Optional)</span>
                        </label>
                        <label class="auth-inline-check nh-mb-6">
                            <input type="checkbox" name="outside_india" id="outsideIndiaCheck" value="1"<?= $oldOutsideInd ? ' checked' : '' ?>>
                            <span>Outside India</span>
                        </label>
                    </div>
                    <div class="auth-input-wrap">
                        <input type="text" name="current_city" id="currentCityInput"
                               class="auth-input <?= Validator::hasError('current_city') ? 'is-invalid' : '' ?>"
                               value="<?= e($oldCity) ?>"
                               placeholder="<?= $oldOutsideInd ? 'Mention your city & country' : 'Mention the city you live in' ?>"
                               maxlength="100" autocomplete="address-level2">
                    </div>
                    <div class="auth-field-hint">This helps recruiters know your location preferences</div>
                    <div class="form-error" id="currentCityError" hidden><i class="fas fa-exclamation-circle" aria-hidden="true"></i> <span>Please enter or select your current city</span></div>
                    <?php if (Validator::hasError('current_city')): ?>
                    <div class="form-error"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> <?= e(Validator::getError('current_city')) ?></div>
                    <?php endif; ?>

                    <div class="auth-suggestions-block" id="citySuggestionsBox"<?= $oldOutsideInd ? ' hidden' : '' ?>>
                        <div class="auth-suggestions-label">Suggestions:</div>
                        <div class="auth-pill-group">
                            <?php foreach ($suggestedCities as $sCity): ?>
                            <button type="button" class="auth-suggestion-pill<?= strcasecmp($oldCity, $sCity) === 0 ? ' is-active' : '' ?>" data-city="<?= e($sCity) ?>">
                                <?= e($sCity) ?>
                            </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Career Preferences Seed (Optional) -->
                <div class="auth-pref-card" id="regPrefSection">
                    <div class="auth-pref-subhead">Preferred work mode <span class="auth-opt-tag">(Optional)</span></div>
                    <div class="auth-pill-group nh-mb-14">
                        <?php
                        $workModeChoices = [
                            'any'    => 'Any Mode',
                            'remote' => 'Remote',
                            'hybrid' => 'Hybrid',
                            'onsite' => 'On-site',
                        ];
                        foreach ($workModeChoices as $wmVal => $wmLbl):
                        ?>
                        <label class="auth-choice-pill<?= $oldWorkMode === $wmVal ? ' is-active' : '' ?>">
                            <input type="radio" name="work_mode_preference" value="<?= e($wmVal) ?>"<?= $oldWorkMode === $wmVal ? ' checked' : '' ?>>
                            <span><?= e($wmLbl) ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>

                    <?php if (!empty($registerCategories)): ?>
                    <div class="auth-pref-subhead">Interested job areas <span class="auth-opt-tag">(Pick up to 5 to customize job alerts)</span></div>
                    <div class="auth-pill-group">
                        <?php foreach (array_slice($registerCategories, 0, 6) as $cat): ?>
                        <label class="auth-choice-pill">
                            <input type="checkbox" name="preferred_categories[]" value="<?= (int)$cat['id'] ?>">
                            <span><?= e($cat['name']) ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <?php if (count($registerCategories) > 6): ?>
                    <div class="auth-optional-toggle-wrap" style="margin:8px 0 0;">
                        <button type="button" class="auth-optional-toggle" data-toggle-target="moreRegCategories" aria-expanded="false" aria-controls="moreRegCategories">
                            <span>+ More job areas</span>
                        </button>
                    </div>
                    <div class="auth-pill-group auth-extra-cats" id="moreRegCategories" hidden>
                        <?php foreach (array_slice($registerCategories, 6, 12) as $cat): ?>
                        <label class="auth-choice-pill">
                            <input type="checkbox" name="preferred_categories[]" value="<?= (int)$cat['id'] ?>">
                            <span><?= e($cat['name']) ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Optional Referral Code (Progressive Disclosure) -->
            <?php if (!class_exists('ReferralService') || ReferralService::isEnabled()): ?>
            <?php $prefillRef = strtoupper(trim((string)($_GET['ref'] ?? Session::get('pending_referral_code', Validator::old('referral_code', ''))))); ?>
            <div class="auth-optional-toggle-wrap">
                <button type="button" class="auth-optional-toggle" id="toggleCandidateReferral" data-toggle-target="referralFieldGroup" aria-expanded="<?= $prefillRef !== '' ? 'true' : 'false' ?>" aria-controls="referralFieldGroup">
                    <span><?= $prefillRef !== '' ? 'Referral code applied' : '+ Have a referral code?' ?></span>
                </button>
            </div>
            <div class="form-group" id="referralFieldGroup"<?= $prefillRef !== '' ? '' : ' hidden' ?>>
                <label for="referralCode" class="form-label">Referral code <span class="auth-opt-tag">(Optional)</span></label>
                <div class="auth-input-wrap">
                    <input type="text" name="referral_code" id="referralCode" class="auth-input nh-tt-upper"
                           value="<?= e($prefillRef) ?>" placeholder="e.g. NH4K92A1" maxlength="32">
                </div>
            </div>
            <?php endif; ?>

            <!-- Job Alerts & Updates Opt-in -->
            <label class="auth-consent-row nh-mb-10">
                <input type="checkbox" name="job_updates_optin" id="jobUpdatesOptIn" value="1" checked>
                <span>Send me matching job alerts, recruiter updates &amp; career tips via Email</span>
            </label>

            <!-- Terms Agreement -->
            <label class="auth-consent-row nh-mt-8">
                <input type="checkbox" name="terms_agreed" id="termsAgreed" required checked>
                <span>I agree to the <a href="<?= url('/terms') ?>" target="_blank">Terms and Conditions</a> &amp; <a href="<?= url('/privacy') ?>" target="_blank">Privacy Policy</a> of <?= e($siteName) ?></span>
            </label>

            <!-- Bot Protection -->
            <?= CaptchaService::renderWidget('candidate_register') ?>

            <div class="auth-submit-row">
                <button type="submit" class="btn-auth-pill" id="candidateSubmitBtn" data-max-resume-mb="<?= (int)$maxResumeMb ?>">
                    Register now
                </button>
            </div>
        </form>
    </div>
</div>
