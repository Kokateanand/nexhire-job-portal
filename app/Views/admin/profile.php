<div class="dashboard-header">
    <div>
        <h1 class="dashboard-title">My Profile</h1>
        <p class="dashboard-subtitle">Manage your administrator account details, profile picture, and security credentials.</p>
    </div>
</div>

<div class="grid grid-3 gap-3">
    <!-- Left Column: Avatar Display & Actions -->
    <div class="grid-col-1">
        <div class="dashboard-card text-center mb-3">
            <div class="profile-avatar-container nh-pos-rel nh-square-150 nh-mx-auto nh-mb-20">
                <div class="profile-photo-wrapper" id="adminAvatarWrapper" style="width:100%; height:100%; border-radius:50%; overflow:hidden; border:3px solid var(--primary); display:flex; align-items:center; justify-content:center; background:var(--bg-input)">
                    <?php if (!empty($user['profile_photo'])): ?>
                        <img loading="lazy" decoding="async" src="<?= e(asset('uploads/' . $user['profile_photo'])) ?>" alt="Avatar" width="150" height="150" class="nh-w-100 nh-h-100 nh-obj-cover">
                    <?php else: ?>
                        <span class="avatar-initials" style="font-size:48px; font-weight:700; color:var(--primary); font-family:var(--font-display)"><?= e(getInitials($user['full_name'] ?? 'Admin')) ?></span>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="nh-d-flex nh-jc-center nh-gap-10 nh-mb-20">
                <form action="<?= url('/admin/profile/photo') ?>" method="POST" enctype="multipart/form-data" id="photoUploadForm" class="nh-d-iblock">
                    <?= csrf_field() ?>
                    <label for="photoInput" class="btn btn-ghost btn-sm nh-cur-pointer nh-d-iflex nh-ai-center nh-gap-6 nh-fs-12 nh-p-6-12 nh-br-6 nh-bg-sec nh-b-border nh-c-text">
                        <i class="fas fa-camera"></i> Change Photo
                    </label>
                    <input type="file" name="photo" id="photoInput" accept="image/*" style="display:none">
                </form>
                
                <button type="submit" form="removePhotoForm" id="removePhotoBtn" class="btn btn-ghost btn-sm" data-confirm="Remove your profile photo? This action cannot be undone." data-confirm-title="Remove Profile Photo" data-confirm-type="danger" data-confirm-text="Remove Photo" style="display: <?= !empty($user['profile_photo']) ? 'inline-flex' : 'none' ?>; align-items:center; gap:6px; font-size:12px; padding:6px 12px; border-radius:6px; background:rgba(220,53,69,0.1); border:1px solid rgba(220,53,69,0.2); color:#ff4d4d">
                    <i class="far fa-trash-alt"></i> Remove
                </button>
            </div>
            
            <h3 style="margin-bottom:4px; font-family:var(--font-display)"><?= e($user['full_name']) ?></h3>
            <p class="nh-c-muted nh-fs-13 nh-mb-0">Administrator</p>
            <span class="badge" style="background:var(--success-light); color:#065f46; font-size:11px; margin-top:8px; display:inline-block; border-radius:12px; padding:4px 10px; font-weight:600">Active Account</span>
        </div>
        
        <form id="removePhotoForm" action="<?= url('/admin/profile/photo/remove') ?>" method="POST" style="display:none">
            <?= csrf_field() ?>
        </form>
            
            <div class="dashboard-card">
                <h4 style="margin-bottom:12px; font-size:14px; font-family:var(--font-display); text-transform:uppercase; letter-spacing:1px; color:var(--text-muted)">Account Status</h4>
                <div class="nh-fs-13 nh-c-sec nh-lh-16">
                    <div class="nh-d-flex nh-jc-between nh-mb-8">
                        <span>Role:</span>
                        <strong style="color:var(--text-color)">Super Administrator</strong>
                    </div>
                    <div class="nh-d-flex nh-jc-between nh-mb-8">
                        <span>Last Login:</span>
                        <strong style="color:var(--text-color)"><?= !empty($user['last_login_at']) ? e(formatDateTime((string)$user['last_login_at'])) : 'Just now' ?></strong>
                    </div>
                    <div class="nh-d-flex nh-jc-between">
                        <span>Login IP:</span>
                        <strong style="color:var(--text-color); font-family:monospace"><?= e($user['last_login_ip'] ?? '127.0.0.1') ?></strong>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Right Column: Form Fields -->
        <div class="grid-col-2">
            <form action="<?= url('/admin/profile') ?>" method="POST" id="profileForm">
                <?= csrf_field() ?>
                
                <div class="dashboard-card mb-3">
                    <div class="dashboard-card-header">
                        <h3 class="dashboard-card-title"><i class="fas fa-user-cog nh-c-primary nh-mr-8"></i> Personal Details</h3>
                    </div>
                    
                    <div class="form-group">
                        <label for="fullName">Full Name <span class="nh-c-danger">*</span></label>
                        <input type="text" name="full_name" id="fullName" value="<?= e($user['full_name']) ?>" required placeholder="Enter full name">
                    </div>
                    
                    <div class="grid grid-2 gap-2">
                        <div class="form-group">
                            <label for="email">Email Address <span class="nh-c-danger">*</span></label>
                            <input type="email" name="email" id="email" value="<?= e($user['email']) ?>" required placeholder="admin@domain.com">
                        </div>
                        <div class="form-group">
                            <label for="mobile">Mobile Number <span class="nh-c-danger">*</span></label>
                            <input type="text" name="mobile" id="mobile" value="<?= e($user['mobile']) ?>" required placeholder="+91 98765 43210">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="jobTitle">Job Title / Role Designation (for Blog Author Bio)</label>
                        <input type="text" name="job_title" id="jobTitle" value="<?= e($user['job_title'] ?? '') ?>" placeholder="e.g. Senior Talent Acquisition Specialist, Career Coach">
                    </div>
                    
                    <div class="form-group">
                        <label for="bio">Biography / Professional Profile Summary (for Blog Author Bio)</label>
                        <textarea name="bio" id="bio" rows="4" placeholder="Describe your experience, background, and expert insights to display on career blogs..."><?= e($user['bio'] ?? '') ?></textarea>
                    </div>

                    <div class="grid grid-3 gap-2">
                        <div class="form-group">
                            <label for="linkedinUrl"><i class="fab fa-linkedin" style="color:#0077b5; margin-right:4px"></i> LinkedIn URL</label>
                            <input type="url" name="linkedin_url" id="linkedinUrl" value="<?= e($user['linkedin_url'] ?? '') ?>" placeholder="https://linkedin.com/in/username">
                        </div>
                        <div class="form-group">
                            <label for="githubUrl"><i class="fab fa-github" style="color:var(--text-color); margin-right:4px"></i> GitHub URL</label>
                            <input type="url" name="github_url" id="githubUrl" value="<?= e($user['github_url'] ?? '') ?>" placeholder="https://github.com/username">
                        </div>
                        <div class="form-group">
                            <label for="websiteUrl"><i class="fas fa-globe nh-c-primary nh-mr-4"></i> Website / Portfolio</label>
                            <input type="url" name="website_url" id="websiteUrl" value="<?= e($user['website_url'] ?? '') ?>" placeholder="https://yourwebsite.com">
                        </div>
                    </div>
                </div>
                
                <div class="dashboard-card mb-3">
                    <div class="dashboard-card-header">
                        <h3 class="dashboard-card-title"><i class="fas fa-key nh-c-primary nh-mr-8"></i> Update Password</h3>
                    </div>
                    <p class="nh-fs-13 nh-c-muted nh-mb-16">Leave blank if you do not want to change your current login password.</p>
                    
                    <div class="grid grid-2 gap-2">
                        <div class="form-group">
                            <label for="newPassword">New Password</label>
                            <input type="password" name="new_password" id="newPassword" autocomplete="new-password" placeholder="Minimum 6 characters">
                        </div>
                        <div class="form-group">
                            <label for="confirmPassword">Confirm Password</label>
                            <input type="password" name="confirm_password" id="confirmPassword" autocomplete="new-password" placeholder="Re-type new password">
                        </div>
                    </div>
                </div>
                
                <div class="nh-d-flex nh-jc-end">
                    <button type="submit" class="btn btn-primary" style="padding:12px 24px; font-weight:600;"><i class="fas fa-save nh-mr-6"></i> Save Profile Details</button>
                </div>
            </form>

            <!-- Mandatory Administrator Two-Factor Authentication (TOTP) Card -->
            <div class="dashboard-card mt-3" style="margin-top:24px; border:1px solid rgba(108,99,255,0.25);">
                <div class="dashboard-card-header nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-10">
                    <div>
                        <h3 class="dashboard-card-title nh-m-0"><i class="fas fa-shield-alt nh-c-primary nh-mr-8"></i> Two-Factor Authentication (Mandatory for Admin)</h3>
                        <p style="font-size:12.5px; color:var(--text-muted); margin:4px 0 0;">RFC 6238 TOTP secret encrypted at rest (AES-256-GCM) with single-use SHA-256 recovery codes.</p>
                    </div>
                    <?php if (!empty($user['two_factor_enabled'])): ?>
                        <span class="badge" style="background:rgba(16,185,129,0.12); color:#047857; padding:5px 12px; border-radius:20px; font-weight:700; font-size:12px;">
                            <i class="fas fa-check-circle"></i> Mandatory &amp; Active
                        </span>
                    <?php else: ?>
                        <span class="badge" style="background:rgba(217,119,6,0.12); color:#b45309; padding:5px 12px; border-radius:20px; font-weight:700; font-size:12px;">
                            <i class="fas fa-exclamation-triangle"></i> Setup Required
                        </span>
                    <?php endif; ?>
                </div>

                <?php if (Session::has('new_2fa_backup_codes')): $adminBackupCodesPlain = Session::get('new_2fa_backup_codes'); Session::remove('new_2fa_backup_codes'); ?>
                    <?php if (is_array($adminBackupCodesPlain) && !empty($adminBackupCodesPlain)): ?>
                    <div role="status" style="background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.3); border-radius:10px; padding:14px; margin-bottom:16px;">
                        <strong style="font-size:13px; color:#065f46; display:block; margin-bottom:6px;"><i class="fas fa-key"></i> Save Your One-Time Administrator Recovery Codes</strong>
                        <p style="font-size:12px; color:#047857; margin:0 0 8px;">Each code can only be used once and is stored as a SHA-256 hash. Store these in a safe password manager.</p>
                        <div class="nh-d-flex nh-flex-wrap nh-gap-8 nh-ff-mono nh-fs-125">
                            <?php foreach ($adminBackupCodesPlain as $rc): ?>
                                <code class="nh-bg-card nh-p-4-8 nh-br-6 nh-b-border nh-c-text"><?= e($rc) ?></code>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                <?php endif; ?>

                <?php
                $totpQrCfg = [
                    'secret'       => $secret ?? '',
                    'qrUri'        => $qrUri ?? '',
                    'title'        => !empty($user['two_factor_enabled']) ? 'Rotate Authenticator QR Code / Key (Optional)' : '1. Scan QR Code with Authenticator App',
                    'keyHeading'   => !empty($user['two_factor_enabled']) ? 'NEW AUTHENTICATOR KEY' : 'SETUP AUTHENTICATOR KEY',
                    'accountEmail' => $user['email'] ?? '',
                    'note'         => 'Type: Time-based (TOTP) · Algorithm: SHA-1 · Digits: 6 · Interval: 30s. Disabling 2FA is locked for administrator accounts.',
                    'secretId'     => 'adminTotpSecretCode',
                    'copyBtnId'    => 'adminCopyTotpSecretBtn',
                ];
                require APP_PATH . '/Views/shared/totp_qr_box.php';
                ?>

                <form action="<?= url('/admin/profile/2fa/enable') ?>" method="POST" class="nh-d-flex nh-gap-12 nh-ai-end nh-flex-wrap">
                    <?= csrf_field() ?>
                    <input type="hidden" name="secret" value="<?= e($secret ?? '') ?>">
                    <div class="nh-flex-min-220">
                        <label for="admin_totp_code_input" class="nh-fw-600 nh-fs-13 nh-d-block nh-mb-6">Enter 6-Digit Authenticator Code to <?= !empty($user['two_factor_enabled']) ? 'Rotate Key' : 'Activate 2FA' ?></label>
                        <input type="text" name="code" id="admin_totp_code_input" required maxlength="6" pattern="[0-9]{6}" inputmode="numeric" placeholder="e.g. 481920" class="form-control" style="height:42px; font-family:monospace; font-size:16px; font-weight:700; letter-spacing:3px;">
                    </div>
                    <button type="submit" class="btn btn-primary" style="height:42px; padding:0 20px;">
                        <i class="fas fa-sync-alt"></i> <?= !empty($user['two_factor_enabled']) ? 'Verify &amp; Rotate Key' : 'Verify &amp; Activate 2FA' ?>
                    </button>
                </form>
            </div>
        </div>
</div>

<script nonce="<?= cspNonce() ?>">
(function initAdminProfileAvatar() {
    const photoInput = document.getElementById('photoInput');
    const photoUploadForm = document.getElementById('photoUploadForm');
    const removePhotoForm = document.getElementById('removePhotoForm');
    const removePhotoBtn = document.getElementById('removePhotoBtn');
    const adminAvatarWrapper = document.getElementById('adminAvatarWrapper');

    function getLiveCsrf() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.content) return meta.content;
        const inp = document.querySelector('input[name="_csrf_token"]');
        return inp ? inp.value : '';
    }

    function notifyUser(message, type) {
        if (typeof window.showToast === 'function') {
            window.showToast(message, type || 'info');
        }
    }

    function buildAvatarImg(src, sizePx) {
        const img = document.createElement('img');
        img.src = src;
        img.alt = 'Admin Profile Photo';
        img.width = sizePx;
        img.height = sizePx;
        img.loading = 'lazy';
        if (sizePx >= 100) {
            img.style.width = '100%';
            img.style.height = '100%';
            img.style.objectFit = 'cover';
        }
        return img;
    }

    if (photoInput && photoUploadForm && photoInput.dataset.profileBound !== '1') {
        photoInput.dataset.profileBound = '1';
        photoInput.addEventListener('change', function() {
            if (!photoInput.files.length) return;

            const formData = new FormData(photoUploadForm);
            const liveCsrf = getLiveCsrf();
            if (liveCsrf) {
                formData.set('_csrf_token', liveCsrf);
            }

            const originalWrapperHTML = adminAvatarWrapper ? adminAvatarWrapper.innerHTML : '';
            if (adminAvatarWrapper) {
                adminAvatarWrapper.innerHTML = '<span style="font-size:14px; color:var(--text-muted)"><i class="fas fa-spinner fa-spin"></i></span>';
            }

            fetch(photoUploadForm.action, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': liveCsrf
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    if (adminAvatarWrapper) {
                        adminAvatarWrapper.innerHTML = '';
                        adminAvatarWrapper.appendChild(buildAvatarImg(data.path || '', 128));
                    }
                    if (removePhotoBtn) {
                        removePhotoBtn.style.display = 'inline-flex';
                    }
                    document.querySelectorAll('.nav-user-avatar, .sidebar-avatar').forEach(el => {
                        el.innerHTML = '';
                        el.appendChild(buildAvatarImg(data.path || '', 48));
                    });
                    notifyUser(data.message || 'Profile photo updated.', 'success');
                } else {
                    if (adminAvatarWrapper) {
                        adminAvatarWrapper.innerHTML = originalWrapperHTML;
                    }
                    notifyUser(data.error || 'Failed to update photo.', 'error');
                }
            })
            .catch(err => {
                console.error(err);
                if (adminAvatarWrapper) {
                    adminAvatarWrapper.innerHTML = originalWrapperHTML;
                }
                notifyUser('An error occurred during upload.', 'error');
            });
        });
    }

    if (removePhotoForm && removePhotoForm.dataset.profileBound !== '1') {
        removePhotoForm.dataset.profileBound = '1';
        removePhotoForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const doRemove = function() {
                const formData = new FormData(removePhotoForm);
                const liveCsrf = getLiveCsrf();
                if (liveCsrf) {
                    formData.set('_csrf_token', liveCsrf);
                }

                fetch(removePhotoForm.action, {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': liveCsrf
                    }
                })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        if (adminAvatarWrapper) {
                            const initSpan = document.createElement('span');
                            initSpan.className = 'avatar-initials';
                            initSpan.style.cssText = 'font-size:48px; font-weight:700; color:var(--primary); font-family:var(--font-display)';
                            initSpan.textContent = data.initials || '';
                            adminAvatarWrapper.innerHTML = '';
                            adminAvatarWrapper.appendChild(initSpan);
                        }
                        if (removePhotoBtn) {
                            removePhotoBtn.style.display = 'none';
                        }
                        document.querySelectorAll('.nav-user-avatar, .sidebar-avatar').forEach(el => {
                            el.textContent = data.initials || '';
                        });
                        notifyUser(data.message || 'Profile photo removed.', 'success');
                    } else {
                        notifyUser(data.error || 'Failed to remove photo.', 'error');
                    }
                })
                .catch(err => {
                    console.error(err);
                    notifyUser('An error occurred.', 'error');
                });
            };
            if (typeof window.confirmModal === 'function') {
                window.confirmModal({
                    title: 'Remove Profile Photo',
                    message: 'Are you sure you want to remove your profile photo?',
                    confirmText: 'Remove Photo',
                    type: 'danger'
                }).then(function(ok) {
                    if (ok) doRemove();
                });
            }
        });
    }
})();
</script>


