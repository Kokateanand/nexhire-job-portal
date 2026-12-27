<?php
$isSelf = ((int)$user['id'] === (int)Session::userId());
$isDeleted = (($user['status'] ?? '') === 'deleted');
$company = $recruiterData['company'] ?? [];
$photoPath = !empty($user['profile_photo']) ? ltrim((string)$user['profile_photo'], '/\\') : '';
$hasPhoto = $photoPath !== '' && defined('ROOT_PATH') && file_exists(ROOT_PATH . '/public/uploads/' . $photoPath);
$statusBadgeClass = match ($user['status']) {
    'active'                                        => 'badge-success',
    'pending', 'unverified', 'pending_verification' => 'badge-warning',
    'suspended', 'banned', 'deleted'                => 'badge-danger',
    default                                         => 'badge-secondary',
};
$roleLockedForSubAdmin = ($user['role'] === ROLE_ADMIN && empty($isSuperAdmin));
?>

<link rel="stylesheet" href="<?= asset('css/admin/user-detail.css') ?>">

<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-12">
    <div>
        <h1 class="dashboard-title">Manage User: <?= e($user['full_name']) ?></h1>
        <p class="dashboard-subtitle">Complete profile editing, role &amp; verification governance, credential resets, and lifecycle audit.</p>
    </div>
    <a href="<?= url('/admin/users') ?>" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back to Users</a>
</div>

<?php if (!empty($oneTimeCredentials)): ?>
    <div id="oneTimeCredentialsCard" class="dashboard-card mb-3" style="border:1px solid rgba(16,185,129,0.5); background:rgba(16,185,129,0.08);">
        <div class="nh-d-flex nh-jc-between nh-ai-start nh-gap-12 nh-flex-wrap">
            <div>
                <h3 style="margin:0 0 6px 0; color:#047857; font-size:16px;"><i class="fas fa-key"></i> One-Time Temporary Credentials Ready</h3>
                <p style="margin:0 0 8px 0; font-size:13.5px; color:var(--text-primary);">
                    Copy this generated password now — it is shown once and is never logged or displayed again.
                </p>
                <div class="nh-d-flex nh-flex-wrap nh-gap-12 nh-ai-center nh-fs-135">
                    <span><strong>Email:</strong> <code><?= e($oneTimeCredentials['email'] ?? '') ?></code></span>
                    <span><strong>Password:</strong> <code id="oneTimePassValue" style="font-weight:700; padding:3px 8px; border-radius:6px; background:var(--bg-secondary); border:1px solid var(--border-color);"><?= e($oneTimeCredentials['password'] ?? '') ?></code></span>
                    <button type="button" id="btnCopyOneTimePass" class="btn btn-primary btn-sm"><i class="fas fa-copy"></i> Copy Password</button>
                    <span id="oneTimeCopyStatus" class="nh-fs-125 nh-c-green nh-fw-600"></span>
                </div>
            </div>
            <button type="button" id="btnDismissOneTimeCard" class="btn btn-ghost btn-sm" aria-label="Dismiss credentials banner"><i class="fas fa-times"></i> Dismiss</button>
        </div>
    </div>
<?php endif; ?>

<?php if ($roleLockedForSubAdmin): ?>
    <div class="dashboard-card mb-3" style="border:1px solid rgba(245,158,11,0.45); background:rgba(245,158,11,0.08);">
        <div style="display:flex; align-items:center; gap:10px; font-size:13.5px; color:#92400e;">
            <i class="fas fa-user-lock nh-fs-18"></i>
            <span><strong>Protected Administrator Account:</strong> Only a Super Administrator can edit, reset credentials, or archive/delete another administrator account.</span>
        </div>
    </div>
<?php endif; ?>

<div class="grid grid-3 gap-3">
    <!-- Left Column: Profile Hero, Full Edit, Credentials & Danger Zone -->
    <div class="grid-col-1">
        <!-- Hero Summary -->
        <div class="dashboard-card text-center mb-3">
            <div style="width:96px; height:96px; border-radius:50%; overflow:hidden; background:var(--bg-secondary); display:flex; align-items:center; justify-content:center; border:2px solid var(--primary); margin:0 auto 14px">
                <?php if ($hasPhoto): ?>
                    <img loading="lazy" decoding="async" src="<?= e(asset('uploads/' . $photoPath)) ?>" alt="<?= e($user['full_name'] ?? 'User') ?> profile photo" width="96" height="96" class="nh-w-100 nh-h-100 nh-obj-cover">
                <?php else: ?>
                    <span style="font-weight:700; font-size:30px"><?= e(getInitials($user['full_name'])) ?></span>
                <?php endif; ?>
            </div>

            <h3 style="margin-bottom:4px; font-family:var(--font-display)"><?= e($user['full_name']) ?></h3>
            <p style="color:var(--text-muted); font-size:13.5px; margin-bottom:12px; word-break:break-word;">
                <a href="mailto:<?= e($user['email']) ?>" class="nh-c-inherit nh-td-none"><i class="fas fa-envelope"></i> <?= e($user['email']) ?></a>
            </p>

            <div class="nh-d-flex nh-jc-center nh-gap-6 nh-flex-wrap">
                <span class="badge nh-tt-upper nh-bg-sec nh-b-border nh-fw-700">
                    <?= e($user['role']) ?>
                </span>
                <span class="badge <?= e($statusBadgeClass) ?>">
                    <?= e(ucwords(str_replace('_', ' ', $user['status']))) ?>
                </span>
                <?php if (!empty($user['two_factor_enabled'])): ?>
                    <span class="badge badge-info"><i class="fas fa-shield-alt"></i> 2FA On</span>
                <?php endif; ?>
                <?php if ($isSelf): ?>
                    <span class="badge badge-primary">Current Session</span>
                <?php endif; ?>
            </div>

            <?php if ($user['role'] === ROLE_RECRUITER && !$isDeleted): ?>
                <div class="nh-mt-14">
                    <form action="<?= url('/messages/start') ?>" method="POST" class="nh-m-0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="recruiter_id" value="<?= (int)$user['id'] ?>">
                        <button type="submit" class="btn btn-primary btn-block">
                            <i class="fas fa-comments"></i> Chat with Recruiter
                        </button>
                    </form>
                </div>
            <?php endif; ?>
        </div>

        <!-- Edit Account & Profile Details -->
        <div class="dashboard-card mb-3">
            <h3 style="margin-bottom:14px; font-family:var(--font-display)"><i class="fas fa-user-edit nh-c-primary nh-mr-6"></i> Edit Account &amp; Profile</h3>
            <form action="<?= e(url('/admin/users/update/' . $user['id'])) ?>" method="POST" class="user-detail-form" id="editUserDetailsForm">
                <?= csrf_field() ?>
                <?php if (!empty($user['updated_at'])): ?>
                    <input type="hidden" name="expected_updated_at" value="<?= e((string)$user['updated_at']) ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="editFullName">Full Name *</label>
                    <input type="text" id="editFullName" name="full_name" required minlength="2" maxlength="100" value="<?= e($user['full_name']) ?>">
                </div>

                <div class="form-group">
                    <label for="editEmail">Email Address *</label>
                    <input type="email" id="editEmail" name="email" required maxlength="150" value="<?= e($user['email']) ?>">
                </div>

                <div class="form-group">
                    <label for="editMobile">Mobile Number <?= !empty($user['mobile']) ? '(10-digit Indian) *' : '(10-digit Indian, Optional)' ?></label>
                    <input type="tel" id="editMobile" name="mobile" <?= !empty($user['mobile']) ? 'required' : '' ?> maxlength="15" value="<?= e($user['mobile'] ?? '') ?>" placeholder="9876543210">
                </div>

                <div class="form-group">
                    <label for="statusSelect">Account Status *</label>
                    <select name="status" id="statusSelect" required>
                        <option value="active" <?= $user['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                        <option value="pending" <?= $user['status'] === 'pending' ? 'selected' : '' ?>>Pending Verification</option>
                        <option value="unverified" <?= $user['status'] === 'unverified' ? 'selected' : '' ?>>Unverified</option>
                        <option value="pending_verification" <?= $user['status'] === 'pending_verification' ? 'selected' : '' ?>>Pending Company KYC</option>
                        <option value="suspended" <?= $user['status'] === 'suspended' ? 'selected' : '' ?>>Suspended / Blocked</option>
                        <option value="banned" <?= $user['status'] === 'banned' ? 'selected' : '' ?>>Banned</option>
                        <option value="deleted" <?= $user['status'] === 'deleted' ? 'selected' : '' ?>>Archived / Deleted</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="roleSelect">Account Role *</label>
                    <select name="role" id="roleSelect" required <?= $roleLockedForSubAdmin ? 'disabled' : '' ?>>
                        <option value="jobseeker" <?= $user['role'] === 'jobseeker' ? 'selected' : '' ?>>Candidate (Job Seeker)</option>
                        <option value="recruiter" <?= $user['role'] === 'recruiter' ? 'selected' : '' ?>>Recruiter / Employer</option>
                        <?php if (!empty($isSuperAdmin) || $user['role'] === ROLE_ADMIN): ?>
                            <option value="admin" <?= $user['role'] === 'admin' ? 'selected' : '' ?>>Platform Administrator</option>
                        <?php endif; ?>
                    </select>
                    <?php if ($roleLockedForSubAdmin): ?>
                        <input type="hidden" name="role" value="admin">
                    <?php endif; ?>
                    <small class="nh-c-muted nh-fs-115 nh-d-block nh-mt-4 nh-lh-14">
                        <i class="fas fa-magic nh-c-primary"></i> Switching to <strong>Recruiter</strong> auto-creates company profile &amp; workspace.
                    </small>
                </div>

                <div class="form-group" id="editCompanyNameGroup" style="display:<?= $user['role'] === ROLE_RECRUITER ? 'block' : 'none' ?>;">
                    <label for="editCompanyName">Recruiter Company Name</label>
                    <input type="text" id="editCompanyName" name="company_name" maxlength="200" value="<?= e($company['name'] ?? '') ?>" placeholder="Company or Organization Name">
                </div>

                <div class="form-group">
                    <label for="editJobTitle">Job Title / Designation</label>
                    <input type="text" id="editJobTitle" name="job_title" maxlength="150" value="<?= e($user['job_title'] ?? '') ?>" placeholder="e.g. Talent Acquisition Manager">
                </div>

                <div class="form-group">
                    <label for="editLanguage">Language</label>
                    <select id="editLanguage" name="preferred_language">
                        <option value="en" selected>English</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="editBio">Bio / Summary</label>
                    <textarea id="editBio" name="bio" rows="3" maxlength="2000"><?= e($user['bio'] ?? '') ?></textarea>
                </div>

                <div class="form-group">
                    <label for="editLinkedin">LinkedIn URL</label>
                    <input type="url" id="editLinkedin" name="linkedin_url" value="<?= e($user['linkedin_url'] ?? '') ?>" placeholder="https://linkedin.com/in/...">
                </div>

                <div class="form-group">
                    <label for="editGithub">GitHub URL</label>
                    <input type="url" id="editGithub" name="github_url" value="<?= e($user['github_url'] ?? '') ?>" placeholder="https://github.com/...">
                </div>

                <div class="form-group">
                    <label for="editWebsite">Website / Portfolio URL</label>
                    <input type="url" id="editWebsite" name="website_url" value="<?= e($user['website_url'] ?? '') ?>" placeholder="https://...">
                </div>

                <div style="display:flex; flex-direction:column; gap:8px; margin:12px 0 16px; font-size:13px;">
                    <label class="nh-d-flex nh-ai-center nh-gap-8 nh-m-0 nh-cur-pointer nh-c-text">
                        <input type="checkbox" name="email_verified" value="1" <?= !empty($user['email_verified']) ? 'checked' : '' ?> style="width:16px; height:16px; margin:0;">
                        <span>Email Verified</span>
                    </label>
                    <label class="nh-d-flex nh-ai-center nh-gap-8 nh-m-0 nh-cur-pointer nh-c-text">
                        <input type="checkbox" name="mobile_verified" value="1" <?= !empty($user['mobile_verified']) ? 'checked' : '' ?> style="width:16px; height:16px; margin:0;">
                        <span>Mobile Verified</span>
                    </label>
                </div>

                <button type="submit" class="btn btn-primary btn-block" <?= $roleLockedForSubAdmin ? 'disabled title="Super Admin privileges required"' : '' ?>><i class="fas fa-save"></i> Save Account Changes</button>
            </form>
        </div>

        <!-- Credentials, Verification & Security Controls -->
        <div class="dashboard-card mb-3">
            <h3 style="margin-bottom:14px; font-family:var(--font-display)"><i class="fas fa-key nh-c-primary nh-mr-6"></i> Security &amp; Credentials</h3>

            <?php if (!$isSelf && !$roleLockedForSubAdmin): ?>
                <form action="<?= e(url('/admin/users/reset-password/' . $user['id'])) ?>" method="POST" class="user-detail-form nh-mb-14">
                    <?= csrf_field() ?>
                    <input type="hidden" name="mode" value="set_password">
                    <div class="form-group">
                        <label for="resetNewPassword">Set New Password</label>
                        <div class="umg-pw-wrap">
                            <input type="password" id="resetNewPassword" name="new_password" minlength="8" autocomplete="new-password" placeholder="Min 8 chars, upper, lower, digit, symbol" required>
                            <button type="button" class="btn-toggle-pw" data-target="resetNewPassword" aria-label="Toggle new password visibility"><i class="fas fa-eye"></i></button>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="resetConfirmPassword">Confirm New Password</label>
                        <div class="umg-pw-wrap">
                            <input type="password" id="resetConfirmPassword" name="confirm_password" minlength="8" autocomplete="new-password" required>
                            <button type="button" class="btn-toggle-pw" data-target="resetConfirmPassword" aria-label="Toggle confirm password visibility"><i class="fas fa-eye"></i></button>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-secondary btn-block">
                        <i class="fas fa-lock"></i> Reset Password &amp; Revoke Sessions
                    </button>
                </form>

                <?php if (!in_array($user['status'], ['deleted', 'banned'], true)): ?>
                <form action="<?= e(url('/admin/users/reset-password/' . $user['id'])) ?>" method="POST" class="nh-mb-10">
                    <?= csrf_field() ?>
                    <input type="hidden" name="mode" value="send_reset_link">
                    <button type="submit" class="btn btn-ghost btn-block nh-b-border">
                        <i class="fas fa-paper-plane"></i> Email Password Reset Link
                    </button>
                </form>
                <?php endif; ?>
            <?php elseif ($roleLockedForSubAdmin): ?>
                <p class="nh-fs-125 nh-c-muted nh-mb-12">
                    Credential controls for administrator accounts require Super Administrator privileges.
                </p>
            <?php else: ?>
                <p class="nh-fs-125 nh-c-muted nh-mb-12">
                    To change your own password or 2FA settings, use <a href="<?= url('/admin/profile') ?>" class="nh-c-primary">Admin → My Profile</a>.
                </p>
            <?php endif; ?>

            <div class="nh-d-flex nh-flex-col nh-gap-8 nh-mt-8">
                <?php if ((empty($user['email_verified']) || empty($user['mobile_verified'])) && !$roleLockedForSubAdmin): ?>
                    <form action="<?= e(url('/admin/users/verify/' . $user['id'])) ?>" method="POST" class="nh-m-0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="verify_action" value="verify_all">
                        <button type="submit" class="btn btn-ghost btn-block" style="border:1px solid rgba(16,185,129,0.4); color:#047857;">
                            <i class="fas fa-check-double"></i> Verify Email &amp; Mobile Now
                        </button>
                    </form>
                <?php endif; ?>

                <?php if (!empty($user['two_factor_enabled']) && !$isSelf && !$roleLockedForSubAdmin): ?>
                    <form action="<?= e(url('/admin/users/disable-2fa/' . $user['id'])) ?>" method="POST" class="nh-m-0">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-ghost btn-block" style="border:1px solid rgba(245,158,11,0.4); color:#92400e;">
                            <i class="fas fa-shield-alt"></i> Emergency Reset User 2FA
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <!-- Account Lifecycle / Danger Zone -->
        <?php if (!$isSelf && !$roleLockedForSubAdmin): ?>
            <div class="dashboard-card user-danger-box">
                <h3 style="margin-bottom:10px; font-family:var(--font-display); color:#b91c1c;"><i class="fas fa-exclamation-triangle nh-mr-6"></i> Account Lifecycle</h3>

                <?php if ($isDeleted): ?>
                    <p class="nh-fs-125 nh-c-muted nh-mb-12">
                        This account is currently archived (soft-deleted) and cannot sign in.
                    </p>
                    <form action="<?= e(url('/admin/users/restore/' . $user['id'])) ?>" method="POST" class="nh-mb-12">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-primary btn-block">
                            <i class="fas fa-undo"></i> Restore User Account
                        </button>
                    </form>
                <?php else: ?>
                    <p class="nh-fs-125 nh-c-muted nh-mb-10">
                        Archiving blocks sign-in, invalidates sessions, and pauses active recruiter jobs while keeping records restorable.
                    </p>
                    <form action="<?= e(url('/admin/users/delete/' . $user['id'])) ?>" method="POST" class="nh-mb-12">
                        <?= csrf_field() ?>
                        <input type="hidden" name="delete_type" value="soft">
                        <button type="submit" class="btn btn-secondary btn-block" style="border-color:rgba(239,68,68,0.4); color:#b91c1c;">
                            <i class="fas fa-archive"></i> Archive (Soft Delete)
                        </button>
                    </form>
                <?php endif; ?>

                <details class="nh-mt-8">
                    <summary class="nh-cur-pointer nh-fs-125 nh-fw-600 nh-c-red">Permanent Deletion (Irreversible)</summary>
                    <form action="<?= e(url('/admin/users/delete/' . $user['id'])) ?>" method="POST" class="user-detail-form nh-mt-10">
                        <?= csrf_field() ?>
                        <input type="hidden" name="delete_type" value="permanent">
                        <div class="form-group">
                            <label for="confirmPermanentEmail">Type <code><?= e($user['email']) ?></code> to confirm permanent delete:</label>
                            <input type="email" id="confirmPermanentEmail" name="confirm_email" required placeholder="<?= e($user['email']) ?>">
                        </div>
                        <button type="submit" class="btn btn-danger btn-block" style="background:#dc2626; color:#fff; border-color:#dc2626;">
                            <i class="fas fa-trash-alt"></i> Permanently Delete Account
                        </button>
                    </form>
                </details>
            </div>
        <?php endif; ?>
    </div>

    <!-- Right Column: Overview, Role Workspace & Audited History -->
    <div class="grid-col-2">
        <div class="dashboard-card">
            <div class="dashboard-card-header">
                <h3 class="dashboard-card-title">Profile Information &amp; Security Telemetry</h3>
            </div>

            <div class="nh-fs-14">
                <div class="grid grid-2 gap-2 nh-bb-border nh-pb-12 nh-mb-12">
                    <div>
                        <strong class="nh-c-muted">User ID</strong>
                        <p class="nh-fs-15 nh-fw-600 nh-mt-4">#<?= (int)$user['id'] ?></p>
                    </div>
                    <div>
                        <strong class="nh-c-muted">Role Group</strong>
                        <p class="nh-fs-15 nh-fw-600 nh-mt-4"><?= e(ucfirst($user['role'])) ?></p>
                    </div>
                </div>

                <div class="grid grid-2 gap-2 nh-bb-border nh-pb-12 nh-mb-12">
                    <div>
                        <strong class="nh-c-muted">Email Address</strong>
                        <p style="font-size:15px; font-weight:600; margin-top:4px; word-break:break-word;">
                            <a href="mailto:<?= e($user['email']) ?>" class="nh-c-primary nh-td-none"><i class="fas fa-envelope nh-fs-13"></i> <?= e($user['email']) ?></a>
                        </p>
                    </div>
                    <div>
                        <strong class="nh-c-muted">Mobile Number</strong>
                        <p class="nh-fs-15 nh-fw-600 nh-mt-4">
                            <?php if (!empty($user['mobile'])): ?>
                                <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $user['mobile'])) ?>" class="nh-c-primary nh-td-none"><i class="fas fa-phone-alt nh-fs-13"></i> <?= e($user['mobile']) ?></a>
                            <?php else: ?>
                                Not provided
                            <?php endif; ?>
                        </p>
                    </div>
                </div>

                <div class="grid grid-2 gap-2 nh-bb-border nh-pb-12 nh-mb-12">
                    <div>
                        <strong class="nh-c-muted">Email Verified</strong>
                        <p class="nh-fs-14 nh-fw-600 nh-mt-4">
                            <?= !empty($user['email_verified']) ? ('Yes' . (!empty($user['email_verified_at']) ? ' (' . e(formatDate((string)$user['email_verified_at'])) . ')' : '')) : 'No' ?>
                        </p>
                    </div>
                    <div>
                        <strong class="nh-c-muted">Mobile Verified</strong>
                        <p class="nh-fs-14 nh-fw-600 nh-mt-4">
                            <?= !empty($user['mobile_verified']) ? ('Yes' . (!empty($user['mobile_verified_at']) ? ' (' . e(formatDate((string)$user['mobile_verified_at'])) . ')' : '')) : 'No' ?>
                        </p>
                    </div>
                </div>

                <div class="grid grid-2 gap-2 nh-bb-border nh-pb-12 nh-mb-12">
                    <div>
                        <strong class="nh-c-muted">Registration Date</strong>
                        <p class="nh-fs-15 nh-fw-600 nh-mt-4"><?= e(formatDateTime((string)$user['created_at'])) ?></p>
                    </div>
                    <div>
                        <strong class="nh-c-muted">Session Version / 2FA</strong>
                        <p class="nh-fs-15 nh-fw-600 nh-mt-4">
                            v<?= (int)($user['session_version'] ?? 1) ?> · <?= !empty($user['two_factor_enabled']) ? '2FA Enabled' : '2FA Off' ?>
                        </p>
                    </div>
                </div>

                <div class="grid grid-2 gap-2">
                    <div>
                        <strong class="nh-c-muted">Last Login</strong>
                        <p class="nh-fs-14 nh-fw-600 nh-mt-4">
                            <?= !empty($user['last_login_at']) ? e(formatDateTime((string)$user['last_login_at'])) : 'Never' ?>
                            <?php if (!empty($user['last_login_ip'])): ?>
                                <span class="nh-ff-mono nh-fs-12 nh-c-muted"> (<?= e($user['last_login_ip']) ?>)</span>
                            <?php endif; ?>
                        </p>
                    </div>
                    <div>
                        <strong class="nh-c-muted">Account Status</strong>
                        <p class="nh-fs-15 nh-fw-600 nh-mt-4">
                            <span class="badge <?= e($statusBadgeClass) ?>"><?= e(ucwords(str_replace('_', ' ', $user['status']))) ?></span>
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($user['role'] === ROLE_JOBSEEKER && !empty($seekerSummary)): ?>
            <div class="dashboard-card nh-mt-20 nh-br-16">
                <div class="dashboard-card-header nh-bb-border nh-pb-12 nh-mb-16">
                    <h3 class="dashboard-card-title"><i class="fas fa-user-graduate nh-c-primary nh-mr-8"></i> Candidate Profile Summary</h3>
                </div>
                <div class="grid grid-3 gap-2">
                    <div>
                        <strong class="nh-c-muted">Profile Completion</strong>
                        <p class="nh-fs-16 nh-fw-700 nh-mt-4 nh-c-primary"><?= (int)($seekerSummary['profile_completion'] ?? 0) ?>%</p>
                    </div>
                    <div>
                        <strong class="nh-c-muted">Applications Submitted</strong>
                        <p class="nh-fs-16 nh-fw-700 nh-mt-4"><?= (int)($seekerSummary['applications_count'] ?? 0) ?></p>
                    </div>
                    <div>
                        <strong class="nh-c-muted">City</strong>
                        <p class="nh-fs-15 nh-fw-600 nh-mt-4"><?= e(($seekerSummary['city'] ?? '') !== '' ? $seekerSummary['city'] : 'Not set') ?></p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($user['role'] === ROLE_RECRUITER && !empty($recruiterData)): ?>
            <div class="dashboard-card nh-mt-20 nh-br-16 nh-b-border">
                <div class="dashboard-card-header nh-bb-border nh-pb-12 nh-mb-16 nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-8">
                    <h3 class="dashboard-card-title"><i class="fas fa-file-invoice-dollar nh-c-primary nh-mr-8"></i> Recruiter &amp; Plan Status</h3>
                    <a href="<?= url('/admin/companies') ?>" class="btn btn-ghost btn-sm">Verification Center <i class="fas fa-arrow-right"></i></a>
                </div>

                <div class="nh-fs-14">
                    <div class="grid grid-2 gap-2 nh-bb-border nh-pb-12 nh-mb-12">
                        <div>
                            <strong class="nh-c-muted">Company Name</strong>
                            <p class="nh-fs-15 nh-fw-600 nh-mt-4"><?= e($recruiterData['company']['name'] ?? 'Not setup yet') ?></p>
                        </div>
                        <div>
                            <strong class="nh-c-muted">Active Subscription</strong>
                            <p class="nh-fs-15 nh-fw-600 nh-mt-4">
                                <span class="badge" style="background:var(--primary-light); color:#fff"><?= e($recruiterData['planName']) ?></span>
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-3 gap-2 nh-bb-border nh-pb-12 nh-mb-12">
                        <div>
                            <strong class="nh-c-muted">Job Posting Limit</strong>
                            <p class="nh-fs-15 nh-fw-600 nh-mt-4 nh-c-primary">
                                <?= $recruiterData['limit'] === 999999 ? 'Unlimited' : (int)$recruiterData['limit'] ?>
                            </p>
                        </div>
                        <div>
                            <strong class="nh-c-muted">Jobs Posted</strong>
                            <p class="nh-fs-15 nh-fw-600 nh-mt-4 nh-c-warning">
                                <?= (int)$recruiterData['postedCount'] ?> jobs
                            </p>
                        </div>
                        <div>
                            <strong class="nh-c-muted">Remaining Posts</strong>
                            <p class="nh-fs-15 nh-fw-700 nh-mt-4 nh-c-success">
                                <?= e((string)$recruiterData['remaining']) ?>
                            </p>
                        </div>
                    </div>

                    <div>
                        <strong class="nh-c-muted">Company Address</strong>
                        <p style="font-size:13.5px; line-height:1.6; color:var(--text-secondary); margin-top:4px; font-style:italic">
                            <?= e($recruiterData['company']['address'] ?? 'Not set up') ?>
                        </p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Role Tier Governance & Per-User Sidebar Visibility Overrides -->
        <div class="dashboard-card nh-mt-20 nh-br-16">
            <div class="dashboard-card-header nh-bb-border nh-pb-12 nh-mb-16 nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-8">
                <h3 class="dashboard-card-title">
                    <i class="fas fa-user-shield nh-c-primary nh-mr-8"></i> Role Scope &amp; Sidebar Visibility Overrides
                </h3>
                <?php if ($user['role'] === ROLE_ADMIN): ?>
                    <span class="badge" style="background:rgba(79,70,229,0.12); color:#4f46e5; font-size:11px; font-weight:700;">
                        Tier: <?= e(ucwords(str_replace('_', ' ', (string)($user['admin_tier'] ?: 'super_admin')))) ?>
                    </span>
                <?php endif; ?>
            </div>

            <form action="<?= e(url('/admin/users/governance/' . $user['id'])) ?>" method="POST" class="user-detail-form" id="userGovernanceForm">
                <?= csrf_field() ?>
                <input type="hidden" name="sidebar_visibility_submitted" value="1">

                <?php if ($user['role'] === ROLE_ADMIN): ?>
                    <?php
                    $currTier = (string)($user['admin_tier'] ?: 'super_admin');
                    $currCompScope = (int)($userScopeData['company_id'] ?? 0);
                    $tierDisabled = $roleLockedForSubAdmin || ($isSelf && $currTier === 'super_admin');
                    ?>
                    <div class="cust-grid-2" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 220px), 1fr)); gap:14px; margin-bottom:16px;">
                        <div class="form-group">
                            <label for="adminTierSelect">Administrator Access Tier</label>
                            <select name="admin_tier" id="adminTierSelect" <?= $tierDisabled ? 'disabled' : '' ?>>
                                <?php foreach (($adminTiers ?? []) as $tKey => $tLabel): ?>
                                    <option value="<?= e($tKey) ?>" <?= $currTier === $tKey ? 'selected' : '' ?>><?= e($tLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($tierDisabled): ?>
                                <input type="hidden" name="admin_tier" value="<?= e($currTier) ?>">
                            <?php endif; ?>
                        </div>

                        <div class="form-group" id="tenantScopeCompanyGroup" style="display:<?= $currTier === 'tenant_admin' ? 'block' : 'none' ?>;">
                            <label for="scopeCompanySelect">Tenant Scoped Company</label>
                            <select name="scope_company_id" id="scopeCompanySelect" <?= $roleLockedForSubAdmin ? 'disabled' : '' ?>>
                                <option value="0">— All Companies —</option>
                                <?php foreach (($companiesList ?? []) as $co): ?>
                                    <option value="<?= (int)$co['id'] ?>" <?= $currCompScope === (int)$co['id'] ? 'selected' : '' ?>><?= e($co['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="nh-mb-14">
                    <label class="nh-fs-125 nh-fw-700 nh-c-text nh-d-block nh-mb-8">
                        Hide Specific Sidebar Links for This User Account
                    </label>
                    <p style="font-size:12px; color:var(--text-muted); margin:0 0 10px 0;">
                        Checked items will be hidden specifically for <strong><?= e($user['full_name']) ?></strong> across their dashboard sidebar (in addition to global module &amp; role rules).
                    </p>
                    <div class="nh-grid-fill-185 nh-gap-8" style="max-height:220px; overflow-y:auto; padding:10px; border:1px solid var(--border-color); border-radius:10px; background:var(--bg-secondary);">
                        <?php
                        $hiddenList = array_map(static fn($v) => strtolower(trim((string)$v)), (array)($userHiddenLinks ?? []));
                        $protectedSelfPaths = ($isSelf && $user['role'] === ROLE_ADMIN) ? ['/admin/users', '/admin/customization'] : [];
                        foreach (($roleSidebarOptions ?? []) as $optPath => $optLabel):
                            $normOpt = strtolower(trim((string)$optPath));
                            $isProtectedOpt = in_array($normOpt, $protectedSelfPaths, true);
                            $isChecked = !$isProtectedOpt && in_array($normOpt, $hiddenList, true);
                        ?>
                        <label style="display:flex; align-items:center; gap:8px; font-size:12px; margin:0; cursor:<?= ($roleLockedForSubAdmin || $isProtectedOpt) ? 'not-allowed' : 'pointer' ?>; padding:6px 8px; border-radius:6px; background:var(--bg-primary); border:1px solid var(--border-color); opacity:<?= $isProtectedOpt ? '0.6' : '1' ?>;">
                            <input type="checkbox" name="sidebar_hidden_links[]" value="<?= e($normOpt) ?>" <?= $isChecked ? 'checked' : '' ?> <?= ($roleLockedForSubAdmin || $isProtectedOpt) ? 'disabled' : '' ?> style="width:15px; height:15px; margin:0; flex-shrink:0;">
                            <span class="nh-ov-hidden nh-text-ellipsis nh-ws-nowrap" title="<?= e($optPath) ?>"><?= e($optLabel) ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary" <?= $roleLockedForSubAdmin ? 'disabled title="Super Admin privileges required"' : '' ?>>
                    <i class="fas fa-save"></i> Save Scope &amp; Sidebar Visibility
                </button>
            </form>
        </div>

        <!-- Activity & Access Logs -->
        <div class="dashboard-card nh-mt-20 nh-br-16">
            <div class="dashboard-card-header nh-bb-border nh-pb-12 nh-mb-16 nh-d-flex nh-jc-between nh-ai-center">
                <h3 class="dashboard-card-title">
                    <i class="fas fa-history nh-c-primary nh-mr-8"></i> Recent Activity &amp; Access Log
                </h3>
                <span class="nh-fs-12 nh-c-muted">Last 25 entries</span>
            </div>

            <?php
            $has403Denied = false;
            if (!empty($userLogs)) {
                foreach ($userLogs as $l) {
                    if (str_starts_with($l['action'], 'access_denied')) {
                        $has403Denied = true;
                        break;
                    }
                }
            }
            ?>

            <?php if ($has403Denied): ?>
                <div style="background:rgba(239, 68, 68, 0.08); border:1px solid rgba(239, 68, 68, 0.25); border-radius:10px; padding:14px 16px; margin-bottom:16px; display:flex; gap:12px; align-items:flex-start;">
                    <i class="fas fa-exclamation-triangle nh-c-red nh-fs-18 nh-mt-2"></i>
                    <div style="font-size:13px; color:#b91c1c; line-height:1.5;">
                        <strong>403 Access Denied Detected:</strong> This user encountered permission errors trying to open restricted areas (e.g. Recruiter portal). Switch their <strong>Account Role</strong> on the left and click <strong>Save Account Changes</strong> if needed.
                    </div>
                </div>
            <?php endif; ?>

            <?php if (empty($userLogs)): ?>
                <p style="color:var(--text-muted); font-size:13px; text-align:center; padding:20px 0;">No audited activity logs recorded for this user yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table nh-w-100 nh-b-collapse nh-ta-left nh-fs-13">
                        <thead>
                            <tr class="nh-bb-border nh-c-muted nh-fs-12">
                                <th scope="col" class="nh-p-10-12">Timestamp</th>
                                <th scope="col" class="nh-p-10-12">Action</th>
                                <th scope="col" class="nh-p-10-12">Details</th>
                                <th scope="col" class="nh-p-10-12">IP Address</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($userLogs as $ulog):
                                $isUl403 = str_starts_with($ulog['action'], 'access_denied');
                            ?>
                                <tr style="border-bottom:1px solid var(--border-color); <?= $isUl403 ? 'background:rgba(239, 68, 68, 0.04);' : '' ?>">
                                    <td class="nh-p-10-12 nh-ws-nowrap nh-fs-12">
                                        <?= e(formatDateTime((string)$ulog['created_at'])) ?>
                                    </td>
                                    <td class="nh-p-10-12 nh-ws-nowrap">
                                        <?php if ($isUl403): ?>
                                            <span class="badge" style="background:#ef4444; color:#fff; font-weight:800; font-size:10.5px; padding:3px 7px;">
                                                <i class="fas fa-ban"></i> 403 DENIED
                                            </span>
                                        <?php else: ?>
                                            <span class="badge nh-bg-sec nh-b-border nh-ff-mono nh-fs-11">
                                                <?= e($ulog['action']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="nh-maxw-400" style="padding:10px 12px; font-size:12.5px; <?= $isUl403 ? 'color:#b91c1c; font-weight:500;' : '' ?>">
                                        <?= e($ulog['description']) ?>
                                    </td>
                                    <td class="nh-p-10-12 nh-fs-115 nh-ff-mono nh-c-muted nh-ws-nowrap">
                                        <?= e($ulog['ip_address'] ?: '—') ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
function initAdminUserDetailPage() {
    const formRoot = document.getElementById('editUserDetailsForm') || document.getElementById('userGovernanceForm');
    if (!formRoot || formRoot.dataset.detailBound === '1') return;
    formRoot.dataset.detailBound = '1';

    const roleSelect = document.getElementById('roleSelect');
    const companyGroup = document.getElementById('editCompanyNameGroup');
    roleSelect?.addEventListener('change', function() {
        if (companyGroup) {
            companyGroup.style.display = (roleSelect.value === 'recruiter') ? 'block' : 'none';
        }
    });

    const tierSelect = document.getElementById('adminTierSelect');
    const tenantCompGroup = document.getElementById('tenantScopeCompanyGroup');
    tierSelect?.addEventListener('change', function() {
        if (tenantCompGroup) {
            tenantCompGroup.style.display = (tierSelect.value === 'tenant_admin') ? 'block' : 'none';
        }
    });

    document.querySelectorAll('.btn-toggle-pw').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const target = document.getElementById(btn.dataset.target || '');
            if (!target) return;
            const show = (target.type === 'password');
            target.type = show ? 'text' : 'password';
            const icon = btn.querySelector('i');
            if (icon) {
                icon.classList.toggle('fa-eye', !show);
                icon.classList.toggle('fa-eye-slash', show);
            }
        });
    });

    const copyBtn = document.getElementById('btnCopyOneTimePass');
    const passValEl = document.getElementById('oneTimePassValue');
    const copyStatusEl = document.getElementById('oneTimeCopyStatus');
    copyBtn?.addEventListener('click', function() {
        const text = passValEl ? passValEl.textContent.trim() : '';
        if (!text) return;
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(function() {
                if (copyStatusEl) copyStatusEl.textContent = 'Copied to clipboard!';
            }).catch(function() {
                if (copyStatusEl) copyStatusEl.textContent = 'Select & copy manually.';
            });
        } else {
            const range = document.createRange();
            range.selectNodeContents(passValEl);
            const sel = window.getSelection();
            sel.removeAllRanges();
            sel.addRange(range);
            if (copyStatusEl) copyStatusEl.textContent = 'Selected — press Ctrl+C to copy.';
        }
    });

    document.getElementById('btnDismissOneTimeCard')?.addEventListener('click', function() {
        document.getElementById('oneTimeCredentialsCard')?.remove();
    });
}
if (document.readyState !== 'loading') {
    initAdminUserDetailPage();
} else {
    document.addEventListener('DOMContentLoaded', initAdminUserDetailPage);
}
document.addEventListener('tab:loaded', initAdminUserDetailPage);
</script>
