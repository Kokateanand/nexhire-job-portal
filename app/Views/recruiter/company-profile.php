<?php
/**
 * NexHire - Company Profile Management View
 */
$selectedType = $company['company_type'] ?? $company['account_type'] ?? 'company';
$companyTypes = $companyTypes ?? RecruiterProfileService::COMPANY_TYPES;
$typeReqs = RecruiterProfileService::getRequirementsForType($selectedType);
$isVerified = !empty($company['is_verified']) && (int)$company['is_verified'] === 1;
?>

<div class="dashboard-header nh-mb-24">
    <div>
        <h1 class="dashboard-title">Company Profile</h1>
        <p class="dashboard-subtitle">Manage your organization's legal, brand, location, and workplace culture details.</p>
    </div>
    <div class="nh-d-flex nh-gap-10 nh-flex-wrap">
        <a href="<?= url('/recruiter/profile') ?>" class="btn btn-outline btn-sm">
            <i class="fas fa-user-tie"></i> My Recruiter Profile
        </a>
        <a href="<?= url('/recruiter/approval') ?>" class="btn btn-primary btn-sm">
            <i class="fas fa-id-card"></i> KYC Verification
        </a>
    </div>
</div>

<div class="grid grid-3 gap-3">
    <!-- Left Column: Branding Preview & Media Controls -->
    <div class="grid-col-1">
        <!-- Logo & Verification Badge Card -->
        <div class="dashboard-card text-center mb-3">
            <h2 style="margin-bottom:14px; font-family:var(--font-display); color:var(--text-muted); text-transform:uppercase; font-size:12px; letter-spacing:1px">
                Company Brand Logo
            </h2>
            
            <div class="company-logo-wrapper nh-square-120 nh-br-16 nh-d-flex nh-ai-center nh-jc-center nh-mx-auto nh-mb-16 nh-bg-sec nh-ov-hidden" style="border:2px solid var(--border-color); box-shadow:0 4px 14px rgba(0,0,0,0.06);">
                <?php if (!empty($company['logo_path'])): ?>
                    <img loading="lazy" decoding="async" src="<?= e(asset('uploads/' . $company['logo_path'])) ?>" alt="Logo" width="120" height="120" class="nh-w-100 nh-h-100 nh-obj-cover">
                <?php else: ?>
                    <span style="font-size:38px; font-weight:800; color:var(--primary); font-family:var(--font-heading);"><?= !empty($company['name']) ? e(mb_substr((string)$company['name'], 0, 1)) : 'C' ?></span>
                <?php endif; ?>
            </div>
            
            <h3 style="margin-bottom:4px; font-family:var(--font-display); font-size:1.2rem;"><?= e($company['name'] ?? 'Company Name') ?></h3>
            <?php if (!empty($company['legal_name']) && $company['legal_name'] !== $company['name']): ?>
                <div class="nh-fs-12 nh-c-muted nh-mb-8">Legal: <?= e($company['legal_name']) ?></div>
            <?php endif; ?>

            <p class="nh-c-muted nh-fs-13 nh-mb-12">
                <i class="fas fa-industry"></i> <?= e($company['industry'] ?? 'Industry Unspecified') ?>
            </p>
            
            <div class="nh-mb-14">
                <?php if ($isVerified): ?>
                    <span class="badge success nh-fs-12 nh-p-4-12"><i class="fas fa-check-circle"></i> Verified Employer</span>
                <?php else: ?>
                    <a href="<?= url('/recruiter/approval') ?>" class="badge warning nh-fs-12 nh-td-none nh-p-4-12"><i class="fas fa-hourglass-half"></i> Verification Pending</a>
                <?php endif; ?>
            </div>
            
            <?php if (!empty($company['website'])): ?>
                <a href="<?= e($company['website']) ?>" target="_blank" class="btn btn-ghost btn-block btn-sm mb-2 nh-b-border nh-fs-12">
                    <i class="fas fa-external-link-alt"></i> Visit Website
                </a>
            <?php endif; ?>

            <?php $isCompanyPublic = !empty($company['slug']) && ($company['status'] ?? '') === 'active' && (int)($company['is_active'] ?? 1) === 1; ?>
            <?php if ($isCompanyPublic): ?>
                <a href="<?= e(url('/companies/' . $company['slug'])) ?>" target="_blank" class="btn btn-outline btn-block btn-sm nh-fs-12">
                    <i class="fas fa-eye"></i> View Public Profile
                </a>
            <?php elseif (!empty($company['slug'])): ?>
                <button type="button" class="btn btn-outline btn-block btn-sm nh-fs-12" disabled title="Public profile goes live after admin approval">
                    <i class="fas fa-eye-slash"></i> Public Profile Pending Approval
                </button>
            <?php endif; ?>

            <?php if (!empty($company['logo_path'])): ?>
            <form action="<?= url('/recruiter/company/remove-logo') ?>" method="POST" data-confirm="Remove company logo?" class="nh-mt-8">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-ghost btn-sm btn-block nh-c-danger nh-fs-115">
                    <i class="fas fa-trash-alt"></i> Remove Logo
                </button>
            </form>
            <?php endif; ?>
        </div>

        <!-- Cover Banner Preview Card -->
        <div class="dashboard-card text-center mb-3">
            <h4 style="margin-bottom:12px; font-family:var(--font-display); color:var(--text-muted); text-transform:uppercase; font-size:12px; letter-spacing:1px">
                Cover / Header Banner
            </h4>
            <div style="width:100%; height:80px; border-radius:10px; background:var(--bg-secondary); border:1px solid var(--border-color); overflow:hidden; display:flex; align-items:center; justify-content:center; margin-bottom:10px;">
                <?php if (!empty($company['cover_path'])): ?>
                    <img loading="lazy" decoding="async" src="<?= e(asset('uploads/' . $company['cover_path'])) ?>" alt="Cover Banner" width="320" height="80" class="nh-w-100 nh-h-100 nh-obj-cover">
                <?php else: ?>
                    <span class="nh-fs-12 nh-c-muted"><i class="fas fa-image"></i> No cover banner</span>
                <?php endif; ?>
            </div>
            <?php if (!empty($company['cover_path'])): ?>
            <form action="<?= url('/recruiter/company/remove-cover') ?>" method="POST" data-confirm="Remove cover banner?">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-ghost btn-sm btn-block nh-c-danger nh-fs-115">
                    <i class="fas fa-trash-alt"></i> Remove Banner
                </button>
            </form>
            <?php endif; ?>
        </div>

        <!-- Membership & Subscription Card -->
        <?php if (!empty($quota)): 
            $qUsed = $quota['used_jobs'] ?? 0;
            $qLimit = $quota['limit_jobs'] ?? 3;
            $qUnlim = !empty($quota['is_jobs_unlimited']);
        ?>
        <div class="dashboard-card mb-3" style="border:1px solid rgba(108,99,255,0.2); background:var(--bg-secondary); border-radius:14px; padding:18px;">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-10">
                <h4 style="margin:0; font-family:var(--font-heading); font-size:12.5px; text-transform:uppercase; letter-spacing:0.8px; color:var(--text-muted);">
                    <i class="fas fa-crown nh-c-primary nh-mr-4"></i> Subscription
                </h4>
                <span style="font-size:11px; font-weight:700; background:rgba(16,185,129,0.12); color:#047857; padding:2px 8px; border-radius:8px;">Active</span>
            </div>
            
            <div style="font-size:1.15rem; font-weight:800; color:var(--text-primary); margin-bottom:4px;">
                <?= e($quota['plan_name']) ?>
            </div>
            <p class="nh-fs-12 nh-c-muted nh-mb-12">
                <?= !empty($quota['ends_at']) ? ('Renews ' . e(formatDate((string)$quota['ends_at']))) : 'Standard plan' ?>
            </p>

            <div class="nh-p-10-12 nh-br-8 nh-bg-card nh-b-border nh-mb-12 nh-fs-12">
                <div class="nh-d-flex nh-jc-between nh-mb-4">
                    <span class="nh-c-sec">Jobs Posted:</span>
                    <strong class="nh-c-text"><?= $qUnlim ? ((int)$qUsed . ' / Unlimited') : ((int)$qUsed . ' / ' . (int)$qLimit) ?></strong>
                </div>
                <?php if (!$qUnlim): ?>
                    <div style="color:<?= ($quota['remaining_jobs'] <= 0 ? '#b91c1c' : '#047857') ?>; font-weight:600; font-size:11.5px;">
                        <?= (int)$quota['remaining_jobs'] ?> posts remaining
                    </div>
                <?php endif; ?>
            </div>

            <div class="nh-d-flex nh-flex-col nh-gap-8">
                <a href="<?= url('/recruiter/plans') ?>" class="btn btn-primary btn-sm btn-block nh-fs-12 nh-fw-700">
                    <i class="fas fa-arrow-circle-up"></i> Upgrade Plan
                </a>
                <a href="<?= url('/recruiter/billing') ?>" class="btn btn-ghost btn-sm btn-block nh-fs-12 nh-b-border">
                    <i class="fas fa-receipt"></i> Invoices & Billing
                </a>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Right Column: Full Company Details Form -->
    <div class="grid-col-2">
        <?php if (!($canManageCompany ?? true)): ?>
        <div class="alert alert-info mb-3" role="status">
            <i class="fas fa-lock"></i>
            <div><strong>Read-Only View:</strong> Your current team role does not have permission to edit Company Profile details. Contact a Company Owner or Team Admin to request changes.</div>
        </div>
        <?php endif; ?>
        <form action="<?= url('/recruiter/company') ?>" method="POST" enctype="multipart/form-data" data-autosave="recruiter_company_profile">
            <?= csrf_field() ?>

            <!-- 1. Basics & Business Entity Type -->
            <div class="dashboard-card mb-3">
                <div class="dashboard-card-header nh-bb-border nh-pb-12 nh-mb-18">
                    <h3 class="dashboard-card-title" style="font-size:1.1rem;">
                        <i class="fas fa-building nh-c-primary nh-mr-6"></i> Company Identity & Entity Type
                    </h3>
                </div>

                <div class="grid grid-2 gap-2">
                    <div class="form-group">
                        <label for="compName">Brand / Display Name <span class="nh-c-danger">*</span></label>
                        <input type="text" name="name" id="compName" value="<?= Validator::old('name', $company['name'] ?? '') ?>" required placeholder="e.g. Acme Tech Solutions" class="form-control">
                        <small class="nh-c-muted nh-fs-11">Public name shown on your job listings and search results.</small>
                    </div>

                    <div class="form-group">
                        <label for="legalName">Legal Company Name</label>
                        <input type="text" name="legal_name" id="legalName" value="<?= Validator::old('legal_name', $company['legal_name'] ?? '') ?>" placeholder="e.g. Acme Technologies Private Limited" class="form-control">
                        <small class="nh-c-muted nh-fs-11">Official registered name as per Certificate of Incorporation / GST.</small>
                    </div>
                </div>

                <div class="grid grid-2 gap-2">
                    <div class="form-group">
                        <label for="companyType">Employer / Business Type <span class="nh-c-danger">*</span></label>
                        <select name="company_type" id="companyType" class="form-control">
                            <?php 
                            $currCompType = Validator::old('company_type', $selectedType);
                            foreach ($companyTypes as $cKey => $cLabel): ?>
                                <option value="<?= e($cKey) ?>" <?= $currCompType === $cKey ? 'selected' : '' ?>><?= e($cLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="compIndustry">Industry Sector <span class="nh-c-danger">*</span></label>
                        <input type="text" name="industry" id="compIndustry" value="<?= Validator::old('industry', $company['industry'] ?? '') ?>" required placeholder="e.g. Software, Banking, Healthcare" class="form-control">
                    </div>
                </div>

                <div class="grid grid-2 gap-2">
                    <div class="form-group">
                        <label for="compSize">Company Size (Workforce)</label>
                        <?php $currSize = Validator::old('employee_count', $company['employee_count'] ?? ''); ?>
                        <select name="employee_count" id="compSize" class="form-control">
                            <option value="">Select Company Size</option>
                            <option value="1-10" <?= $currSize === '1-10' ? 'selected' : '' ?>>1-10 employees</option>
                            <option value="11-50" <?= $currSize === '11-50' ? 'selected' : '' ?>>11-50 employees</option>
                            <option value="51-200" <?= $currSize === '51-200' ? 'selected' : '' ?>>51-200 employees</option>
                            <option value="201-500" <?= $currSize === '201-500' ? 'selected' : '' ?>>201-500 employees</option>
                            <option value="500-1000" <?= $currSize === '500-1000' ? 'selected' : '' ?>>500-1,000 employees</option>
                            <option value="501-1000" <?= $currSize === '501-1000' ? 'selected' : '' ?>>501-1,000 employees</option>
                            <option value="1001-5000" <?= $currSize === '1001-5000' ? 'selected' : '' ?>>1,001-5,000 employees</option>
                            <option value="5000+" <?= $currSize === '5000+' ? 'selected' : '' ?>>5,000+ Enterprise</option>
                            <option value="1000+" <?= $currSize === '1000+' ? 'selected' : '' ?>>1,000+ Enterprise</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="foundedYear">Founded Year</label>
                        <input type="number" name="founded_year" id="foundedYear" min="1800" max="<?= date('Y') ?>" value="<?= Validator::old('founded_year', $company['founded_year'] ?? '') ?>" placeholder="e.g. 2018" class="form-control">
                    </div>
                </div>

                <div class="grid grid-2 gap-2">
                    <div class="form-group">
                        <label for="compLogo">Upload Brand Logo</label>
                        <input type="file" name="logo" id="compLogo" accept="image/png,image/jpeg,image/webp" class="form-control" style="padding:7px 12px;">
                        <small class="nh-c-muted nh-fs-11">Square PNG/JPG/WEBP up to <?= function_exists('getMaxImageMb') ? getMaxImageMb() : 2 ?>MB.</small>
                    </div>

                    <div class="form-group">
                        <label for="compCover">Upload Header Cover Banner</label>
                        <input type="file" name="cover" id="compCover" accept="image/png,image/jpeg,image/webp" class="form-control" style="padding:7px 12px;">
                        <small class="nh-c-muted nh-fs-11">Landscape banner (1200x300 recommended, up to <?= function_exists('getMaxImageMb') ? getMaxImageMb() : 2 ?>MB).</small>
                    </div>
                </div>
            </div>

            <!-- 2. Contact & Online Presence -->
            <div class="dashboard-card mb-3">
                <div class="dashboard-card-header nh-bb-border nh-pb-12 nh-mb-18">
                    <h3 class="dashboard-card-title" style="font-size:1.1rem;">
                        <i class="fas fa-globe nh-c-accent nh-mr-6"></i> Contact & Online Presence
                    </h3>
                </div>

                <div class="grid grid-3 gap-2">
                    <div class="form-group">
                        <label for="compWebsite">Official Website URL</label>
                        <input type="url" name="website" id="compWebsite" value="<?= Validator::old('website', $company['website'] ?? '') ?>" placeholder="https://example.com" class="form-control">
                    </div>

                    <div class="form-group">
                        <label for="officialEmail">Official Business Email</label>
                        <input type="email" name="official_email" id="officialEmail" value="<?= Validator::old('official_email', $company['official_email'] ?? '') ?>" placeholder="hr@company.com" class="form-control">
                    </div>

                    <div class="form-group">
                        <label for="compPhone">Company Business Phone</label>
                        <input type="tel" name="phone" id="compPhone" value="<?= Validator::old('phone', $company['phone'] ?? '') ?>" placeholder="+91 22 12345678" class="form-control">
                    </div>
                </div>

                <div class="form-group">
                    <label for="headquarters">Headquarters Location</label>
                    <input type="text" name="headquarters" id="headquarters" value="<?= Validator::old('headquarters', $company['headquarters'] ?? '') ?>" placeholder="e.g. Mumbai, Maharashtra, India" class="form-control">
                </div>
            </div>

            <!-- 3. Legal & Regulatory Information -->
            <div class="dashboard-card mb-3" style="border-left:4px solid var(--primary);">
                <div class="dashboard-card-header nh-bb-border nh-pb-12 nh-mb-18">
                    <div class="nh-d-flex nh-jc-between nh-ai-center">
                        <h3 class="dashboard-card-title" style="font-size:1.1rem; margin:0;">
                            <i class="fas fa-file-contract nh-c-primary nh-mr-6"></i> Legal & Tax Identifiers
                        </h3>
                        <span class="nh-fs-12 nh-c-muted"><i class="fas fa-shield-alt"></i> Stored securely; never exposed publicly</span>
                    </div>
                </div>

                <div class="grid grid-3 gap-2">
                    <div class="form-group">
                        <label for="gstin">GSTIN (15 Digits)</label>
                        <input type="text" name="gstin" id="gstin" maxlength="15" value="<?= Validator::old('gstin', $company['gstin'] ?? '') ?>" placeholder="e.g. 27AAAAA0000A1Z5" class="form-control nh-tt-upper nh-ff-mono nh-ls-1">
                        <small class="nh-c-muted nh-fs-11">Format: 2 state digits + 10 PAN + 3 chars.</small>
                    </div>

                    <div class="form-group">
                        <label for="pan">Company / Proprietor PAN</label>
                        <input type="text" name="pan" id="pan" maxlength="10" value="<?= Validator::old('pan', $company['pan'] ?? '') ?>" placeholder="e.g. ABCDE1234F" class="form-control nh-tt-upper nh-ff-mono nh-ls-1">
                        <small class="nh-c-muted nh-fs-11">Format: 5 letters + 4 numbers + 1 letter.</small>
                    </div>

                    <div class="form-group">
                        <label for="cin">CIN / LLPIN / Reg. Number</label>
                        <input type="text" name="cin" id="cin" maxlength="25" value="<?= Validator::old('cin', $company['cin'] ?? '') ?>" placeholder="e.g. U72200MH2020PTC123456" class="form-control nh-tt-upper nh-ff-mono">
                        <small class="nh-c-muted nh-fs-11">MCA Corporate ID or registration number.</small>
                    </div>
                </div>

                <div class="form-group nh-maxw-300" style="margin-bottom:0">
                    <label for="incDate">Date of Incorporation / Establishment</label>
                    <input type="date" name="incorporation_date" id="incDate" value="<?= Validator::old('incorporation_date', $company['incorporation_date'] ?? '') ?>" class="form-control">
                </div>
            </div>

            <!-- 4. Location Hierarchy & Physical Address -->
            <div class="dashboard-card mb-3">
                <div class="dashboard-card-header nh-bb-border nh-pb-12 nh-mb-18">
                    <h3 class="dashboard-card-title" style="font-size:1.1rem;">
                        <i class="fas fa-map-marker-alt nh-c-danger nh-mr-6"></i> Office Location & Hierarchy
                    </h3>
                </div>

                <?php
                $locationPrefix      = 'company';
                $showPincode         = true;
                $showTaluka          = true;
                $required            = empty($company['state']);
                $selectedStateId     = Validator::old('company_state_id', $company['state_id'] ?? '');
                $selectedDistrictId  = Validator::old('company_district_id', $company['district_id'] ?? '');
                $selectedTalukaId    = Validator::old('company_taluka_id', $company['taluka_id'] ?? '');
                $selectedVillageId   = Validator::old('company_village_id', $company['village_id'] ?? '');
                $selectedVillageText = Validator::old('company_village_text', $company['city'] ?? '');
                $selectedPincode     = Validator::old('company_pincode', $company['pincode'] ?? '');
                
                include VIEWS_PATH . '/components/location-selector.php';
                ?>

                <div class="form-group nh-mt-16 nh-mb-0">
                    <label for="compAddr">Registered Physical Address</label>
                    <textarea name="address" id="compAddr" rows="2" placeholder="Suite, floor, building number, street, or landmark..." class="form-control"><?= Validator::old('address', $company['address'] ?? '') ?></textarea>
                </div>
            </div>

            <!-- 5. Culture, Mission & Workplace -->
            <div class="dashboard-card mb-3">
                <div class="dashboard-card-header nh-bb-border nh-pb-12 nh-mb-18">
                    <h3 class="dashboard-card-title" style="font-size:1.1rem;">
                        <i class="fas fa-heart" style="color:#e91e63; margin-right:6px;"></i> Company Story, Culture & Perks
                    </h3>
                </div>

                <div class="form-group">
                    <label for="compDesc">About Company / Overview</label>
                    <textarea name="description" id="compDesc" rows="4" placeholder="Describe your company history, products/services, and industry position..." class="form-control"><?= Validator::old('description', $company['description'] ?? '') ?></textarea>
                </div>

                <div class="grid grid-2 gap-2">
                    <div class="form-group">
                        <label for="compMission">Company Mission & Vision</label>
                        <textarea name="mission" id="compMission" rows="3" placeholder="What core problem is your organization solving?" class="form-control"><?= Validator::old('mission', $company['mission'] ?? '') ?></textarea>
                    </div>

                    <div class="form-group">
                        <label for="compCulture">Work Culture & Environment</label>
                        <textarea name="culture" id="compCulture" rows="3" placeholder="E.g. Collaborative, flexible hours, continuous learning..." class="form-control"><?= Validator::old('culture', $company['culture'] ?? '') ?></textarea>
                    </div>
                </div>

                <div class="form-group nh-mb-0">
                    <label for="compBenefits">Employee Benefits & Perks</label>
                    <textarea name="benefits" id="compBenefits" rows="2" placeholder="E.g. Comprehensive health insurance, annual retreat, remote work allowance, PF & Gratuity..." class="form-control"><?= Validator::old('benefits', $company['benefits'] ?? '') ?></textarea>
                </div>
            </div>

            <!-- Authoritative KYC Gateway Callout -->
            <div class="nh-bg-sec nh-b-border nh-br-14 nh-p-18 nh-mb-20 nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-14">
                <div class="nh-d-flex nh-ai-center nh-gap-12">
                    <div style="width:40px; height:40px; border-radius:10px; background:rgba(108,99,255,0.1); color:var(--primary); display:flex; align-items:center; justify-content:center; font-size:18px;">
                        <i class="fas fa-id-card"></i>
                    </div>
                    <div>
                        <h4 class="nh-m-0 nh-fs-14 nh-ff-heading">KYC Verification Lifecycle</h4>
                        <p style="margin:2px 0 0; font-size:12.5px; color:var(--text-muted);">
                            <?php if ($isVerified): ?>
                                <span class="nh-c-success nh-fw-700"><i class="fas fa-check-circle"></i> Verified Employer Badge Active</span>
                            <?php else: ?>
                                Authoritative verification requires official certificate review by admin moderators.
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
                <a href="<?= url('/recruiter/approval') ?>" class="btn btn-primary btn-sm nh-fw-700">
                    <i class="fas fa-arrow-right"></i> KYC Portal
                </a>
            </div>

            <!-- Submit Button -->
            <div class="nh-d-flex nh-jc-end nh-gap-12">
                <a href="<?= url('/recruiter/dashboard') ?>" class="btn btn-ghost nh-b-border">Cancel</a>
                <button type="submit" class="btn btn-primary" style="padding:10px 32px; font-weight:700;" <?= !($canManageCompany ?? true) ? 'disabled' : '' ?>>
                    <i class="fas fa-save"></i> Save Company Profile
                </button>
            </div>
        </form>
    </div>
</div>
