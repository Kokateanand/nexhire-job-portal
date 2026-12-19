<?php
/**
 * Admin Job Posting Form
 * Admin can post jobs on behalf of any verified company with optional external apply URL
 */
$categories = $categories ?? [];
$companies = $companies ?? [];
?>

<link rel="stylesheet" href="<?= asset('css/admin/post-job.css') ?>">

<div class="dashboard-header nh-maxw-820" style="margin: 0 auto 18px">
    <div>
        <h1 class="dashboard-title">Post a Job (Admin)</h1>
        <p class="dashboard-subtitle">Publish an immediately approved active job listing on behalf of a verified company.</p>
    </div>
</div>

<div class="admin-post-job-container">
    <!-- Notice Banner -->
    <div class="admin-badge-info">
        <div class="badge-icon"><i class="fas fa-shield-alt"></i></div>
        <div class="badge-text">
            <strong>Admin Privilege Posting:</strong> This job listing is published immediately as <strong>Active (Auto-Approved)</strong> on behalf of the selected company. You may also specify an optional external company application URL.
        </div>
    </div>

    <form action="<?= url('/admin/jobs/store') ?>" method="POST" id="adminPostJobForm">
        <?= csrf_field() ?>

        <!-- SECTION 1: Company & Basic Info -->
        <div class="form-section">
            <div class="section-title">
                <span class="section-icon"><i class="fas fa-building"></i></span>
                <span>Company & Role Info</span>
            </div>
            
            <div class="grid-2 mb-3">
                <div class="form-group">
                    <label for="adminCompanySelect" class="form-label">Hiring Company <span style="color:#b91c1c">*</span></label>
                    <select name="company_id" id="adminCompanySelect" class="form-control form-select" required>
                        <option value="">-- Choose Company --</option>
                        <?php foreach ($companies as $c): ?>
                            <option value="<?= (int)$c['id'] ?>" <?= ((string)Validator::old('company_id') === (string)$c['id']) ? 'selected' : '' ?>><?= e($c['company_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="adminCategorySelect" class="form-label">Category <span style="color:#b91c1c">*</span></label>
                    <select name="category_id" id="adminCategorySelect" class="form-control form-select" required>
                        <option value="">-- Choose Category --</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int)$cat['id'] ?>" <?= ((string)Validator::old('category_id') === (string)$cat['id']) ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group mb-3">
                <label for="adminJobTitle" class="form-label">Job Title <span style="color:#b91c1c">*</span></label>
                <input type="text" name="title" id="adminJobTitle" class="form-control" placeholder="e.g. Senior PHP / Laravel Developer" value="<?= Validator::old('title') ?>" required maxlength="200">
            </div>

            <div class="form-group mb-3">
                <label for="adminJobDescription" class="form-label">Job Description <span style="color:#b91c1c">*</span></label>
                <textarea name="description" id="adminJobDescription" class="form-control" placeholder="Provide full details regarding the role, requirements, and day-to-day work..." required><?= Validator::old('description') ?></textarea>
            </div>

            <div class="grid-2 mb-2">
                <div class="form-group">
                    <label for="adminJobRequirements" class="form-label">Key Requirements <span class="optional-hint">(Optional)</span></label>
                    <textarea name="requirements" id="adminJobRequirements" class="form-control" placeholder="Technical requirements, degrees, or certifications..."><?= Validator::old('requirements') ?></textarea>
                </div>
                <div class="form-group">
                    <label for="adminJobResponsibilities" class="form-label">Key Responsibilities <span class="optional-hint">(Optional)</span></label>
                    <textarea name="responsibilities" id="adminJobResponsibilities" class="form-control" placeholder="Key deliverables and role expectations..."><?= Validator::old('responsibilities') ?></textarea>
                </div>
            </div>
        </div>

        <!-- SECTION 2: Location (Balanced 2-Column Layout) -->
        <div class="form-section">
            <div class="section-title">
                <span class="section-icon"><i class="fas fa-map-marker-alt"></i></span>
                <span>Job Location Details</span>
            </div>
            
            <?php
            $locationPrefix      = 'job';
            $showPincode         = true;
            $showTaluka          = true;
            $required            = true;
            $selectedStateId     = Validator::old('job_state_id');
            $selectedDistrictId  = Validator::old('job_district_id');
            $selectedTalukaId    = Validator::old('job_taluka_id');
            $selectedVillageId   = Validator::old('job_village_id');
            $selectedVillageText = Validator::old('job_village_text');
            $selectedPincode     = Validator::old('job_pincode');
            include VIEWS_PATH . '/components/location-selector.php';
            ?>
            
            <div class="form-group nh-mt-14 nh-mb-0">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                    <label for="locationText" class="form-label nh-mb-0 nh-fw-600 nh-fs-135">Location Display Text <span class="nh-fs-12 nh-fw-400 nh-c-muted">(Auto-generated or custom label)</span></label>
                    <span class="nh-fs-115 nh-c-primary nh-fw-500"><i class="fas fa-magic"></i> Auto-fills from location</span>
                </div>
                <input type="text" name="location_text" id="locationText" class="form-control"
                       placeholder="e.g. Wagholi, Haveli, Pune, Maharashtra 412207, India"
                       value="<?= Validator::old('location_text') ?>">
            </div>
        </div>

        <!-- SECTION 3: Salary & Experience -->
        <div class="form-section">
            <div class="section-title">
                <span class="section-icon"><i class="fas fa-money-bill-wave"></i></span>
                <span>Salary & Experience</span>
            </div>
            
            <?php $curSym = function_exists('currencySymbol') ? currencySymbol() : '₹'; $minSalFloor = max(0, (int)getSetting('min_job_salary', 10000)); $sampleMinSal = max(1000, (int)round($minSalFloor * 1.5)); $sampleMaxSal = max(2500, (int)round($minSalFloor * 3.5)); ?>
            <div class="grid-2 mb-2">
                <div class="form-group">
                    <label for="salaryMin" class="form-label">Min Salary (<?= e($curSym) ?>) <span style="font-size:12px; color:#4338ca; font-weight:600;">(Min <?= e(formatCurrency($minSalFloor, 0)) ?>)</span></label>
                    <input type="number" name="salary_min" id="salaryMin" class="form-control" placeholder="e.g. <?= number_format($sampleMinSal, 0, '.', '') ?> (Min <?= number_format($minSalFloor) ?>)" min="<?= (int)$minSalFloor ?>" step="500" value="<?= Validator::old('salary_min') ?>">
                </div>
                <div class="form-group">
                    <label for="salaryMax" class="form-label">Max Salary (<?= e($curSym) ?>) <span class="optional-hint">(Optional)</span></label>
                    <input type="number" name="salary_max" id="salaryMax" class="form-control" placeholder="e.g. <?= number_format($sampleMaxSal, 0, '.', '') ?>" min="<?= (int)$minSalFloor ?>" step="500" value="<?= Validator::old('salary_max') ?>">
                </div>
            </div>
            <div id="salaryError" style="display:none; color:#b91c1c; font-size:0.82rem; margin-top:2px; margin-bottom:14px; font-weight:500;">
                <i class="fas fa-exclamation-circle"></i> <span id="salaryErrorText"></span>
            </div>

            <div class="form-group nh-mt-14">
                <label for="expMin" class="form-label">Experience Required <span class="optional-hint">(Years: 0 to 70)</span></label>
                <div class="exp-range-row" id="expRangeRow">
                    <input type="number" step="0.5" min="0" max="70" name="experience_min" id="expMin" aria-label="Minimum Experience in Years" placeholder="Min (e.g. 0)" class="form-control" value="<?= Validator::old('experience_min') ?>">
                    <span class="exp-range-separator">to</span>
                    <input type="number" step="0.5" min="0" max="70" name="experience_max" id="expMax" aria-label="Maximum Experience in Years" placeholder="Max (e.g. 5)" class="form-control" value="<?= Validator::old('experience_max') ?>">
                </div>
                <div id="expError" style="display:none; color:#b91c1c; font-size:0.82rem; margin-top:6px; font-weight:500;">
                    <i class="fas fa-exclamation-circle"></i> <span id="expErrorText"></span>
                </div>
            </div>
        </div>

        <!-- SECTION 4: Role Specifics & Logistics -->
        <div class="form-section">
            <div class="section-title">
                <span class="section-icon"><i class="fas fa-briefcase"></i></span>
                <span>Role Specifics & Logistics</span>
            </div>
            
            <div class="grid-3 mb-3">
                <div class="form-group">
                    <label for="adminJobType" class="form-label">Job Type</label>
                    <select id="adminJobType" name="job_type" class="form-control form-select">
                        <?php
                        $selectedJobType = Validator::old('job_type', 'full_time');
                        $jobTypes = ['full_time' => 'Full Time', 'part_time' => 'Part Time', 'contract' => 'Contract', 'internship' => 'Internship', 'freelance' => 'Freelance'];
                        foreach ($jobTypes as $jtKey => $jtLabel):
                        ?>
                        <option value="<?= e($jtKey) ?>" <?= ($selectedJobType === $jtKey) ? 'selected' : '' ?>><?= e($jtLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="adminWorkType" class="form-label">Work Type</label>
                    <select id="adminWorkType" name="work_type" class="form-control form-select">
                        <?php
                        $selectedWorkType = Validator::old('work_type', 'onsite');
                        $workTypes = ['onsite' => 'On-site', 'remote' => 'Remote', 'hybrid' => 'Hybrid'];
                        foreach ($workTypes as $wtKey => $wtLabel):
                        ?>
                        <option value="<?= e($wtKey) ?>" <?= ($selectedWorkType === $wtKey) ? 'selected' : '' ?>><?= e($wtLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="adminJobVacancies" class="form-label">Vacancies</label>
                    <input type="number" id="adminJobVacancies" name="vacancies" class="form-control" value="<?= Validator::old('vacancies', '1') ?>" min="1">
                </div>
            </div>

            <div class="grid-2 mb-3">
                <div class="form-group">
                    <label for="adminSkillsRequired" class="form-label">Skills Required <span class="optional-hint">(Comma separated)</span></label>
                    <input type="text" id="adminSkillsRequired" name="skills_required" class="form-control" placeholder="e.g. PHP, Laravel, MySQL, JavaScript" value="<?= Validator::old('skills_required') ?>">
                </div>
                <div class="form-group">
                    <label for="adminQualification" class="form-label">Education / Qualification</label>
                    <input type="text" id="adminQualification" name="qualification" class="form-control" placeholder="e.g. B.Tech, Graduate, 12th Pass" value="<?= Validator::old('qualification') ?>">
                </div>
            </div>

            <div class="grid-2 mb-3">
                <div class="form-group">
                    <label for="adminJobDeadline" class="form-label">Application Deadline</label>
                    <input type="date" id="adminJobDeadline" name="deadline" class="form-control" value="<?= Validator::old('deadline') ?>">
                </div>
                <div class="form-group">
                    <label for="adminWhatsappNumber" class="form-label">Contact / WhatsApp Number</label>
                    <input type="text" id="adminWhatsappNumber" name="whatsapp_number" class="form-control" placeholder="e.g. 9876543210" value="<?= Validator::old('whatsapp_number') ?>">
                </div>
            </div>

            <div class="form-group mb-3">
                <label for="adminJobBenefits" class="form-label">Perks & Benefits <span class="optional-hint">(Optional)</span></label>
                <textarea id="adminJobBenefits" name="benefits" class="form-control" placeholder="e.g. Health insurance, PF, transport allowance, flexible hours..." style="min-height:75px"><?= Validator::old('benefits') ?></textarea>
            </div>

            <div class="toggle-row">
                <label class="toggle-card">
                    <input type="checkbox" name="is_urgent" value="1" <?= Validator::old('is_urgent') === '1' ? 'checked' : '' ?>>
                    <span><i class="fas fa-bolt" style="color:#e67e22; margin-right:4px;"></i> Urgent Hiring</span>
                </label>
                <label class="toggle-card">
                    <input type="checkbox" name="is_walk_in" value="1" <?= Validator::old('is_walk_in') === '1' ? 'checked' : '' ?>>
                    <span><i class="fas fa-walking" style="color:#27ae60; margin-right:4px;"></i> Walk-in Interview</span>
                </label>
            </div>
        </div>

        <!-- SECTION 5: External Apply Link -->
        <div class="form-section">
            <div class="section-title">
                <span class="section-icon"><i class="fas fa-external-link-alt"></i></span>
                <span>External Application Link (Optional)</span>
            </div>
            <div class="form-group">
                <label for="applyUrlInput" class="form-label">Apply Redirect URL</label>
                <input type="url" name="apply_url" id="applyUrlInput" class="form-control" placeholder="https://company-careers.com/job/apply" value="<?= Validator::old('apply_url') ?>">
                <div class="apply-url-hint">
                    <i class="fas fa-info-circle"></i>
                    <span>If provided, candidates clicking "Apply Now" on the job page will be seamlessly redirected to this official company URL. If left empty, in-portal resume application will be used.</span>
                </div>
            </div>
        </div>

        <!-- Submit & Actions -->
        <div style="display:flex; justify-content:space-between; align-items:center; margin-top:10px; padding:0 4px;">
            <a href="<?= url('/admin/jobs') ?>" class="btn btn-outline" style="border-radius:30px; padding:12px 28px; font-weight:600; display:inline-flex; align-items:center; gap:8px;">
                <i class="fas fa-arrow-left"></i> Cancel
            </a>
            <button type="submit" class="btn btn-primary" style="border-radius:30px; padding:13px 38px; font-weight:700; font-size:15px; display:inline-flex; align-items:center; gap:10px; box-shadow:0 6px 20px rgba(108,99,255,0.35);">
                <i class="fas fa-paper-plane"></i> Publish Job Listing
            </button>
        </div>
    </form>
</div>

<script nonce="<?= cspNonce() ?>">
// Experience validation (same as recruiter form)
const expMin = document.getElementById('expMin');
const expMax = document.getElementById('expMax');
const expErrorEl = document.getElementById('expError');
const expErrorText = document.getElementById('expErrorText');

function validateExpRange() {
    const minV = parseFloat(expMin.value);
    const maxV = parseFloat(expMax.value);
    let err = '';

    if (expMin.value !== '' && minV < 0) expMin.value = 0;
    if (expMax.value !== '' && maxV < 0) expMax.value = 0;
    if (expMin.value !== '' && minV > 70) expMin.value = 70;
    if (expMax.value !== '' && maxV > 70) expMax.value = 70;

    const minFinal = parseFloat(expMin.value);
    const maxFinal = parseFloat(expMax.value);

    if (expMin.value !== '' && expMax.value !== '' && maxFinal < minFinal) {
        err = 'Max experience must be greater than or equal to min experience.';
    }

    if (err) {
        expErrorEl.style.display = 'block';
        expErrorText.textContent = err;
        expMax.style.borderColor = '#e74c3c';
    } else {
        expErrorEl.style.display = 'none';
        expErrorText.textContent = '';
        expMax.style.borderColor = 'var(--border-color)';
    }

    if (expMin.value !== '') {
        expMax.min = expMin.value;
    } else {
        expMax.min = '0';
    }
    return !err;
}

expMin.addEventListener('input', validateExpRange);
expMax.addEventListener('input', validateExpRange);
expMin.addEventListener('change', validateExpRange);
expMax.addEventListener('change', validateExpRange);

// Salary validation (dynamic min floor & max >= min)
const MIN_SALARY_FLOOR = <?= max(0, (int)getSetting('min_job_salary', 10000)) ?>;
const SALARY_CUR_SYM = <?= json_encode(function_exists('currencySymbol') ? currencySymbol() : '₹') ?>;
const salMin = document.getElementById('salaryMin');
const salMax = document.getElementById('salaryMax');
const salErrorEl = document.getElementById('salaryError');
const salErrorText = document.getElementById('salaryErrorText');

function validateSalaryRange() {
    let err = '';
    const minV = salMin.value !== '' ? parseFloat(salMin.value) : null;
    const maxV = salMax.value !== '' ? parseFloat(salMax.value) : null;

    if (MIN_SALARY_FLOOR > 0 && minV !== null && minV > 0 && minV < MIN_SALARY_FLOOR) {
        err = 'Min salary must be at least ' + SALARY_CUR_SYM + MIN_SALARY_FLOOR.toLocaleString() + '.';
    } else if (MIN_SALARY_FLOOR > 0 && maxV !== null && maxV > 0 && maxV < MIN_SALARY_FLOOR) {
        err = 'Max salary must be at least ' + SALARY_CUR_SYM + MIN_SALARY_FLOOR.toLocaleString() + '.';
    } else if (minV !== null && maxV !== null && maxV < minV) {
        err = 'Max salary must be greater than or equal to min salary.';
    }

    if (err) {
        salErrorEl.style.display = 'block';
        salErrorText.textContent = err;
        if (MIN_SALARY_FLOOR > 0 && minV !== null && minV < MIN_SALARY_FLOOR) salMin.style.borderColor = '#e74c3c';
        if (maxV !== null && ((MIN_SALARY_FLOOR > 0 && maxV < MIN_SALARY_FLOOR) || (minV !== null && maxV < minV))) salMax.style.borderColor = '#e74c3c';
    } else {
        salErrorEl.style.display = 'none';
        salErrorText.textContent = '';
        salMin.style.borderColor = 'var(--border-color)';
        salMax.style.borderColor = 'var(--border-color)';
    }

    if (minV !== null && minV >= MIN_SALARY_FLOOR) {
        salMax.min = minV;
    } else {
        salMax.min = String(MIN_SALARY_FLOOR);
    }
    return !err;
}

salMin.addEventListener('input', validateSalaryRange);
salMax.addEventListener('input', validateSalaryRange);
salMin.addEventListener('change', validateSalaryRange);
salMax.addEventListener('change', validateSalaryRange);

document.getElementById('adminPostJobForm').addEventListener('submit', function(e) {
    if (!validateExpRange()) {
        e.preventDefault();
        expMax.focus();
        return;
    }
    if (!validateSalaryRange()) {
        e.preventDefault();
        if (salMin.value !== '' && MIN_SALARY_FLOOR > 0 && parseFloat(salMin.value) < MIN_SALARY_FLOOR) {
            salMin.focus();
        } else {
            salMax.focus();
        }
        return;
    }
});
</script>
