<?php
$stats = $summaryStats ?? [];
$currentAdminId = (int)Session::userId();
$hasFilters = ($searchQuery ?? '') !== ''
    || ($currentRole ?? '') !== ''
    || ($currentStatus ?? '') !== ''
    || ($currentVerified ?? '') !== ''
    || ($dateFrom ?? '') !== ''
    || ($dateTo ?? '') !== '';
?>

<link rel="stylesheet" href="<?= asset('css/admin/users.css') ?>">

<div class="dashboard-header nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16">
    <div>
        <h1 class="dashboard-title">User Management</h1>
        <p class="dashboard-subtitle">End-to-end lifecycle control for Job Seekers, Recruiters, and Administrators.</p>
    </div>
    <div class="nh-d-flex nh-gap-10 nh-flex-wrap nh-ai-center">
        <span id="usersLiveBadge" style="display:inline-flex; align-items:center; gap:6px; padding:6px 12px; border-radius:999px; background:rgba(16,185,129,0.12); color:#047857; font-size:12px; font-weight:700;">
            <span style="width:7px; height:7px; border-radius:50%; background:#10b981; display:inline-block;"></span>
            Live Sync
        </span>
        <a href="<?= url('/admin/data-exchange') ?>" class="btn btn-secondary">
            <i class="fas fa-exchange-alt"></i> Data Exchange (Import / Export)
        </a>
        <button type="button" id="btnOpenCreateUserModal" class="btn btn-primary">
            <i class="fas fa-user-plus"></i> Create New User
        </button>
    </div>
</div>

<div id="adminNewUserLiveBanner" style="display:none; align-items:center; justify-content:space-between; gap:12px; padding:12px 16px; margin-bottom:16px; border-radius:12px; background:rgba(16,185,129,0.12); border:1px solid rgba(16,185,129,0.35); color:var(--text-primary); font-size:13px;">
    <span><i class="fas fa-user-check nh-c-green nh-mr-6"></i> <span id="adminNewUserLiveMsg">New account activity detected.</span></span>
    <button type="button" id="btnRefreshUsersLive" class="btn btn-sm btn-primary nh-ws-nowrap">Refresh Now</button>
</div>

<!-- KPI Summary Cards (Click to Filter) -->
<div class="users-kpi-grid" id="adminUsersKpiGrid">
    <a href="<?= url('/admin/users') ?>" class="users-kpi-card <?= !$hasFilters ? 'is-active' : '' ?>">
        <span class="users-kpi-label"><i class="fas fa-users nh-c-primary"></i> Total Accounts</span>
        <span class="users-kpi-value"><?= number_format($stats['total_users'] ?? ($users['total'] ?? 0)) ?></span>
    </a>
    <a href="<?= url('/admin/users?status=active') ?>" class="users-kpi-card <?= ($currentStatus ?? '') === 'active' ? 'is-active' : '' ?>">
        <span class="users-kpi-label"><i class="fas fa-user-check nh-c-green"></i> Active</span>
        <span class="users-kpi-value"><?= number_format($stats['active_users'] ?? 0) ?></span>
    </a>
    <a href="<?= url('/admin/users?role=jobseeker') ?>" class="users-kpi-card <?= ($currentRole ?? '') === 'jobseeker' ? 'is-active' : '' ?>">
        <span class="users-kpi-label"><i class="fas fa-user-graduate nh-c-blue"></i> Job Seekers</span>
        <span class="users-kpi-value"><?= number_format($stats['jobseekers'] ?? 0) ?></span>
    </a>
    <a href="<?= url('/admin/users?role=recruiter') ?>" class="users-kpi-card <?= ($currentRole ?? '') === 'recruiter' ? 'is-active' : '' ?>">
        <span class="users-kpi-label"><i class="fas fa-building nh-c-accent"></i> Recruiters</span>
        <span class="users-kpi-value"><?= number_format($stats['recruiters'] ?? 0) ?></span>
    </a>
    <a href="<?= url('/admin/users?role=admin') ?>" class="users-kpi-card <?= ($currentRole ?? '') === 'admin' ? 'is-active' : '' ?>">
        <span class="users-kpi-label"><i class="fas fa-user-shield" style="color:#a855f7"></i> Admins</span>
        <span class="users-kpi-value"><?= number_format($stats['admins'] ?? 0) ?></span>
    </a>
    <a href="<?= url('/admin/users?status=pending_all') ?>" class="users-kpi-card <?= in_array($currentStatus ?? '', ['pending', 'unverified', 'pending_verification', 'pending_all'], true) ? 'is-active' : '' ?>">
        <span class="users-kpi-label"><i class="fas fa-clock nh-c-amber"></i> Pending / Unverified</span>
        <span class="users-kpi-value"><?= number_format($stats['pending_users'] ?? 0) ?></span>
    </a>
    <a href="<?= url('/admin/users?status=restricted') ?>" class="users-kpi-card <?= in_array($currentStatus ?? '', ['suspended', 'banned', 'restricted'], true) ? 'is-active' : '' ?>">
        <span class="users-kpi-label"><i class="fas fa-ban nh-c-red"></i> Suspended / Banned</span>
        <span class="users-kpi-value"><?= number_format($stats['suspended_users'] ?? 0) ?></span>
    </a>
    <a href="<?= url('/admin/users?status=deleted') ?>" class="users-kpi-card <?= ($currentStatus ?? '') === 'deleted' ? 'is-active' : '' ?>">
        <span class="users-kpi-label"><i class="fas fa-archive nh-c-muted"></i> Archived</span>
        <span class="users-kpi-value"><?= number_format($stats['deleted_users'] ?? 0) ?></span>
    </a>
</div>

<!-- Search & Multi-Facet Filter Bar -->
<div class="dashboard-card mb-3">
    <form action="<?= url('/admin/users') ?>" method="GET" class="users-filter-grid">
        <input type="hidden" name="per_page" value="<?= (int)($perPage ?? 25) ?>">
        <div class="users-filter-field">
            <label for="filterSearch">Search</label>
            <input type="text" id="filterSearch" name="search" placeholder="Name, email, or mobile..." value="<?= e($searchQuery ?? '') ?>">
        </div>
        <div class="users-filter-field">
            <label for="filterRole">Role</label>
            <select id="filterRole" name="role">
                <option value="">All Roles</option>
                <option value="jobseeker" <?= ($currentRole ?? '') === 'jobseeker' ? 'selected' : '' ?>>Job Seekers</option>
                <option value="recruiter" <?= ($currentRole ?? '') === 'recruiter' ? 'selected' : '' ?>>Recruiters</option>
                <option value="admin" <?= ($currentRole ?? '') === 'admin' ? 'selected' : '' ?>>Admins</option>
            </select>
        </div>
        <div class="users-filter-field">
            <label for="filterStatus">Status</label>
            <select id="filterStatus" name="status">
                <option value="">All Non-Deleted</option>
                <option value="active" <?= ($currentStatus ?? '') === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="pending_all" <?= ($currentStatus ?? '') === 'pending_all' ? 'selected' : '' ?>>All Pending &amp; Unverified</option>
                <option value="pending" <?= ($currentStatus ?? '') === 'pending' ? 'selected' : '' ?>>Pending Verification</option>
                <option value="unverified" <?= ($currentStatus ?? '') === 'unverified' ? 'selected' : '' ?>>Unverified</option>
                <option value="pending_verification" <?= ($currentStatus ?? '') === 'pending_verification' ? 'selected' : '' ?>>Pending KYC</option>
                <option value="restricted" <?= ($currentStatus ?? '') === 'restricted' ? 'selected' : '' ?>>All Suspended &amp; Banned</option>
                <option value="suspended" <?= ($currentStatus ?? '') === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                <option value="banned" <?= ($currentStatus ?? '') === 'banned' ? 'selected' : '' ?>>Banned</option>
                <option value="deleted" <?= ($currentStatus ?? '') === 'deleted' ? 'selected' : '' ?>>Archived / Deleted</option>
            </select>
        </div>
        <div class="users-filter-field">
            <label for="filterVerified">Verification</label>
            <select id="filterVerified" name="verified">
                <option value="">Any Verification</option>
                <option value="verified" <?= ($currentVerified ?? '') === 'verified' ? 'selected' : '' ?>>Email &amp; Mobile Verified</option>
                <option value="email_only" <?= ($currentVerified ?? '') === 'email_only' ? 'selected' : '' ?>>Email Verified Only</option>
                <option value="unverified" <?= ($currentVerified ?? '') === 'unverified' ? 'selected' : '' ?>>Needs Verification</option>
            </select>
        </div>
        <div class="users-filter-field">
            <label for="filterDateFrom">Joined From</label>
            <input type="date" id="filterDateFrom" name="date_from" value="<?= e($dateFrom ?? '') ?>">
        </div>
        <div class="users-filter-field">
            <label for="filterDateTo">Joined To</label>
            <input type="date" id="filterDateTo" name="date_to" value="<?= e($dateTo ?? '') ?>">
        </div>
        <div class="nh-d-flex nh-gap-8 nh-ai-center nh-shrink-0">
            <button type="submit" class="btn btn-primary nh-shrink-0"><i class="fas fa-search"></i> Filter</button>
            <?php if ($hasFilters): ?>
                <a href="<?= url('/admin/users') ?>" class="btn btn-secondary">Clear</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Bulk Selection Toolbar -->
<form id="bulkUsersForm" action="<?= url('/admin/users/bulk-action') ?>" method="POST" class="users-bulk-bar">
    <?= csrf_field() ?>
    <div id="bulkUserIdsContainer"></div>
    <div class="nh-d-flex nh-ai-center nh-gap-10 nh-fw-600 nh-fs-135">
        <span class="badge badge-primary" id="bulkSelectedCount">0</span>
        <span>user account(s) selected</span>
    </div>
    <div class="nh-d-flex nh-ai-center nh-gap-8 nh-flex-wrap">
        <select name="bulk_action" id="bulkActionSelect" class="form-control nh-minw-190 nh-mb-0" aria-label="Bulk user action" required>
            <option value="">Select Bulk Action...</option>
            <option value="activate">Activate Accounts</option>
            <option value="verify">Mark Email &amp; Mobile Verified</option>
            <option value="suspend">Suspend Accounts</option>
            <option value="ban">Ban Accounts</option>
            <option value="soft_delete">Archive (Soft Delete)</option>
            <option value="restore">Restore Archived</option>
        </select>
        <button type="submit" class="btn btn-primary btn-sm" id="btnApplyBulkAction">Apply</button>
        <button type="button" class="btn btn-secondary btn-sm" id="btnClearBulkSelection">Deselect All</button>
    </div>
</form>

<!-- Users Table -->
<div class="dashboard-card">
    <?php if (empty($users['data'])): ?>
        <?= component('empty-state', [
            'icon'    => 'fas fa-users-slash',
            'title'   => 'No users found',
            'message' => 'No user accounts match your current search or filters.',
            'style'   => 'padding:60px 20px;'
        ]) ?>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-stacked nh-w-100 nh-b-collapse nh-ta-left">
                <thead>
                    <tr class="nh-bb-border nh-c-muted">
                        <th scope="col" style="padding:14px 12px; width:36px;">
                            <label class="nh-d-iflex nh-ai-center nh-jc-center nh-m-0 nh-cur-pointer nh-touch-check-wrap">
                                <input type="checkbox" id="selectAllUsers" aria-label="Select all users on page" style="width:16px; height:16px; margin:0; cursor:pointer;">
                            </label>
                        </th>
                        <th scope="col" style="padding:14px 12px">User Details</th>
                        <th scope="col" style="padding:14px 12px">Role</th>
                        <th scope="col" style="padding:14px 12px">Verification</th>
                        <th scope="col" style="padding:14px 12px">Joined / Last Login</th>
                        <th scope="col" style="padding:14px 12px">Status</th>
                        <th scope="col" style="padding:14px 12px; text-align:right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users['data'] as $u):
                        $isSelfRow = ((int)$u['id'] === $currentAdminId);
                        $roleBadgeClass = match ($u['role']) {
                            'admin'     => 'badge-purple',
                            'recruiter' => 'badge-accent',
                            default     => 'badge-info',
                        };
                        $statusBadgeClass = match ($u['status']) {
                            'active'                                        => 'success',
                            'pending', 'unverified', 'pending_verification' => 'warning',
                            'suspended', 'banned', 'deleted'                => 'error',
                            default                                         => 'secondary',
                        };
                        $photoPath = !empty($u['profile_photo']) ? ltrim((string)$u['profile_photo'], '/\\') : '';
                        $hasPhoto = $photoPath !== '' && defined('ROOT_PATH') && file_exists(ROOT_PATH . '/public/uploads/' . $photoPath);
                    ?>
                        <tr class="nh-bb-border">
                            <td style="padding:14px 12px" data-label="Select">
                                <label class="nh-d-iflex nh-ai-center nh-jc-center nh-m-0 nh-cur-pointer nh-touch-check-wrap">
                                    <input type="checkbox"
                                        class="user-row-checkbox"
                                        value="<?= (int)$u['id'] ?>"
                                        aria-label="Select <?= e($u['full_name']) ?>"
                                        style="width:16px; height:16px; margin:0; cursor:pointer;"
                                        <?= $isSelfRow ? 'disabled title="Your active admin account cannot be modified in bulk"' : '' ?>>
                                </label>
                            </td>
                            <td style="padding:14px 12px" data-label="User Details">
                                <div class="nh-d-flex nh-ai-center nh-gap-12">
                                    <div class="nh-w-38 nh-h-38 nh-shrink-0 nh-br-50 nh-ov-hidden nh-bg-sec nh-d-flex nh-ai-center nh-jc-center nh-b-border">
                                        <?php if ($hasPhoto): ?>
                                            <img loading="lazy" decoding="async" src="<?= e(asset('uploads/' . $photoPath)) ?>" alt="<?= e($u['full_name']) ?>" width="38" height="38" class="nh-w-100 nh-h-100 nh-obj-cover">
                                        <?php else: ?>
                                            <span class="nh-fw-700 nh-fs-12"><?= e(getInitials($u['full_name'])) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="nh-min-w-0">
                                        <div class="nh-d-flex nh-ai-center nh-gap-6 nh-flex-wrap">
                                            <a href="<?= e(url('/admin/users/' . $u['id'])) ?>" class="nh-fw-600 nh-c-primary-l nh-td-none">
                                                <?= e($u['full_name']) ?>
                                            </a>
                                            <?php if ($isSelfRow): ?>
                                                <span class="badge badge-primary nh-fs-10 nh-p-2-6">You</span>
                                            <?php endif; ?>
                                            <?php if (!empty($u['two_factor_enabled'])): ?>
                                                <span class="badge badge-success nh-fs-10 nh-p-2-6" title="Two-Factor Authentication enabled">2FA</span>
                                            <?php endif; ?>
                                        </div>
                                        <div style="font-size:12px; color:var(--text-muted); margin-top:2px; word-break:break-word;">
                                            <a href="mailto:<?= e($u['email']) ?>" class="nh-c-inherit nh-td-none"><?= e($u['email']) ?></a>
                                            <?php if (!empty($u['mobile'])): ?>
                                                · <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $u['mobile'])) ?>" class="nh-c-muted nh-td-none"><i class="fas fa-phone-alt nh-fs-105"></i> <?= e($u['mobile']) ?></a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td style="padding:14px 12px" data-label="Role">
                                <span class="badge <?= e($roleBadgeClass) ?>">
                                    <?= e(ucfirst($u['role'])) ?>
                                </span>
                            </td>
                            <td style="padding:14px 12px; font-size:12.5px;" data-label="Verification">
                                <div style="display:flex; flex-direction:column; gap:3px;">
                                    <?php if (!empty($u['email_verified'])): ?>
                                        <span class="nh-c-success"><i class="fas fa-check-circle"></i> Email</span>
                                    <?php else: ?>
                                        <span class="nh-c-muted"><i class="fas fa-times-circle"></i> Email pending</span>
                                    <?php endif; ?>
                                    <?php if (!empty($u['mobile_verified'])): ?>
                                        <span class="nh-c-success"><i class="fas fa-check-circle"></i> Mobile</span>
                                    <?php else: ?>
                                        <span class="nh-c-muted"><i class="fas fa-times-circle"></i> Mobile pending</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td style="padding:14px 12px; font-size:12.5px;" data-label="Joined / Last Login">
                                <div><?= e(formatDate((string)$u['created_at'])) ?></div>
                                <div class="nh-fs-115 nh-c-muted nh-mt-2">
                                    <?= !empty($u['last_login_at']) ? ('Login: ' . e(formatDateTime((string)$u['last_login_at']))) : 'Never logged in' ?>
                                </div>
                            </td>
                            <td style="padding:14px 12px" data-label="Status">
                                <span class="badge <?= e($statusBadgeClass) ?>">
                                    <?= e(ucwords(str_replace('_', ' ', $u['status']))) ?>
                                </span>
                            </td>
                            <td style="padding:14px 12px; text-align:right" data-label="Actions">
                                <div class="nh-d-iflex nh-gap-6 nh-flex-wrap nh-jc-end">
                                    <?php if ($u['role'] === ROLE_RECRUITER && $u['status'] !== 'deleted'): ?>
                                        <form action="<?= url('/messages/start') ?>" method="POST" class="nh-d-iblock nh-m-0">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="recruiter_id" value="<?= (int)$u['id'] ?>">
                                            <button type="submit" class="btn btn-ghost nh-c-accent" style="padding:6px 10px; font-size:12.5px;" title="Chat with recruiter" aria-label="Chat with recruiter">
                                                <i class="fas fa-comments"></i> Chat
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <a href="<?= e(url('/admin/users/' . $u['id'])) ?>" class="btn btn-ghost" style="padding:6px 10px; font-size:12.5px" title="Manage user details">
                                        <i class="fas fa-edit" aria-hidden="true"></i> Manage
                                    </a>
                                    <?php if ($u['status'] === 'deleted'): ?>
                                        <form action="<?= e(url('/admin/users/restore/' . $u['id'])) ?>" method="POST" class="nh-d-iblock nh-m-0">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-ghost nh-c-emerald" style="padding:6px 10px; font-size:12.5px;" title="Restore user">
                                                <i class="fas fa-undo"></i> Restore
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <button type="button"
                                            class="btn btn-ghost btn-change-status"
                                            data-user-id="<?= (int)$u['id'] ?>"
                                            data-user-status="<?= e($u['status']) ?>"
                                            data-user-role="<?= e($u['role']) ?>"
                                            data-user-name="<?= e($u['full_name']) ?>"
                                            style="padding:6px 10px; font-size:12.5px; color:var(--primary)"
                                            title="Quick status & role change"
                                            aria-label="Change user status">
                                            <i class="fas fa-user-cog"></i> Status
                                        </button>
                                        <?php if (!$isSelfRow): ?>
                                            <button type="button"
                                                class="btn btn-ghost btn-archive-user"
                                                data-user-id="<?= (int)$u['id'] ?>"
                                                data-user-name="<?= e($u['full_name']) ?>"
                                                data-user-email="<?= e($u['email']) ?>"
                                                style="padding:6px 10px; font-size:12.5px; color:#ef4444"
                                                title="Archive user"
                                                aria-label="Archive user">
                                                <i class="fas fa-archive"></i>
                                            </button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?= component('pagination', [
            'currentPage'    => $users['current_page'] ?? 1,
            'totalPages'     => $users['total_pages'] ?? 1,
            'totalRecords'   => $users['total'] ?? 0,
            'perPage'        => $perPage ?? ($users['per_page'] ?? 25),
            'perPageOptions' => [10, 25, 50, 100],
            'baseUrl'        => url('/admin/users'),
            'queryParams'    => $queryParams ?? [
                'search'    => $searchQuery ?? '',
                'role'      => $currentRole ?? '',
                'status'    => $currentStatus ?? '',
                'verified'  => $currentVerified ?? '',
                'date_from' => $dateFrom ?? '',
                'date_to'   => $dateTo ?? '',
                'per_page'  => $perPage ?? 25,
            ]
        ]) ?>
    <?php endif; ?>
</div>

<!-- Modal: Create New User -->
<div id="createUserModal" class="modal-wrapper users-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="createUserModalTitle">
    <div class="users-modal-box">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-12">
            <h3 id="createUserModalTitle" class="nh-m-0 nh-ff-heading"><i class="fas fa-user-plus nh-c-primary nh-mr-8"></i>Create New User Account</h3>
            <button type="button" class="modal-close-btn nh-modal-close-44" id="btnCloseCreateUserModal" aria-label="Close dialog" title="Close (Esc)">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <hr style="border:0; border-top:1px solid var(--border-color); margin-bottom:16px">

        <form action="<?= url('/admin/users/create') ?>" method="POST" id="createUserForm">
            <?= csrf_field() ?>

            <div class="users-form-grid-2">
                <div class="form-group">
                    <label for="createFullName" class="form-label">Full Name *</label>
                    <input type="text" id="createFullName" name="full_name" class="form-control" required minlength="2" maxlength="100" placeholder="e.g. Rohan Deshmukh">
                </div>
                <div class="form-group">
                    <label for="createEmail" class="form-label">Email Address *</label>
                    <input type="email" id="createEmail" name="email" class="form-control" required maxlength="150" placeholder="name@company.com">
                </div>
            </div>

            <div class="users-form-grid-2">
                <div class="form-group">
                    <label for="createMobile" class="form-label">Mobile Number (10-digit Indian) *</label>
                    <input type="tel" id="createMobile" name="mobile" class="form-control" required maxlength="15" placeholder="9876543210">
                </div>
                <div class="form-group">
                    <label for="createRole" class="form-label">Account Role *</label>
                    <select id="createRole" name="role" class="form-control" required>
                        <option value="jobseeker">Candidate (Job Seeker)</option>
                        <option value="recruiter">Recruiter / Employer</option>
                        <?php if (!empty($isSuperAdmin)): ?>
                            <option value="admin">Platform Administrator</option>
                        <?php endif; ?>
                    </select>
                </div>
            </div>

            <div id="createCompanyGroup" style="display:none; background:rgba(0,217,165,0.06); border:1px solid rgba(0,217,165,0.25); border-radius:10px; padding:12px; margin-bottom:14px;">
                <label for="createCompanyName" class="form-label nh-fw-600">Company / Organization Name</label>
                <input type="text" id="createCompanyName" name="company_name" class="form-control nh-mb-4" maxlength="200" placeholder="Leave blank to auto-name from recruiter's name">
                <small class="nh-c-muted nh-fs-115">Automatically links a recruiter profile and company record.</small>
            </div>

            <div class="users-form-grid-2">
                <div class="form-group">
                    <label for="createStatus" class="form-label">Initial Status *</label>
                    <select id="createStatus" name="status" class="form-control" required>
                        <option value="active" selected>Active (Ready to log in)</option>
                        <option value="pending">Pending Verification</option>
                        <option value="suspended">Suspended</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="createLanguage" class="form-label">Language</label>
                    <select id="createLanguage" name="preferred_language" class="form-control">
                        <option value="en" selected>English</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="createJobTitle" class="form-label">Job Title / Designation (Optional)</label>
                <input type="text" id="createJobTitle" name="job_title" class="form-control" maxlength="150" placeholder="e.g. Senior HR Partner / Software Engineer">
            </div>

            <div class="nh-b-border nh-br-12 nh-p-14 nh-mb-14 nh-bg-card">
                <label class="nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer nh-fw-600 nh-fs-135 nh-mb-10">
                    <input type="checkbox" id="createAutoGenPass" name="auto_generate_password" value="1" style="width:16px; height:16px; margin:0;">
                    <span>Auto-generate a strong temporary password (shown once after creation)</span>
                </label>

                <div id="createCustomPasswordFields" class="users-form-grid-2">
                    <div class="form-group nh-mb-0">
                        <label for="createPassword" class="form-label">Password *</label>
                        <div class="umg-pw-wrap">
                            <input type="password" id="createPassword" name="password" class="form-control" minlength="8" autocomplete="new-password" required>
                            <button type="button" class="btn-toggle-pw" data-target="createPassword" aria-label="Toggle password visibility"><i class="fas fa-eye"></i></button>
                        </div>
                    </div>
                    <div class="form-group nh-mb-0">
                        <label for="createConfirmPassword" class="form-label">Confirm Password *</label>
                        <div class="umg-pw-wrap">
                            <input type="password" id="createConfirmPassword" name="confirm_password" class="form-control" minlength="8" autocomplete="new-password" required>
                            <button type="button" class="btn-toggle-pw" data-target="createConfirmPassword" aria-label="Toggle confirm password visibility"><i class="fas fa-eye"></i></button>
                        </div>
                    </div>
                </div>
                <div id="createPwRules" class="nh-d-flex nh-flex-wrap nh-gap-6 nh-mt-10">
                    <span class="pw-rule-pill" data-pw-rule="len">8+ chars</span>
                    <span class="pw-rule-pill" data-pw-rule="upper">Uppercase</span>
                    <span class="pw-rule-pill" data-pw-rule="lower">Lowercase</span>
                    <span class="pw-rule-pill" data-pw-rule="num">Number</span>
                    <span class="pw-rule-pill" data-pw-rule="spec">Symbol</span>
                    <span class="pw-rule-pill" data-pw-rule="match">Matches</span>
                </div>
            </div>

            <div class="nh-d-flex nh-flex-col nh-gap-8 nh-mb-18 nh-fs-135">
                <label class="nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer">
                    <input type="checkbox" name="mark_verified" value="1" checked style="width:16px; height:16px; margin:0;">
                    <span>Mark Email &amp; Mobile verified immediately</span>
                </label>
                <label class="nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer">
                    <input type="checkbox" name="send_welcome" value="1" style="width:16px; height:16px; margin:0;">
                    <span>Send welcome email (and password setup link if auto-generated)</span>
                </label>
            </div>

            <div class="nh-d-flex nh-jc-end nh-gap-10">
                <button type="button" id="btnCancelCreateUserModal" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary"><i class="fas fa-check"></i> Create Account</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Change Status / Role -->
<div id="statusModal" class="modal-wrapper users-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="statusModalTitle">
    <div class="users-modal-box is-compact">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-12">
            <h3 id="statusModalTitle" class="nh-m-0 nh-ff-heading">Update User Status</h3>
            <button type="button" class="modal-close-btn nh-modal-close-44" id="btnCloseStatusModal" aria-label="Close dialog" title="Close (Esc)">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <hr style="border:0; border-top:1px solid var(--border-color); margin-bottom:16px">

        <p id="statusModalTargetLabel" class="nh-fs-13 nh-c-muted nh-mb-14"></p>

        <form action="<?= url('/admin/users/status') ?>" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="user_id" id="statusUserId">

            <div class="form-group nh-mb-16">
                <label for="userStatusSelect" class="form-label nh-mb-6 nh-d-block">Account Status</label>
                <select name="status" id="userStatusSelect" class="form-control" required>
                    <option value="active">Active</option>
                    <option value="pending">Pending Verification</option>
                    <option value="unverified">Unverified</option>
                    <option value="pending_verification">Pending Company KYC</option>
                    <option value="suspended">Suspended / Blocked</option>
                    <option value="banned">Banned</option>
                </select>
            </div>

            <div class="form-group nh-mb-20">
                <label for="userRoleSelect" class="form-label nh-mb-6 nh-d-block">Account Role</label>
                <select name="role" id="userRoleSelect" class="form-control">
                    <option value="jobseeker">Candidate (Job Seeker)</option>
                    <option value="recruiter">Recruiter / Employer</option>
                    <?php if (!empty($isSuperAdmin)): ?>
                        <option value="admin">Platform Administrator</option>
                    <?php endif; ?>
                </select>
            </div>

            <div class="nh-d-flex nh-jc-end nh-gap-10 nh-mt-20">
                <button type="button" id="btnCancelStatusModal" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Archive User Confirmation -->
<div id="archiveUserModal" class="modal-wrapper users-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="archiveModalTitle">
    <div class="users-modal-box is-compact">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-12">
            <h3 id="archiveModalTitle" class="nh-m-0 nh-ff-heading nh-c-red"><i class="fas fa-archive nh-mr-8"></i>Archive User Account</h3>
            <button type="button" class="modal-close-btn nh-modal-close-44" id="btnCloseArchiveModal" aria-label="Close dialog" title="Close (Esc)">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <hr style="border:0; border-top:1px solid var(--border-color); margin-bottom:14px">
        <p class="nh-fs-135 nh-lh-15 nh-mb-16">
            Are you sure you want to archive <strong id="archiveUserNameLabel"></strong> (<span id="archiveUserEmailLabel" class="nh-c-muted"></span>)?
            This will immediately log them out, pause any active recruiter jobs, and move the account to <strong>Archived</strong> (restorable later).
        </p>
        <form id="archiveUserForm" method="POST" action="">
            <?= csrf_field() ?>
            <input type="hidden" name="delete_type" value="soft">
            <div class="nh-d-flex nh-jc-end nh-gap-10">
                <button type="button" id="btnCancelArchiveModal" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-danger" style="background:#ef4444; color:#fff; border-color:#ef4444;">Archive User</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Bulk Action Confirmation -->
<div id="bulkConfirmModal" class="modal-wrapper users-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="bulkConfirmTitle">
    <div class="users-modal-box is-compact">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-12">
            <h3 id="bulkConfirmTitle" class="nh-m-0 nh-ff-heading">Confirm Bulk Action</h3>
            <button type="button" class="modal-close-btn nh-modal-close-44" id="btnCloseBulkConfirm" aria-label="Close dialog">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <hr style="border:0; border-top:1px solid var(--border-color); margin-bottom:14px">
        <p id="bulkConfirmMessage" class="nh-fs-135 nh-lh-15 nh-mb-18"></p>
        <div class="nh-d-flex nh-jc-end nh-gap-10">
            <button type="button" id="btnCancelBulkConfirm" class="btn btn-secondary">Cancel</button>
            <button type="button" id="btnProceedBulkConfirm" class="btn btn-primary">Confirm &amp; Execute</button>
        </div>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
function initAdminUsersPage() {
    const kpiRoot = document.getElementById('adminUsersKpiGrid') || document.getElementById('createUserModal');
    if (!kpiRoot || kpiRoot.dataset.usersPageBound === '1') return;
    kpiRoot.dataset.usersPageBound = '1';

    const baseUrlUsers = <?= json_encode(rtrim(url('/admin/users'), '/')) ?>;
    const isSuperAdmin = <?= !empty($isSuperAdmin) ? 'true' : 'false' ?>;

    // 1. Create User Modal Controls
    const createModal = document.getElementById('createUserModal');
    const createRole = document.getElementById('createRole');
    const createCompanyGroup = document.getElementById('createCompanyGroup');
    const createAutoGenPass = document.getElementById('createAutoGenPass');
    const createCustomPwFields = document.getElementById('createCustomPasswordFields');
    const createPassword = document.getElementById('createPassword');
    const createConfirmPassword = document.getElementById('createConfirmPassword');
    const createPwRules = document.getElementById('createPwRules');

    function openCreateModal() {
        if (createModal) createModal.style.display = 'flex';
    }
    function closeCreateModal() {
        if (createModal) createModal.style.display = 'none';
    }
    document.getElementById('btnOpenCreateUserModal')?.addEventListener('click', openCreateModal);
    document.getElementById('btnCloseCreateUserModal')?.addEventListener('click', closeCreateModal);
    document.getElementById('btnCancelCreateUserModal')?.addEventListener('click', closeCreateModal);

    createRole?.addEventListener('change', function() {
        if (createCompanyGroup) {
            createCompanyGroup.style.display = (createRole.value === 'recruiter') ? 'block' : 'none';
        }
    });

    createAutoGenPass?.addEventListener('change', function() {
        const auto = createAutoGenPass.checked;
        if (createCustomPwFields) createCustomPwFields.style.display = auto ? 'none' : 'grid';
        if (createPwRules) createPwRules.style.display = auto ? 'none' : 'flex';
        if (createPassword) createPassword.required = !auto;
        if (createConfirmPassword) createConfirmPassword.required = !auto;
    });

    function refreshPwHints() {
        if (!createPassword || !createPwRules) return;
        const v = createPassword.value || '';
        const c = createConfirmPassword ? (createConfirmPassword.value || '') : '';
        const checks = {
            len: v.length >= 8,
            upper: /[A-Z]/.test(v),
            lower: /[a-z]/.test(v),
            num: /[0-9]/.test(v),
            spec: /[\W_]/.test(v),
            match: v.length > 0 && v === c
        };
        Object.keys(checks).forEach(function(key) {
            const pill = createPwRules.querySelector('[data-pw-rule="' + key + '"]');
            if (pill) pill.classList.toggle('is-met', checks[key]);
        });
    }
    createPassword?.addEventListener('input', refreshPwHints);
    createConfirmPassword?.addEventListener('input', refreshPwHints);

    // 2. Quick Status & Role Modal Controls
    const statusModal = document.getElementById('statusModal');
    const statusUserIdEl = document.getElementById('statusUserId');
    const userStatusSelectEl = document.getElementById('userStatusSelect');
    const userRoleSelectEl = document.getElementById('userRoleSelect');
    const statusModalTargetLabel = document.getElementById('statusModalTargetLabel');

    function changeStatus(userId, currentStatus, currentRole, userName) {
        if (statusUserIdEl) statusUserIdEl.value = userId;
        if (userStatusSelectEl) userStatusSelectEl.value = currentStatus || 'active';
        if (userRoleSelectEl) {
            if (!isSuperAdmin && currentRole === 'admin' && !userRoleSelectEl.querySelector('option[value="admin"]')) {
                const opt = document.createElement('option');
                opt.value = 'admin';
                opt.textContent = 'Platform Administrator (Locked)';
                userRoleSelectEl.appendChild(opt);
            }
            userRoleSelectEl.value = currentRole || 'jobseeker';
        }
        if (statusModalTargetLabel) {
            statusModalTargetLabel.textContent = userName ? ('Updating account: ' + userName + ' (#' + userId + ')') : '';
        }
        if (statusModal) statusModal.style.display = 'flex';
    }
    function closeStatusModal() {
        if (statusModal) statusModal.style.display = 'none';
    }
    document.getElementById('btnCloseStatusModal')?.addEventListener('click', closeStatusModal);
    document.getElementById('btnCancelStatusModal')?.addEventListener('click', closeStatusModal);

    // 3. Archive Confirmation Modal Controls
    const archiveModal = document.getElementById('archiveUserModal');
    const archiveForm = document.getElementById('archiveUserForm');
    const archiveNameLabel = document.getElementById('archiveUserNameLabel');
    const archiveEmailLabel = document.getElementById('archiveUserEmailLabel');

    function openArchiveModal(userId, userName, userEmail) {
        if (archiveForm) archiveForm.action = baseUrlUsers + '/delete/' + encodeURIComponent(userId);
        if (archiveNameLabel) archiveNameLabel.textContent = userName || ('User #' + userId);
        if (archiveEmailLabel) archiveEmailLabel.textContent = userEmail || '';
        if (archiveModal) archiveModal.style.display = 'flex';
    }
    function closeArchiveModal() {
        if (archiveModal) archiveModal.style.display = 'none';
    }
    document.getElementById('btnCloseArchiveModal')?.addEventListener('click', closeArchiveModal);
    document.getElementById('btnCancelArchiveModal')?.addEventListener('click', closeArchiveModal);

    // Table Row Event Delegation
    const table = document.querySelector('.table-responsive');
    table?.addEventListener('click', function(e) {
        const statusBtn = e.target.closest('.btn-change-status');
        if (statusBtn && statusBtn.dataset.userId) {
            e.preventDefault();
            changeStatus(
                statusBtn.dataset.userId,
                statusBtn.dataset.userStatus || 'active',
                statusBtn.dataset.userRole || 'jobseeker',
                statusBtn.dataset.userName || ''
            );
            return;
        }
        const archiveBtn = e.target.closest('.btn-archive-user');
        if (archiveBtn && archiveBtn.dataset.userId) {
            e.preventDefault();
            openArchiveModal(
                archiveBtn.dataset.userId,
                archiveBtn.dataset.userName || '',
                archiveBtn.dataset.userEmail || ''
            );
        }
    });

    // 4. Bulk Selection & Confirmation
    const selectAllCb = document.getElementById('selectAllUsers');
    const bulkBar = document.getElementById('bulkUsersBar');
    const bulkCountEl = document.getElementById('bulkSelectedCount');
    const bulkIdsContainer = document.getElementById('bulkUserIdsContainer');
    const bulkForm = document.getElementById('bulkUsersForm');
    const bulkActionSelect = document.getElementById('bulkActionSelect');
    const bulkConfirmModal = document.getElementById('bulkConfirmModal');
    const bulkConfirmMsg = document.getElementById('bulkConfirmMessage');
    let bulkConfirmed = false;

    function getRowCheckboxes() {
        return Array.from(document.querySelectorAll('.user-row-checkbox:not(:disabled)'));
    }

    function syncBulkToolbar() {
        const checked = getRowCheckboxes().filter(cb => cb.checked);
        if (bulkCountEl) bulkCountEl.textContent = String(checked.length);
        if (bulkBar) bulkBar.classList.toggle('is-visible', checked.length > 0);
        if (bulkIdsContainer) {
            bulkIdsContainer.innerHTML = '';
            checked.forEach(function(cb) {
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'user_ids[]';
                hidden.value = cb.value;
                bulkIdsContainer.appendChild(hidden);
            });
        }
        if (selectAllCb) {
            const all = getRowCheckboxes();
            selectAllCb.checked = all.length > 0 && checked.length === all.length;
        }
    }

    selectAllCb?.addEventListener('change', function() {
        getRowCheckboxes().forEach(cb => { cb.checked = selectAllCb.checked; });
        syncBulkToolbar();
    });
    document.querySelectorAll('.user-row-checkbox').forEach(cb => cb.addEventListener('change', syncBulkToolbar));
    document.getElementById('btnClearBulkSelection')?.addEventListener('click', function() {
        if (selectAllCb) selectAllCb.checked = false;
        getRowCheckboxes().forEach(cb => { cb.checked = false; });
        syncBulkToolbar();
    });

    function closeBulkConfirm() {
        if (bulkConfirmModal) bulkConfirmModal.style.display = 'none';
    }
    document.getElementById('btnCloseBulkConfirm')?.addEventListener('click', closeBulkConfirm);
    document.getElementById('btnCancelBulkConfirm')?.addEventListener('click', closeBulkConfirm);
    document.getElementById('btnProceedBulkConfirm')?.addEventListener('click', function() {
        bulkConfirmed = true;
        closeBulkConfirm();
        bulkForm?.submit();
    });

    bulkForm?.addEventListener('submit', function(e) {
        if (bulkConfirmed) {
            bulkConfirmed = false;
            return;
        }
        const action = bulkActionSelect ? bulkActionSelect.value : '';
        const count = getRowCheckboxes().filter(cb => cb.checked).length;
        if (!action || count === 0) {
            e.preventDefault();
            return;
        }
        if (['suspend', 'ban', 'soft_delete'].includes(action)) {
            e.preventDefault();
            const labelMap = { suspend: 'suspend', ban: 'permanently ban', soft_delete: 'archive (soft delete)' };
            if (bulkConfirmMsg) {
                bulkConfirmMsg.textContent = 'You are about to ' + (labelMap[action] || action) + ' ' + count + ' selected account(s). Protected accounts (your own or the last active admin) will be skipped automatically.';
            }
            if (bulkConfirmModal) bulkConfirmModal.style.display = 'flex';
        }
    });

    window.changeStatus = changeStatus;
    window.closeStatusModal = closeStatusModal;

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

    const bindTab = typeof window.registerTabListener === 'function'
        ? window.registerTabListener
        : function(target, evt, fn, opts) { target.addEventListener(evt, fn, opts); };
    let usersRefreshTimer = null;

    function isAdminBusyInUsersModalOrBulk() {
        const checkedCount = document.querySelectorAll('.user-row-checkbox:checked').length;
        if (checkedCount > 0) return true;
        const modals = document.querySelectorAll('.users-modal-backdrop');
        for (let i = 0; i < modals.length; i++) {
            const st = window.getComputedStyle(modals[i]);
            if (st && st.display !== 'none') return true;
        }
        return false;
    }

    function refreshUsersViewLive() {
        fetch(window.location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store' })
            .then(function(r) { return r.ok ? r.text() : ''; })
            .then(function(html) {
                if (!html) return;
                const doc = new DOMParser().parseFromString(html, 'text/html');
                const nextKpi = doc.getElementById('adminUsersKpiGrid');
                const curKpi = document.getElementById('adminUsersKpiGrid');
                if (nextKpi && curKpi) curKpi.innerHTML = nextKpi.innerHTML;
                const nextTbody = doc.querySelector('table tbody');
                const curTbody = document.querySelector('table tbody');
                if (nextTbody && curTbody) {
                    curTbody.innerHTML = nextTbody.innerHTML;
                    document.querySelectorAll('.user-row-checkbox').forEach(function(cb) {
                        cb.addEventListener('change', syncBulkToolbar);
                    });
                }
                const banner = document.getElementById('adminNewUserLiveBanner');
                if (banner) banner.style.display = 'none';
            })
            .catch(function() {});
    }

    document.getElementById('btnRefreshUsersLive')?.addEventListener('click', refreshUsersViewLive);

    bindTab(window, 'nexhire:user_registered', function(e) {
        const detail = e && e.detail ? e.detail : {};
        const banner = document.getElementById('adminNewUserLiveBanner');
        const msgEl = document.getElementById('adminNewUserLiveMsg');
        if (msgEl) {
            msgEl.textContent = detail.title ? (detail.title + (detail.message ? ' — ' + detail.message : '')) : 'New user account activity detected.';
        }
        if (isAdminBusyInUsersModalOrBulk()) {
            if (banner) banner.style.display = 'flex';
            return;
        }
        if (banner) banner.style.display = 'flex';
        clearTimeout(usersRefreshTimer);
        usersRefreshTimer = setTimeout(refreshUsersViewLive, 350);
    });

    bindTab(window, 'nexhire:new_kyc_submission', function() {
        if (!isAdminBusyInUsersModalOrBulk()) {
            clearTimeout(usersRefreshTimer);
            usersRefreshTimer = setTimeout(refreshUsersViewLive, 500);
        }
    });

    document.querySelectorAll('.users-modal-backdrop').forEach(function(backdropEl) {
        if (backdropEl.dataset.backdropBound === '1') return;
        backdropEl.dataset.backdropBound = '1';
        backdropEl.addEventListener('click', function(e) {
            if (e.target === backdropEl) backdropEl.style.display = 'none';
        });
    });

    bindTab(document, 'keydown', function(e) {
        if (e.key !== 'Escape') return;
        document.querySelectorAll('.users-modal-backdrop').forEach(function(modalEl) {
            if (window.getComputedStyle(modalEl).display !== 'none') {
                modalEl.style.display = 'none';
            }
        });
    });

    bindTab(document, 'tab:unload', function() {
        clearTimeout(usersRefreshTimer);
    });
}
if (document.readyState !== 'loading') {
    initAdminUsersPage();
} else {
    document.addEventListener('DOMContentLoaded', initAdminUsersPage);
}
document.addEventListener('tab:loaded', initAdminUsersPage);
</script>
