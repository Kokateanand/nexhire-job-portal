<?php
/**
 * NexHire - Complete Professional Candidate Profile System
 * Job Seeker Dashboard Profile View
 */
$completeness = $completenessDetails ?? [
    'score'      => $completion ?? 0,
    'is_fresher' => false,
    'sections'   => [],
    'missing'    => []
];
$score = (int)($completeness['score'] ?? $completion ?? 0);
$isFresher = !empty($completeness['is_fresher']);
?>
<div class="dashboard-header nh-mb-24">
    <div>
        <h1 class="dashboard-title"><i class="fas fa-id-card nh-c-primary"></i> My Candidate Profile</h1>
        <p class="dashboard-subtitle nh-mb-8">Build a complete, verified profile to maximize discovery by top recruiters and companies.</p>
        <div class="nh-mt-6">
            <?= !empty($profile['updated_at']) ? lastUpdatedDate($profile['updated_at'], 'M j, Y') : '<span class="nh-fs-12 nh-c-muted">Profile not updated yet</span>' ?>
        </div>
    </div>
    <div class="profile-progress-badge" style="display:inline-flex; align-items:center; gap:12px; flex-shrink:0; width:auto; max-width:100%; flex-wrap:wrap; background:var(--bg-glass); padding:10px 18px; border-radius:14px; border:1px solid var(--border-color); box-shadow: 0 4px 12px rgba(0,0,0,0.05);">
        <span class="nh-fs-14 nh-c-muted nh-fw-500" style="white-space:nowrap; flex-shrink:0;">Profile Strength:</span>
        <strong style="white-space:nowrap; flex-shrink:0; color:<?= $score >= 80 ? 'var(--badge-success-text, #065F46)' : ($score >= 50 ? 'var(--badge-primary-text, #4338CA)' : 'var(--badge-warning-text, #92400E)') ?>; font-size:16px;"><?= (int)$score ?>%</strong>
        <div class="nh-bg-input nh-br-6 nh-ov-hidden nh-b-border" style="width:110px; min-width:90px; height:10px; flex-shrink:0;">
            <div style="width:<?= (int)$score ?>%; height:100%; background:linear-gradient(90deg, var(--primary), <?= $score >= 80 ? '#10b981' : 'var(--accent)' ?>); border-radius:5px; transition: width 0.4s ease;"></div>
        </div>
    </div>
</div>

<!-- Dynamic Profile Completeness Hero Widget -->
<div class="glass-card mb-4" style="padding: 20px 24px; border-radius: 16px; border: 1px solid var(--border-color); background: linear-gradient(135deg, rgba(99, 102, 241, 0.04), rgba(168, 85, 247, 0.04));">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12 nh-mb-16">
        <div class="nh-d-flex nh-ai-center nh-gap-10">
            <div style="width:36px; height:36px; border-radius:50%; background:<?= $score >= 80 ? 'rgba(16,185,129,0.15)' : 'rgba(99,102,241,0.15)' ?>; display:flex; align-items:center; justify-content:center; color:<?= $score >= 80 ? '#10b981' : 'var(--primary)' ?>;">
                <i class="fas <?= $score >= 80 ? 'fa-check-circle' : 'fa-chart-line' ?>"></i>
            </div>
            <div>
                <h2 class="nh-fs-16 nh-m-0 nh-ff-heading">
                    <?= $score >= 100 ? 'All-Star Profile (100% Complete)' : ($score >= 80 ? 'Strong Profile — Excellent Visibility' : 'Profile Optimization in Progress') ?>
                </h2>
                <span class="nh-fs-125 nh-c-muted">
                    <?= $isFresher ? 'Fresher track enabled: projects & certifications count towards full 100% rating.' : 'Profiles above 80% receive up to 4x more recruiter profile visits.' ?>
                </span>
            </div>
        </div>

        <?php if (!empty($completeness['missing'])): ?>
            <span class="nh-fs-13 nh-c-muted nh-fw-500">
                <?= count($completeness['missing']) ?> recommended step(s) remaining
            </span>
        <?php endif; ?>
    </div>

    <?php if (!empty($completeness['missing'])): ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr)); gap: 12px;">
            <?php foreach (array_slice($completeness['missing'], 0, 3) as $tip): ?>
                <div class="nh-bg-card nh-b-border nh-br-10 nh-p-12-16 nh-d-flex nh-jc-between nh-ai-center nh-gap-10">
                    <div>
                        <strong class="nh-fs-13 nh-d-block nh-c-text"><?= e($tip['title']) ?></strong>
                        <span class="nh-fs-12 nh-c-muted"><?= e($tip['description']) ?></span>
                    </div>
                    <button type="button" class="btn btn-ghost btn-sm nav-to-tab nh-shrink-0 nh-ws-nowrap nh-fs-115 nh-p-4-10 nh-c-primary nh-b-border" data-target="<?= e($tip['tab']) ?>">
                        +<?= (int)$tip['points'] ?>% <i class="fas fa-arrow-right" style="font-size: 9px; margin-left: 2px;"></i>
                    </button>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<div class="grid grid-3 gap-3">
    <!-- Left Column: Avatar, Resume & Section Tabs -->
    <div class="grid-col-1">
        <!-- Avatar Card -->
        <div class="dashboard-card text-center mb-3 nh-br-14">
            <div class="profile-avatar-container nh-pos-rel nh-square-130 nh-mx-auto nh-mb-16">
                <div class="profile-photo-wrapper" id="seekerAvatarWrapper" style="width:100%; height:100%; border-radius:50%; overflow:hidden; border:3px solid var(--primary); display:flex; align-items:center; justify-content:center; background:var(--bg-input)">
                    <?php if (!empty($user['profile_photo'])): ?>
                        <img loading="lazy" decoding="async" src="<?= e(asset('uploads/' . $user['profile_photo'])) ?>" alt="Avatar" width="130" height="130" class="nh-w-100 nh-h-100 nh-obj-cover">
                    <?php else: ?>
                        <span style="font-size:42px; font-weight:700; color:var(--primary); font-family:var(--font-display)"><?= e(getInitials(Session::get('user_name', 'U'))) ?></span>
                    <?php endif; ?>
                </div>
            </div>
            
            <div id="seekerAvatarActions" class="nh-d-flex nh-jc-center nh-gap-8 nh-mb-16">
                <form action="<?= url('/seeker/profile/photo') ?>" method="POST" enctype="multipart/form-data" id="photoUploadForm" class="nh-d-iblock">
                    <?= csrf_field() ?>
                    <label for="photoInput" class="btn btn-ghost btn-sm nh-cur-pointer nh-d-iflex nh-ai-center nh-gap-6 nh-fs-12 nh-p-6-12 nh-br-6 nh-bg-sec nh-b-border nh-c-text">
                        <i class="fas fa-camera"></i> Photo
                    </label>
                    <input type="file" name="photo" id="photoInput" accept="image/*" style="display:none">
                </form>
                <form action="<?= url('/seeker/profile/photo/remove') ?>" method="POST" id="photoRemoveForm" style="display: <?= !empty($user['profile_photo']) ? 'inline-block' : 'none' ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-ghost btn-sm" style="display:inline-flex; align-items:center; gap:6px; font-size:12px; padding:6px 12px; border-radius:6px; background:rgba(220,53,69,0.1); border:1px solid rgba(220,53,69,0.2); color:#ff4d4d">
                        <i class="far fa-trash-alt"></i> Remove
                    </button>
                </form>
            </div>
            
            <h3 style="margin-bottom:4px; font-size:17px; font-family:var(--font-display)"><?= e(Session::get('user_name')) ?></h3>
            <p style="color:var(--text-muted); font-size:13.5px; margin-bottom:14px; line-height: 1.3;"><?= e($profile['profile_headline'] ?? 'Professional Candidate') ?></p>
            
            <hr style="border:0; border-top:1px solid var(--border-color); margin-bottom:16px">
            
            <!-- Resume CV Box -->
            <div class="resume-box nh-ta-left">
                <h4 style="margin-bottom:10px; font-size:12.5px; text-transform:uppercase; letter-spacing:0.8px; color:var(--text-muted); display:flex; justify-content:space-between; align-items:center;">
                    <span>Resume Document</span>
                    <?php if (!empty($profile['resume_path'])): ?>
                        <span class="nh-c-green nh-fs-11 nh-fw-600"><i class="fas fa-check-circle"></i> Uploaded</span>
                    <?php endif; ?>
                </h4>
                <?php if (!empty($profile['resume_path'])): ?>
                    <div class="uploaded-resume nh-d-flex nh-ai-center nh-jc-between nh-bg-glass nh-p-8-12 nh-br-8 nh-mb-10 nh-b-border">
                        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-ov-hidden">
                            <i class="far fa-file-pdf" style="font-size:20px; color:#FF4A5A; flex-shrink:0"></i>
                            <span class="nh-fs-125 nh-text-ellipsis nh-ov-hidden nh-ws-nowrap"><?= e($profile['resume_original_name'] ?? 'Resume.pdf') ?></span>
                        </div>
                        <div class="nh-d-flex nh-gap-4">
                            <a href="<?= e(url('/resume/download/' . basename($profile['resume_path']))) ?>" target="_blank" class="btn btn-ghost btn-sm nh-p-4-8" title="Download Resume"><i class="fas fa-download"></i></a>
                            <form action="<?= url('/seeker/profile/resume/remove') ?>" method="POST" class="nh-d-inline" data-confirm="Remove your uploaded resume?">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-ghost btn-sm nh-p-4-8 nh-c-danger" title="Remove Resume"><i class="far fa-trash-alt"></i></button>
                            </form>
                        </div>
                    </div>
                <?php else: ?>
                    <div style="background:var(--bg-input); padding:10px; border-radius:8px; border:1px dashed var(--border-color); text-align:center; margin-bottom:10px">
                        <p class="nh-fs-12 nh-c-muted nh-mb-0">No resume document uploaded</p>
                    </div>
                <?php endif; ?>
                
                <form action="<?= url('/seeker/profile/resume') ?>" method="POST" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <div class="form-group nh-mb-0">
                        <label for="resumeInput" class="btn btn-secondary btn-block nh-cur-pointer nh-d-block nh-ta-center nh-fs-13 nh-p-8">
                            <i class="fas fa-upload"></i> <?= !empty($profile['resume_path']) ? 'Replace Resume' : 'Upload Resume' ?>
                        </label>
                        <input type="file" name="resume" id="resumeInput" accept=".pdf,.doc,.docx" style="display:none" data-auto-submit="1">
                        <span style="font-size:11px; color:var(--text-muted); display:block; margin-top:5px; text-align:center">PDF, DOC, DOCX up to <?= function_exists('getMaxResumeMb') ? getMaxResumeMb() : 5 ?>MB</span>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Tab Navigation Menu -->
        <div class="dashboard-card nh-p-8 nh-br-14">
            <ul class="profile-tabs nh-list-none nh-p-0 nh-m-0" role="tablist" aria-label="Profile Sections">
                <li class="profile-tab active nh-p-10-14 nh-br-8 nh-cur-pointer nh-d-flex nh-ai-center nh-gap-10 nh-tr-200 nh-mb-2" role="tab" tabindex="0" aria-selected="true" aria-controls="tab-personal" data-tab="personal">
                    <i class="fas fa-user nh-w-18 nh-ta-center nh-c-primary"></i>
                    <strong class="nh-fs-135">Personal Details</strong>
                </li>
                <li class="profile-tab nh-p-10-14 nh-br-8 nh-cur-pointer nh-d-flex nh-ai-center nh-gap-10 nh-tr-200 nh-mb-2" role="tab" tabindex="0" aria-selected="false" aria-controls="tab-about" data-tab="about">
                    <i class="fas fa-pen-fancy nh-w-18 nh-ta-center nh-c-accent"></i>
                    <strong class="nh-fs-135">Headline & Bio</strong>
                </li>
                <li class="profile-tab nh-p-10-14 nh-br-8 nh-cur-pointer nh-d-flex nh-ai-center nh-gap-10 nh-tr-200 nh-mb-2" role="tab" tabindex="0" aria-selected="false" aria-controls="tab-skills" data-tab="skills">
                    <i class="fas fa-tools" style="width:18px; text-align:center; color:var(--info)"></i>
                    <strong class="nh-fs-135">Key Skills (<?= count($skills) ?>)</strong>
                </li>
                <li class="profile-tab nh-p-10-14 nh-br-8 nh-cur-pointer nh-d-flex nh-ai-center nh-gap-10 nh-tr-200 nh-mb-2" role="tab" tabindex="0" aria-selected="false" aria-controls="tab-education" data-tab="education">
                    <i class="fas fa-graduation-cap nh-w-18 nh-ta-center nh-c-green"></i>
                    <strong class="nh-fs-135">Education (<?= count($education) ?>)</strong>
                </li>
                <li class="profile-tab nh-p-10-14 nh-br-8 nh-cur-pointer nh-d-flex nh-ai-center nh-gap-10 nh-tr-200 nh-mb-2" role="tab" tabindex="0" aria-selected="false" aria-controls="tab-experience" data-tab="experience">
                    <i class="fas fa-briefcase nh-w-18 nh-ta-center nh-c-warning"></i>
                    <strong class="nh-fs-135">Work Experience (<?= count($experience) ?>)</strong>
                </li>
                <li class="profile-tab nh-p-10-14 nh-br-8 nh-cur-pointer nh-d-flex nh-ai-center nh-gap-10 nh-tr-200 nh-mb-2" role="tab" tabindex="0" aria-selected="false" aria-controls="tab-projects" data-tab="projects">
                    <i class="fas fa-project-diagram" style="width:18px; text-align:center; color:#8b5cf6"></i>
                    <strong class="nh-fs-135">Projects & Portfolio (<?= count($projects) ?>)</strong>
                </li>
                <li class="profile-tab nh-p-10-14 nh-br-8 nh-cur-pointer nh-d-flex nh-ai-center nh-gap-10 nh-tr-200 nh-mb-2" role="tab" tabindex="0" aria-selected="false" aria-controls="tab-certifications" data-tab="certifications">
                    <i class="fas fa-certificate nh-w-18 nh-ta-center nh-c-amber"></i>
                    <strong class="nh-fs-135">Certifications (<?= count($certifications) ?>)</strong>
                </li>
                <li class="profile-tab nh-p-10-14 nh-br-8 nh-cur-pointer nh-d-flex nh-ai-center nh-gap-10 nh-tr-200 nh-mb-2" role="tab" tabindex="0" aria-selected="false" aria-controls="tab-languages" data-tab="languages">
                    <i class="fas fa-language" style="width:18px; text-align:center; color:#06b6d4"></i>
                    <strong class="nh-fs-135">Languages (<?= count($languages) ?>)</strong>
                </li>
                <li class="profile-tab nh-p-10-14 nh-br-8 nh-cur-pointer nh-d-flex nh-ai-center nh-gap-10 nh-tr-200 nh-mb-2" role="tab" tabindex="0" aria-selected="false" aria-controls="tab-achievements" data-tab="achievements">
                    <i class="fas fa-award" style="width:18px; text-align:center; color:#ec4899"></i>
                    <strong class="nh-fs-135">Achievements (<?= count($achievements) ?>)</strong>
                </li>
                <li class="profile-tab nh-p-10-14 nh-br-8 nh-cur-pointer nh-d-flex nh-ai-center nh-gap-10 nh-tr-200 nh-mb-2" role="tab" tabindex="0" aria-selected="false" aria-controls="tab-preferences" data-tab="preferences">
                    <i class="fas fa-sliders-h nh-w-18 nh-ta-center nh-c-primary"></i>
                    <strong class="nh-fs-135">Career Preferences</strong>
                </li>
                <li class="profile-tab nh-p-10-14 nh-br-8 nh-cur-pointer nh-d-flex nh-ai-center nh-gap-10 nh-tr-200" role="tab" tabindex="0" aria-selected="false" aria-controls="tab-privacy" data-tab="privacy">
                    <i class="fas fa-user-shield nh-w-18 nh-ta-center nh-c-red"></i>
                    <strong class="nh-fs-135">Privacy & Visibility</strong>
                </li>
            </ul>
        </div>
    </div>
    
    <!-- Right Column: Tabs Content -->
    <div class="grid-col-2">
        <!-- 1. Tab: Personal Details & Location -->
        <div class="tab-content-panel active" id="tab-personal">
            <div class="dashboard-card">
                <div class="dashboard-card-header nh-mb-18">
                    <h3 class="dashboard-card-title">Personal & Contact Details</h3>
                </div>
                <form action="<?= url('/seeker/profile/personal') ?>" method="POST" data-autosave="seeker_profile_personal">
                    <?= csrf_field() ?>
                    <input type="hidden" name="expected_updated_at" value="<?= e($profile['updated_at'] ?? '') ?>">
                    <div class="grid grid-2 gap-2">
                        <div class="form-group">
                            <label for="fullName">Full Name <span class="nh-c-danger">*</span></label>
                            <input type="text" name="full_name" id="fullName" value="<?= e($user['full_name'] ?? '') ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="emailReadOnly">Registered Email</label>
                            <input type="email" id="emailReadOnly" value="<?= e($user['email'] ?? '') ?>" readonly style="background:var(--bg-secondary); opacity:0.85;">
                        </div>
                    </div>
                    
                    <div class="grid grid-3 gap-2">
                        <div class="form-group">
                            <label for="dob">Date of Birth <span class="nh-c-danger">*</span></label>
                            <input type="date" name="date_of_birth" id="dob" value="<?= e($profile['date_of_birth'] ?? '') ?>" required>
                            <span id="dobError" style="color:var(--danger); font-size:12px; display:none; margin-top:4px"></span>
                        </div>
                        <div class="form-group">
                            <label for="gender">Gender <span class="nh-c-danger">*</span></label>
                            <select name="gender" id="gender" required>
                                <option value="">Select Gender</option>
                                <option value="male" <?= ($profile['gender'] ?? '') === 'male' ? 'selected' : '' ?>>Male</option>
                                <option value="female" <?= ($profile['gender'] ?? '') === 'female' ? 'selected' : '' ?>>Female</option>
                                <option value="other" <?= ($profile['gender'] ?? '') === 'other' ? 'selected' : '' ?>>Other</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="totalExpYears">Total Experience (Years)</label>
                            <?php $expValDisplay = isset($profile['total_experience_years']) && $profile['total_experience_years'] !== '' ? (string)$profile['total_experience_years'] : ''; ?>
                            <input type="number" step="0.5" min="0" max="70" name="total_experience_years" id="totalExpYears" value="<?= e($expValDisplay) ?>" placeholder="0 for Fresher">
                            <span class="nh-fs-11 nh-c-muted nh-d-block nh-mt-3">Set `0` for Fresher or years of experience</span>
                        </div>
                    </div>

                    <?php $pCurCodeTop = function_exists('currencyCode') ? currencyCode() : 'INR'; $pCurSymTop = function_exists('currencySymbol') ? currencySymbol() : '₹'; ?>
                    <div class="grid grid-3 gap-2 nh-mt-10">
                        <div class="form-group">
                            <label for="currentCompany">Current Company</label>
                            <input type="text" name="current_company" id="currentCompany" maxlength="150" value="<?= e($profile['current_company'] ?? '') ?>" placeholder="e.g. Infosys / Self-employed">
                        </div>
                        <div class="form-group">
                            <label for="currentDesignation">Current Designation</label>
                            <input type="text" name="current_designation" id="currentDesignation" maxlength="150" value="<?= e($profile['current_designation'] ?? '') ?>" placeholder="e.g. Software Engineer">
                        </div>
                        <div class="form-group">
                            <label for="currentSalary">Current Salary (<?= e($pCurCodeTop === 'INR' ? 'LPA' : ($pCurSymTop . ' ' . $pCurCodeTop . ' / yr')) ?>)</label>
                            <input type="number" step="<?= $pCurCodeTop === 'INR' ? '0.1' : '100' ?>" min="0" name="current_salary" id="currentSalary" value="<?= e($profile['current_salary'] ?? '') ?>" placeholder="<?= $pCurCodeTop === 'INR' ? 'e.g. 6.5' : 'e.g. 65000' ?>">
                        </div>
                    </div>

                    <h4 style="margin:20px 0 12px; font-size:15px; font-family:var(--font-display)">Location Hierarchy</h4>
                    <?php
                    $isOutsideIndiaProfile = strtolower(trim((string)($profile['country'] ?? 'India'))) === 'outside india';
                    $selectedCountryVal = $isOutsideIndiaProfile ? 'Outside India' : 'India';
                    ?>
                    <div class="form-group nh-mb-14">
                        <label for="profileCountrySelect">Location Country</label>
                        <select name="country" id="profileCountrySelect" class="form-control nh-maxw-280" >
                            <option value="India" <?= $selectedCountryVal === 'India' ? 'selected' : '' ?>>India</option>
                            <option value="Outside India" <?= $selectedCountryVal === 'Outside India' ? 'selected' : '' ?>>Outside India</option>
                        </select>
                        <?php if ($isOutsideIndiaProfile && !empty($profile['city'])): ?>
                        <div class="nh-fs-12 nh-c-muted nh-mt-4">Registered international city: <strong><?= e($profile['city']) ?></strong> (Indian State/District optional)</div>
                        <?php endif; ?>
                    </div>
                    <button type="button" class="auto-detect-btn nh-mb-14" id="detectLocationBtn">
                        <i class="fas fa-crosshairs"></i> Auto-Detect My Location
                    </button>

                    <?php
                    $locationPrefix      = '';
                    $required            = false;
                    $showTaluka          = true;
                    $showPincode         = true;
                    $selectedStateId     = Validator::old('state_id', $profile['state_id'] ?? '');
                    $selectedDistrictId  = Validator::old('district_id', $profile['district_id'] ?? '');
                    $selectedTalukaId    = Validator::old('taluka_id', $profile['taluka_id'] ?? '');
                    $selectedVillageId   = Validator::old('village_id', $profile['village_id'] ?? '');
                    $selectedVillageText = Validator::old('village_text', $profile['city'] ?? '');
                    $selectedPincode     = Validator::old('pincode', $profile['pincode'] ?? '');
                    
                    include VIEWS_PATH . '/components/location-selector.php';
                    ?>

                    <div class="form-group nh-mt-14">
                        <label class="form-label" for="address">Street Address / Landmark</label>
                        <textarea name="address" id="address" class="form-control" rows="2" placeholder="House/Flat number, building, road name..."><?= Validator::old('address', $profile['address'] ?? '') ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary nh-mt-10"><i class="fas fa-save"></i> Save Personal Details</button>
                </form>
            </div>
        </div>

        <!-- 2. Tab: Headline, Bio & Social Links -->
        <div class="tab-content-panel" id="tab-about" style="display:none">
            <div class="dashboard-card">
                <div class="dashboard-card-header nh-mb-18">
                    <h3 class="dashboard-card-title">Professional Headline, About & Links</h3>
                </div>
                <form action="<?= url('/seeker/profile/personal') ?>" method="POST" data-autosave="seeker_profile_about">
                    <?= csrf_field() ?>
                    <input type="hidden" name="expected_updated_at" value="<?= e($profile['updated_at'] ?? '') ?>">
                    <div class="form-group">
                        <label for="headline">Professional Headline <span class="nh-c-danger">*</span></label>
                        <input type="text" name="profile_headline" id="headline" placeholder="e.g. Senior Full-Stack PHP Developer | 5+ Yrs exp | Cloud Architect" value="<?= e($profile['profile_headline'] ?? '') ?>" required>
                        <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">A concise 1-line summary that recruiters see on candidate cards.</span>
                    </div>

                    <div class="form-group">
                        <label for="summary">Professional Summary / Bio <span class="nh-c-danger">*</span></label>
                        <textarea name="profile_summary" id="summary" rows="5" placeholder="Highlight your career background, core competencies, major technical accomplishments, and what you are looking for..." required><?= e($profile['profile_summary'] ?? '') ?></textarea>
                    </div>

                    <h4 style="margin:20px 0 12px; font-size:15px; font-family:var(--font-display)">Online Presence & Profiles</h4>
                    <div class="grid grid-3 gap-2">
                        <div class="form-group">
                            <label for="portfolioUrl"><i class="fas fa-globe"></i> Portfolio URL</label>
                            <input type="url" name="portfolio_url" id="portfolioUrl" placeholder="https://yourportfolio.dev" value="<?= e($profile['portfolio_url'] ?? $user['website_url'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label for="linkedinUrl"><i class="fab fa-linkedin"></i> LinkedIn URL</label>
                            <input type="url" name="linkedin_url" id="linkedinUrl" placeholder="https://linkedin.com/in/username" value="<?= e($profile['linkedin_url'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label for="githubUrl"><i class="fab fa-github"></i> GitHub URL</label>
                            <input type="url" name="github_url" id="githubUrl" placeholder="https://github.com/username" value="<?= e($profile['github_url'] ?? $user['github_url'] ?? '') ?>">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary nh-mt-10"><i class="fas fa-save"></i> Save Headline & Links</button>
                </form>
            </div>
        </div>

        <!-- 3. Tab: Key Skills -->
        <div class="tab-content-panel" id="tab-skills" style="display:none">
            <div class="dashboard-card">
                <div class="dashboard-card-header nh-mb-18">
                    <h3 class="dashboard-card-title">Key Skills & Competencies</h3>
                </div>
                <form action="<?= url('/seeker/profile/skills') ?>" method="POST" id="skillsForm">
                    <?= csrf_field() ?>
                    <p class="nh-fs-14 nh-c-muted nh-mb-16">
                        Add your core technical and professional skills with proficiency levels. Verified skills obtained through <?= e(function_exists('siteBrandName') ? siteBrandName() : 'our') ?> Skill Assessments receive priority badge ranking.
                    </p>
                    
                    <div id="skillsContainer" class="nh-d-flex nh-flex-col nh-gap-10 nh-mb-18">
                        <?php if (empty($skills)): ?>
                            <div class="skill-row grid grid-3 gap-2 align-items-center" style="grid-template-columns: 1fr 1fr auto">
                                <div class="form-group nh-mb-0">
                                    <input type="text" name="skill_name[]" placeholder="e.g. PHP / React / MySQL / Cloud" required>
                                </div>
                                <div class="form-group nh-mb-0">
                                    <select name="skill_level[]">
                                        <option value="beginner">Beginner</option>
                                        <option value="intermediate" selected>Intermediate</option>
                                        <option value="advanced">Advanced</option>
                                        <option value="expert">Expert</option>
                                    </select>
                                </div>
                                <button type="button" class="btn btn-ghost remove-skill nh-p-10 nh-c-danger" aria-label="Delete"><i class="fas fa-trash"></i></button>
                            </div>
                        <?php else: ?>
                            <?php foreach ($skills as $skill): ?>
                                <div class="skill-row grid grid-3 gap-2 align-items-center" style="grid-template-columns: 1fr 1fr auto">
                                    <div class="form-group nh-mb-0 nh-d-flex nh-ai-center nh-gap-8">
                                        <input type="text" name="skill_name[]" value="<?= e($skill['skill_name']) ?>" required <?= ($skill['is_verified'] ?? 0) ? 'readonly' : '' ?>>
                                        <?php if ($skill['is_verified'] ?? 0): ?>
                                            <i class="fas fa-check-circle" style="color:#00d9a5; font-size:18px; flex-shrink:0" title="Verified Skill Badge"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div class="form-group nh-mb-0">
                                        <select name="skill_level[]" <?= ($skill['is_verified'] ?? 0) ? 'style="pointer-events:none; opacity:0.8"' : '' ?>>
                                            <option value="beginner" <?= $skill['proficiency_level'] === 'beginner' ? 'selected' : '' ?>>Beginner</option>
                                            <option value="intermediate" <?= $skill['proficiency_level'] === 'intermediate' ? 'selected' : '' ?>>Intermediate</option>
                                            <option value="advanced" <?= $skill['proficiency_level'] === 'advanced' ? 'selected' : '' ?>>Advanced</option>
                                            <option value="expert" <?= $skill['proficiency_level'] === 'expert' ? 'selected' : '' ?>>Expert</option>
                                        </select>
                                    </div>
                                    <button type="button" class="btn btn-ghost remove-skill" style="padding:10px; color:var(--danger)" <?= ($skill['is_verified'] ?? 0) ? 'disabled style="opacity:0.5"' : '' ?>><i class="fas fa-trash"></i></button>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    
                    <button type="button" class="btn btn-secondary nh-mr-8" id="addSkillBtn">
                        <i class="fas fa-plus"></i> Add Another Skill
                    </button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Save Skills
                    </button>
                </form>
            </div>
        </div>

        <!-- 4. Tab: Education -->
        <div class="tab-content-panel" id="tab-education" style="display:none">
            <div class="dashboard-card mb-3">
                <div class="dashboard-card-header nh-mb-16">
                    <h3 class="dashboard-card-title">Education History</h3>
                </div>
                
                <?php if (empty($education)): ?>
                    <div class="empty-state" style="padding:30px 20px; text-align:center;">
                        <div class="empty-state-icon"><i class="fas fa-graduation-cap nh-fs-36 nh-c-muted"></i></div>
                        <h4 class="nh-mt-10">No education history listed</h4>
                        <p class="nh-c-muted nh-fs-13">Add your degrees, diplomas, or certificates below.</p>
                    </div>
                <?php else: ?>
                    <div class="nh-d-flex nh-flex-col nh-gap-12 nh-mb-16">
                        <?php foreach ($education as $edu): ?>
                            <div class="nh-p-14 nh-b-border nh-br-10 nh-bg-glass nh-d-flex nh-jc-between nh-ai-start">
                                <div>
                                    <h4 class="nh-mb-4 nh-fs-15"><?= e($edu['degree']) ?><?= !empty($edu['field_of_study']) ? ' in ' . e($edu['field_of_study']) : '' ?></h4>
                                    <p class="nh-mb-4 nh-fs-135 nh-c-sec"><?= e($edu['institution']) ?></p>
                                    <span class="nh-fs-12 nh-c-muted">
                                        <?php if (!empty($edu['year_of_passing'])): ?>Graduation: <strong><?= e($edu['year_of_passing']) ?></strong> · <?php endif; ?>
                                        <?php if (!empty($edu['percentage'])): ?>Score: <strong><?= e($edu['percentage']) ?>%</strong><?php endif; ?>
                                    </span>
                                </div>
                                <div class="nh-d-flex nh-gap-6 nh-ai-center">
                                    <button type="button" class="btn btn-ghost btn-sm nh-p-4-8 nh-c-primary" data-profile-edit="education" data-record="<?= e(json_encode($edu)) ?>" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <form action="<?= e(url('/seeker/profile/education/delete/' . $edu['id'])) ?>" method="POST" data-confirm="Delete this education record?">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-ghost btn-sm nh-c-danger nh-p-4-8" title="Delete">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <div class="dashboard-card">
                <div class="dashboard-card-header nh-mb-16">
                    <h3 class="dashboard-card-title">Add Education Record</h3>
                </div>
                <form action="<?= url('/seeker/profile/education') ?>" method="POST" id="eduForm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" id="eduId" value="">
                    <div class="grid grid-2 gap-2">
                        <div class="form-group">
                            <label for="degree">Degree / Qualification <span class="nh-c-danger">*</span></label>
                            <input type="text" name="degree" id="degree" placeholder="e.g. B.Tech / BCA / MBA / Diploma" required>
                        </div>
                        <div class="form-group">
                            <label for="fieldStudy">Field of Study</label>
                            <input type="text" name="field_of_study" id="fieldStudy" placeholder="e.g. Computer Science / IT / Finance">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="institution">School / College / University <span class="nh-c-danger">*</span></label>
                        <input type="text" name="institution" id="institution" placeholder="e.g. Pune University / IIT Bombay" required>
                    </div>
                    <div class="grid grid-2 gap-2">
                        <div class="form-group">
                            <label for="passingYear">Year of Passing</label>
                            <input type="number" name="year_of_passing" id="passingYear" placeholder="e.g. 2024" min="1950" max="<?= date('Y') + 7 ?>">
                        </div>
                        <div class="form-group">
                            <label for="percentage">Score / Percentage / CGPA</label>
                            <input type="text" name="percentage" id="percentage" placeholder="e.g. 82.5">
                        </div>
                    </div>
                    <div class="nh-d-flex nh-gap-10 nh-ai-center">
                        <button type="submit" class="btn btn-primary" data-default-label="Add Education" data-edit-label="Update Education"><i class="fas fa-plus"></i> Add Education</button>
                        <button type="button" class="btn btn-outline btn-cancel-edit" data-form="eduForm" style="display:none">Cancel Edit</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- 5. Tab: Work Experience -->
        <div class="tab-content-panel" id="tab-experience" style="display:none">
            <div class="dashboard-card mb-3">
                <div class="dashboard-card-header nh-mb-16 nh-d-flex nh-jc-between nh-ai-center">
                    <h3 class="dashboard-card-title">Work Experience</h3>
                    <span class="badge nh-bg-sec nh-b-border nh-fs-12 nh-p-4-10">
                        <?= count($experience) ?> Record(s)
                    </span>
                </div>

                <?php if (empty($experience)): ?>
                    <div style="padding:24px; text-align:center; background:var(--bg-glass); border-radius:12px; margin-bottom:16px; border:1px dashed var(--border-color);">
                        <i class="fas fa-user-graduate" style="font-size:32px; color:var(--primary); margin-bottom:8px; display:block;"></i>
                        <h4 style="margin:0 0 6px; font-size:15px;">Fresher / No corporate work history?</h4>
                        <p class="nh-maxw-480" style="color:var(--text-muted); font-size:13px; margin:0 0 12px; margin-left:auto; margin-right:auto">
                            Freshers can reach 100% profile completeness by adding academic/personal projects and certifications in the Projects tab!
                        </p>
                        <button type="button" class="btn btn-outline btn-sm nav-to-tab" data-target="projects">
                            <i class="fas fa-project-diagram"></i> Go to Projects & Portfolio
                        </button>
                    </div>
                <?php else: ?>
                    <div class="nh-d-flex nh-flex-col nh-gap-14 nh-mb-16">
                        <?php foreach ($experience as $exp): ?>
                            <div class="nh-p-16 nh-b-border nh-br-10 nh-bg-glass nh-d-flex nh-jc-between nh-ai-start">
                                <div>
                                    <h4 class="nh-mb-4 nh-fs-15 nh-fw-700"><?= e($exp['designation']) ?></h4>
                                    <p class="nh-mb-4 nh-fs-135 nh-c-sec"><?= e($exp['company_name']) ?></p>
                                    <span class="nh-fs-12 nh-c-muted nh-d-block nh-mb-6">
                                        <?= !empty($exp['from_date']) ? date('M Y', strtotime((string)$exp['from_date'])) : 'Unspecified' ?> – <?= !empty($exp['is_current']) ? 'Present' : (!empty($exp['to_date']) ? date('M Y', strtotime((string)$exp['to_date'])) : 'Unspecified') ?>
                                    </span>
                                    <?php if (!empty($exp['description'])): ?>
                                        <p class="nh-fs-13 nh-c-text nh-m-0 nh-lh-14"><?= nl2br(e($exp['description'])) ?></p>
                                    <?php endif; ?>
                                </div>
                                <div class="nh-d-flex nh-gap-6 nh-ai-center">
                                    <button type="button" class="btn btn-ghost btn-sm nh-p-4-8 nh-c-primary" data-profile-edit="experience" data-record="<?= e(json_encode($exp)) ?>" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <form action="<?= e(url('/seeker/profile/experience/delete/' . $exp['id'])) ?>" method="POST" data-confirm="Delete this work experience record?">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-ghost btn-sm nh-c-danger nh-p-4-8" title="Delete">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="dashboard-card">
                <div class="dashboard-card-header nh-mb-16">
                    <h3 class="dashboard-card-title">Add Work Experience Entry</h3>
                </div>
                <form action="<?= url('/seeker/profile/experience') ?>" method="POST" id="experienceForm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" id="expId" value="">
                    <div class="grid grid-2 gap-2">
                        <div class="form-group">
                            <label for="companyName">Company Name <span class="nh-c-danger">*</span></label>
                            <input type="text" name="company_name" id="companyName" placeholder="e.g. Tata Consultancy Services" required>
                        </div>
                        <div class="form-group">
                            <label for="designation">Designation / Role <span class="nh-c-danger">*</span></label>
                            <input type="text" name="designation" id="designation" placeholder="e.g. Lead Full-Stack Engineer" required>
                        </div>
                    </div>
                    <div class="grid grid-2 gap-2">
                        <div class="form-group">
                            <label for="fromDate">From Date <span class="nh-c-danger">*</span></label>
                            <input type="date" name="from_date" id="fromDate" required>
                        </div>
                        <div class="form-group" id="toDateGroup">
                            <label for="toDate">To Date</label>
                            <input type="date" name="to_date" id="toDate">
                            <span id="toDateError" style="color:var(--danger); font-size:12px; display:none; margin-top:4px">To Date cannot be earlier than From Date.</span>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer">
                            <input type="checkbox" name="is_current" value="1" id="isCurrentCheckbox">
                            <span>This is my current role / employment</span>
                        </label>
                    </div>
                    <div class="form-group">
                        <label for="expDesc">Role Description & Key Accomplishments</label>
                        <textarea name="description" id="expDesc" rows="3" placeholder="Summarize your key responsibilities, leadership, tools used, and business impact..."></textarea>
                    </div>
                    <div class="nh-d-flex nh-gap-10 nh-ai-center">
                        <button type="submit" class="btn btn-primary" data-default-label="Add Experience" data-edit-label="Update Experience"><i class="fas fa-plus"></i> Add Experience</button>
                        <button type="button" class="btn btn-outline btn-cancel-edit" data-form="experienceForm" style="display:none">Cancel Edit</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- 6. Tab: Projects & Portfolio -->
        <div class="tab-content-panel" id="tab-projects" style="display:none">
            <div class="dashboard-card mb-3">
                <div class="dashboard-card-header nh-mb-16">
                    <h3 class="dashboard-card-title">Key Projects & Portfolio</h3>
                </div>

                <?php if (empty($projects)): ?>
                    <div class="empty-state" style="padding:30px 20px; text-align:center;">
                        <div class="empty-state-icon"><i class="fas fa-project-diagram nh-fs-36 nh-c-muted"></i></div>
                        <h4 class="nh-mt-10">No projects added yet</h4>
                        <p class="nh-c-muted nh-fs-13">Add capstone projects, open-source work, or freelance deliverables to stand out.</p>
                    </div>
                <?php else: ?>
                    <div class="nh-d-flex nh-flex-col nh-gap-12 nh-mb-16">
                        <?php foreach ($projects as $proj): ?>
                            <div class="nh-p-16 nh-b-border nh-br-10 nh-bg-glass nh-d-flex nh-jc-between nh-ai-start">
                                <div class="nh-flex-1">
                                    <div class="nh-d-flex nh-ai-center nh-gap-8 nh-flex-wrap">
                                        <h4 class="nh-m-0 nh-fs-15 nh-fw-700"><?= e($proj['title']) ?></h4>
                                        <?php if (!empty($proj['role'])): ?>
                                            <span class="nh-fs-12 nh-c-muted nh-fw-500">(<?= e($proj['role']) ?>)</span>
                                        <?php endif; ?>
                                        <?php if (!empty($proj['is_ongoing'])): ?>
                                            <span class="badge" style="background:rgba(99,102,241,0.1); color:var(--primary); font-size:10px; padding:2px 8px;">Ongoing</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($proj['technologies'])): ?>
                                        <div style="font-size:12px; color:var(--text-secondary); margin:4px 0;">
                                            <strong>Tech:</strong> <?= e($proj['technologies']) ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($proj['description'])): ?>
                                        <p style="font-size:13px; color:var(--text-primary); margin:6px 0 8px; line-height:1.4;"><?= nl2br(e($proj['description'])) ?></p>
                                    <?php endif; ?>
                                    <div class="nh-d-flex nh-gap-10 nh-fs-12">
                                        <?php if (!empty($proj['project_url'])): ?>
                                            <a href="<?= e($proj['project_url']) ?>" target="_blank" rel="noopener noreferrer" class="nh-c-primary"><i class="fas fa-external-link-alt"></i> Website</a>
                                        <?php endif; ?>
                                        <?php if (!empty($proj['github_url'])): ?>
                                            <a href="<?= e($proj['github_url']) ?>" target="_blank" rel="noopener noreferrer" class="nh-c-primary"><i class="fab fa-github"></i> Repository</a>
                                        <?php endif; ?>
                                        <?php if (!empty($proj['demo_url'])): ?>
                                            <a href="<?= e($proj['demo_url']) ?>" target="_blank" rel="noopener noreferrer" class="nh-c-primary"><i class="fas fa-play-circle"></i> Live Demo</a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="nh-d-flex nh-gap-6 nh-ai-center">
                                    <button type="button" class="btn btn-ghost btn-sm nh-p-4-8 nh-c-primary" data-profile-edit="projects" data-record="<?= e(json_encode($proj)) ?>" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <form action="<?= e(url('/seeker/profile/projects/delete/' . $proj['id'])) ?>" method="POST" data-confirm="Delete this project?">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-ghost btn-sm nh-c-danger nh-p-4-8" title="Delete">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="dashboard-card">
                <div class="dashboard-card-header nh-mb-16">
                    <h3 class="dashboard-card-title">Add Project</h3>
                </div>
                <form action="<?= url('/seeker/profile/projects') ?>" method="POST" id="projectForm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" id="projId" value="">
                    <div class="grid grid-2 gap-2">
                        <div class="form-group">
                            <label for="projTitle">Project Title <span class="nh-c-danger">*</span></label>
                            <input type="text" name="title" id="projTitle" placeholder="e.g. Distributed E-Commerce Microservices" required>
                        </div>
                        <div class="form-group">
                            <label for="projRole">Role in Project</label>
                            <input type="text" name="role" id="projRole" placeholder="e.g. Sole Architect & Backend Developer">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="projTech">Technologies Used</label>
                        <input type="text" name="technologies" id="projTech" placeholder="e.g. PHP 8.2, MySQL, Redis, Docker, TailwindCSS">
                    </div>
                    <div class="grid grid-3 gap-2">
                        <div class="form-group">
                            <label for="projUrl">Live URL / Site</label>
                            <input type="url" name="project_url" id="projUrl" placeholder="https://example.com">
                        </div>
                        <div class="form-group">
                            <label for="projGit">GitHub Repository</label>
                            <input type="url" name="github_url" id="projGit" placeholder="https://github.com/user/repo">
                        </div>
                        <div class="form-group">
                            <label for="projDemo">Interactive Demo URL</label>
                            <input type="url" name="demo_url" id="projDemo" placeholder="https://demo.example.com">
                        </div>
                    </div>
                    <div class="grid grid-2 gap-2">
                        <div class="form-group">
                            <label for="projStartDate">Start Date</label>
                            <input type="date" name="start_date" id="projStartDate">
                        </div>
                        <div class="form-group" id="projEndDateGroup">
                            <label for="projEndDate">End Date</label>
                            <input type="date" name="end_date" id="projEndDate">
                            <span id="projDateError" style="color:var(--danger); font-size:12px; display:none; margin-top:4px">End Date cannot be earlier than Start Date.</span>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer">
                            <input type="checkbox" name="is_ongoing" value="1" id="projOngoingCheckbox">
                            <span>Project is currently ongoing / in active development</span>
                        </label>
                    </div>
                    <div class="form-group">
                        <label for="projDescription">Project Description</label>
                        <textarea name="description" id="projDescription" rows="3" placeholder="Detail the purpose, technical architecture, challenges solved, and key features..."></textarea>
                    </div>
                    <div class="nh-d-flex nh-gap-10 nh-ai-center">
                        <button type="submit" class="btn btn-primary" data-default-label="Add Project" data-edit-label="Update Project"><i class="fas fa-plus"></i> Add Project</button>
                        <button type="button" class="btn btn-outline btn-cancel-edit" data-form="projectForm" style="display:none">Cancel Edit</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- 7. Tab: Certifications -->
        <div class="tab-content-panel" id="tab-certifications" style="display:none">
            <div class="dashboard-card mb-3">
                <div class="dashboard-card-header nh-mb-16">
                    <h3 class="dashboard-card-title">Certifications & Licenses</h3>
                </div>

                <?php if (empty($certifications)): ?>
                    <div class="empty-state" style="padding:30px 20px; text-align:center;">
                        <div class="empty-state-icon"><i class="fas fa-certificate nh-fs-36 nh-c-muted"></i></div>
                        <h4 class="nh-mt-10">No certifications listed</h4>
                        <p class="nh-c-muted nh-fs-13">Add verified certifications from AWS, Google Cloud, Microsoft, Cisco, or others.</p>
                    </div>
                <?php else: ?>
                    <div class="nh-d-flex nh-flex-col nh-gap-12 nh-mb-16">
                        <?php foreach ($certifications as $cert): ?>
                            <div class="nh-p-14 nh-b-border nh-br-10 nh-bg-glass nh-d-flex nh-jc-between nh-ai-start">
                                <div>
                                    <h4 style="margin:0 0 2px; font-size:15px; font-weight:700;"><?= e($cert['title']) ?></h4>
                                    <p class="nh-mb-4 nh-fs-135 nh-c-sec"><?= e($cert['issuing_organization']) ?></p>
                                    <span class="nh-fs-12 nh-c-muted">
                                        <?php if (!empty($cert['issue_date'])): ?>Issued: <?= date('M Y', strtotime($cert['issue_date'])) ?> · <?php endif; ?>
                                        <?= !empty($cert['does_not_expire']) ? 'Does not expire' : (!empty($cert['expiry_date']) ? 'Expires ' . date('M Y', strtotime($cert['expiry_date'])) : '') ?>
                                        <?php if (!empty($cert['credential_id'])): ?> · ID: <?= e($cert['credential_id']) ?><?php endif; ?>
                                    </span>
                                    <?php if (!empty($cert['credential_url'])): ?>
                                        <div class="nh-mt-4">
                                            <a href="<?= e($cert['credential_url']) ?>" target="_blank" rel="noopener noreferrer" class="nh-fs-12 nh-c-primary"><i class="fas fa-external-link-alt"></i> Verify Credential</a>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="nh-d-flex nh-gap-6 nh-ai-center">
                                    <button type="button" class="btn btn-ghost btn-sm nh-p-4-8 nh-c-primary" data-profile-edit="certifications" data-record="<?= e(json_encode($cert)) ?>" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <form action="<?= e(url('/seeker/profile/certifications/delete/' . $cert['id'])) ?>" method="POST" data-confirm="Delete this certification?">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-ghost btn-sm nh-c-danger nh-p-4-8" title="Delete">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="dashboard-card">
                <div class="dashboard-card-header nh-mb-16">
                    <h3 class="dashboard-card-title">Add Certification</h3>
                </div>
                <form action="<?= url('/seeker/profile/certifications') ?>" method="POST" id="certForm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" id="certRecordId" value="">
                    <div class="grid grid-2 gap-2">
                        <div class="form-group">
                            <label for="certTitle">Certification Title <span class="nh-c-danger">*</span></label>
                            <input type="text" name="title" id="certTitle" placeholder="e.g. AWS Certified Solutions Architect - Associate" required>
                        </div>
                        <div class="form-group">
                            <label for="certIssuer">Issuing Organization <span class="nh-c-danger">*</span></label>
                            <input type="text" name="issuing_organization" id="certIssuer" placeholder="e.g. Amazon Web Services (AWS)" required>
                        </div>
                    </div>
                    <div class="grid grid-2 gap-2">
                        <div class="form-group">
                            <label for="certIssueDate">Issue Date</label>
                            <input type="date" name="issue_date" id="certIssueDate">
                        </div>
                        <div class="form-group" id="certExpiryGroup">
                            <label for="certExpiryDate">Expiry Date</label>
                            <input type="date" name="expiry_date" id="certExpiryDate">
                            <span id="certDateError" style="color:var(--danger); font-size:12px; display:none; margin-top:4px">Expiry date cannot precede issue date.</span>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer">
                            <input type="checkbox" name="does_not_expire" value="1" id="certNoExpireCheckbox" checked>
                            <span>This certification does not expire</span>
                        </label>
                    </div>
                    <div class="grid grid-2 gap-2">
                        <div class="form-group">
                            <label for="certId">Credential ID</label>
                            <input type="text" name="credential_id" id="certId" placeholder="e.g. AWS-10294829">
                        </div>
                        <div class="form-group">
                            <label for="certUrl">Credential URL</label>
                            <input type="url" name="credential_url" id="certUrl" placeholder="https://aws.amazon.com/verification/...">
                        </div>
                    </div>
                    <div class="nh-d-flex nh-gap-10 nh-ai-center">
                        <button type="submit" class="btn btn-primary" data-default-label="Add Certification" data-edit-label="Update Certification"><i class="fas fa-plus"></i> Add Certification</button>
                        <button type="button" class="btn btn-outline btn-cancel-edit" data-form="certForm" style="display:none">Cancel Edit</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- 8. Tab: Languages -->
        <div class="tab-content-panel" id="tab-languages" style="display:none">
            <div class="dashboard-card mb-3">
                <div class="dashboard-card-header nh-mb-16">
                    <h3 class="dashboard-card-title">Languages Known</h3>
                </div>

                <?php if (empty($languages)): ?>
                    <div class="empty-state" style="padding:30px 20px; text-align:center;">
                        <div class="empty-state-icon"><i class="fas fa-language nh-fs-36 nh-c-muted"></i></div>
                        <h4 class="nh-mt-10">No languages added</h4>
                        <p class="nh-c-muted nh-fs-13">Specify the languages you speak, read, and write for global and local communication.</p>
                    </div>
                <?php else: ?>
                    <div class="nh-d-flex nh-flex-col nh-gap-10 nh-mb-16">
                        <?php foreach ($languages as $lng): ?>
                            <div class="nh-p-12-16 nh-b-border nh-br-10 nh-bg-glass nh-d-flex nh-jc-between nh-ai-center">
                                <div>
                                    <strong class="nh-fs-15 nh-mr-8"><?= e($lng['language_name']) ?></strong>
                                    <span class="badge" style="background:var(--bg-secondary); border:1px solid var(--border-color); font-size:11px; padding:2px 8px; text-transform:capitalize;">
                                        <?= e($lng['proficiency']) ?>
                                    </span>
                                    <?php
                                    $lngCaps = [];
                                    if (!empty($lng['can_read'])) $lngCaps[] = 'Read';
                                    if (!empty($lng['can_write'])) $lngCaps[] = 'Write';
                                    if (!empty($lng['can_speak'])) $lngCaps[] = 'Speak';
                                    ?>
                                    <?php if (!empty($lngCaps)): ?>
                                    <div class="nh-fs-12 nh-c-muted nh-mt-4">
                                        Can: <?= e(implode(' · ', $lngCaps)) ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <div class="nh-d-flex nh-gap-6 nh-ai-center">
                                    <button type="button" class="btn btn-ghost btn-sm nh-p-4-8 nh-c-primary" data-profile-edit="languages" data-record="<?= e(json_encode($lng)) ?>" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <form action="<?= e(url('/seeker/profile/languages/delete/' . $lng['id'])) ?>" method="POST" data-confirm="Remove language?">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-ghost btn-sm nh-c-danger nh-p-4-8" title="Delete">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="dashboard-card">
                <div class="dashboard-card-header nh-mb-16">
                    <h3 class="dashboard-card-title">Add Language</h3>
                </div>
                <form action="<?= url('/seeker/profile/languages') ?>" method="POST" id="langForm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" id="langId" value="">
                    <div class="grid grid-2 gap-2">
                        <div class="form-group">
                            <label for="langName">Language Name <span class="nh-c-danger">*</span></label>
                            <input type="text" name="language_name" id="langName" placeholder="e.g. English / Hindi / Marathi / Spanish" required>
                        </div>
                        <div class="form-group">
                            <label for="langProf">Proficiency Level</label>
                            <select name="proficiency" id="langProf">
                                <option value="basic">Basic (Elementary)</option>
                                <option value="conversational" selected>Conversational (Working)</option>
                                <option value="fluent">Fluent (Professional)</option>
                                <option value="native">Native / Bilingual</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="nh-d-block nh-mb-8">Capabilities:</label>
                        <div class="nh-d-flex nh-gap-20">
                            <label class="nh-d-iflex nh-ai-center nh-gap-6 nh-cur-pointer">
                                <input type="checkbox" name="can_read" value="1" checked> Read
                            </label>
                            <label class="nh-d-iflex nh-ai-center nh-gap-6 nh-cur-pointer">
                                <input type="checkbox" name="can_write" value="1" checked> Write
                            </label>
                            <label class="nh-d-iflex nh-ai-center nh-gap-6 nh-cur-pointer">
                                <input type="checkbox" name="can_speak" value="1" checked> Speak
                            </label>
                        </div>
                    </div>
                    <div class="nh-d-flex nh-gap-10 nh-ai-center">
                        <button type="submit" class="btn btn-primary" data-default-label="Add Language" data-edit-label="Update Language"><i class="fas fa-plus"></i> Add Language</button>
                        <button type="button" class="btn btn-outline btn-cancel-edit" data-form="langForm" style="display:none">Cancel Edit</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- 9. Tab: Achievements -->
        <div class="tab-content-panel" id="tab-achievements" style="display:none">
            <div class="dashboard-card mb-3">
                <div class="dashboard-card-header nh-mb-16">
                    <h3 class="dashboard-card-title">Honors & Achievements</h3>
                </div>

                <?php if (empty($achievements)): ?>
                    <div class="empty-state" style="padding:30px 20px; text-align:center;">
                        <div class="empty-state-icon"><i class="fas fa-award nh-fs-36 nh-c-muted"></i></div>
                        <h4 class="nh-mt-10">No honors recorded</h4>
                        <p class="nh-c-muted nh-fs-13">Showcase hackathons won, academic awards, publications, or employee-of-the-year recognitions.</p>
                    </div>
                <?php else: ?>
                    <div class="nh-d-flex nh-flex-col nh-gap-12 nh-mb-16">
                        <?php foreach ($achievements as $ach): ?>
                            <div class="nh-p-14 nh-b-border nh-br-10 nh-bg-glass nh-d-flex nh-jc-between nh-ai-start">
                                <div>
                                    <h4 style="margin:0 0 2px; font-size:15px; font-weight:700;"><?= e($ach['title']) ?></h4>
                                    <?php if (!empty($ach['issuer'])): ?>
                                        <p class="nh-mb-4 nh-fs-13 nh-c-sec">Conferred by <?= e($ach['issuer']) ?></p>
                                    <?php endif; ?>
                                    <?php if (!empty($ach['date_received'])): ?>
                                        <span class="nh-fs-12 nh-c-muted nh-d-block nh-mb-6"><?= date('F Y', strtotime($ach['date_received'])) ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($ach['description'])): ?>
                                        <p class="nh-fs-13 nh-c-text nh-m-0 nh-lh-14"><?= nl2br(e($ach['description'])) ?></p>
                                    <?php endif; ?>
                                </div>
                                <div class="nh-d-flex nh-gap-6 nh-ai-center">
                                    <button type="button" class="btn btn-ghost btn-sm nh-p-4-8 nh-c-primary" data-profile-edit="achievements" data-record="<?= e(json_encode($ach)) ?>" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <form action="<?= e(url('/seeker/profile/achievements/delete/' . $ach['id'])) ?>" method="POST" data-confirm="Delete this achievement?">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-ghost btn-sm nh-c-danger nh-p-4-8" title="Delete">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="dashboard-card">
                <div class="dashboard-card-header nh-mb-16">
                    <h3 class="dashboard-card-title">Add Achievement</h3>
                </div>
                <form action="<?= url('/seeker/profile/achievements') ?>" method="POST" id="achForm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" id="achId" value="">
                    <div class="grid grid-2 gap-2">
                        <div class="form-group">
                            <label for="achTitle">Achievement / Honor Title <span class="nh-c-danger">*</span></label>
                            <input type="text" name="title" id="achTitle" placeholder="e.g. 1st Place National Hackathon / Employee of the Year" required>
                        </div>
                        <div class="form-group">
                            <label for="achIssuer">Issuer / Organization</label>
                            <input type="text" name="issuer" id="achIssuer" placeholder="e.g. IIT Delhi / Infosys">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="achDate">Date Received</label>
                        <input type="date" name="date_received" id="achDate">
                    </div>
                    <div class="form-group">
                        <label for="achDesc">Description & Details</label>
                        <textarea name="description" id="achDesc" rows="3" placeholder="Briefly summarize what this honor was awarded for..."></textarea>
                    </div>
                    <div class="nh-d-flex nh-gap-10 nh-ai-center">
                        <button type="submit" class="btn btn-primary" data-default-label="Add Achievement" data-edit-label="Update Achievement"><i class="fas fa-plus"></i> Add Achievement</button>
                        <button type="button" class="btn btn-outline btn-cancel-edit" data-form="achForm" style="display:none">Cancel Edit</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- 10. Tab: Career Preferences & Availability -->
        <div class="tab-content-panel" id="tab-preferences" style="display:none">
            <div class="dashboard-card">
                <div class="dashboard-card-header nh-mb-18 nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-10">
                    <h3 class="dashboard-card-title nh-m-0">Career Preferences & Availability</h3>
                    <span class="badge" style="background:rgba(108,99,255,0.1); color:var(--primary); font-size:12px; padding:4px 12px; border-radius:999px;">
                        <?= $isFresher ? 'Fresher Track (0 Yrs)' : ('Experienced (' . e((string)($profile['total_experience_years'] ?? '1+')) . ' Yrs)') ?>
                    </span>
                </div>
                <?php
                $rawPrefJobType = (string)($profile['preferred_job_type'] ?? '');
                $decodedPrefJobTypes = json_decode($rawPrefJobType, true);
                if (is_array($decodedPrefJobTypes)) {
                    $prefJobTypeDisplay = implode(', ', array_map(fn($t) => ucwords(str_replace('_', ' ', (string)$t)), $decodedPrefJobTypes));
                } else {
                    $prefJobTypeDisplay = $rawPrefJobType;
                }
                $decodedPrefLocs = json_decode((string)($profile['preferred_locations'] ?? ''), true);
                $prefLocDisplay = is_array($decodedPrefLocs) ? implode(', ', array_filter($decodedPrefLocs)) : ($profile['city'] ?? '');
                ?>
                <?php if ($prefLocDisplay !== ''): ?>
                <div class="nh-mb-14 nh-fs-13 nh-c-sec nh-d-flex nh-ai-center nh-gap-8 nh-flex-wrap">
                    <i class="fas fa-map-marker-alt nh-c-primary"></i>
                    <span>Preferred City / Location: <strong><?= e($prefLocDisplay) ?></strong><?= !empty($profile['country']) && $profile['country'] !== 'India' ? ' (' . e($profile['country']) . ')' : '' ?></span>
                    <a href="<?= url('/seeker/preferences') ?>" class="nh-ml-auto nh-fs-125 nh-c-primary nh-fw-600 nh-td-none">Edit Alert Categories &rarr;</a>
                </div>
                <?php endif; ?>
                <form action="<?= url('/seeker/profile/career-preferences') ?>" method="POST">
                    <?= csrf_field() ?>
                    <div class="grid grid-3 gap-2">
                        <div class="form-group">
                            <label for="prefWorkMode">Work Mode Preference</label>
                            <?php $wm = $profile['work_mode_preference'] ?? 'any'; ?>
                            <select name="work_mode_preference" id="prefWorkMode">
                                <option value="any" <?= $wm==='any'?'selected':'' ?>>Any / Flexible</option>
                                <option value="on_site" <?= $wm==='on_site'?'selected':'' ?>>On-site (Office)</option>
                                <option value="hybrid" <?= $wm==='hybrid'?'selected':'' ?>>Hybrid</option>
                                <option value="remote" <?= $wm==='remote'?'selected':'' ?>>Remote (Work from Home)</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="prefShift">Shift Preference</label>
                            <?php $sp = $profile['shift_preference'] ?? 'flexible'; ?>
                            <select name="shift_preference" id="prefShift">
                                <option value="flexible" <?= $sp==='flexible'?'selected':'' ?>>Flexible Shifts</option>
                                <option value="day" <?= $sp==='day'?'selected':'' ?>>Day Shift Only</option>
                                <option value="night" <?= $sp==='night'?'selected':'' ?>>Night Shift Only</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="prefAvail">Availability / Joining Status</label>
                            <?php $as = $profile['availability_status'] ?? 'immediate'; ?>
                            <select name="availability_status" id="prefAvail">
                                <option value="immediate" <?= $as==='immediate'?'selected':'' ?>>Immediate Joiner (0 Days)</option>
                                <option value="15_days" <?= $as==='15_days'?'selected':'' ?>>Within 15 Days</option>
                                <option value="1_month" <?= $as==='1_month'?'selected':'' ?>>1 Month</option>
                                <option value="2_months" <?= $as==='2_months'?'selected':'' ?>>2 Months</option>
                                <option value="3_months" <?= $as==='3_months'?'selected':'' ?>>3 Months</option>
                                <option value="serving_notice" <?= $as==='serving_notice'?'selected':'' ?>>Currently Serving Notice</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-3 gap-2">
                        <div class="form-group">
                            <label for="prefNotice">Notice Period Text</label>
                            <input type="text" name="notice_period" id="prefNotice" placeholder="e.g. 30 Days Negotiable" value="<?= e($profile['notice_period'] ?? '') ?>">
                        </div>
                        <?php $pCurCode = function_exists('currencyCode') ? currencyCode() : 'INR'; $pCurSym = function_exists('currencySymbol') ? currencySymbol() : '₹'; ?>
                        <div class="form-group">
                            <label for="prefSalary">Expected Salary (<?= e($pCurCode === 'INR' ? 'LPA' : ($pCurSym . ' ' . $pCurCode . ' / yr')) ?>)</label>
                            <input type="number" step="<?= $pCurCode === 'INR' ? '0.1' : '100' ?>" min="0" name="expected_salary" id="prefSalary" placeholder="<?= $pCurCode === 'INR' ? 'e.g. 12.0' : 'e.g. 85000' ?>" value="<?= e($profile['expected_salary'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label for="prefJobType">Preferred Job Type</label>
                            <input type="text" name="preferred_job_type" id="prefJobType" placeholder="e.g. Full Time / Contract" value="<?= e($prefJobTypeDisplay) ?>">
                        </div>
                    </div>

                    <div style="margin:16px 0; display:flex; flex-direction:column; gap:10px;">
                        <label class="nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer">
                            <input type="checkbox" name="willing_to_relocate" value="1" <?= !empty($profile['willing_to_relocate']) ? 'checked' : '' ?>>
                            <span><strong>Willing to relocate</strong> for the right opportunity</span>
                        </label>
                        <label class="nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer">
                            <input type="checkbox" name="is_actively_looking" value="1" <?= ($profile['is_actively_looking'] ?? 1) ? 'checked' : '' ?>>
                            <span><strong>Actively looking</strong> for new opportunities right now</span>
                        </label>
                    </div>

                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Career Preferences</button>
                </form>
            </div>
        </div>

        <!-- 11. Tab: Privacy & Visibility Controls -->
        <div class="tab-content-panel" id="tab-privacy" style="display:none">
            <div class="dashboard-card">
                <div class="dashboard-card-header nh-mb-18">
                    <h3 class="dashboard-card-title"><i class="fas fa-shield-alt nh-c-primary"></i> Privacy & Recruiter Visibility</h3>
                </div>
                <form action="<?= url('/seeker/profile/privacy') ?>" method="POST">
                    <?= csrf_field() ?>
                    
                    <!-- Search Discoverability -->
                    <div class="nh-p-16 nh-b-border nh-br-12 nh-bg-glass nh-mb-16">
                        <div class="nh-d-flex nh-jc-between nh-ai-start nh-gap-16">
                            <div>
                                <h4 class="nh-mb-4 nh-fs-15 nh-fw-700">Recruiter Search Visibility</h4>
                                <p class="nh-fs-13 nh-c-muted nh-m-0 nh-lh-14">
                                    When enabled, verified recruiters can discover your profile via Talent Search and send you job invitations.
                                    When disabled, only companies where you actively submit job applications can review your profile.
                                </p>
                            </div>
                            <label class="switch" style="position:relative; display:inline-block; width:48px; height:26px; flex-shrink:0;">
                                <input type="checkbox" name="is_visible_to_recruiters" value="1" <?= ($profile['is_visible_to_recruiters'] ?? 1) ? 'checked' : '' ?> style="opacity:0; width:0; height:0;">
                                <span class="slider round" style="position:absolute; cursor:pointer; top:0; left:0; right:0; bottom:0; background-color:var(--border-color); transition:.3s; border-radius:34px;"></span>
                            </label>
                        </div>
                    </div>

                    <!-- Contact Details Masking -->
                    <div class="nh-p-16 nh-b-border nh-br-12 nh-bg-glass nh-mb-20">
                        <div class="nh-d-flex nh-jc-between nh-ai-start nh-gap-16">
                            <div>
                                <h4 class="nh-mb-4 nh-fs-15 nh-fw-700">Hide Direct Contact Information (Anti-Spam Shield)</h4>
                                <p class="nh-fs-13 nh-c-muted nh-m-0 nh-lh-14">
                                    When enabled, your direct email and phone number are masked as <code>[Protected by Candidate]</code> in Talent Search.
                                    Recruiters can only initiate messages through platform chat, and your contact info is revealed only once you apply to their job.
                                </p>
                            </div>
                            <label class="switch" style="position:relative; display:inline-block; width:48px; height:26px; flex-shrink:0;">
                                <input type="checkbox" name="hide_contact_info" value="1" <?= !empty($profile['hide_contact_info']) ? 'checked' : '' ?> style="opacity:0; width:0; height:0;">
                                <span class="slider round" style="position:absolute; cursor:pointer; top:0; left:0; right:0; bottom:0; background-color:var(--border-color); transition:.3s; border-radius:34px;"></span>
                            </label>
                        </div>
                    </div>

                    <!-- Blocked Companies Link -->
                    <div class="nh-p-14-16 nh-b-border nh-br-10 nh-bg-sec nh-mb-20 nh-d-flex nh-jc-between nh-ai-center">
                        <div>
                            <strong class="nh-fs-135 nh-d-block">Blocked Companies Protection</strong>
                            <span class="nh-fs-12 nh-c-muted">Prevent current or specific employers from ever discovering your profile or applications.</span>
                        </div>
                        <a href="<?= url('/seeker/blocked-companies') ?>" class="btn btn-ghost btn-sm nh-b-border nh-fs-12">
                            <i class="fas fa-ban"></i> Manage Blocked
                        </a>
                    </div>

                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Privacy Settings</button>
                </form>
            </div>
        </div>
    </div>
</div>


<script nonce="<?= cspNonce() ?>">
document.addEventListener('DOMContentLoaded', function() {
    // 1. Tabs Navigation (Event Delegation & Targeted DOM Updates)
    const profileTabsContainer = document.querySelector('.profile-tabs');
    let currentActiveTab = document.querySelector('.profile-tab.active');
    let currentActivePanel = document.querySelector('.tab-content-panel.active') || (currentActiveTab ? document.getElementById(`tab-${currentActiveTab.dataset.tab}`) : null);
    
    function switchTab(tabKey, updateHash = true) {
        if (currentActiveTab && currentActiveTab.dataset.tab === tabKey) {
            return; // Already active: zero DOM manipulation needed
        }

        const nextTab = document.querySelector(`.profile-tab[data-tab="${tabKey}"]`);
        const nextPanel = document.getElementById(`tab-${tabKey}`);
        
        if (!nextTab || !nextPanel) return;

        // Deactivate only the previously active tab & panel
        if (currentActiveTab) {
            currentActiveTab.classList.remove('active');
            currentActiveTab.setAttribute('aria-selected', 'false');
        }
        if (currentActivePanel) {
            currentActivePanel.style.display = 'none';
            currentActivePanel.classList.remove('active');
        }

        // Activate the new tab & panel
        nextTab.classList.add('active');
        nextTab.setAttribute('aria-selected', 'true');
        nextPanel.style.display = 'block';
        nextPanel.classList.add('active');

        currentActiveTab = nextTab;
        currentActivePanel = nextPanel;

        if (updateHash && window.location.hash !== `#tab-${tabKey}`) {
            history.pushState(null, '', `#tab-${tabKey}`);
        }
    }

    // Event delegation on tab container (replaces 24 separate listeners)
    if (profileTabsContainer) {
        profileTabsContainer.addEventListener('click', function(e) {
            const tab = e.target.closest('.profile-tab');
            if (tab && tab.dataset.tab) {
                switchTab(tab.dataset.tab);
            }
        });

        profileTabsContainer.addEventListener('keydown', function(e) {
            const tab = e.target.closest('.profile-tab');
            if (tab && tab.dataset.tab && (e.key === 'Enter' || e.key === ' ')) {
                e.preventDefault();
                switchTab(tab.dataset.tab);
            }
        });
    }

    // Handle jump-to-tab buttons from completeness tips via delegation on document
    document.addEventListener('click', function(e) {
        const btn = e.target.closest('.nav-to-tab');
        if (btn && btn.dataset.target) {
            e.preventDefault();
            switchTab(btn.dataset.target);
            window.scrollTo({ top: 150, behavior: 'smooth' });
        }
    });

    // Restore tab from URL hash on load or Back/Forward navigation
    function applyHashTab() {
        if (window.location.hash) {
            const hashTab = window.location.hash.replace('#tab-', '').replace('#', '');
            if (document.getElementById(`tab-${hashTab}`)) {
                switchTab(hashTab, false);
            }
        }
    }
    applyHashTab();
    window.addEventListener('hashchange', applyHashTab);
    window.addEventListener('popstate', applyHashTab);

    // 2. Experience Form Chronology & Current Role Toggle
    const isCurrentCheckbox = document.getElementById('isCurrentCheckbox');
    const toDateGroup = document.getElementById('toDateGroup');
    const toDateInput = document.getElementById('toDate');
    const fromDateInput = document.getElementById('fromDate');
    const toDateError = document.getElementById('toDateError');
    const experienceForm = document.getElementById('experienceForm');

    if (isCurrentCheckbox && toDateGroup && toDateInput) {
        isCurrentCheckbox.addEventListener('change', function() {
            if (this.checked) {
                toDateGroup.style.display = 'none';
                toDateInput.value = '';
                toDateInput.disabled = true;
                if (toDateError) toDateError.style.display = 'none';
            } else {
                toDateGroup.style.display = '';
                toDateInput.disabled = false;
            }
        });
    }

    if (toDateInput && fromDateInput && toDateError) {
        function validateExpDates() {
            if (toDateInput.value && fromDateInput.value) {
                if (new Date(toDateInput.value) < new Date(fromDateInput.value)) {
                    toDateError.style.display = 'block';
                    return false;
                }
            }
            toDateError.style.display = 'none';
            return true;
        }
        toDateInput.addEventListener('change', validateExpDates);
        fromDateInput.addEventListener('change', validateExpDates);

        if (experienceForm) {
            experienceForm.addEventListener('submit', function(e) {
                const isCur = isCurrentCheckbox && isCurrentCheckbox.checked;
                if (!isCur && !validateExpDates()) {
                    e.preventDefault();
                    toDateInput.focus();
                }
            });
        }
    }

    // 3. Project Form Ongoing & Date Chronology
    const projOngoingCheckbox = document.getElementById('projOngoingCheckbox');
    const projEndDateGroup = document.getElementById('projEndDateGroup');
    const projEndDate = document.getElementById('projEndDate');
    const projStartDate = document.getElementById('projStartDate');
    const projDateError = document.getElementById('projDateError');
    const projectForm = document.getElementById('projectForm');

    if (projOngoingCheckbox && projEndDateGroup && projEndDate) {
        projOngoingCheckbox.addEventListener('change', function() {
            if (this.checked) {
                projEndDateGroup.style.display = 'none';
                projEndDate.value = '';
                projEndDate.disabled = true;
                if (projDateError) projDateError.style.display = 'none';
            } else {
                projEndDateGroup.style.display = '';
                projEndDate.disabled = false;
            }
        });
    }

    if (projStartDate && projEndDate && projDateError) {
        function validateProjDates() {
            if (projStartDate.value && projEndDate.value) {
                if (new Date(projEndDate.value) < new Date(projStartDate.value)) {
                    projDateError.style.display = 'block';
                    return false;
                }
            }
            projDateError.style.display = 'none';
            return true;
        }
        projStartDate.addEventListener('change', validateProjDates);
        projEndDate.addEventListener('change', validateProjDates);

        if (projectForm) {
            projectForm.addEventListener('submit', function(e) {
                const isOngoing = projOngoingCheckbox && projOngoingCheckbox.checked;
                if (!isOngoing && !validateProjDates()) {
                    e.preventDefault();
                    projEndDate.focus();
                }
            });
        }
    }

    // 4. Certification Form No-Expiry & Date Validation
    const certNoExpireCheckbox = document.getElementById('certNoExpireCheckbox');
    const certExpiryGroup = document.getElementById('certExpiryGroup');
    const certExpiryDate = document.getElementById('certExpiryDate');
    const certIssueDate = document.getElementById('certIssueDate');
    const certDateError = document.getElementById('certDateError');
    const certForm = document.getElementById('certForm');

    if (certNoExpireCheckbox && certExpiryGroup && certExpiryDate) {
        function toggleCertExpiry() {
            if (certNoExpireCheckbox.checked) {
                certExpiryGroup.style.display = 'none';
                certExpiryDate.value = '';
                certExpiryDate.disabled = true;
                if (certDateError) certDateError.style.display = 'none';
            } else {
                certExpiryGroup.style.display = '';
                certExpiryDate.disabled = false;
            }
        }
        certNoExpireCheckbox.addEventListener('change', toggleCertExpiry);
        toggleCertExpiry();
    }

    if (certIssueDate && certExpiryDate && certDateError) {
        function validateCertDates() {
            if (certIssueDate.value && certExpiryDate.value) {
                if (new Date(certExpiryDate.value) < new Date(certIssueDate.value)) {
                    certDateError.style.display = 'block';
                    return false;
                }
            }
            certDateError.style.display = 'none';
            return true;
        }
        certIssueDate.addEventListener('change', validateCertDates);
        certExpiryDate.addEventListener('change', validateCertDates);

        if (certForm) {
            certForm.addEventListener('submit', function(e) {
                if (!certNoExpireCheckbox.checked && !validateCertDates()) {
                    e.preventDefault();
                    certExpiryDate.focus();
                }
            });
        }
    }

    // 5. Age Validation (DOB >= 18)
    const dobInput = document.getElementById('dob');
    const dobError = document.getElementById('dobError');
    const personalForm = dobInput ? dobInput.closest('form') : null;

    if (dobInput) {
        const today = new Date();
        const maxDob = new Date(today.getFullYear() - 18, today.getMonth(), today.getDate());
        dobInput.setAttribute('max', maxDob.toISOString().split('T')[0]);

        function validateAge() {
            if (!dobInput || !dobInput.value) return true;
            const dob = new Date(dobInput.value);
            const now = new Date();
            let age = now.getFullYear() - dob.getFullYear();
            const m = now.getMonth() - dob.getMonth();
            if (m < 0 || (m === 0 && now.getDate() < dob.getDate())) {
                age--;
            }
            if (age < 18) {
                if (dobError) {
                    dobError.textContent = 'You must be at least 18 years old. Current age: ' + age + ' years.';
                    dobError.style.display = 'block';
                }
                return false;
            } else {
                if (dobError) dobError.style.display = 'none';
                return true;
            }
        }
        dobInput.addEventListener('change', validateAge);

        if (personalForm) {
            personalForm.addEventListener('submit', function(e) {
                if (!validateAge()) {
                    e.preventDefault();
                    dobInput.focus();
                }
            });
        }
    }

    // 6. Dynamic Skills Add & Remove
    const addSkillBtn = document.getElementById('addSkillBtn');
    const skillsContainer = document.getElementById('skillsContainer');
    
    if (addSkillBtn && skillsContainer) {
        addSkillBtn.addEventListener('click', function() {
            const row = document.createElement('div');
            row.className = 'skill-row grid grid-3 gap-2 align-items-center';
            row.style.gridTemplateColumns = '1fr 1fr auto';
            row.innerHTML = `
                <div class="form-group" style="margin-bottom:0">
                    <input type="text" name="skill_name[]" placeholder="e.g. Docker / Kubernetes" required>
                </div>
                <div class="form-group" style="margin-bottom:0">
                    <select name="skill_level[]">
                        <option value="beginner">Beginner</option>
                        <option value="intermediate" selected>Intermediate</option>
                        <option value="advanced">Advanced</option>
                        <option value="expert">Expert</option>
                    </select>
                </div>
                <button type="button" class="btn btn-ghost remove-skill" style="padding:10px; color:var(--danger)" aria-label="Delete"><i class="fas fa-trash"></i></button>
            `;
            skillsContainer.appendChild(row);
            bindRemoveButtons();
        });
    }

    function bindRemoveButtons() {
        document.querySelectorAll('.remove-skill').forEach(btn => {
            btn.onclick = function() {
                if (document.querySelectorAll('.skill-row').length > 1) {
                    this.closest('.skill-row').remove();
                } else {
                    alert('Please keep at least one skill row or clear the input.');
                }
            };
        });
    }
    bindRemoveButtons();

    // 7. Profile Photo AJAX Upload & Removal
    const photoInput = document.getElementById('photoInput');
    const photoUploadForm = document.getElementById('photoUploadForm');
    const photoRemoveForm = document.getElementById('photoRemoveForm');
    const seekerAvatarWrapper = document.getElementById('seekerAvatarWrapper');

    if (photoInput && photoUploadForm && seekerAvatarWrapper) {
        photoInput.addEventListener('change', function() {
            if (!photoInput.files.length) return;
            const formData = new FormData(photoUploadForm);
            const originalHTML = seekerAvatarWrapper.innerHTML;
            seekerAvatarWrapper.innerHTML = '<span style="font-size:14px; color:var(--text-muted)"><i class="fas fa-spinner fa-spin"></i></span>';
            
            fetch(photoUploadForm.action, {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    seekerAvatarWrapper.innerHTML = `<img src="${data.path}" alt="Avatar" width="130" height="130" style="width:100%; height:100%; object-fit:cover" loading="lazy" decoding="async">`;
                    if (photoRemoveForm) photoRemoveForm.style.display = 'inline-block';
                    document.querySelectorAll('.nav-user-avatar, .sidebar-avatar').forEach(el => {
                        el.innerHTML = `<img src="${data.path}" alt="Avatar" width="48" height="48" loading="lazy">`;
                    });
                    if (typeof window.showToast === 'function') {
                        window.showToast(data.message || 'Profile photo updated successfully!', 'success');
                    }
                } else {
                    seekerAvatarWrapper.innerHTML = originalHTML;
                    const errMsg = data.error || 'Failed to upload photo.';
                    if (typeof window.showToast === 'function') {
                        window.showToast(errMsg, 'error');
                    } else {
                        alert(errMsg);
                    }
                }
            })
            .catch(() => {
                seekerAvatarWrapper.innerHTML = originalHTML;
                const errMsg = 'Network error while uploading photo. Please try again.';
                if (typeof window.showToast === 'function') {
                    window.showToast(errMsg, 'error');
                } else {
                    alert(errMsg);
                }
            });
        });
    }

    if (photoRemoveForm && seekerAvatarWrapper) {
        photoRemoveForm.addEventListener('submit', function(e) {
            e.preventDefault();
            if (!confirm('Remove profile photo?')) return;
            fetch(photoRemoveForm.action, {
                method: 'POST',
                body: new FormData(photoRemoveForm),
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    seekerAvatarWrapper.innerHTML = `<span style="font-size:42px; font-weight:700; color:var(--primary); font-family:var(--font-display)">${data.initials}</span>`;
                    photoRemoveForm.style.display = 'none';
                    document.querySelectorAll('.nav-user-avatar, .sidebar-avatar').forEach(el => {
                        el.innerHTML = data.initials;
                    });
                    if (typeof window.showToast === 'function') {
                        window.showToast(data.message || 'Profile photo removed.', 'info');
                    }
                } else {
                    const errMsg = data.error || 'Failed to remove photo.';
                    if (typeof window.showToast === 'function') {
                        window.showToast(errMsg, 'error');
                    } else {
                        alert(errMsg);
                    }
                }
            })
            .catch(() => {
                const errMsg = 'Network error while removing photo.';
                if (typeof window.showToast === 'function') {
                    window.showToast(errMsg, 'error');
                } else {
                    alert(errMsg);
                }
            });
        });
    }

    // Auto-detect location button handler
    const detectLocationBtn = document.getElementById('detectLocationBtn');
    if (detectLocationBtn) {
        detectLocationBtn.addEventListener('click', function(e) {
            e.preventDefault();
            if (!navigator.geolocation) {
                if (typeof window.showToast === 'function') {
                    window.showToast('Geolocation is not supported by your browser. Please enter your 6-digit Pincode manually.', 'warning');
                } else {
                    alert('Geolocation is not supported by your browser. Please enter your 6-digit Pincode manually.');
                }
                const pinInput = document.getElementById('pincode') || document.querySelector('[data-role="pincode"]');
                if (pinInput) pinInput.focus();
                return;
            }

            const originalBtnHtml = detectLocationBtn.innerHTML;
            detectLocationBtn.disabled = true;
            detectLocationBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Detecting location...';

            navigator.geolocation.getCurrentPosition(
                async function(position) {
                    try {
                        const lat = position.coords.latitude;
                        const lon = position.coords.longitude;
                        // Reverse geocoding via OpenStreetMap Nominatim
                        const response = await fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lon}&zoom=18&addressdetails=1`, {
                            headers: { 'Accept': 'application/json' }
                        });
                        const data = await response.json();
                        const postcode = (data && data.address && data.address.postcode) ? data.address.postcode.replace(/[^0-9]/g, '').slice(0, 6) : '';
                        
                        const pinInput = document.getElementById('pincode') || document.querySelector('[data-role="pincode"]');
                        if (postcode && postcode.length === 6 && pinInput) {
                            pinInput.value = postcode;
                            pinInput.dispatchEvent(new Event('input', { bubbles: true }));
                            pinInput.dispatchEvent(new Event('change', { bubbles: true }));
                            if (typeof window.showToast === 'function') {
                                window.showToast(`Location detected (PIN: ${postcode})! Cascade updated.`, 'success');
                            }
                        } else {
                            if (typeof window.showToast === 'function') {
                                window.showToast('Location detected, but no 6-digit PIN code found. Please enter your PIN manually.', 'info');
                            }
                            if (pinInput) pinInput.focus();
                        }
                    } catch (err) {
                        console.error('Reverse geocode error:', err);
                        if (typeof window.showToast === 'function') {
                            window.showToast('Could not resolve address details. Please enter your PIN manually.', 'warning');
                        }
                        const pinInput = document.getElementById('pincode') || document.querySelector('[data-role="pincode"]');
                        if (pinInput) pinInput.focus();
                    } finally {
                        detectLocationBtn.disabled = false;
                        detectLocationBtn.innerHTML = originalBtnHtml;
                    }
                },
                function(err) {
                    let errMsg = 'Location access denied or unavailable.';
                    if (err.code === err.PERMISSION_DENIED) {
                        errMsg = 'Location permission was denied. Please enter your PIN code manually.';
                    } else if (err.code === err.TIMEOUT) {
                        errMsg = 'Location request timed out. Please enter your PIN code manually.';
                    }
                    if (typeof window.showToast === 'function') {
                        window.showToast(errMsg, 'warning');
                    } else {
                        alert(errMsg);
                    }
                    detectLocationBtn.disabled = false;
                    detectLocationBtn.innerHTML = originalBtnHtml;
                    const pinInput = document.getElementById('pincode') || document.querySelector('[data-role="pincode"]');
                    if (pinInput) pinInput.focus();
                },
                { timeout: 10000, enableHighAccuracy: true }
            );
        });
    }

    // Inline Edit population for Education, Experience, Projects, Certifications, Languages, Achievements (BUG-A05-06)
    const editFormMap = {
        education: 'eduForm',
        experience: 'experienceForm',
        projects: 'projectForm',
        certifications: 'certForm',
        languages: 'langForm',
        achievements: 'achForm',
    };

    function resetProfileEditForm(form) {
        if (!form) return;
        form.reset();
        const idInput = form.querySelector('input[name="id"]');
        if (idInput) idInput.value = '';
        const submitBtn = form.querySelector('button[type="submit"][data-default-label]');
        if (submitBtn) {
            submitBtn.innerHTML = '<i class="fas fa-plus"></i> ' + submitBtn.dataset.defaultLabel;
        }
        const cancelBtn = form.querySelector('.btn-cancel-edit');
        if (cancelBtn) cancelBtn.style.display = 'none';
        const chk = form.querySelector('#isCurrentCheckbox, #projOngoingCheckbox, #certNoExpireCheckbox');
        if (chk) chk.dispatchEvent(new Event('change'));
    }

    document.addEventListener('click', function(e) {
        const editBtn = e.target.closest('[data-profile-edit]');
        if (editBtn) {
            const section = editBtn.dataset.profileEdit;
            const formId = editFormMap[section];
            const form = formId ? document.getElementById(formId) : null;
            if (!form) return;
            let rec = {};
            try { rec = JSON.parse(editBtn.dataset.record || '{}'); } catch (_) { return; }
            resetProfileEditForm(form);
            const idInput = form.querySelector('input[name="id"]');
            if (idInput && rec.id) idInput.value = String(rec.id);
            Object.keys(rec).forEach(k => {
                const el = form.querySelector(`[name="${k}"]`);
                if (!el || k === 'id') return;
                if (el.type === 'checkbox') {
                    el.checked = Number(rec[k]) === 1;
                    el.dispatchEvent(new Event('change'));
                } else {
                    el.value = rec[k] !== null && rec[k] !== undefined ? String(rec[k]) : '';
                }
            });
            const submitBtn = form.querySelector('button[type="submit"][data-edit-label]');
            if (submitBtn) {
                submitBtn.innerHTML = '<i class="fas fa-save"></i> ' + submitBtn.dataset.editLabel;
            }
            const cancelBtn = form.querySelector('.btn-cancel-edit');
            if (cancelBtn) cancelBtn.style.display = 'inline-flex';
            form.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        const cancelBtn = e.target.closest('.btn-cancel-edit');
        if (cancelBtn && cancelBtn.dataset.form) {
            resetProfileEditForm(document.getElementById(cancelBtn.dataset.form));
        }
    });
});
</script>
