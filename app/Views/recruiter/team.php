<nav aria-label="breadcrumb" class="nh-mb-16">
    <ol class="nh-d-flex nh-gap-8 nh-ai-center nh-list-none nh-p-0 nh-m-0 nh-fs-13 nh-c-muted">
        <li><a href="<?= url('/recruiter/dashboard') ?>" class="nh-c-sec nh-td-none"><i class="fas fa-home"></i> Dashboard</a></li>
        <li><i class="fas fa-chevron-right" style="font-size:10px; opacity:0.6;"></i></li>
        <li class="nh-c-primary nh-fw-600">Company Team &amp; Seats</li>
    </ol>
</nav>

<div class="dashboard-header nh-mb-24">
    <div>
        <h1 class="dashboard-title">Company Team &amp; Collaboration</h1>
        <p class="dashboard-subtitle">Invite Hiring Managers, Team Admins, and Interviewers to collaborate under <strong><?= e($company['name']) ?></strong>.</p>
    </div>
    <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
        <a href="<?= url('/recruiter/plans') ?>" class="btn btn-outline"><i class="fas fa-arrow-up"></i> Upgrade Seat Quota</a>
        <a href="<?= url('/recruiter/interviews') ?>" class="btn btn-secondary"><i class="fas fa-video"></i> Interviews Hub</a>
    </div>
</div>

<!-- Seat Quota Bar -->
<div class="stats-grid nh-mb-24">
    <div class="stat-card primary">
        <div class="stat-card-icon"><i class="fas fa-users"></i></div>
        <div class="stat-card-value"><?= (int)$team['used'] ?> / <?= (int)$team['max_seats'] ?></div>
        <div class="stat-card-label">Team Seats Used</div>
    </div>
    <div class="stat-card accent">
        <div class="stat-card-icon"><i class="fas fa-chair"></i></div>
        <div class="stat-card-value"><?= (int)$team['remaining'] ?></div>
        <div class="stat-card-label">Seats Available</div>
    </div>
    <div class="stat-card info">
        <div class="stat-card-icon"><i class="fas fa-user-shield"></i></div>
        <div class="stat-card-value"><?= e(TeamAccessService::getRoleLabel($memberContext['team_role'] ?? 'owner')) ?></div>
        <div class="stat-card-label">Your Seat Role</div>
    </div>
</div>

<div class="grid grid-2 gap-4 items-start nh-mb-24">
    <!-- Invite Form -->
    <div class="dashboard-card nh-p-24">
        <h3 style="font-size:17px; font-weight:700; margin:0 0 8px 0;">
            <i class="fas fa-user-plus nh-c-primary nh-mr-6"></i> Invite Team Member
        </h3>
        <p style="font-size:13px; color:var(--text-muted); margin:0 0 18px 0;">
            Send a direct workspace invitation link. Teammates share your company's jobs, Kanban pipeline, and interview rooms based on their role.
        </p>

        <?php if (!$canManageTeam): ?>
            <div class="alert alert-info nh-fs-13">
                <i class="fas fa-lock"></i> Only Company Owners or Team Admins can invite or edit team members.
            </div>
        <?php elseif ($team['remaining'] <= 0): ?>
            <div class="alert alert-warning nh-fs-13">
                <i class="fas fa-exclamation-triangle"></i> All <?= (int)$team['max_seats'] ?> seats are used. <a href="<?= url('/recruiter/plans') ?>" class="nh-fw-700 nh-td-under">Upgrade your subscription plan</a> to unlock additional HR &amp; interviewer seats.
            </div>
        <?php else: ?>
            <form method="POST" action="<?= url('/recruiter/team/invite') ?>">
                <?= csrf_field() ?>
                <div class="form-group nh-mb-14">
                    <label for="teamInviteFullName" class="form-label nh-fw-600 nh-fs-13">Colleague Full Name <span class="nh-c-red">*</span></label>
                    <input type="text" id="teamInviteFullName" name="full_name" class="form-control" required placeholder="e.g. Priya Sharma">
                </div>
                <div class="form-group nh-mb-14">
                    <label for="teamInviteEmail" class="form-label nh-fw-600 nh-fs-13">Work Email Address <span class="nh-c-red">*</span></label>
                    <input type="email" id="teamInviteEmail" name="email" class="form-control" required placeholder="priya@company.com">
                </div>
                <div class="form-group nh-mb-18">
                    <label for="teamInviteRole" class="form-label nh-fw-600 nh-fs-13">Workspace Role</label>
                    <select id="teamInviteRole" name="team_role" class="form-control">
                        <option value="hiring_manager">Hiring Manager (Jobs, Applicants, Ads, Interviews)</option>
                        <option value="interviewer">Interviewer / Panelist (Kanban Notes &amp; Video Interviews)</option>
                        <option value="admin">Team Admin (Full Workspace + Team &amp; Billing Access)</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary nh-w-100">
                    <i class="fas fa-paper-plane"></i> Send Workspace Invite
                </button>
            </form>
        <?php endif; ?>
    </div>

    <!-- Role Permissions Matrix -->
    <div class="dashboard-card nh-p-24">
        <h3 style="font-size:17px; font-weight:700; margin:0 0 12px 0;">
            <i class="fas fa-key nh-c-accent nh-mr-6"></i> Role Permissions Matrix
        </h3>
        <div class="nh-ovx-auto" tabindex="0">
            <table class="table nh-w-100 nh-fs-125 nh-b-collapse">
                <thead>
                    <tr class="nh-bb-border nh-c-muted nh-ta-left">
                        <th style="padding:8px 6px;">Capability</th>
                        <th style="padding:8px 6px; text-align:center;">Owner / Admin</th>
                        <th style="padding:8px 6px; text-align:center;">Hiring Mgr</th>
                        <th style="padding:8px 6px; text-align:center;">Interviewer</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="nh-bb-border">
                        <td style="padding:8px 6px;">Kanban Notes (<code>@teammate</code> mentions) &amp; Interviews</td>
                        <td class="nh-ta-center nh-c-green"><i class="fas fa-check"></i></td>
                        <td class="nh-ta-center nh-c-green"><i class="fas fa-check"></i></td>
                        <td class="nh-ta-center nh-c-green"><i class="fas fa-check"></i></td>
                    </tr>
                    <tr class="nh-bb-border">
                        <td style="padding:8px 6px;">Create / Edit Jobs &amp; Ad Promotions</td>
                        <td class="nh-ta-center nh-c-green"><i class="fas fa-check"></i></td>
                        <td class="nh-ta-center nh-c-green"><i class="fas fa-check"></i></td>
                        <td class="nh-ta-center nh-c-muted">&mdash;</td>
                    </tr>
                    <tr class="nh-bb-border">
                        <td style="padding:8px 6px;">Invite / Remove Team Seats</td>
                        <td class="nh-ta-center nh-c-green"><i class="fas fa-check"></i></td>
                        <td class="nh-ta-center nh-c-muted">&mdash;</td>
                        <td class="nh-ta-center nh-c-muted">&mdash;</td>
                    </tr>
                    <tr>
                        <td style="padding:8px 6px;">Subscription Plans, Billing &amp; Company KYC</td>
                        <td class="nh-ta-center nh-c-green"><i class="fas fa-check"></i></td>
                        <td class="nh-ta-center nh-c-muted">&mdash;</td>
                        <td class="nh-ta-center nh-c-muted">&mdash;</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="nh-mt-14 nh-fs-12 nh-c-muted nh-bg-sec nh-p-10-12 nh-br-8">
            <i class="fas fa-at nh-c-primary"></i> <strong>Pro Tip:</strong> Mention teammates like <code>@Priya</code> inside candidate evaluation notes to trigger instant real-time notifications.
        </div>
    </div>
</div>

<!-- Team Directory Table -->
<div class="dashboard-card nh-p-24">
    <h3 style="font-size:17px; font-weight:700; margin:0 0 16px 0;">
        <i class="fas fa-address-book nh-c-primary nh-mr-6"></i> Workspace Members &amp; Invitations
    </h3>
    <div class="nh-ovx-auto">
        <table class="table nh-w-100 nh-b-collapse nh-fs-135">
            <thead>
                <tr class="nh-bb-border nh-c-muted nh-ta-left">
                    <th class="nh-p-10-8">Member</th>
                    <th class="nh-p-10-8">Role</th>
                    <th class="nh-p-10-8">Status</th>
                    <th class="nh-p-10-8">Invited / Joined</th>
                    <?php if ($canManageTeam): ?><th class="nh-p-10-8 nh-ta-right">Actions</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($team['members'] as $m): ?>
                <tr class="nh-bb-border">
                    <td style="padding:12px 8px;">
                        <div class="nh-fw-700 nh-c-text"><?= e($m['user_full_name'] ?: $m['full_name'] ?: 'Pending Member') ?></div>
                        <div class="nh-fs-12 nh-c-muted"><?= e($m['email']) ?></div>
                    </td>
                    <td style="padding:12px 8px;">
                        <?php if ($canManageTeam && $m['team_role'] !== 'owner' && $m['status'] !== 'revoked'): ?>
                        <form method="POST" action="<?= e(url('/recruiter/team/role/' . (int)$m['id'])) ?>" class="nh-d-iflex nh-gap-6 nh-ai-center">
                            <?= csrf_field() ?>
                            <select name="team_role" aria-label="Workspace role for <?= e($m['user_full_name'] ?: $m['full_name'] ?: $m['email']) ?>" data-native-select="true" class="form-control nh-minw-135 nh-w-auto nh-fs-12" style="padding:4px 8px;">
                                <option value="admin" <?= $m['team_role'] === 'admin' ? 'selected' : '' ?>>Team Admin</option>
                                <option value="hiring_manager" <?= $m['team_role'] === 'hiring_manager' ? 'selected' : '' ?>>Hiring Manager</option>
                                <option value="interviewer" <?= $m['team_role'] === 'interviewer' ? 'selected' : '' ?>>Interviewer</option>
                            </select>
                            <button type="submit" class="btn btn-ghost btn-sm" title="Save Role" aria-label="Save workspace role for <?= e($m['user_full_name'] ?: $m['full_name'] ?: $m['email']) ?>"><i class="fas fa-save"></i></button>
                        </form>
                        <?php else: ?>
                            <span class="badge badge-primary"><?= e(TeamAccessService::getRoleLabel($m['team_role'])) ?></span>
                        <?php endif; ?>
                    </td>
                    <td style="padding:12px 8px;">
                        <span class="badge <?= match($m['status']) { 'active' => 'badge-success', 'pending' => 'badge-warning', default => 'badge-danger' } ?>">
                            <?= e(ucfirst($m['status'])) ?>
                        </span>
                    </td>
                    <td style="padding:12px 8px; font-size:12px; color:var(--text-muted);">
                        <?= !empty($m['accepted_at']) ? ('Joined ' . e(formatDate((string)$m['accepted_at']))) : ('Invited ' . e(formatDate((string)$m['invited_at']))) ?>
                    </td>
                    <?php if ($canManageTeam): ?>
                    <td style="padding:12px 8px; text-align:right;">
                        <div class="nh-d-iflex nh-gap-6 nh-ai-center nh-flex-wrap nh-jc-end">
                            <?php if ($m['status'] === 'pending' && !empty($m['invite_token'])): ?>
                                <button type="button" class="btn btn-outline btn-sm copy-invite-btn" data-invite-url="<?= e(url('/team/invite/accept/' . $m['invite_token'])) ?>" title="Copy Invite Link">
                                    <i class="fas fa-link"></i> Copy Link
                                </button>
                                <form method="POST" action="<?= e(url('/recruiter/team/resend/' . (int)$m['id'])) ?>" class="nh-m-0">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-outline btn-sm" title="Resend Invitation" aria-label="Resend invitation to <?= e($m['email']) ?>"><i class="fas fa-redo"></i></button>
                                </form>
                            <?php endif; ?>
                            <?php if ($m['team_role'] !== 'owner' && (int)$m['user_id'] !== (int)Session::userId() && $m['status'] !== 'revoked'): ?>
                                <form method="POST" action="<?= e(url('/recruiter/team/remove/' . (int)$m['id'])) ?>" data-confirm="Revoke workspace seat for <?= e($m['email']) ?>?" class="nh-m-0">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-ghost btn-sm nh-c-danger" title="Revoke Seat" aria-label="Revoke workspace seat for <?= e($m['email']) ?>"><i class="fas fa-user-times"></i></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
document.querySelectorAll('.copy-invite-btn').forEach(function(btn) {
    if (btn.dataset.copyBound === '1') return;
    btn.dataset.copyBound = '1';
    btn.addEventListener('click', function() {
        var u = this.getAttribute('data-invite-url');
        if (!u) return;
        var markCopied = () => {
            this.innerHTML = '<i class="fas fa-check"></i> Copied';
            setTimeout(() => { this.innerHTML = '<i class="fas fa-link"></i> Copy Link'; }, 2000);
        };
        if (typeof window.copyToClipboard === 'function') {
            window.copyToClipboard(u, this);
            markCopied();
        } else if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(u).then(markCopied).catch(() => {});
        }
    });
});
</script>
