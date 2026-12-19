<div style="padding-top: calc(var(--header-height) + 30px)">
<div class="container">
    <div class="text-center mb-4" style="padding:20px;background:linear-gradient(135deg,rgba(108,99,255,0.08),rgba(0,217,165,0.05));border-radius:20px;border:1px solid rgba(108,99,255,0.15)">
        <div style="font-size:2.5rem;margin-bottom:10px">🏛️</div>
        <h1 style="font-family:var(--font-heading);font-size:2.2rem;margin-bottom:8px">Sarkari Naukri | Government Jobs</h1>
        <p class="nh-c-muted">Latest government job vacancies across Maharashtra and India</p>
        <div class="nh-fw-700 nh-c-accent nh-mt-8"><?= count($jobs) ?>+ Government Jobs Available</div>
    </div>

    <?php if (empty($jobs)): ?>
    <div class="glass-card"><div class="empty-state"><div class="empty-state-icon">🏛️</div><div class="empty-state-title">No government jobs found</div><p>Check back soon for new government openings</p></div></div>
    <?php else: ?>
    <div class="stagger-children nh-d-flex nh-flex-col nh-gap-16">
        <?php foreach ($jobs as $job): ?>
        <a href="<?= e(jobUrl($job)) ?>" class="glass-card fade-in-up nh-td-none nh-tr-all-200 nh-d-block">
            <div class="nh-d-flex nh-ai-center nh-gap-16 nh-flex-wrap">
                <div style="width:48px;height:48px;border-radius:12px;background:linear-gradient(135deg,rgba(108,99,255,0.15),rgba(0,217,165,0.1));border:1px solid var(--border-color);display:flex;align-items:center;justify-content:center;flex-shrink:0;font-size:20px">
                    <?php if ($job['company_logo']): ?>
                    <img loading="lazy" decoding="async" src="<?= e(webpAsset('uploads/' . $job['company_logo'])) ?>" alt="<?= e($job['company_name'] ?? 'Organization') ?> logo" width="48" height="48" class="nh-w-100 nh-h-100 nh-obj-cover nh-br-10">
                    <?php else: ?>🏛️<?php endif; ?>
                </div>
                <div class="nh-flex-1 nh-min-w-0">
                    <div class="nh-fw-700 nh-fs-15 nh-c-text nh-mb-4"><?= e($job['title']) ?></div>
                    <div class="nh-fs-13 nh-c-muted nh-d-flex nh-gap-12 nh-flex-wrap">
                        <span><i class="fas fa-building"></i> <?= e($job['company_name']) ?></span>
                        <?php if ($job['city']): ?><span><i class="fas fa-map-marker-alt"></i> <?= e($job['city']) ?>, <?= e($job['state']) ?></span><?php endif; ?>
                        <span><i class="fas fa-clock"></i> <?= timeAgo($job['created_at']) ?></span>
                        <?php if ($job['deadline']): ?><span class="nh-c-warning"><i class="fas fa-calendar-alt"></i> Apply by <?= e(function_exists('formatDate') ? formatDate((string)$job['deadline']) : date('d M Y', strtotime($job['deadline']))) ?></span><?php endif; ?>
                    </div>
                </div>
                <div class="responsive-flex-meta nh-ta-right">
                    <?php if ($job['salary_min'] || $job['salary_max']): ?>
                    <div class="nh-fw-700 nh-c-accent nh-fs-14"><?= formatSalaryRange($job['salary_min'], $job['salary_max']) ?></div>
                    <?php endif; ?>
                    <?php if ($job['vacancies']): ?><div class="nh-fs-12 nh-c-muted"><?= (int)$job['vacancies'] ?> vacancies</div><?php endif; ?>
                    <span class="btn btn-primary btn-sm nh-mt-6 nh-d-iblock">Apply Now →</span>
                </div>
            </div>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div style="text-align:center;margin-top:30px">
        <a href="<?= url('/jobs?search=government') ?>" class="btn btn-outline">View More Govt Jobs <i class="fas fa-arrow-right"></i></a>
    </div>
</div>
</div>
<div style="height:60px"></div>
