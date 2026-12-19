<?php
/**
 * NexHire - Recruiter Personal & Professional Profile View
 */
$photo = $user['profile_photo'] ?? null;
$percent = $completeness['percentage'] ?? 0;
$missing = $completeness['missing_items'] ?? [];
?>

<div class="dashboard-header nh-mb-24">
    <div>
        <h1 class="dashboard-title">Recruiter Profile</h1>
        <p class="dashboard-subtitle">Manage your personal credentials, professional background, and recruitment expertise.</p>
    </div>
    <div>
        <a href="<?= url('/recruiter/company') ?>" class="btn btn-outline btn-sm">
            <i class="fas fa-building"></i> Company Profile
        </a>
    </div>
</div>

<!-- Profile Completeness Hero Card -->
<div class="dashboard-card mb-4" style="background: linear-gradient(135deg, rgba(108,99,255,0.06), rgba(0,217,165,0.04)); border: 1px solid rgba(108,99,255,0.2); border-radius: 16px; padding: 24px;">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-16">
        <div class="nh-flex-min-280">
            <div class="nh-d-flex nh-ai-center nh-gap-10 nh-mb-6">
                <h3 style="margin:0; font-size:1.15rem; font-family:var(--font-heading);">Profile Completeness</h3>
                <span class="badge" style="background:var(--primary); color:#fff; font-weight:700; font-size:12px; padding:2px 10px; border-radius:20px;">
                    <?= (int)$percent ?>%
                </span>
            </div>
            <p class="nh-mb-12 nh-fs-13 nh-c-sec">
                A comprehensive employer profile attracts top candidates and speeds up verification approval.
            </p>
            <div style="width:100%; height:8px; background:var(--bg-secondary); border-radius:10px; overflow:hidden; border:1px solid var(--border-color);">
                <div style="width:<?= (int)$percent ?>%; height:100%; background:linear-gradient(90deg, var(--primary), var(--accent)); transition:width 0.6s cubic-bezier(0.16, 1, 0.3, 1);"></div>
            </div>
        </div>

        <div class="nh-d-flex nh-gap-20 nh-ai-center nh-flex-wrap">
            <div class="nh-ta-center nh-p-8-16 nh-bg-card nh-br-10 nh-b-border">
                <div class="nh-fs-11 nh-c-muted nh-tt-upper nh-fw-700">Recruiter</div>
                <div class="nh-fs-15 nh-fw-800 nh-c-primary"><?= (int)$completeness['recruiter_score'] ?> / <?= (int)$completeness['recruiter_max'] ?></div>
            </div>
            <div class="nh-ta-center nh-p-8-16 nh-bg-card nh-br-10 nh-b-border">
                <div class="nh-fs-11 nh-c-muted nh-tt-upper nh-fw-700">Company</div>
                <div class="nh-fs-15 nh-fw-800 nh-c-accent"><?= (int)$completeness['company_score'] ?> / <?= (int)$completeness['company_max'] ?></div>
            </div>
            <div class="nh-ta-center nh-p-8-16 nh-bg-card nh-br-10 nh-b-border">
                <div class="nh-fs-11 nh-c-muted nh-tt-upper nh-fw-700">KYC & Legal</div>
                <div class="nh-fs-15 nh-fw-800 nh-c-warning"><?= (int)$completeness['kyc_score'] ?> / <?= (int)$completeness['kyc_max'] ?></div>
            </div>
        </div>
    </div>

    <?php if (!empty($missing)): ?>
    <div style="margin-top:16px; padding-top:14px; border-top:1px solid rgba(0,0,0,0.06); font-size:12.5px; color:var(--text-muted); display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
        <span class="nh-fw-700 nh-c-text"><i class="fas fa-lightbulb nh-c-warning"></i> Recommended to complete:</span>
        <?php foreach (array_slice($missing, 0, 4) as $mItem): ?>
            <span class="nh-bg-card nh-b-border nh-p-2-8 nh-br-6 nh-fs-115"><?= e($mItem) ?></span>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<div class="grid grid-3 gap-3">
    <!-- Left Column: Photo & Security Card -->
    <div class="grid-col-1">
        <!-- Avatar / Photo Card -->
        <div class="dashboard-card text-center mb-3">
            <h4 style="margin-bottom:16px; font-family:var(--font-display); color:var(--text-muted); text-transform:uppercase; font-size:12px; letter-spacing:1px">
                Profile Photo / Avatar
            </h4>

            <div class="nh-square-120 nh-br-50 nh-d-flex nh-ai-center nh-jc-center nh-mx-auto nh-mb-16 nh-bg-sec nh-ov-hidden nh-pos-rel" style="border:3px solid var(--primary-light, #6C63FF); box-shadow:0 4px 14px rgba(108,99,255,0.15);">
                <?php if (!empty($photo)): ?>
                    <img loading="lazy" decoding="async" src="<?= e(asset('uploads/' . $photo)) ?>" alt="Recruiter Photo" width="120" height="120" class="nh-w-100 nh-h-100 nh-obj-cover">
                <?php else: ?>
                    <span style="font-size:38px; font-weight:800; color:var(--primary); font-family:var(--font-heading);">
                        <?= e(getInitials($user['full_name'] ?? 'R')) ?>
                    </span>
                <?php endif; ?>
            </div>

            <h3 style="margin-bottom:2px; font-family:var(--font-display); font-size:1.15rem;"><?= e($user['full_name']) ?></h3>
            <p class="nh-c-muted nh-fs-13 nh-mb-12">
                <?= e($profile['designation'] ?? 'Recruiter / Talent Partner') ?>
                <?php if (!empty($profile['department'])): ?>
                    • <?= e($profile['department']) ?>
                <?php endif; ?>
            </p>

            <div class="nh-mb-16">
                <?php if (!empty($profile['owner_document_status']) && $profile['owner_document_status'] === 'approved'): ?>
                    <span class="badge success nh-fs-12"><i class="fas fa-check-circle"></i> Verified Recruiter</span>
                <?php else: ?>
                    <a href="<?= url('/recruiter/approval') ?>" class="badge warning nh-fs-12 nh-td-none"><i class="fas fa-id-card"></i> KYC Verification</a>
                <?php endif; ?>
            </div>

            <?php if (!empty($photo)): ?>
            <form action="<?= url('/recruiter/profile/remove-photo') ?>" method="POST" data-confirm="Are you sure you want to remove your profile photo?">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-ghost btn-sm btn-block" style="color:var(--danger); border:1px solid rgba(239,68,68,0.25); font-size:12px;">
                    <i class="fas fa-trash-alt"></i> Remove Photo
                </button>
            </form>
            <?php endif; ?>
        </div>

        <!-- Linked Company Overview -->
        <div class="dashboard-card mb-3">
            <h4 style="margin-bottom:12px; font-family:var(--font-display); font-size:13px; text-transform:uppercase; letter-spacing:0.6px; color:var(--text-muted);">
                <i class="fas fa-building nh-c-primary nh-mr-4"></i> Associated Company
            </h4>
            <?php if (!empty($company['name'])): ?>
                <div class="nh-d-flex nh-ai-center nh-gap-12 nh-mb-12">
                    <div style="width:42px; height:42px; border-radius:8px; background:var(--bg-secondary); border:1px solid var(--border-color); display:flex; align-items:center; justify-content:center; overflow:hidden; flex-shrink:0;">
                        <?php if (!empty($company['logo_path'])): ?>
                            <img loading="lazy" decoding="async" src="<?= e(asset('uploads/' . $company['logo_path'])) ?>" alt="Logo" width="42" height="42" class="nh-w-100 nh-h-100 nh-obj-cover">
                        <?php else: ?>
                            <i class="fas fa-building nh-c-primary"></i>
                        <?php endif; ?>
                    </div>
                    <div>
                        <strong class="nh-fs-14 nh-d-block"><?= e($company['name']) ?></strong>
                        <span class="nh-fs-12 nh-c-muted"><?= e($company['industry'] ?? 'General') ?></span>
                    </div>
                </div>
                <a href="<?= url('/recruiter/company') ?>" class="btn btn-ghost btn-sm btn-block nh-b-border nh-fs-12">
                    <i class="fas fa-pencil-alt"></i> Edit Company Profile
                </a>
            <?php else: ?>
                <p class="nh-fs-13 nh-c-muted nh-mb-12">No company linked yet.</p>
                <a href="<?= url('/recruiter/company') ?>" class="btn btn-primary btn-sm btn-block nh-fs-12">
                    <i class="fas fa-plus"></i> Set Up Company
                </a>
            <?php endif; ?>
        </div>

        <!-- Account Security Link -->
        <div class="dashboard-card nh-bg-sec nh-b-border">
            <div class="nh-d-flex nh-ai-center nh-gap-10 nh-mb-10">
                <i class="fas fa-shield-alt nh-c-primary nh-fs-16"></i>
                <h4 style="margin:0; font-size:13px; text-transform:uppercase; letter-spacing:0.6px;">Account Security</h4>
            </div>
            <p class="nh-fs-125 nh-c-muted nh-mb-12 nh-lh-14">
                Manage your password, Two-Factor Authentication (2FA), and system notification alerts in Account Settings.
            </p>
            <a href="<?= url('/recruiter/settings') ?>" class="btn btn-outline btn-sm btn-block nh-fs-12">
                <i class="fas fa-cog"></i> Security Settings
            </a>
        </div>
    </div>

    <!-- Right Column: Personal & Professional Profile Form -->
    <div class="grid-col-2">
        <form action="<?= url('/recruiter/profile') ?>" method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?>

            <!-- Personal Contact Details Card -->
            <div class="dashboard-card mb-3">
                <div class="dashboard-card-header nh-bb-border nh-pb-12 nh-mb-18">
                    <h3 class="dashboard-card-title" style="font-size:1.1rem;">
                        <i class="fas fa-user nh-c-primary nh-mr-6"></i> Personal Information
                    </h3>
                </div>

                <div class="grid grid-2 gap-2">
                    <div class="form-group">
                        <label for="fullName">Full Name <span class="nh-c-danger">*</span></label>
                        <input type="text" name="full_name" id="fullName" value="<?= e($user['full_name'] ?? '') ?>" required class="form-control">
                    </div>

                    <div class="form-group">
                        <label for="email">Registered Official Email</label>
                        <input type="email" id="email" value="<?= e($user['email'] ?? '') ?>" disabled class="form-control" style="background:var(--bg-secondary); cursor:not-allowed;" title="Email cannot be changed directly for security reasons">
                        <small class="nh-c-muted nh-fs-11">Primary identity address used for platform notifications and login.</small>
                    </div>
                </div>

                <div class="grid grid-2 gap-2">
                    <div class="form-group">
                        <label for="mobile">Mobile Number <span class="nh-c-danger">*</span></label>
                        <input type="tel" name="mobile" id="mobile" value="<?= e($user['mobile'] ?? $profile['phone'] ?? '') ?>" required class="form-control">
                    </div>

                    <div class="form-group">
                        <label for="altPhone">Alternate Contact Number (Optional)</label>
                        <input type="tel" name="alternate_phone" id="altPhone" value="<?= e($profile['alternate_phone'] ?? '') ?>" class="form-control">
                    </div>
                </div>

                <div class="grid grid-2 gap-2">
                    <div class="form-group">
                        <label for="profilePhoto">Upload New Profile Photo</label>
                        <input type="file" name="profile_photo" id="profilePhoto" accept="image/png,image/jpeg,image/webp" class="form-control" style="padding:7px 12px;">
                        <small class="nh-c-muted nh-fs-11">Accepted: PNG, JPG, WEBP up to <?= function_exists('getMaxImageMb') ? getMaxImageMb() : 2 ?>MB.</small>
                    </div>

                    <div class="form-group">
                        <label for="linkedinUrl">LinkedIn Profile URL</label>
                        <input type="url" name="linkedin_url" id="linkedinUrl" value="<?= e($profile['linkedin_url'] ?? $user['linkedin_url'] ?? '') ?>" placeholder="https://www.linkedin.com/in/username" class="form-control">
                    </div>
                </div>
            </div>

            <!-- Professional Recruiting Details Card -->
            <div class="dashboard-card mb-3">
                <div class="dashboard-card-header nh-bb-border nh-pb-12 nh-mb-18">
                    <h3 class="dashboard-card-title" style="font-size:1.1rem;">
                        <i class="fas fa-briefcase nh-c-accent nh-mr-6"></i> Professional Recruiting Information
                    </h3>
                </div>

                <div class="grid grid-2 gap-2">
                    <div class="form-group">
                        <label for="designation">Designation / Role Title <span class="nh-c-danger">*</span></label>
                        <input type="text" name="designation" id="designation" value="<?= e($profile['designation'] ?? '') ?>" required placeholder="e.g. Senior Technical Recruiter, HR Lead" class="form-control">
                    </div>

                    <div class="form-group">
                        <label for="department">Department</label>
                        <input type="text" name="department" id="department" value="<?= e($profile['department'] ?? '') ?>" placeholder="e.g. Talent Acquisition, Human Resources, Engineering" class="form-control">
                    </div>
                </div>

                <div class="grid grid-2 gap-2">
                    <div class="form-group">
                        <label for="expYears">Years of Recruiting Experience</label>
                        <select name="experience_years" id="expYears" class="form-control">
                            <?php $currExp = (int)($profile['experience_years'] ?? 0); ?>
                            <option value="0" <?= $currExp === 0 ? 'selected' : '' ?>>Less than 1 year (Entry)</option>
                            <option value="1" <?= $currExp === 1 ? 'selected' : '' ?>>1 Year</option>
                            <option value="2" <?= $currExp === 2 ? 'selected' : '' ?>>2 Years</option>
                            <option value="3" <?= $currExp === 3 ? 'selected' : '' ?>>3 Years</option>
                            <option value="5" <?= $currExp === 5 ? 'selected' : '' ?>>5 Years (Mid-level)</option>
                            <option value="7" <?= $currExp === 7 ? 'selected' : '' ?>>7 Years</option>
                            <option value="10" <?= $currExp >= 10 ? 'selected' : '' ?>>10+ Years (Senior / Leadership)</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="industryFocus">Industry Focus</label>
                        <input type="text" name="industry_focus" id="industryFocus" value="<?= e($profile['industry_focus'] ?? '') ?>" placeholder="e.g. IT & Software, Banking & Finance, Healthcare" class="form-control">
                    </div>
                </div>

                <div class="form-group">
                    <label for="hiringSpecialties">Hiring Specialties & Domains</label>
                    <input type="text" name="hiring_specialties" id="hiringSpecialties" value="<?= e($profile['hiring_specialties'] ?? '') ?>" placeholder="e.g. Full-Stack Devs, Cloud Engineers, Product Managers, Sales Executives" class="form-control">
                    <small class="nh-c-muted nh-fs-11">Separate key domain specialties with commas.</small>
                </div>

                <div class="form-group">
                    <label for="preferredRoles">Preferred Roles to Hire For</label>
                    <input type="text" name="preferred_roles" id="preferredRoles" value="<?= e($profile['preferred_roles'] ?? '') ?>" placeholder="e.g. Mid-to-Senior Software Engineers, Solution Architects, Data Scientists" class="form-control">
                </div>

                <div class="form-group">
                    <label for="hiringResponsibilities">Hiring Responsibilities</label>
                    <textarea name="hiring_responsibilities" id="hiringResponsibilities" rows="2" placeholder="e.g. Leading end-to-end technical sourcing, interviewing, salary negotiations, and onboarding." class="form-control"><?= e($profile['hiring_responsibilities'] ?? '') ?></textarea>
                </div>

                <div class="form-group nh-mb-0">
                    <label for="bio">Professional Bio / Executive Summary</label>
                    <textarea name="bio" id="bio" rows="4" placeholder="Share a brief overview of your recruiting career, accomplishments, and hiring philosophy..." class="form-control"><?= e($profile['bio'] ?? $user['bio'] ?? '') ?></textarea>
                </div>
            </div>

            <!-- Submit Button -->
            <div class="nh-d-flex nh-jc-end nh-gap-12 nh-mt-20">
                <a href="<?= url('/recruiter/dashboard') ?>" class="btn btn-ghost nh-b-border">Cancel</a>
                <button type="submit" class="btn btn-primary" style="padding:10px 28px; font-weight:700;">
                    <i class="fas fa-save"></i> Save Recruiter Profile
                </button>
            </div>
        </form>
    </div>
</div>
