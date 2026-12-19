<?php
/**
 * Recruiter Registration - Step 2: Company / Individual Details
 * Modern Split-Screen Layout with Role Switcher & 2-Step Stepper
 */

$accountType = $_SESSION['reg_step1']['account_type'] ?? 'company';
$isCompany   = ($accountType === 'company');
$benefitVariant = 'recruiter';
$benefitTitle   = 'Organization setup';
$benefitItems   = [
    'Verified company profiles receive up to 4x more qualified applications',
    'Target talent accurately by State, District, Taluka, and Pincode',
    'Start publishing job listings immediately after verification',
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
            <span class="auth-step-badge done">&#10003; 1. Basic Details</span>
            <span class="auth-step-sep" aria-hidden="true">&rarr;</span>
            <span class="auth-step-badge active"><?= $isCompany ? '2. Company Details' : '2. Business Details' ?></span>
        </div>

        <div class="auth-card-head">
            <h1 class="auth-title"><?= $isCompany ? 'Company &amp; Location Details' : 'Business &amp; Location Details' ?></h1>
            <p class="auth-subtitle">Step 2 of 2: Set up your hiring dashboard and verify your organization</p>
        </div>

        <form class="auth-form" method="POST" action="<?= url('/register/recruiter/step2') ?>" id="recruiterStep2Form" novalidate>
            <?= csrf_field() ?>

            <!-- Section 1: Organization Details -->
            <div class="auth-form-section">
                <div class="auth-form-section-title">
                    <i class="fas fa-building"></i>
                    <span><?= $isCompany ? 'Organization Information' : 'Business Information' ?></span>
                </div>

                <?php if ($isCompany): ?>
                <!-- Hiring For -->
                <div class="form-group">
                    <label class="form-label">Hiring for <span class="nh-c-red">*</span></label>
                    <div class="hiring-for-cards">
                        <label class="hiring-card <?= (Validator::old('hiring_for', 'own_company') === 'own_company') ? 'selected' : '' ?>" for="hiringOwn">
                            <input type="radio" name="hiring_for" id="hiringOwn" value="own_company"
                                   <?= (Validator::old('hiring_for', 'own_company') === 'own_company') ? 'checked' : '' ?> required>
                            <i class="fas fa-landmark"></i>
                            <span>Your company</span>
                        </label>
                        <label class="hiring-card <?= (Validator::old('hiring_for') === 'consultancy') ? 'selected' : '' ?>" for="hiringConsultancy">
                            <input type="radio" name="hiring_for" id="hiringConsultancy" value="consultancy"
                                   <?= (Validator::old('hiring_for') === 'consultancy') ? 'checked' : '' ?>>
                            <i class="fas fa-handshake"></i>
                            <span>A consultancy</span>
                        </label>
                    </div>
                </div>

                <!-- Company / Consultancy Name -->
                <div class="form-group">
                    <label class="form-label" id="companyNameLabel" for="companyNameInput">Company name <span class="nh-c-red">*</span></label>
                    <div class="input-icon">
                        <i class="fas fa-building" id="companyNameIcon"></i>
                        <input type="text" name="company_name" id="companyNameInput"
                               class="form-control <?= Validator::hasError('company_name') ? 'is-invalid' : '' ?>"
                               value="<?= Validator::old('company_name') ?>" required autocomplete="organization">
                    </div>
                    <?php if (Validator::hasError('company_name')): ?>
                    <div class="form-error"><i class="fas fa-exclamation-circle"></i> <?= e(Validator::getError('company_name')) ?></div>
                    <?php endif; ?>
                </div>

                <!-- Industry Type -->
                <div class="form-group" id="industryGroup">
                    <label class="form-label" for="industrySelect">Industry type <span class="nh-c-red">*</span></label>
                    <div class="input-icon">
                        <i class="fas fa-industry"></i>
                        <select name="industry" id="industrySelect" class="form-control <?= Validator::hasError('industry') ? 'is-invalid' : '' ?>" required>
                            <option value="">Select industry</option>
                            <?php
                            $industries = [
                                'IT Services & Consulting',
                                'Manufacturing',
                                'Financial Services / Banking',
                                'Healthcare / Pharma',
                                'Education / EdTech',
                                'Retail / E-commerce',
                                'Construction / Real Estate',
                                'Food & Hospitality',
                                'Agriculture / Farming',
                                'Recruitment / HR Services / Staffing',
                                'Others'
                            ];
                            foreach ($industries as $ind):
                            ?>
                            <option value="<?= e($ind) ?>" <?= Validator::old('industry') === $ind ? 'selected' : '' ?>><?= e($ind) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if (Validator::hasError('industry')): ?>
                    <div class="form-error"><i class="fas fa-exclamation-circle"></i> <?= e(Validator::getError('industry')) ?></div>
                    <?php endif; ?>
                </div>

                <!-- Number of Employees -->
                <div class="form-group">
                    <label class="form-label" for="companySizeSelect">Number of employees <span class="nh-c-red">*</span></label>
                    <div class="input-icon">
                        <i class="fas fa-users"></i>
                        <select name="company_size" id="companySizeSelect" class="form-control <?= Validator::hasError('company_size') ? 'is-invalid' : '' ?>" required>
                            <option value="">Select workforce size</option>
                            <?php
                            $sizes = ['1-10','11-50','51-200','201-500','501-1000','1001-5000','5000+'];
                            foreach ($sizes as $sz):
                            ?>
                            <option value="<?= e($sz) ?>" <?= Validator::old('company_size') === $sz ? 'selected' : '' ?>>
                                <?= e($sz) ?> employees
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if (Validator::hasError('company_size')): ?>
                    <div class="form-error"><i class="fas fa-exclamation-circle"></i> <?= e(Validator::getError('company_size')) ?></div>
                    <?php endif; ?>
                </div>

                <?php else: ?>
                <!-- Individual / Proprietor -->
                <div class="form-group">
                    <label class="form-label" for="consultancyCompanyNameInput">Business / Trade Name <small class="nh-c-muted nh-fw-400">(Optional)</small></label>
                    <div class="input-icon">
                        <i class="fas fa-store"></i>
                        <input type="text" name="company_name" id="consultancyCompanyNameInput"
                               class="form-control"
                               value="<?= Validator::old('company_name') ?>">
                    </div>
                    <div style="font-size:0.75rem;color:var(--text-muted);margin-top:4px;">Leave blank if you hire under your personal name.</div>
                </div>
                <?php endif; ?>

                <!-- Designation -->
                <div class="form-group nh-mb-0">
                    <label class="form-label" for="designationInput">Your designation <span class="nh-c-red">*</span></label>
                    <div class="input-icon">
                        <i class="fas fa-id-badge"></i>
                        <input type="text" name="designation" id="designationInput"
                               class="form-control <?= Validator::hasError('designation') ? 'is-invalid' : '' ?>"
                               value="<?= Validator::old('designation') ?>" required autocomplete="organization-title">
                    </div>
                    <?php if (Validator::hasError('designation')): ?>
                    <div class="form-error"><i class="fas fa-exclamation-circle"></i> <?= e(Validator::getError('designation')) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Section 2: Registered Office & Location -->
            <div class="auth-form-section">
                <div class="auth-form-section-title">
                    <i class="fas fa-map-location-dot"></i>
                    <span>Office & Location Details</span>
                </div>

                <!-- Hierarchical Location Cascade -->
                <div class="location-cascade-container">
                    <?php
                    $locationPrefix      = 'company';
                    $showPincode         = true;
                    $showTaluka          = true;
                    $required            = true;
                    $selectedStateId     = Validator::old('company_state_id');
                    $selectedDistrictId  = Validator::old('company_district_id');
                    $selectedTalukaId    = Validator::old('company_taluka_id');
                    $selectedVillageId   = Validator::old('company_village_id');
                    $selectedVillageText = Validator::old('company_village_text');
                    $selectedPincode     = Validator::old('company_pincode');
                    include VIEWS_PATH . '/components/location-selector.php';
                    ?>
                </div>

                <!-- Company Address -->
                <div class="form-group nh-mt-14 nh-mb-0">
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                        <label class="form-label nh-mb-0" for="company_address">Registered Office Address <small class="nh-c-muted nh-fw-400">(Optional)</small></label>
                        <span class="nh-fs-115 nh-c-primary nh-fw-500"><i class="fas fa-magic"></i> Auto-fills from location</span>
                    </div>
                    <div class="nh-pos-rel">
                        <i class="fas fa-location-dot" style="position:absolute;left:14px;top:14px;color:var(--text-muted);z-index:2;pointer-events:none;"></i>
                        <textarea name="company_address"
                                  id="company_address"
                                  class="form-control"
                                  style="padding-left:42px;min-height:76px;resize:vertical;border-radius:12px;"
                                  placeholder="Floor, building, street, or landmark"><?= Validator::old('company_address') ?></textarea>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="auth-btn-row" style="margin-top: 22px;">
                <a href="<?= url('/register/recruiter?back=1') ?>" class="btn-auth-back">
                    <i class="fas fa-arrow-left" aria-hidden="true"></i>
                    <span>Back to Step 1</span>
                </a>
                <button type="submit" class="btn-auth-pill" id="step2SubmitBtn">
                    Complete Registration
                </button>
            </div>
        </form>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
// ── Hiring-for card selection & dynamic toggle ────────────────
function updateHiringFields() {
    const activeRadio = document.querySelector('input[name="hiring_for"]:checked');
    if (!activeRadio) return;
    
    const val = activeRadio.value;
    const nameLabel = document.getElementById('companyNameLabel');
    const nameInput = document.getElementById('companyNameInput');
    const nameIcon = document.getElementById('companyNameIcon');
    const industryGroup = document.getElementById('industryGroup');
    const industrySelect = document.getElementById('industrySelect');

    if (val === 'consultancy') {
        if (nameLabel) nameLabel.innerHTML = 'Consultancy name <span style="color:#ef4444">*</span>';
        if (nameInput) nameInput.placeholder = 'Enter consultancy name';
        if (nameIcon) nameIcon.className = 'fas fa-handshake';
        if (industryGroup) industryGroup.style.display = 'none';
        if (industrySelect) {
            industrySelect.value = 'Recruitment / HR Services / Staffing';
            industrySelect.required = false;
        }
    } else {
        if (nameLabel) nameLabel.innerHTML = 'Company name <span style="color:#ef4444">*</span>';
        if (nameInput) nameInput.placeholder = 'Enter registered company name';
        if (nameIcon) nameIcon.className = 'fas fa-building';
        if (industryGroup) industryGroup.style.display = 'block';
        if (industrySelect) {
            if (industrySelect.value === 'Recruitment / HR Services / Staffing') {
                industrySelect.value = '';
            }
            industrySelect.required = true;
        }
    }
}

document.querySelectorAll('.hiring-card').forEach(card => {
    const radio = card.querySelector('input[type="radio"]');
    if (!radio) return;
    radio.addEventListener('change', function () {
        document.querySelectorAll('.hiring-card').forEach(c => c.classList.remove('selected'));
        if (this.checked) card.classList.add('selected');
        updateHiringFields();
    });
});

// Run once on load
document.addEventListener('DOMContentLoaded', updateHiringFields);
updateHiringFields();
</script>
