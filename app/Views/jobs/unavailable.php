<div class="page-shell-30">
<div class="container">
    <div class="glass-card text-center nh-p-40 nh-mb-30">
        <div style="font-size:2.6rem; margin-bottom:12px" aria-hidden="true">
            <i class="fas fa-archive nh-c-warning"></i>
        </div>
        <h1 class="nh-ff-heading nh-mb-10">
            <?php if (!empty($jobTitle)): ?>
                "<?= e($jobTitle) ?>" is no longer available
            <?php else: ?>
                This job listing is no longer available
            <?php endif; ?>
        </h1>
        <p class="nh-c-sec nh-maxw-600 nh-mx-auto nh-mb-20">
            This job posting has been removed or archived and is no longer accepting applications. Explore similar active openings below or search across all live roles.
        </p>
        <div class="nh-d-flex nh-jc-center nh-gap-12 nh-flex-wrap">
            <a href="<?= e(url('/jobs' . (!empty($categoryId) ? ('?category_id=' . (int)$categoryId) : ''))) ?>" class="btn btn-primary">
                <i class="fas fa-search"></i> Browse Similar Roles
            </a>
            <a href="<?= url('/jobs') ?>" class="btn btn-outline">
                <i class="fas fa-briefcase"></i> All Active Jobs
            </a>
        </div>
    </div>

    <?php if (!empty($similarJobs)): ?>
    <div id="similar-jobs" class="similar-jobs-section">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-24 nh-flex-wrap nh-gap-12">
            <h2 class="nh-ff-heading">🔍 Similar Active Jobs You May Like</h2>
            <a href="<?= url('/jobs') ?>" class="btn btn-outline btn-sm">View More <i class="fas fa-arrow-right"></i></a>
        </div>
        <div class="grid grid-4 gap-2 stagger-children">
            <?php foreach ($similarJobs as $rj): ?>
            <a href="<?= e(jobUrl($rj)) ?>" class="job-card fade-in-up nh-td-none nh-bg-card nh-b-border nh-br-16 nh-p-18 nh-tr-all-200">
                <div class="job-card-header">
                    <div class="job-card-logo nh-w-38 nh-h-38">
                        <?php if (!empty($rj['company_logo'])): ?>
                        <img loading="lazy" decoding="async" src="<?= e(webpAsset('uploads/' . $rj['company_logo'])) ?>" alt="<?= e($rj['company_name'] ?? '') ?> logo" width="38" height="38">
                        <?php else: ?>
                        <i class="fas fa-building"></i>
                        <?php endif; ?>
                    </div>
                    <div class="job-card-info">
                        <div class="job-card-title nh-fs-14 nh-fw-600"><?= e($rj['title']) ?></div>
                        <div class="job-card-company nh-fs-12"><?= e($rj['company_name'] ?? '') ?></div>
                    </div>
                </div>
                <?php if (!empty($rj['city'])): ?>
                <div class="similar-job-city"><i class="fas fa-map-marker-alt"></i> <?= e($rj['city']) ?></div>
                <?php endif; ?>
                <div class="job-card-meta nh-bt-border nh-pt-10 nh-mt-8">
                    <span class="nh-fs-13 nh-fw-700 nh-c-accent"><?= formatSalaryRange($rj['salary_min'] ?? null, $rj['salary_max'] ?? null) ?></span>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
</div>
<div class="page-spacer-60"></div>
