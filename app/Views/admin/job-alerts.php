<?= component('dashboard-header', [
    'title'    => 'Job Alerts Management',
    'icon'     => 'fas fa-bell',
    'subtitle' => 'Monitor all user job alerts. <strong style="color:var(--text-primary);">' . (int)$totalActive . '</strong> active alerts.'
]) ?>

<div class="glass-card nh-p-24">
    <div class="table-responsive">
        <table class="table nh-w-100 nh-b-collapse nh-fs-13">
            <thead>
                <tr style="border-bottom:2px solid var(--border-color);text-align:left">
                    <th scope="col" class="nh-p-10-8">User</th>
                    <th scope="col" class="nh-p-10-8">Keywords</th>
                    <th scope="col" class="nh-p-10-8">Category</th>
                    <th scope="col" class="nh-p-10-8">Location</th>
                    <th scope="col" class="nh-p-10-8">Frequency</th>
                    <th scope="col" class="nh-p-10-8">Status</th>
                    <th scope="col" class="nh-p-10-8">Created</th>
                    <th scope="col" class="nh-p-10-8">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($alerts as $a): ?>
                <tr class="nh-bb-border">
                    <td class="nh-p-10-8"><strong><?= e($a['full_name']) ?></strong><br><span class="nh-fs-11 nh-c-muted"><a href="mailto:<?= e($a['email']) ?>" class="nh-c-inherit nh-td-none"><?= e($a['email']) ?></a></span></td>
                    <td class="nh-p-10-8 nh-c-primary nh-fw-600"><?= e($a['keywords'] ?: '—') ?></td>
                    <td class="nh-p-10-8"><?= e($a['category_name'] ?? '—') ?></td>
                    <td class="nh-p-10-8"><?= e($a['location_name'] ?? '—') ?></td>
                    <td class="nh-p-10-8"><span class="badge-status info"><?= e(ucfirst($a['frequency'] ?? 'daily')) ?></span></td>
                    <td class="nh-p-10-8"><?= component('status-badge', ['status' => ($a['is_active'] ?? 1) ? 'active' : 'paused', 'type' => ($a['is_active'] ?? 1) ? 'success' : 'warning']) ?></td>
                    <td class="nh-p-10-8 nh-c-muted nh-fs-12"><?= e(formatDate((string)$a['created_at'])) ?></td>
                    <td class="nh-p-10-8">
                        <form method="POST" action="<?= e(url('/admin/job-alerts/delete/' . $a['id'])) ?>" data-confirm="Are you sure you want to delete this job alert?">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-ghost btn-sm nh-c-danger" aria-label="Delete"><i class="fas fa-trash"></i></button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($alerts)): ?>
                <tr><td colspan="8" class="nh-p-0"><?= component('empty-state', ['icon' => 'fas fa-bell-slash', 'title' => 'No job alerts created yet.', 'style' => 'padding:32px 16px;']) ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
