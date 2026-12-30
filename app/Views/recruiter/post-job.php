<?php
$isEdit = $isEdit ?? false;
$actionUrl = $isEdit ? url('/recruiter/jobs/edit/' . $job['id']) : url('/recruiter/jobs/create');
$titleVal = Validator::old('title', $isEdit ? ($job['title'] ?? '') : '');
$descVal = Validator::old('description', $isEdit ? ($job['description'] ?? '') : '');
$reqVal = Validator::old('requirements', $isEdit ? ($job['requirements'] ?? '') : '');
$respVal = Validator::old('responsibilities', $isEdit ? ($job['responsibilities'] ?? '') : '');
$salaryMinVal = Validator::old('salary_min', $isEdit ? ($job['salary_min'] ?? '') : '');
$salaryMaxVal = Validator::old('salary_max', $isEdit ? ($job['salary_max'] ?? '') : '');
$expMinVal = Validator::old('experience_min', $isEdit ? ($job['experience_min'] ?? '') : '');
$expMaxVal = Validator::old('experience_max', $isEdit ? ($job['experience_max'] ?? '') : '');
$vacanciesVal = Validator::old('vacancies', $isEdit ? ($job['vacancies'] ?? 1) : 1);
$deadlineVal = Validator::old('deadline', $isEdit ? ($job['deadline'] ?? '') : '');
$qualVal = Validator::old('qualification', $isEdit ? ($job['qualification'] ?? '') : '');
$jobTypeVal = Validator::old('job_type', $isEdit ? ($job['job_type'] ?? 'full_time') : 'full_time');
$workTypeVal = Validator::old('work_type', $isEdit ? ($job['work_type'] ?? 'onsite') : 'onsite');
$catVal = Validator::old('category_id', $isEdit ? ($job['category_id'] ?? '') : '');
$benefitsVal = Validator::old('benefits', $isEdit ? ($job['benefits'] ?? '') : '');

// Convert skills JSON to comma separated
$skillsVal = '';
if ($isEdit && !empty($job['skills_required'])) {
    $skillsArr = json_decode($job['skills_required'], true);
    if (is_array($skillsArr)) {
        $skillsVal = implode(', ', $skillsArr);
    } else {
        $skillsVal = $job['skills_required'];
    }
}

// Company Details & Recruiter Autofill
$recUserMobile = $userMobile ?? (Session::get('user_mobile') ?: ($company['user_mobile'] ?? ($company['contact_phone'] ?? ($company['phone'] ?? ''))));
$compNameVal    = ($isEdit && !empty($job['company_name'])) ? $job['company_name'] : ($company['name'] ?? '');
$compContactVal = ($isEdit && !empty($job['contact_person'])) ? $job['contact_person'] : (Session::get('user_name') ?: ($company['contact_person'] ?? ($company['user_full_name'] ?? '')));
$compPhoneVal   = ($isEdit && !empty($job['contact_phone'])) ? $job['contact_phone'] : $recUserMobile;
$compEmailVal   = ($isEdit && !empty($job['contact_email'])) ? $job['contact_email'] : (Session::get('user_email') ?: ($company['user_email'] ?? ($company['email'] ?? '')));
$compAddressVal = ($isEdit && !empty($job['company_address'])) ? $job['company_address'] : ($company['address'] ?? '');

// If company address is empty, synthesize from company location hierarchy
if (empty($compAddressVal) && !$isEdit && !empty($company)) {
    $addrParts = array_filter([
        $company['village_text'] ?? ($company['city'] ?? ''),
        $company['taluka'] ?? '',
        $company['district'] ?? '',
        $company['state'] ?? '',
        $company['pincode'] ?? ''
    ]);
    if (!empty($addrParts)) {
        $compAddressVal = implode(', ', $addrParts) . ', India';
    }
}

$whatsAppVal    = $isEdit ? ($job['whatsapp_number'] ?? '') : $recUserMobile;

$kycStatus = $kycStatus ?? 'not_submitted';
?>

<div class="dashboard-header">
    <div>
        <h1 class="dashboard-title" style="font-family:var(--font-heading); font-weight:800; letter-spacing:-0.5px"><?= $isEdit ? 'Edit Job Posting' : 'Post a New Job' ?></h1>
        <p class="dashboard-subtitle nh-c-sec"><?= $isEdit ? 'Update details of your existing job listing.' : 'Create a job posting to find the best matching talent.' ?></p>
    </div>
    <a href="<?= url('/recruiter/jobs') ?>" class="btn btn-secondary nh-br-10 nh-d-iflex nh-ai-center nh-gap-8"><i class="fas fa-arrow-left"></i> Back to Jobs</a>
</div>

<div class="job-post-container dashboard-container--narrow">
    <?php $editingStatus = $isEdit ? (string)($job['status'] ?? '') : ''; ?>
    <?php if ($kycStatus !== 'approved'): ?>
        <div class="alert mb-4" role="status" style="display:flex; align-items:flex-start; justify-content:space-between; flex-wrap:wrap; gap:12px; border-radius:12px; padding:14px 18px; border:1px solid #f59e0b; background:#fffbeb; color:#92400e;">
            <div style="display:flex; align-items:flex-start; gap:10px; min-width:0; flex:1 1 260px;">
                <i class="fas fa-shield-alt" style="margin-top:3px; color:#92400e;" aria-hidden="true"></i>
                <div>
                    <strong>KYC Verification Required to Publish:</strong>
                    <span>Your verification status is currently <strong><?= e(ucwords(str_replace('_', ' ', $kycStatus))) ?></strong>. Jobs you create or update now are safely saved as <strong>Drafts</strong> and cannot go live until KYC is approved.</span>
                </div>
            </div>
            <a href="<?= url('/recruiter/approval') ?>" class="btn btn-sm" style="background:#92400e; color:#ffffff; border-radius:8px; font-weight:600; text-decoration:none; white-space:nowrap;">
                <?= $kycStatus === 'pending' ? 'View KYC Status' : 'Complete KYC' ?>
            </a>
        </div>
    <?php endif; ?>

    <?php if ($isEdit && $editingStatus === 'rejected'): ?>
        <div class="alert mb-4" role="alert" style="display:flex; align-items:flex-start; gap:12px; border-radius:12px; padding:16px 18px; border:1px solid #fca5a5; background:#fef2f2; color:#991b1b;">
            <i class="fas fa-ban" style="margin-top:3px; color:#b91c1c;" aria-hidden="true"></i>
            <div>
                <strong style="display:block; margin-bottom:4px; color:#991b1b;">Job Listing Rejected by Admin</strong>
                <div style="font-size:13.5px; line-height:1.5; color:#7f1d1d;">
                    <?php if (!empty($job['rejection_reason'])): ?>
                        <strong>Rejection Reason:</strong> <?= e((string)$job['rejection_reason']) ?>
                    <?php else: ?>
                        This job posting did not meet platform review guidelines.
                    <?php endif; ?>
                </div>
                <div style="font-size:12.5px; margin-top:6px; color:#991b1b;">
                    Update the fields below and click <strong>Resubmit Job for Review</strong> to send it back to moderation.
                </div>
            </div>
        </div>
    <?php elseif ($isEdit && $editingStatus === 'expired'): ?>
        <div class="alert mb-4" role="alert" style="display:flex; align-items:flex-start; gap:12px; border-radius:12px; padding:16px 18px; border:1px solid #fcd34d; background:#fffbeb; color:#92400e;">
            <i class="fas fa-hourglass-end" style="margin-top:3px; color:#92400e;" aria-hidden="true"></i>
            <div>
                <strong style="display:block; margin-bottom:4px; color:#92400e;">Job Listing Expired</strong>
                <div style="font-size:13.5px; line-height:1.5;">
                    <?php if (!empty($job['deadline'])): ?>
                        The application deadline passed on <strong><?= e(formatDate((string)$job['deadline'])) ?></strong>.
                    <?php else: ?>
                        This job posting has expired and is no longer accepting new applications.
                    <?php endif; ?>
                    Set a new application deadline (today or future) below and submit to renew this listing.
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty(Validator::getSessionErrors())): ?>
        <div class="alert alert-danger mb-4" role="alert" style="display:flex; align-items:flex-start; gap:12px; border-radius:12px; padding:14px 18px; border:1px solid rgba(239, 68, 68, 0.3); background:rgba(239, 68, 68, 0.08); color:var(--danger)">
            <i class="fas fa-exclamation-triangle nh-fs-18 nh-mt-2"></i>
            <div>
                <strong>Please correct the following errors:</strong>
                <ul style="margin:6px 0 0; padding-left:18px; font-size:13.5px;">
                    <?php foreach (Validator::getSessionErrors() as $field => $errs): ?>
                        <?php foreach ($errs as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>

    <form action="<?= e($actionUrl) ?>" method="POST" id="jobPostForm" data-autosave="recruiter_job_<?= $isEdit ? (int)$job['id'] : 'new' ?>" data-is-edit="<?= $isEdit ? '1' : '0' ?>" data-exp-min="<?= (float)$expMinVal ?>" data-exp-max="<?= (float)$expMaxVal ?>" data-sq-count="<?= empty($sqs) ? 0 : count($sqs) ?>">
        <?= csrf_field() ?>
        
        <!-- SECTION 1: Basic Job Detail -->
        <div class="dashboard-card mb-4" style="border-radius:16px; padding:28px; border:1px solid var(--border-color); box-shadow:0 4px 20px rgba(0,0,0,0.02)">
            <h2 style="font-family:var(--font-heading); font-size:1.15rem; font-weight:700; margin-bottom:20px; color:var(--text-primary); border-bottom:2px solid var(--primary-light); padding-bottom:8px">
                <i class="fas fa-info-circle nh-c-primary nh-mr-8"></i> Basic Job Detail
            </h2>
            
            <div class="form-group mb-4">
                <label class="form-label nh-fw-600 nh-fs-14 nh-mb-8">Job Type <span class="nh-c-danger">*</span></label>
                <div class="pill-selector nh-d-flex nh-flex-wrap nh-gap-10">
                    <?php 
                    $jobTypes = [
                        'full_time' => 'Full Time',
                        'part_time' => 'Part Time',
                        'internship' => 'Internship',
                        'contract' => 'Contract',
                        'freelance' => 'Freelance'
                    ];
                    foreach ($jobTypes as $val => $label): 
                    ?>
                        <label class="pill-option" style="
                            padding: 10px 20px;
                            border: 2px solid <?= $jobTypeVal === $val ? 'var(--primary)' : 'var(--border-color)' ?>;
                            background: <?= $jobTypeVal === $val ? 'rgba(108, 99, 255, 0.06)' : 'transparent' ?>;
                            color: <?= $jobTypeVal === $val ? 'var(--primary)' : 'var(--text-secondary)' ?>;
                            border-radius: 30px;
                            cursor: pointer;
                            font-size: 13.5px;
                            font-weight: 600;
                            transition: all 0.2s ease;
                        ">
                            <input type="radio" name="job_type" value="<?= e($val) ?>" <?= $jobTypeVal === $val ? 'checked' : '' ?> style="display:none">
                            <?= e($label) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="form-group mb-4">
                <label for="jobTitle" class="form-label nh-fw-600 nh-fs-14">Job Title <span class="nh-c-danger">*</span></label>
                <input type="text" name="title" id="jobTitle" class="form-control <?= Validator::hasError('title') ? 'is-invalid' : '' ?> nh-br-10 nh-p-12-16 nh-b-border" value="<?= $titleVal ?>" required placeholder="e.g. Senior Full Stack Engineer (PHP & React)">
                <?php if (Validator::hasError('title')): ?>
                    <div class="form-error nh-c-danger nh-fs-125 nh-mt-4"><i class="fas fa-exclamation-circle"></i> <?= e(Validator::getError('title')) ?></div>
                <?php endif; ?>
            </div>
            
            <div class="grid grid-3 gap-3 mb-4">
                <div class="form-group">
                    <label for="jobCategory" class="form-label nh-fw-600 nh-fs-14">Category <span class="nh-c-danger">*</span></label>
                    <select name="category_id" id="jobCategory" class="form-control <?= Validator::hasError('category_id') ? 'is-invalid' : '' ?> nh-br-10 nh-p-12 nh-b-border" required>
                        <option value="">Select Category</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int)$cat['id'] ?>" <?= $catVal == $cat['id'] ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (Validator::hasError('category_id')): ?>
                        <div class="form-error nh-c-danger nh-fs-125 nh-mt-4"><i class="fas fa-exclamation-circle"></i> <?= e(Validator::getError('category_id')) ?></div>
                    <?php endif; ?>
                </div>
                
                <div class="form-group">
                    <label for="workType" class="form-label nh-fw-600 nh-fs-14">Work Mode</label>
                    <select name="work_type" id="workType" class="form-control nh-br-10 nh-p-12 nh-b-border">
                        <option value="onsite" <?= $workTypeVal === 'onsite' ? 'selected' : '' ?>>On-site</option>
                        <option value="remote" <?= $workTypeVal === 'remote' ? 'selected' : '' ?>>Remote</option>
                        <option value="hybrid" <?= $workTypeVal === 'hybrid' ? 'selected' : '' ?>>Hybrid</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="vacancies" class="form-label nh-fw-600 nh-fs-14">No Of Openings <span class="nh-c-danger">*</span></label>
                    <input type="number" name="vacancies" id="vacancies" class="form-control nh-br-10 nh-p-12-16 nh-b-border" min="1" value="<?= $vacanciesVal ?>" required>
                </div>
            </div>

            <div class="form-group mb-4">
                <?php $todayIso = date('Y-m-d'); $isExpiredEdit = $isEdit && (($job['status'] ?? '') === 'expired'); ?>
                <label for="jobDeadline" class="form-label nh-fw-600 nh-fs-14">
                    Application Deadline <?= $isExpiredEdit ? '<span class="nh-c-danger">*</span>' : '<span class="nh-fs-12 nh-c-muted nh-fw-400">(Optional)</span>' ?>
                </label>
                <input type="date"
                       name="deadline"
                       id="jobDeadline"
                       class="form-control nh-br-10 nh-p-12-16 nh-b-border"
                       min="<?= e($todayIso) ?>"
                       value="<?= e((string)$deadlineVal) ?>"
                       <?= $isExpiredEdit ? 'required' : '' ?>>
                <div class="nh-fs-12 nh-c-muted nh-mt-6">
                    <?php if ($isExpiredEdit && !empty($deadlineVal) && $deadlineVal < $todayIso): ?>
                        <span style="color:#b91c1c; font-weight:600;"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> Previous deadline (<?= e((string)$deadlineVal) ?>) has passed — pick <?= e($todayIso) ?> or a later date to renew.</span>
                    <?php else: ?>
                        <i class="fas fa-calendar-alt" aria-hidden="true"></i> Job remains active through 23:59 on the deadline date and expires automatically afterward. Leave blank for no expiry date.
                    <?php endif; ?>
                </div>
            </div>

            <!-- Cascading Location Selector (2-Column Grid) -->
            <div class="mb-4" style="background:var(--bg-secondary); border-radius:14px; padding:20px 22px; border:1px solid var(--border-color)">
                <label class="form-label nh-fw-700 nh-fs-14 nh-mb-14 nh-d-flex nh-ai-center nh-gap-8">
                    <i class="fas fa-map-marker-alt nh-c-primary"></i> Job Location Details <span class="nh-c-danger">*</span>
                </label>
                <?php
                $locationPrefix      = 'job';
                $showPincode         = true;
                $showTaluka          = true;
                $selectedStateId     = Validator::old('job_state_id', (string)($isEdit ? ($job['state_id'] ?? '') : ($company['state_id'] ?? '')));
                $selectedDistrictId  = Validator::old('job_district_id', (string)($isEdit ? ($job['district_id'] ?? '') : ($company['district_id'] ?? '')));
                $selectedTalukaId    = Validator::old('job_taluka_id', (string)($isEdit ? ($job['taluka_id'] ?? '') : ($company['taluka_id'] ?? '')));
                $selectedVillageId   = Validator::old('job_village_id', (string)($isEdit ? ($job['village_id'] ?? '') : ($company['village_id'] ?? '')));
                $selectedVillageText = Validator::old('job_village_text', (string)($isEdit ? ($job['city'] ?? $job['village_text'] ?? '') : ($company['city'] ?? $company['village_text'] ?? '')));
                $selectedPincode     = Validator::old('job_pincode', (string)($isEdit ? ($job['pincode'] ?? '') : ($company['pincode'] ?? '')));
                $hasFallbackLoc      = $isEdit && empty($selectedStateId) && (!empty($job['location_text']) || !empty($job['city']));
                $required            = !$hasFallbackLoc;
                include __DIR__ . '/../components/location-selector.php';
                ?>
                <div class="form-group nh-mt-14 nh-mb-0">
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                        <label for="locationText" class="form-label nh-fw-600 nh-fs-135 nh-mb-0">Job Location Display Text <span class="nh-fs-12 nh-fw-400 nh-c-muted">(Auto-generated or custom label)</span></label>
                        <span class="nh-fs-115 nh-c-primary nh-fw-500"><i class="fas fa-magic"></i> Auto-fills from location</span>
                    </div>
                    <?php
                    $initLocText = Validator::old('location_text', $isEdit ? ($job['location_text'] ?? '') : ($compAddressVal ?: ($company['address'] ?? '')));
                    ?>
                    <input type="text" name="location_text" id="locationText" class="form-control nh-br-10 nh-p-12-16 nh-b-border"
                           value="<?= $initLocText ?>"
                           placeholder="e.g. Wagholi, Haveli, Pune, Maharashtra 412207, India"
>
                </div>
            </div>
        </div>

        <!-- SECTION 2: Candidate Requirement -->
        <div class="dashboard-card mb-4" style="border-radius:16px; padding:28px; border:1px solid var(--border-color); box-shadow:0 4px 20px rgba(0,0,0,0.02)">
            <h3 style="font-family:var(--font-heading); font-size:1.15rem; font-weight:700; margin-bottom:20px; color:var(--text-primary); border-bottom:2px solid var(--primary-light); padding-bottom:8px">
                <i class="fas fa-user-check nh-c-primary nh-mr-8"></i> Candidate Requirement
            </h3>
            
            <div class="form-group mb-4">
                <label for="expMin" class="form-label nh-fw-600 nh-fs-14 nh-mb-8">Experience Required <span class="nh-c-danger">*</span></label>
                <div class="pill-selector mb-3 nh-d-flex nh-flex-wrap nh-gap-10">
                    <label class="exp-pill-option" id="expAny" style="padding:10px 20px; border:2px solid var(--border-color); border-radius:30px; cursor:pointer; font-size:13.5px; font-weight:600;">
                        <input type="radio" name="exp_type" value="any" checked style="display:none"> Any
                    </label>
                    <label class="exp-pill-option" id="expFresher" style="padding:10px 20px; border:2px solid var(--border-color); border-radius:30px; cursor:pointer; font-size:13.5px; font-weight:600;">
                        <input type="radio" name="exp_type" value="fresher" style="display:none"> Fresher Only
                    </label>
                    <label class="exp-pill-option" id="expExperienced" style="padding:10px 20px; border:2px solid var(--border-color); border-radius:30px; cursor:pointer; font-size:13.5px; font-weight:600;">
                        <input type="radio" name="exp_type" value="experienced" style="display:none"> Experienced Only
                    </label>
                </div>
                
                <div class="exp-range-container grid grid-2 gap-2 nh-d-flex nh-gap-10 nh-ai-center" id="expRangeRow">
                    <label for="expMin" class="sr-only">Minimum experience in years</label>
                    <input type="number" step="0.5" min="0" max="70" name="experience_min" id="expMin" placeholder="Min Experience (Years)" value="<?= $expMinVal ?>" class="form-control nh-br-10 nh-p-12-16 nh-b-border nh-flex-1">
                    <span class="nh-c-muted">to</span>
                    <label for="expMax" class="sr-only">Maximum experience in years</label>
                    <input type="number" step="0.5" min="0" max="70" name="experience_max" id="expMax" placeholder="Max Experience (Years)" value="<?= $expMaxVal ?>" class="form-control nh-br-10 nh-p-12-16 nh-b-border nh-flex-1">
                </div>
                <div id="expError" style="display:none; color:#e74c3c; font-size:0.8rem; margin-top:6px; font-weight:500;"><i class="fas fa-exclamation-circle"></i> <span id="expErrorText"></span></div>
            </div>

            <?php $curSym = function_exists('currencySymbol') ? currencySymbol() : '₹'; $minSalFloor = max(0, (int)getSetting('min_job_salary', 10000)); ?>
            <div class="form-group mb-4">
                <label for="recruiterSalaryMin" class="form-label nh-fw-600 nh-fs-14 nh-mb-8">Annual Salary / CTC <span class="nh-c-danger">*</span> <span class="nh-fs-12 nh-c-muted nh-fw-400">(Per year, minimum <?= e(formatCurrency($minSalFloor, 0)) ?>)</span></label>
                <div class="nh-d-flex nh-gap-10 nh-ai-center">
                    <input type="number" name="salary_min" id="recruiterSalaryMin" placeholder="Min Annual CTC (min <?= e(formatCurrency($minSalFloor, 0)) ?>)" value="<?= $salaryMinVal ?>" min="<?= (int)$minSalFloor ?>" step="500" required class="form-control nh-br-10 nh-p-12-16 nh-b-border nh-flex-1">
                    <span class="nh-c-muted">To</span>
                    <label for="recruiterSalaryMax" class="sr-only">Maximum annual salary</label>
                    <input type="number" name="salary_max" id="recruiterSalaryMax" placeholder="Max Annual CTC (<?= e($curSym) ?>)" value="<?= $salaryMaxVal ?>" min="<?= (int)$minSalFloor ?>" step="500" required class="form-control nh-br-10 nh-p-12-16 nh-b-border nh-flex-1">
                </div>
                <div id="salaryError" style="display:none; color:#e74c3c; font-size:0.8rem; margin-top:6px; font-weight:500;"><i class="fas fa-exclamation-circle"></i> <span id="salaryErrorText"></span></div>
            </div>

            <div class="form-group mb-4">
                <label for="skills" class="form-label nh-fw-600 nh-fs-14">Skills Required <span class="nh-fs-11 nh-c-muted">(Comma separated tags)</span></label>
                <input type="text" name="skills_required" id="skills" class="form-control nh-br-10 nh-p-12-16 nh-b-border" value="<?= e($skillsVal) ?>" placeholder="e.g. PHP, Laravel, Javascript, MySQL, Vue.js">
            </div>
            
            <div class="form-group">
                <label for="qualification" class="form-label nh-fw-600 nh-fs-14">Required Education / Qualification <span class="nh-c-danger">*</span></label>
                <select name="qualification" id="qualification" class="form-control nh-br-10 nh-p-12 nh-b-border" required>
                    <option value="">Select Minimum Education Qualification</option>
                    <?php
                    $qualMatched = false;
                    foreach (getEducationList() as $eduKey => $eduLabel):
                        $isQualSel = ($qualVal !== '' && (strcasecmp($qualVal, $eduKey) === 0 || stripos($qualVal, $eduKey) !== false));
                        if ($isQualSel) $qualMatched = true;
                    ?>
                        <option value="<?= e($eduKey) ?>" <?= $isQualSel ? 'selected' : '' ?>><?= e($eduLabel) ?></option>
                    <?php endforeach; ?>
                    <?php if ($qualVal !== '' && !$qualMatched): ?>
                        <option value="<?= e((string)$qualVal) ?>" selected><?= e((string)$qualVal) ?></option>
                    <?php endif; ?>
                </select>
            </div>
        </div>

        <!-- SECTION 3: Job Info & Description -->
        <div class="dashboard-card mb-4" style="border-radius:16px; padding:28px; border:1px solid var(--border-color); box-shadow:0 4px 20px rgba(0,0,0,0.02)">
            <h3 style="font-family:var(--font-heading); font-size:1.15rem; font-weight:700; margin-bottom:20px; color:var(--text-primary); border-bottom:2px solid var(--primary-light); padding-bottom:8px">
                <i class="fas fa-file-alt nh-c-primary nh-mr-8"></i> Job Info / Job Description
            </h3>

            <div class="form-group mb-4">
                <label for="jobDesc" class="form-label nh-fw-600 nh-fs-14 nh-d-flex nh-jc-between">
                    <span>Job Description <span class="nh-c-danger">*</span></span>
                    <span id="charCountLabel" class="nh-fs-11 nh-c-muted nh-fw-400">0 characters</span>
                </label>
                <textarea name="description" id="jobDesc" rows="6" class="form-control nh-br-10 nh-p-12-16 nh-b-border" required placeholder="Write a comprehensive description of the role and overall requirements..."><?= $descVal ?></textarea>
            </div>
            
            <div class="grid grid-2 gap-3">
                <div class="form-group">
                    <label for="requirements" class="form-label nh-fw-600 nh-fs-14">Key Requirements</label>
                    <textarea name="requirements" id="requirements" rows="5" class="form-control nh-br-10 nh-p-12-16 nh-b-border" placeholder="Bullet points detailing what the candidate must have..."><?= $reqVal ?></textarea>
                </div>
                
                <div class="form-group">
                    <label for="responsibilities" class="form-label nh-fw-600 nh-fs-14">Key Responsibilities</label>
                    <textarea name="responsibilities" id="responsibilities" rows="5" class="form-control nh-br-10 nh-p-12-16 nh-b-border" placeholder="Bullet points detailing what the candidate will be doing daily..."><?= $respVal ?></textarea>
                </div>
            </div>

            <div class="form-group mt-4">
                <label for="benefits" class="form-label nh-fw-600 nh-fs-14">Benefits & Perks <span class="nh-fs-11 nh-c-muted">(Optional - e.g. Health Insurance, Flexible Hours, Work from home allowances)</span></label>
                <textarea name="benefits" id="benefits" rows="3" class="form-control nh-br-10 nh-p-12-16 nh-b-border" placeholder="Describe company benefits, allowances, and other perks offered..."><?= $benefitsVal ?></textarea>
            </div>
        </div>

        <!-- SECTION 4: Screening Questions -->
        <div class="dashboard-card mb-4" style="border-radius:16px; padding:28px; border:1px solid var(--border-color); box-shadow:0 4px 20px rgba(0,0,0,0.02)">
            <h3 style="font-family:var(--font-heading); font-size:1.15rem; font-weight:700; margin-bottom:8px; color:var(--text-primary)"><i class="fas fa-question-circle nh-c-primary nh-mr-8"></i> Pre-Screening Questions</h3>
            <p class="nh-fs-13 nh-c-muted nh-mb-20">Add questions to ask candidates during their application. Answers will be shown on their applications.</p>
            
            <div id="questionsContainer" class="nh-d-flex nh-flex-col nh-gap-16 nh-mb-16">
                <input type="hidden" name="questions_submitted" value="1">
                <?php 
                $sqs = $screeningQuestions ?? [];
                if (!empty($sqs)): 
                ?>
                    <?php foreach ($sqs as $idx => $q): ?>
                        <div class="question-row nh-bg-sec nh-b-border nh-br-12 nh-p-16 nh-pos-rel" data-index="<?= (int)$idx ?>">
                            <input type="hidden" name="questions[<?= (int)$idx ?>][id]" value="<?= (int)($q['id'] ?? 0) ?>">
                            <button type="button" class="btn-remove-question" data-csp-click="removeQuestion" data-csp-arg0-type="this" style="position:absolute; top:12px; right:12px; background:none; border:none; color:var(--danger); cursor:pointer; font-size:16px" title="Remove question" aria-label="Remove question"><i class="fas fa-times"></i></button>
                            <div class="grid grid-2 gap-2" style="margin-right:24px">
                                <div class="form-group nh-mb-0">
                                    <label for="q_text_<?= (int)$idx ?>" class="nh-fs-12 nh-fw-600 nh-mb-4 nh-d-block">Question Text</label>
                                    <input type="text" name="questions[<?= (int)$idx ?>][text]" id="q_text_<?= (int)$idx ?>" value="<?= e($q['question_text']) ?>" required placeholder="e.g. Do you have experience with PHP and MVC?" class="nh-w-100">
                                </div>
                                <div class="grid grid-2 gap-2 nh-mb-0">
                                    <div class="form-group nh-mb-0">
                                        <label for="q_type_<?= (int)$idx ?>" class="nh-fs-12 nh-fw-600 nh-mb-4 nh-d-block">Question Type</label>
                                        <select name="questions[<?= (int)$idx ?>][type]" id="q_type_<?= (int)$idx ?>" data-csp-change="toggleOptionsField" data-csp-arg0-type="this" class="nh-w-100">
                                            <option value="text" <?= $q['question_type'] === 'text' ? 'selected' : '' ?>>Text Answer</option>
                                            <option value="yesno" <?= $q['question_type'] === 'yesno' ? 'selected' : '' ?>>Yes / No</option>
                                            <option value="choice" <?= $q['question_type'] === 'choice' ? 'selected' : '' ?>>Multiple Choice</option>
                                        </select>
                                    </div>
                                    <div class="form-group" style="margin-bottom:0; display:flex; align-items:center; height:100%; padding-top:20px">
                                        <label class="nh-fs-13 nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer">
                                            <input type="checkbox" name="questions[<?= (int)$idx ?>][required]" value="1" <?= $q['is_required'] ? 'checked' : '' ?>> Required
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div class="options-container form-group" style="margin-top:12px; margin-bottom:0; display: <?= $q['question_type'] === 'choice' ? 'block' : 'none' ?>">
                                <label for="q_opts_<?= (int)$idx ?>" class="nh-fs-12 nh-fw-600 nh-mb-4 nh-d-block">Options (comma-separated)</label>
                                <?php
                                $opts = '';
                                if (!empty($q['options'])) {
                                    $optsArr = json_decode($q['options'], true);
                                    if (is_array($optsArr)) $opts = implode(', ', $optsArr);
                                }
                                ?>
                                <input type="text" name="questions[<?= (int)$idx ?>][options]" id="q_opts_<?= (int)$idx ?>" value="<?= e($opts) ?>" placeholder="e.g. 1-2 years, 3-5 years, 5+ years" class="nh-w-100">
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <button type="button" id="btnAddQuestion" class="btn btn-secondary btn-sm nh-d-iflex nh-ai-center nh-gap-8"><i class="fas fa-plus"></i> Add Screening Question</button>
        </div>

        <!-- External Apply Link (Optional) -->
        <div class="dashboard-card mb-4" style="border-radius:16px; padding:28px; border:1px solid var(--border-color); box-shadow:0 4px 20px rgba(0,0,0,0.02)">
            <h3 style="font-family:var(--font-heading); font-size:1.15rem; font-weight:700; margin-bottom:20px; color:var(--text-primary); border-bottom:2px solid var(--primary-light); padding-bottom:8px">
                <i class="fas fa-external-link-alt nh-c-primary nh-mr-8"></i> External Apply Link <span style="font-weight:400; font-size:0.8rem; color:var(--text-muted)">(Optional)</span>
            </h3>
            <div class="form-group">
                <label for="apply_url" class="form-label nh-fw-600 nh-fs-14">Apply URL</label>
                <input type="url" name="apply_url" id="apply_url" class="form-control nh-br-10 nh-p-12-16 nh-b-border" placeholder="https://your-company.com/careers/apply" value="<?= e($isEdit ? ($job['apply_url'] ?? '') : '') ?>">
                <div class="nh-fs-12 nh-c-muted nh-mt-6 nh-lh-14">
                    <i class="fas fa-info-circle"></i> If set, the "Apply" button will redirect candidates to this URL instead of the in-app application. Leave empty for regular in-app apply.
                </div>
            </div>
        </div>

        <!-- SECTION 5: About Your Company (Autofill details) -->
        <div class="dashboard-card mb-4" style="border-radius:16px; padding:28px; border:1px solid var(--border-color); box-shadow:0 4px 20px rgba(0,0,0,0.02)">
            <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid var(--primary-light); padding-bottom:8px; margin-bottom:16px;">
                <h3 style="font-family:var(--font-heading); font-size:1.15rem; font-weight:700; margin-bottom:0; color:var(--text-primary)">
                    <i class="fas fa-building nh-c-primary nh-mr-8"></i> About Your Company
                </h3>
                <span class="nh-fs-12 nh-c-primary nh-fw-600 nh-d-iflex nh-ai-center nh-gap-6">
                    <i class="fas fa-magic"></i> Smart Profile Auto-Fill
                </span>
            </div>

            <!-- Auto-fill notice banner -->
            <div style="background:rgba(79, 70, 229, 0.05); border:1px solid rgba(79, 70, 229, 0.15); border-radius:10px; padding:12px 16px; margin-bottom:20px; display:flex; align-items:center; gap:12px;">
                <i class="fas fa-bolt nh-c-primary nh-fs-16 nh-shrink-0"></i>
                <div style="font-size:12.5px; color:var(--text-secondary); line-height:1.45;">
                    <strong>Auto-Filled from Profile:</strong> Your company name, contact person, mobile number, email, and registered office address have been automatically filled from your registration profile. You may modify any detail below for this specific job posting.
                </div>
            </div>
            
            <div class="grid grid-2 gap-3 mb-4">
                <div class="form-group">
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                        <label for="compName" class="form-label nh-fw-600 nh-fs-135 nh-mb-0">Company Name <span class="nh-c-danger">*</span></label>
                        <?php if (!empty($compNameVal) && !$isEdit): ?>
                        <span style="font-size:11px; color:#047857; font-weight:600; background:rgba(16,185,129,0.1); padding:2px 8px; border-radius:12px;"><i class="fas fa-check-circle"></i> Auto-filled from profile</span>
                        <?php elseif (empty($compNameVal) && !$isEdit): ?>
                        <span class="nh-fs-11 nh-c-amber nh-fw-500"><i class="fas fa-edit"></i> Enter company name</span>
                        <?php endif; ?>
                    </div>
                    <input type="text" name="company_name" id="compName" class="form-control nh-br-10 nh-p-12-16 nh-b-border" value="<?= e($compNameVal) ?>" required>
                </div>
                
                <div class="form-group">
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                        <label for="compContact" class="form-label nh-fw-600 nh-fs-135 nh-mb-0">Contact Person Name <span class="nh-c-danger">*</span></label>
                        <?php if (!empty($compContactVal) && !$isEdit): ?>
                        <span style="font-size:11px; color:#047857; font-weight:600; background:rgba(16,185,129,0.1); padding:2px 8px; border-radius:12px;"><i class="fas fa-check-circle"></i> Auto-filled from account</span>
                        <?php elseif (empty($compContactVal) && !$isEdit): ?>
                        <span class="nh-fs-11 nh-c-amber nh-fw-500"><i class="fas fa-edit"></i> Enter contact person</span>
                        <?php endif; ?>
                    </div>
                    <input type="text" name="contact_person" id="compContact" class="form-control nh-br-10 nh-p-12-16 nh-b-border" value="<?= e($compContactVal) ?>" required>
                </div>
            </div>

            <div class="grid grid-2 gap-3 mb-4">
                <div class="form-group">
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                        <label for="compPhone" class="form-label nh-fw-600 nh-fs-135 nh-mb-0">Phone Number <span class="nh-c-danger">*</span></label>
                        <?php if (!empty($compPhoneVal) && !$isEdit): ?>
                        <span style="font-size:11px; color:#047857; font-weight:600; background:rgba(16,185,129,0.1); padding:2px 8px; border-radius:12px;"><i class="fas fa-check-circle"></i> Auto-filled from mobile</span>
                        <?php elseif (empty($compPhoneVal) && !$isEdit): ?>
                        <span class="nh-fs-11 nh-c-amber nh-fw-500"><i class="fas fa-edit"></i> Enter mobile number</span>
                        <?php endif; ?>
                    </div>
                    <input type="tel" name="contact_phone" id="compPhone" class="form-control nh-br-10 nh-p-12-16 nh-b-border" value="<?= e($compPhoneVal) ?>" required>
                </div>
                
                <div class="form-group">
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                        <label for="compEmail" class="form-label nh-fw-600 nh-fs-135 nh-mb-0">Email Id <span class="nh-c-danger">*</span></label>
                        <?php if (!empty($compEmailVal) && !$isEdit): ?>
                        <span style="font-size:11px; color:#047857; font-weight:600; background:rgba(16,185,129,0.1); padding:2px 8px; border-radius:12px;"><i class="fas fa-check-circle"></i> Auto-filled from email</span>
                        <?php elseif (empty($compEmailVal) && !$isEdit): ?>
                        <span class="nh-fs-11 nh-c-amber nh-fw-500"><i class="fas fa-edit"></i> Enter email</span>
                        <?php endif; ?>
                    </div>
                    <input type="email" name="contact_email" id="compEmail" class="form-control nh-br-10 nh-p-12-16 nh-b-border" value="<?= e($compEmailVal) ?>" required>
                </div>
            </div>

            <div class="form-group mb-4">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                    <label for="compAddress" class="form-label nh-fw-600 nh-fs-135 nh-mb-0">Job Address <span class="nh-c-danger">*</span> <small class="nh-fs-11 nh-c-muted nh-fw-400">(Address ONLY shown to registered candidates)</small></label>
                    <?php if (!empty($compAddressVal) && !$isEdit): ?>
                    <span style="font-size:11px; color:#047857; font-weight:600; background:rgba(16,185,129,0.1); padding:2px 8px; border-radius:12px;"><i class="fas fa-check-circle"></i> Auto-filled from profile</span>
                    <?php else: ?>
                    <span class="nh-fs-115 nh-c-primary nh-fw-500"><i class="fas fa-magic"></i> Auto-fills from location selector</span>
                    <?php endif; ?>
                </div>
                <textarea name="company_address" id="compAddress" rows="3" class="form-control nh-br-10 nh-p-12-16 nh-b-border" required placeholder="Enter complete office address and nearby landmark"><?= e($compAddressVal) ?></textarea>
            </div>

            <div class="grid grid-2 gap-3">
                <div class="form-group">
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                        <label for="whatsapp_number" class="form-label nh-fw-600 nh-fs-135 nh-mb-0">WhatsApp Contact <small class="nh-fs-12 nh-fw-400 nh-c-muted">(Optional)</small></label>
                        <?php if (!empty($whatsAppVal) && !$isEdit): ?>
                        <span style="font-size:11px; color:#047857; font-weight:600; background:rgba(16,185,129,0.1); padding:2px 8px; border-radius:12px;"><i class="fab fa-whatsapp"></i> Auto-filled from mobile</span>
                        <?php else: ?>
                        <span class="nh-fs-115 nh-c-muted nh-fw-400">Optional</span>
                        <?php endif; ?>
                    </div>
                    <div class="input-icon nh-pos-rel">
                        <i class="fab fa-whatsapp" style="position:absolute; left:14px; top:50%; transform:translateY(-50%); color:#25D366"></i>
                        <input type="text" name="whatsapp_number" id="whatsapp_number" class="form-control" value="<?= e($whatsAppVal) ?>" style="border-radius:10px; padding:12px 16px 12px 40px; border:1px solid var(--border-color)">
                    </div>
                </div>

                <div class="form-group nh-d-flex nh-flex-col nh-jc-center">
                    <label class="form-label nh-fw-600 nh-fs-14 nh-mb-8">Hiring Options</label>
                    <div class="nh-d-flex nh-flex-col nh-gap-10">
                        <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer">
                            <input type="hidden" name="is_urgent" value="0">
                            <input type="checkbox" name="is_urgent" value="1" <?= ($isEdit && ($job['is_urgent'] ?? 0)) ? 'checked' : '' ?> style="width:18px; height:18px; accent-color:var(--danger)">
                            <span><span style="background:#b91c1c; color:#fff; padding:2px 8px; border-radius:20px; font-size:11px; font-weight:700; margin-right:4px">🔥 URGENT</span> Urgent Hiring</span>
                        </label>
                        <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer">
                            <input type="hidden" name="is_walk_in" value="0">
                            <input type="checkbox" name="is_walk_in" value="1" <?= ($isEdit && ($job['is_walk_in'] ?? 0)) ? 'checked' : '' ?> style="width:18px; height:18px; accent-color:var(--warning)">
                            <span><span style="background:var(--warning); color:#000; padding:2px 8px; border-radius:20px; font-size:11px; font-weight:700; margin-right:4px">🚶 WALK-IN</span> Walk-in Interview</span>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <!-- COMPLIANCE BANNER & SUBMIT -->
        <div style="background:#f3f4f6; border-radius:16px; padding:24px; border:1px solid var(--border-color); margin-bottom:28px; font-size:14px; color:#374151; line-height:1.6">
            <p class="nh-mb-12">
                By submitting this job posting, I provide consent to be contacted by candidates, <?= e(siteBrandName()) ?>'s recruitment support team, and customer support via WhatsApp, SMS, phone calls, and email.
            </p>
            <p style="margin:0 0 16px">
                I understand that KYC verification is required and acknowledge the updated refund and privacy policies linked below.
            </p>
            <label style="display:flex; align-items:center; gap:10px; cursor:pointer; font-weight:600; color:#111827">
                <input type="checkbox" required checked style="width:18px; height:18px; accent-color:var(--primary)">
                <span>I agree to the <a href="<?= url('/terms') ?>" target="_blank" class="nh-c-primary" style="text-decoration:underline; font-weight:700;">Terms and Conditions</a>, <a href="<?= url('/privacy') ?>" target="_blank" class="nh-c-primary" style="text-decoration:underline; font-weight:700;">Privacy Policy</a>, and consent to be contacted as described above.</span>
            </label>
        </div>

        <!-- Anti-fraud warning banner -->
        <div style="background:#fffbeb; border:1px solid #fef3c7; border-radius:12px; padding:16px; display:flex; align-items:center; gap:12px; margin-bottom:28px">
            <i class="fas fa-exclamation-triangle" style="color:#d97706; font-size:20px"></i>
            <span class="nh-c-amber-d nh-fw-600 nh-fs-145">Asking job seeker for any kind of payment is strictly prohibited.</span>
        </div>

        <!-- Submit buttons -->
        <div class="nh-d-flex nh-gap-16 nh-ai-center nh-flex-wrap">
            <?php if ($kycStatus === 'approved'): ?>
                <?php
                    $reqJobAppr = !function_exists('getSetting') || getSetting('require_job_approval', '1') === '1';
                    $primaryLabel = 'Post job now';
                    if ($isEdit) {
                        if ($editingStatus === 'rejected') {
                            $primaryLabel = $reqJobAppr ? 'Resubmit Job for Review' : 'Republish Job Now';
                        } elseif ($editingStatus === 'expired') {
                            $primaryLabel = $reqJobAppr ? 'Renew & Resubmit Job' : 'Renew & Publish Job';
                        } elseif ($editingStatus === 'draft') {
                            $primaryLabel = $reqJobAppr ? 'Submit Draft for Review' : 'Publish Job Now';
                        } else {
                            $primaryLabel = 'Update Job Posting';
                        }
                    }
                ?>
                <button type="submit" class="btn btn-primary" style="padding:14px 36px; font-size:15px; border-radius:10px; font-weight:700" aria-label="<?= e($primaryLabel) ?>">
                    <i class="fas fa-paper-plane" aria-hidden="true"></i> <?= e($primaryLabel) ?>
                </button>
                <?php if (!$isEdit || $editingStatus === 'draft'): ?>
                    <button type="submit" name="action" value="draft" class="btn btn-secondary" style="padding:14px 24px; font-size:15px; border-radius:10px; font-weight:600">
                        <i class="fas fa-save" aria-hidden="true"></i> Save as Draft
                    </button>
                <?php endif; ?>
                <div class="nh-fs-13 nh-c-muted">
                    <?php if ($reqJobAppr): ?>
                        <i class="fas fa-shield-alt nh-c-primary" aria-hidden="true"></i> Verified account: submitted jobs go to <strong>Pending Approval</strong> before appearing live.
                    <?php else: ?>
                        <i class="fas fa-bolt" style="color:#047857;" aria-hidden="true"></i> Verified account: submitted jobs publish live immediately.
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <button type="submit" class="btn" style="background:#4b5563; color:#fff; border:none; padding:14px 36px; font-size:15px; border-radius:10px; font-weight:700; cursor:pointer">
                    <i class="fas fa-save"></i> Save as Draft (KYC Pending)
                </button>
                <div class="nh-fs-135 nh-c-muted">
                    <i class="fas fa-info-circle nh-c-primary"></i> Your job will be saved as draft until you complete <a href="<?= url('/recruiter/approval') ?>" class="nh-c-primary nh-fw-600">KYC Verification</a>.
                </div>
            <?php endif; ?>
        </div>
    </form>
</div>

<script nonce="<?= cspNonce() ?>" src="<?= asset('js/modules/post-job.js') ?>" defer></script>
