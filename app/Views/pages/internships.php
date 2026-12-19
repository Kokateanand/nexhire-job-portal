<div style="padding-top: calc(var(--header-height) + 30px)">
<div class="container">
    <div class="text-center mb-4" style="padding:20px;background:linear-gradient(135deg,rgba(0,217,165,0.08),rgba(108,99,255,0.05));border-radius:20px;border:1px solid rgba(0,217,165,0.15)">
        <div style="font-size:2.5rem;margin-bottom:10px">🎓</div>
        <h1 style="font-family:var(--font-heading);font-size:2.2rem;margin-bottom:8px">Internship Opportunities</h1>
        <p class="nh-c-muted">Launch your career with the right internship — paid & unpaid, remote & on-site</p>
        <div class="nh-fw-700 nh-c-accent nh-mt-8"><?= count($jobs) ?>+ Internships Available</div>
    </div>

    <!-- Search -->
    <div class="glass-card mb-4">
        <form method="GET" class="nh-d-flex nh-flex-wrap nh-gap-12">
            <div class="input-icon nh-flex-min-220">
                <i class="fas fa-search"></i>
                <label for="internshipSearchInput" class="sr-only">Search internships by skill, role, or company</label>
                <input type="text" id="internshipSearchInput" name="search" class="form-control" placeholder="Search internships by skill, role, company..." value="<?= e($search) ?>">
            </div>
            <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Search</button>
        </form>
    </div>

    <?php if (empty($jobs)): ?>
    <div class="glass-card"><div class="empty-state"><div class="empty-state-icon">🎓</div><div class="empty-state-title">No internships found</div><p>Try adjusting your search</p></div></div>
    <?php else: ?>
    <div class="grid grid-2 stagger-children nh-gap-16">
        <?php foreach ($jobs as $job): ?>
        <a href="<?= e(jobUrl($job)) ?>" class="glass-card fade-in-up nh-td-none nh-tr-all-200 nh-d-block">
            <div class="nh-d-flex nh-ai-start nh-gap-12 nh-mb-12">
                <div style="width:44px;height:44px;border-radius:10px;background:linear-gradient(135deg,rgba(0,217,165,0.15),rgba(108,99,255,0.1));border:1px solid var(--border-color);display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden">
                    <?php if ($job['company_logo']): ?><img loading="lazy" decoding="async" src="<?= e(webpAsset('uploads/' . $job['company_logo'])) ?>" alt="<?= e($job['company_name'] ?? 'Company') ?> logo" width="44" height="44" class="nh-w-100 nh-h-100 nh-obj-cover">
                    <?php else: ?><i class="fas fa-building nh-c-primary"></i><?php endif; ?>
                </div>
                <div class="nh-flex-1">
                    <div class="nh-fw-700 nh-fs-14 nh-mb-2"><?= e($job['title']) ?></div>
                    <div class="nh-fs-12 nh-c-sec nh-d-flex nh-ai-center nh-gap-6">
                        <?= e($job['company_name']) ?>
                        <?php if ($job['company_verified']): ?><i class="fas fa-check-circle nh-c-accent nh-fs-10"></i><?php endif; ?>
                    </div>
                </div>
                <?php if ($job['work_type'] === 'remote'): ?>
                <span style="background:rgba(0,217,165,0.1);color:var(--accent);border:1px solid rgba(0,217,165,0.3);padding:3px 8px;border-radius:20px;font-size:10px;font-weight:700;white-space:nowrap">🏠 REMOTE</span>
                <?php endif; ?>
            </div>
            <div class="job-card-tags nh-mb-12">
                <?php if ($job['city']): ?><span class="job-tag"><i class="fas fa-map-marker-alt"></i> <?= e($job['city']) ?></span><?php endif; ?>
                <span class="job-tag"><i class="fas fa-clock"></i> <?= e(ucfirst(str_replace('_',' ',$job['work_type']))) ?></span>
                <?php if ($job['experience_min'] !== null): ?><span class="job-tag"><i class="fas fa-chart-line"></i> <?= (float)$job['experience_min'] ?>-<?= e((string)($job['experience_max'] ?? '?')) ?> yrs</span><?php endif; ?>
            </div>
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-bt-border nh-pt-10">
                <span class="nh-fw-700 nh-fs-14 nh-c-accent"><?= formatSalaryRange($job['salary_min'], $job['salary_max']) ?></span>
                <span class="nh-fs-12 nh-c-muted"><?= timeAgo($job['created_at']) ?></span>
            </div>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div style="text-align:center;margin-top:30px">
        <a href="<?= url('/jobs?job_type=internship') ?>" class="btn btn-outline">View All Internships <i class="fas fa-arrow-right"></i></a>
    </div>
</div>
</div>
<div style="height:60px"></div>
