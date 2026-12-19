<?= component('dashboard-header', [
    'title'    => 'Company Teams & Seat Quotas',
    'icon'     => 'fas fa-users-cog',
    'subtitle' => 'Oversee multi-user employer seats across all companies, enforce plan seat quotas, and revoke suspicious seats.',
    'actions'  => [
        ['label' => 'Team Policy & Controls', 'url' => url('/admin/customization?tab=growth_pwa'), 'icon' => 'fas fa-sliders-h', 'class' => 'btn btn-outline'],
        ['label' => 'Plan Seat Quotas', 'url' => url('/admin/subscriptions?tab=plans'), 'icon' => 'fas fa-tags', 'class' => 'btn btn-primary'],
    ]
]) ?>

<div class="grid grid-3 gap-3 nh-mb-24">
    <?= component('stat-card', [
        'title'   => 'Active Team Seats',
        'value'   => (int)($stats['active_seats'] ?? 0),
        'icon'    => 'fas fa-user-check',
        'variant' => 'primary',
        'glass'   => true
    ]) ?>
    <?= component('stat-card', [
        'title'   => 'Pending Invitations',
        'value'   => (int)($stats['pending_seats'] ?? 0),
        'icon'    => 'fas fa-envelope-open',
        'variant' => 'accent',
        'glass'   => true
    ]) ?>
    <?= component('stat-card', [
        'title'   => 'Multi-Seat Companies',
        'value'   => (int)($stats['companies'] ?? 0),
        'icon'    => 'fas fa-building',
        'variant' => 'info',
        'glass'   => true
    ]) ?>
</div>

<div class="glass-card nh-p-24 nh-b-border">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12 nh-mb-16">
        <h3 class="nh-m-0 nh-fs-17 nh-fw-700 nh-c-text">
            <i class="fas fa-sitemap nh-c-primary nh-mr-6"></i> Registered Company Team Memberships
        </h3>
        <span class="badge badge-info">Showing <?= count($members ?? []) ?> seat records</span>
    </div>

    <?php if (empty($members)): ?>
        <div style="text-align:center; padding:40px 20px; color:var(--text-muted);">
            <i class="fas fa-users" style="font-size:32px; opacity:0.35; margin-bottom:10px; display:block;"></i>
            No company team members found yet.
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Company</th>
                        <th>Member / Invitee</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Invited By</th>
                        <th>Last Updated</th>
                        <th class="nh-ta-right">Admin Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($members as $m): ?>
                        <?php
                        $roleBadge = match ($m['team_role']) {
                            'owner'          => 'badge-primary',
                            'admin'          => 'badge-info',
                            'hiring_manager' => 'badge-success',
                            default          => 'badge-secondary',
                        };
                        $statusBadge = match ($m['status']) {
                            'active'  => 'badge-success',
                            'pending' => 'badge-warning',
                            default   => 'badge-danger',
                        };
                        ?>
                        <tr>
                            <td>
                                <strong><?= e($m['company_name'] ?? 'Company #' . $m['company_id']) ?></strong>
                                <?php if (!empty($m['is_verified'])): ?>
                                    <i class="fas fa-check-circle nh-c-green nh-fs-12" title="Verified Company"></i>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="nh-fw-600 nh-c-text"><?= e($m['user_full_name'] ?: $m['full_name'] ?: 'Pending Accept') ?></div>
                                <div class="nh-fs-12 nh-c-muted"><?= e($m['email']) ?></div>
                            </td>
                            <td><span class="badge <?= e($roleBadge) ?>"><?= e(ucwords(str_replace('_', ' ', (string)$m['team_role']))) ?></span></td>
                            <td><span class="badge <?= e($statusBadge) ?>"><?= e(ucfirst((string)$m['status'])) ?></span></td>
                            <td class="nh-fs-13 nh-c-sec"><?= e($m['invited_by_name'] ?: 'System') ?></td>
                            <td class="nh-fs-125 nh-c-muted"><?= e(formatDate((string)($m['updated_at'] ?? $m['created_at']))) ?></td>
                            <td class="nh-ta-right">
                                <?php if ($m['team_role'] !== 'owner' && $m['status'] !== 'revoked'): ?>
                                    <form method="POST" action="<?= e(url('/admin/teams/remove/' . (int)$m['id'])) ?>" class="nh-d-inline" data-confirm="Revoke team access for <?= e($m['email']) ?>?">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-sm btn-danger nh-br-6">
                                            <i class="fas fa-user-slash"></i> Revoke
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="nh-fs-12 nh-c-muted">&mdash;</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
