<div style="padding:30px 0">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-24">
        <div>
            <h1 style="font-family:var(--font-heading);font-size:1.8rem;margin-bottom:4px"><i class="fas fa-ban nh-c-danger"></i> Blocked Companies</h1>
            <p class="nh-c-muted nh-fs-14">Companies you've blocked will not show up in your job searches</p>
        </div>
        <a href="<?= url('/companies') ?>" class="btn btn-outline"><i class="fas fa-building"></i> Browse All Companies</a>
    </div>

    <div class="glass-card">
        <?php if (empty($blocked)): ?>
        <div class="empty-state">
            <div class="empty-state-icon"><i class="fas fa-ban"></i></div>
            <div class="empty-state-title">No blocked companies</div>
            <p>You haven't blocked any companies yet.</p>
            <a href="<?= url('/companies') ?>" class="btn btn-primary mt-2">Browse Companies</a>
        </div>
        <?php else: ?>
        <div class="nh-d-flex nh-flex-col nh-gap-12">
            <?php foreach ($blocked as $item): ?>
            <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-16 nh-d-flex nh-ai-center nh-jc-between nh-flex-wrap nh-gap-12">
                <div class="nh-d-flex nh-ai-center nh-gap-14">
                    <div style="width:44px;height:44px;border-radius:10px;background:var(--bg-input);border:1px solid var(--border-color);display:flex;align-items:center;justify-content:center;overflow:hidden;flex-shrink:0">
                        <?php if ($item['logo_path']): ?>
                        <img loading="lazy" decoding="async" src="<?= e(asset('uploads/' . $item['logo_path'])) ?>" alt="<?= e($item['company_name'] ?? 'Company') ?> logo" width="44" height="44" class="nh-w-100 nh-h-100 nh-obj-cover">
                        <?php else: ?>
                        <i class="fas fa-building nh-c-muted"></i>
                        <?php endif; ?>
                    </div>
                    <div>
                        <div class="nh-fw-700"><?= e($item['company_name']) ?></div>
                        <div class="nh-fs-12 nh-c-muted">Blocked <?= timeAgo($item['created_at']) ?></div>
                    </div>
                </div>
                <form method="POST" action="<?= e(url('/seeker/unblock-company/' . $item['company_id'])) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-ghost btn-sm"><i class="fas fa-unlock"></i> Unblock</button>
                </form>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
