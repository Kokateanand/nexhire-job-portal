<?php
$accountType = $profile['account_type'] ?? 'company';
$hiringFor   = $profile['hiring_for']   ?? 'own_company';
$isIndividual = ($accountType === 'individual');
$isConsultancy = ($hiringFor === 'consultancy');

$normalizeKycDoc = static function (?string $raw): string {
    return match (strtolower(trim((string)($raw ?? '')))) {
        'verified', 'approved'      => 'approved',
        'pending', 'pending_review',
        'under_review', 'in_review' => 'pending',
        'changes_requested'         => 'changes_requested',
        'rejected'                  => 'rejected',
        default                     => 'not_submitted',
    };
};

// Owner document status
$ownerStatus = $normalizeKycDoc($profile['owner_document_status'] ?? null);
$ownerNotes  = $profile['owner_document_notes'] ?? '';
$ownerPath   = $profile['owner_document_path'] ?? '';

// Company/business document status
$compStatus  = $normalizeKycDoc($company['company_document_status'] ?? null);
$compNotes   = $company['company_document_notes'] ?? '';
$compPath    = $company['company_document_path'] ?? '';
$compVerified = !empty($company['is_verified']) && $company['is_verified'] == 1;
if ($compVerified) $compStatus = 'approved';

$needsCompanyDoc = !$isIndividual;

// Calculate overall KYC completion
$totalSteps = $needsCompanyDoc ? 2 : 1;
$completedSteps = 0;
if ($ownerStatus === 'approved') $completedSteps++;
if ($needsCompanyDoc && ($compStatus === 'approved')) $completedSteps++;
$kycComplete = ($completedSteps >= $totalSteps);
$progressPercent = $totalSteps > 0 ? round(($completedSteps / $totalSteps) * 100) : 0;
$canSubmit = false;
if ($ownerStatus !== 'approved' && $ownerStatus !== 'pending') $canSubmit = true;
if ($needsCompanyDoc && $compStatus !== 'approved' && $compStatus !== 'pending' && !empty($company)) $canSubmit = true;

// Determine account type label
$accountLabel = 'Company';
if ($isIndividual) $accountLabel = 'Individual Recruiter';
elseif ($isConsultancy) $accountLabel = 'Consultancy / Staffing Agency';

// Helper for status rendering
function renderKycStatusBadge(string $status): string {
    return match($status) {
        'approved' => '<span class="badge success" style="font-size:12px"><i class="fas fa-check-circle"></i> Approved</span>',
        'pending' => '<span class="badge warning" style="font-size:12px"><i class="fas fa-hourglass-half"></i> Under Review</span>',
        'rejected' => '<span class="badge" style="font-size:12px; background:rgba(185,28,28,0.12); color:#b91c1c"><i class="fas fa-times-circle"></i> Rejected</span>',
        'changes_requested' => '<span class="badge warning" style="font-size:12px"><i class="fas fa-exclamation-triangle"></i> Correction Needed</span>',
        default => '<span class="badge" style="font-size:12px; background:rgba(108,99,255,0.08); color:var(--primary)"><i class="fas fa-upload"></i> Not Submitted</span>',
    };
}
function renderKycAlert(string $status, string $notes, string $docRejectedMsg): string {
    if ($status === 'pending') {
        return '<div style="background:rgba(243,156,18,0.08); border:1px solid rgba(243,156,18,0.2); border-radius:8px; padding:12px; font-size:13px; margin-bottom:14px; display:flex; align-items:center; gap:10px"><i class="fas fa-hourglass-half" style="color:#92400e"></i><div><strong>Under Review:</strong> Your document is being reviewed by our team. This usually takes 2-4 hours.</div></div>';
    } elseif ($status === 'rejected') {
        return '<div style="background:rgba(185,28,28,0.08); border:1px solid rgba(185,28,28,0.25); border-radius:8px; padding:12px; font-size:13px; margin-bottom:14px; color:var(--text-primary)"><strong style="color:#b91c1c"><i class="fas fa-times-circle"></i> Rejected:</strong> ' . e($notes ?: $docRejectedMsg) . '</div>';
    } elseif ($status === 'changes_requested') {
        return '<div style="background:rgba(243,156,18,0.08); border:1px solid rgba(243,156,18,0.25); border-radius:8px; padding:12px; font-size:13px; margin-bottom:14px; color:var(--text-primary)"><strong style="color:#92400e"><i class="fas fa-exclamation-triangle"></i> Correction Required:</strong> ' . e($notes ?: 'Please re-upload a clearer document.') . '</div>';
    }
    return '';
}
?>


<div class="dashboard-header">
    <div>
        <h1 class="dashboard-title">KYC Verification</h1>
        <p class="dashboard-subtitle">Complete your identity and business verification to unlock all recruiter features.</p>
    </div>
</div>

<!-- Premium Horizontal Stepper Stepping Timeline -->
<div class="kyc-stepper-container" style="position: relative; margin-bottom: 30px; padding: 28px 24px 22px; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 18px; box-shadow: 0 4px 20px rgba(0, 0, 0, 0.04);">
    <!-- Timeline connector line -->
    <div style="position: absolute; top: 46px; left: 10%; right: 10%; height: 4px; background: var(--border-color); z-index: 1; border-radius: 4px;">
        <div id="kycProgressFill" style="width: <?= (int)$progressPercent ?>%; height: 100%; background: <?= $kycComplete ? 'var(--success)' : 'linear-gradient(90deg, var(--primary), var(--primary-light))' ?>; border-radius: 4px; transition: width 0.6s ease-in-out; box-shadow: 0 0 10px rgba(108, 99, 255, 0.4);"></div>
    </div>
    
    <?php
    $steps = [
        ['label' => 'Details Saved', 'icon' => 'fa-user-cog', 'active' => true],
        ['label' => 'KYC Submitted', 'icon' => 'fa-cloud-upload-alt', 'active' => ($ownerStatus !== 'not_submitted' || ($needsCompanyDoc && $compStatus !== 'not_submitted'))],
        ['label' => 'Under Review', 'icon' => 'fa-hourglass-half', 'active' => ($ownerStatus === 'pending' || $compStatus === 'pending' || $kycComplete)],
        ['label' => 'Verified Employer', 'icon' => 'fa-shield-alt', 'active' => $kycComplete]
    ];
    ?>
    <div style="display: flex; justify-content: space-between; position: relative; z-index: 2;">
        <?php foreach ($steps as $idx => $s):
            $isStepActive = $s['active'];
            $stepColor = $isStepActive ? '#ffffff' : 'var(--text-muted)';
            $stepBg = $isStepActive ? ($kycComplete ? 'var(--success)' : 'linear-gradient(135deg, var(--primary), var(--primary-dark))') : 'var(--bg-card)';
            $stepBorder = $isStepActive ? ($kycComplete ? 'var(--success)' : 'var(--primary)') : 'var(--border-color)';
        ?>
            <div style="display: flex; flex-direction: column; align-items: center; width: 22%;">
                <div class="stepper-dot" style="background: <?= e($stepBg) ?>; border: 2px solid <?= e($stepBorder) ?>; color: <?= e($stepColor) ?>; box-shadow: <?= $isStepActive ? '0 4px 14px rgba(108, 99, 255, 0.35)' : 'none' ?>; width: 44px; height: 44px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 16px;">
                    <i class="fas <?= e($s['icon']) ?>"></i>
                </div>
                <span style="font-size: 12px; font-weight: 700; color: <?= $isStepActive ? 'var(--text-primary)' : 'var(--text-muted)' ?>; text-transform: uppercase; letter-spacing: 0.6px; margin-top: 12px; text-align: center; font-family: var(--font-heading);"><?= e($s['label']) ?></span>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<form action="<?= url('/recruiter/approval/submit') ?>" method="POST" enctype="multipart/form-data">
    <?= csrf_field() ?>
    
    <div class="grid grid-3 gap-3">
        <!-- Left Column: Recruiter Info -->
        <div class="grid-col-1">
            <div class="dashboard-card mb-3">
                <h4 style="margin-bottom:12px; font-family:var(--font-display); font-size:13px; text-transform:uppercase; letter-spacing:0.5px; color:var(--text-muted)">Account Details</h4>
                <div class="nh-fs-14">
                    <p class="nh-mb-8"><strong>Full Name:</strong><br><span class="nh-c-muted"><?= e($user['full_name']) ?></span></p>
                    <p class="nh-mb-8"><strong>Email:</strong><br><span class="nh-c-muted"><a href="mailto:<?= e($user['email']) ?>" class="nh-c-inherit nh-td-none"><?= e($user['email']) ?></a></span></p>
                    <p class="nh-mb-8"><strong>Mobile:</strong><br><span class="nh-c-muted"><?php if (!empty($user['mobile'])): ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $user['mobile'])) ?>" class="nh-c-inherit nh-td-none"><i class="fas fa-phone-alt nh-fs-11"></i> <?= e($user['mobile']) ?></a><?php else: ?>Not provided<?php endif; ?></span></p>
                    <p class="nh-mb-8"><strong>Account Type:</strong><br><span class="nh-c-muted"><?= e($accountLabel) ?></span></p>
                    <p class="nh-mb-0"><strong>Registered:</strong><br><span class="nh-c-muted"><?= e(formatDate((string)$user['created_at'])) ?></span></p>
                </div>
                
                <hr style="border:0; border-top:1px solid var(--border-color); margin:20px 0">
                
                <div class="nh-d-flex nh-flex-col nh-gap-8">
                    <?php if ($canSubmit): ?>
                    <a href="<?= url('/recruiter/dashboard') ?>" class="btn btn-ghost btn-block btn-sm nh-b-border">
                        <i class="fas fa-th-large"></i> Go to Dashboard
                    </a>
                    <?php endif; ?>
                    <a href="<?= url('/logout') ?>" class="btn btn-ghost btn-block btn-sm nh-c-danger">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
        </div>
        
        <!-- Right Column: Document Upload Sections -->
        <div class="grid-col-2">
            
            <!-- ========== SECTION 1: Identity Verification ========== -->
            <div class="dashboard-card mb-3" style="border:1px solid <?= $ownerStatus === 'approved' ? 'rgba(0,217,165,0.3)' : 'var(--border-color)' ?>">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-16 nh-flex-wrap nh-gap-8">
                    <div class="nh-d-flex nh-ai-center nh-gap-10">
                        <div style="width:36px; height:36px; border-radius:8px; background:<?= $ownerStatus === 'approved' ? 'rgba(0,217,165,0.1)' : 'rgba(108,99,255,0.08)' ?>; display:flex; align-items:center; justify-content:center; color:<?= $ownerStatus === 'approved' ? 'var(--success)' : 'var(--primary)' ?>">
                            <i class="fas fa-id-card"></i>
                        </div>
                        <div>
                            <h3 class="nh-m-0 nh-ff-heading nh-fs-15">Step 1: Identity Verification</h3>
                            <span class="nh-fs-12 nh-c-muted">Required for all account types</span>
                        </div>
                    </div>
                    <div id="kycOwnerBadgeWrap"><?= renderKycStatusBadge($ownerStatus) ?></div>
                </div>
                
                <?php if ($ownerStatus === 'approved'): ?>
                    <div style="background:rgba(0,217,165,0.06); border:1px solid rgba(0,217,165,0.15); border-radius:8px; padding:14px; font-size:13px; display:flex; align-items:center; gap:10px">
                        <i class="fas fa-check-circle nh-c-success nh-fs-18"></i>
                        <div><strong>Identity Verified!</strong> Your personal identity document has been approved.</div>
                    </div>
                <?php else: ?>
                    <?= renderKycAlert($ownerStatus, $ownerNotes, 'The uploaded document was invalid or unclear. Please re-upload a valid ID.') ?>
                    
                    <?php if ($ownerStatus !== 'pending'): ?>
                        <!-- Document guidance -->
                        <div style="background:rgba(108,99,255,0.04); border:1px solid rgba(108,99,255,0.1); border-radius:8px; padding:14px; margin-bottom:14px; font-size:13px">
                            <p style="margin:0 0 6px; font-weight:600; color:var(--primary)">
                                <i class="fas fa-info-circle"></i> 
                                <?php if ($isIndividual): ?>
                                    Identity Verification (PAN / Aadhaar)
                                <?php else: ?>
                                    Owner Identity Verification
                                <?php endif; ?>
                            </p>
                            <p style="margin:0 0 6px; line-height:1.6; color:var(--text-secondary)">
                                Upload a clear copy of your <strong>PAN Card</strong> or <strong>Aadhaar Card</strong>. 
                                The name on the document must match your registered name.
                            </p>
                            <p class="nh-m-0 nh-fs-12 nh-c-muted">
                                <strong>Accepted:</strong> PAN Card, Aadhaar Card, Passport, Voter ID &middot; PDF, PNG, JPG (max <?= function_exists('getMaxDocMb') ? getMaxDocMb() : 5 ?>MB)
                            </p>
                        </div>
                        
                        <!-- Drag-and-Drop Area -->
                        <div class="form-group nh-mb-16">
                            <div class="drag-drop-zone" id="ownerDragDropZone" role="button" tabindex="0" aria-label="Upload personal identity verification document (PDF, PNG, or JPG)">
                                <i class="fas fa-cloud-upload-alt"></i>
                                <div class="upload-status-text nh-fs-135 nh-fw-600 nh-c-text nh-mb-4">Drag & drop your file here or <span class="nh-c-primary">browse</span></div>
                                <div class="nh-fs-115 nh-c-muted">PDF, PNG, JPG or JPEG up to <?= function_exists('getMaxDocMb') ? getMaxDocMb() : 5 ?>MB</div>
                                <input type="file" name="owner_document" id="ownerDoc" aria-label="Identity document file" accept=".pdf,.png,.jpg,.jpeg" style="display: none;">
                                <div class="file-name-preview" style="display: none; margin-top: 10px; font-size: 12.5px; font-weight: 600; color: #047857;"><i class="fas fa-file-alt nh-fs-14 nh-m-0"></i> <span></span></div>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($ownerPath): ?>
                        <div class="nh-mt-10">
                            <?php if (secureDocumentExists($ownerPath, 'owner')): ?>
                                <a href="<?= e(secureDocumentUrl($ownerPath, 'owner')) ?>" target="_blank" class="nh-fs-12 nh-c-primary nh-td-none nh-fw-600">
                                    <i class="fas fa-external-link-alt"></i> View Submitted Document
                                </a>
                            <?php else: ?>
                                <span class="nh-fs-12 nh-c-warning nh-fw-600"><i class="fas fa-exclamation-circle"></i> Submitted file unavailable on storage</span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            
            <!-- ========== SECTION 2: Business Verification (Company & Consultancy only) ========== -->
            <?php if ($needsCompanyDoc): ?>
            <div class="dashboard-card mb-3" style="border:1px solid <?= $compStatus === 'approved' ? 'rgba(0,217,165,0.3)' : 'var(--border-color)' ?>">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-16 nh-flex-wrap nh-gap-8">
                    <div class="nh-d-flex nh-ai-center nh-gap-10">
                        <div style="width:36px; height:36px; border-radius:8px; background:<?= $compStatus === 'approved' ? 'rgba(0,217,165,0.1)' : 'rgba(108,99,255,0.08)' ?>; display:flex; align-items:center; justify-content:center; color:<?= $compStatus === 'approved' ? 'var(--success)' : 'var(--primary)' ?>">
                            <i class="fas fa-building"></i>
                        </div>
                        <div>
                            <h3 class="nh-m-0 nh-ff-heading nh-fs-15">
                                Step 2: <?= $isConsultancy ? 'Consultancy' : 'Company' ?> Verification
                            </h3>
                            <span class="nh-fs-12 nh-c-muted">Required for <?= $isConsultancy ? 'consultancy/staffing agencies' : 'company accounts' ?></span>
                        </div>
                    </div>
                    <div id="kycCompanyBadgeWrap"><?= renderKycStatusBadge($compStatus) ?></div>
                </div>
                
                <?php if ($compStatus === 'approved'): ?>
                    <div style="background:rgba(0,217,165,0.06); border:1px solid rgba(0,217,165,0.15); border-radius:8px; padding:14px; font-size:13px; display:flex; align-items:center; gap:10px">
                        <i class="fas fa-check-circle nh-c-success nh-fs-18"></i>
                        <div>
                            <strong><?= $isConsultancy ? 'Consultancy' : 'Company' ?> Verified!</strong> 
                            Your business document has been approved and the verified badge is active.
                        </div>
                    </div>
                <?php else: ?>
                    <?= renderKycAlert($compStatus, $compNotes, $isConsultancy 
                        ? 'Your consultancy document was not accepted. Please re-upload a valid registration certificate.' 
                        : 'Your company document was not accepted. Please re-upload a valid GST/MSME certificate.') ?>
                    
                    <?php if (empty($company)): ?>
                        <div style="background:rgba(243,156,18,0.06); border:1px solid rgba(243,156,18,0.15); border-radius:8px; padding:14px; font-size:13px; display:flex; align-items:center; gap:10px; margin-bottom:14px">
                            <i class="fas fa-exclamation-circle nh-c-warning"></i>
                            <div>
                                <strong>Company profile not set up yet.</strong> 
                                Please <a href="<?= url('/recruiter/company') ?>" class="nh-c-primary nh-fw-600">create your company profile</a> first, then return here to upload verification documents.
                            </div>
                        </div>
                    <?php elseif ($compStatus !== 'pending'): ?>
                        <!-- Document guidance -->
                        <div style="background:rgba(108,99,255,0.04); border:1px solid rgba(108,99,255,0.1); border-radius:8px; padding:14px; margin-bottom:14px; font-size:13px">
                            <p style="margin:0 0 6px; font-weight:600; color:var(--primary)">
                                <i class="fas fa-certificate"></i> 
                                <?= $isConsultancy ? 'Consultancy Registration Document' : 'Company Registration Document' ?>
                            </p>
                            <p style="margin:0 0 6px; line-height:1.6; color:var(--text-secondary)">
                                <?php if ($isConsultancy): ?>
                                    Upload your <strong>GST Certificate</strong>, <strong>Shop &amp; Establishment Registration</strong>, 
                                    or <strong>MSME Certificate</strong>. The name must match your consultancy name.
                                <?php else: ?>
                                    Upload your <strong>GST Registration Certificate</strong> or <strong>Certificate of Incorporation (MCA)</strong>. 
                                    The company name must match your registered company name.
                                <?php endif; ?>
                            </p>
                            <p class="nh-m-0 nh-fs-12 nh-c-muted">
                                <strong>Accepted:</strong> 
                                <?= $isConsultancy 
                                    ? 'GST Certificate, Shop Registration, MSME Certificate' 
                                    : 'GST Certificate, Certificate of Incorporation, MSME Registration' 
                                ?> &middot; PDF, PNG, JPG (max <?= function_exists('getMaxDocMb') ? getMaxDocMb() : 5 ?>MB)
                            </p>
                        </div>
                        
                        <!-- Drag-and-Drop Area -->
                        <div class="form-group nh-mb-16">
                            <div class="drag-drop-zone" id="companyDragDropZone" role="button" tabindex="0" aria-label="Upload business verification document (PDF, PNG, or JPG)">
                                <i class="fas fa-cloud-upload-alt"></i>
                                <div class="upload-status-text nh-fs-135 nh-fw-600 nh-c-text nh-mb-4">Drag & drop your file here or <span class="nh-c-primary">browse</span></div>
                                <div class="nh-fs-115 nh-c-muted">PDF, PNG, JPG or JPEG up to <?= function_exists('getMaxDocMb') ? getMaxDocMb() : 5 ?>MB</div>
                                <input type="file" name="company_document" id="companyDoc" aria-label="Business verification document file" accept=".pdf,.png,.jpg,.jpeg" style="display: none;">
                                <div class="file-name-preview" style="display: none; margin-top: 10px; font-size: 12.5px; font-weight: 600; color: #047857;"><i class="fas fa-file-alt nh-fs-14 nh-m-0"></i> <span></span></div>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($compPath): ?>
                        <div class="nh-mt-10">
                            <?php if (secureDocumentExists($compPath, 'company')): ?>
                                <a href="<?= e(secureDocumentUrl($compPath, 'company')) ?>" target="_blank" class="nh-fs-12 nh-c-primary nh-td-none nh-fw-600">
                                    <i class="fas fa-external-link-alt"></i> View Submitted Document
                                </a>
                            <?php else: ?>
                                <span class="nh-fs-12 nh-c-warning nh-fw-600"><i class="fas fa-exclamation-circle"></i> Submitted file unavailable on storage</span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            
            <!-- Inline Upload Validation Feedback -->
            <div id="kycUploadAlert" role="alert" class="alert alert-error nh-mb-16" style="display:none;"></div>

            <!-- Submit Button -->
            <?php if ($canSubmit): ?>
                <button type="submit" class="btn btn-primary" style="padding:12px 28px; font-size:14px; font-weight:600; border-radius:10px">
                    <i class="fas fa-upload"></i> Submit Documents for Verification
                </button>
            <?php elseif ($kycComplete): ?>
                <div style="background:rgba(0,217,165,0.06); border:1px solid rgba(0,217,165,0.15); border-radius:12px; padding:20px; text-align:center">
                    <div class="nh-fs-36 nh-c-success nh-mb-10"><i class="fas fa-shield-alt"></i></div>
                    <h3 style="margin:0 0 6px; font-family:var(--font-heading)">All Verified!</h3>
                    <p style="color:var(--text-muted); font-size:13px; margin:0 0 16px">Your KYC verification is complete. You have full access to all recruiter features.</p>
                    <a href="<?= url('/recruiter/dashboard') ?>" class="btn btn-primary">
                        <i class="fas fa-th-large"></i> Go to Dashboard
                    </a>
                </div>
            <?php else: ?>
                <div style="background:rgba(243,156,18,0.05); border:1px solid rgba(243,156,18,0.15); border-radius:12px; padding:20px; text-align:center">
                    <div class="nh-fs-36 nh-c-warning nh-mb-10"><i class="fas fa-hourglass-half fa-spin"></i></div>
                    <h3 style="margin:0 0 6px; font-family:var(--font-heading)">Verification Under Review</h3>
                    <p style="color:var(--text-muted); font-size:13px; margin:0 0 16px">Your documents are being reviewed. This typically takes 2-4 hours. You can draft jobs in the meantime.</p>
                    <a href="<?= url('/recruiter/dashboard') ?>" class="btn btn-secondary">
                        <i class="fas fa-th-large"></i> Go to Dashboard
                    </a>
                </div>
            <?php endif; ?>
            
        </div>
    </div>
</form>

<script nonce="<?= cspNonce() ?>">
function initKycApprovalPage() {
    function showKycInlineError(msg) {
        var box = document.getElementById('kycUploadAlert');
        if (box) {
            box.textContent = msg;
            box.style.display = 'flex';
        }
        if (typeof window.showToast === 'function') {
            window.showToast(msg, 'error');
        }
    }

    function clearKycInlineError() {
        var box = document.getElementById('kycUploadAlert');
        if (box) {
            box.textContent = '';
            box.style.display = 'none';
        }
    }

    function setupDragDrop(zoneId, inputId) {
        const zone = document.getElementById(zoneId);
        if (!zone || zone.dataset.kycBound === '1') return;
        zone.dataset.kycBound = '1';
        const input = document.getElementById(inputId);
        if (!input) return;
        const preview = zone.querySelector('.file-name-preview');
        const previewText = preview ? preview.querySelector('span') : null;
        const statusText = zone.querySelector('.upload-status-text');
        
        zone.addEventListener('click', (e) => {
            if (e.target !== input) input.click();
        });
        zone.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                input.click();
            }
        });
        
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            zone.addEventListener(eventName, e => {
                e.preventDefault();
                e.stopPropagation();
            }, false);
        });
        
        ['dragenter', 'dragover'].forEach(eventName => {
            zone.addEventListener(eventName, () => zone.classList.add('dragging'), false);
        });
        
        ['dragleave', 'drop'].forEach(eventName => {
            zone.addEventListener(eventName, () => zone.classList.remove('dragging'), false);
        });
        
        zone.addEventListener('drop', e => {
            const dt = e.dataTransfer;
            const files = dt.files;
            if (files.length) {
                input.files = files;
                handleFileSelect(files[0]);
            }
        });
        
        input.addEventListener('change', () => {
            if (input.files.length) {
                handleFileSelect(input.files[0]);
            }
        });
        
        function handleFileSelect(file) {
            const allowedTypes = ['application/pdf', 'image/png', 'image/jpeg', 'image/jpg'];
            const maxMb = <?= function_exists('getMaxDocMb') ? (int)getMaxDocMb() : 5 ?>;
            const maxSize = maxMb * 1024 * 1024;
            
            if (!allowedTypes.includes(file.type)) {
                showKycInlineError('Invalid file format. Please upload a PDF, PNG, or JPG/JPEG image.');
                input.value = '';
                if (preview) preview.style.display = 'none';
                if (statusText) statusText.style.display = 'block';
                return;
            }
            
            if (file.size > maxSize) {
                showKycInlineError('File size exceeds the ' + maxMb + 'MB limit. Please compress your file and try again.');
                input.value = '';
                if (preview) preview.style.display = 'none';
                if (statusText) statusText.style.display = 'block';
                return;
            }
            
            clearKycInlineError();
            if (previewText) previewText.textContent = file.name + ' (' + (file.size / (1024 * 1024)).toFixed(2) + ' MB)';
            if (preview) preview.style.display = 'block';
            if (statusText) statusText.style.display = 'none';
        }
    }
    
    setupDragDrop('ownerDragDropZone', 'ownerDoc');
    setupDragDrop('companyDragDropZone', 'companyDoc');

    // Real-time KYC status live synchronization without manual refresh
    const badgeHtml = (status) => {
        if (status === 'approved' || status === 'verified') return '<span class="badge success" style="font-size:12px"><i class="fas fa-check-circle"></i> Approved</span>';
        if (status === 'pending') return '<span class="badge warning" style="font-size:12px"><i class="fas fa-hourglass-half"></i> Under Review</span>';
        if (status === 'rejected') return '<span class="badge" style="font-size:12px; background:rgba(185,28,28,0.12); color:#b91c1c"><i class="fas fa-times-circle"></i> Rejected</span>';
        if (status === 'changes_requested') return '<span class="badge warning" style="font-size:12px"><i class="fas fa-exclamation-triangle"></i> Correction Needed</span>';
        return '<span class="badge" style="font-size:12px; background:rgba(108,99,255,0.08); color:var(--primary)"><i class="fas fa-upload"></i> Not Submitted</span>';
    };

    const onKycUpdated = (e) => {
        const k = e.detail;
        if (!k) return;
        const fill = document.getElementById('kycProgressFill');
        if (fill && k.progress_percent !== undefined) {
            fill.style.width = k.progress_percent + '%';
            if (k.is_verified || k.overall_status === 'approved') {
                fill.style.background = 'var(--success)';
            }
        }
        const ownerWrap = document.getElementById('kycOwnerBadgeWrap');
        if (ownerWrap && k.owner_status) ownerWrap.innerHTML = badgeHtml(k.owner_status);
        const compWrap = document.getElementById('kycCompanyBadgeWrap');
        if (compWrap && k.company_status) compWrap.innerHTML = badgeHtml(k.company_status);

        // Reload approval panel cleanly after toast/animation if state changed drastically (e.g., approved/rejected) so action sections match DB state
        if (k.overall_status && ['approved', 'rejected', 'changes_requested'].includes(k.overall_status)) {
            setTimeout(() => window.location.reload(), 1600);
        }
    };

    if (!window.__nhKycListenerBound) {
        window.__nhKycListenerBound = true;
        if (typeof window.registerTabListener === 'function') {
            window.registerTabListener(window, 'nexhire:kyc_updated', onKycUpdated);
        } else {
            window.addEventListener('nexhire:kyc_updated', onKycUpdated);
        }
    }
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initKycApprovalPage);
} else {
    initKycApprovalPage();
}
</script>
