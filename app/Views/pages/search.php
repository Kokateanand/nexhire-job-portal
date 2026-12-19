<div class="page-shell-search">
<div class="container container-medium container-pb-60">

    <!-- Search Header -->
    <div class="nh-mb-28 nh-ta-center">
        <h1 class="pub-search-h1">
            🔍 Global Site Search
        </h1>
        <p class="nh-maxw-640 pub-search-sub">
            Search verified jobs, top companies, career guides, and platform resources in one place.
        </p>

        <!-- Search Input Bar -->
        <form class="nh-maxw-680 nh-flex-wrap pub-search-form" method="GET" action="<?= url('/search') ?>">
            <div class="nh-pos-rel nh-flex-1 nh-flex-min-200">
                <label for="pageSearchInput" class="sr-only">Search jobs, skills, companies, and guides</label>
                <i class="fas fa-search pub-search-icon"></i>
                <input type="text" name="q" id="pageSearchInput" value="<?= e($query) ?>" 
                       placeholder="Search jobs, skills, companies, guides..." 
                       class="form-control pub-search-input"
                       autocomplete="off" autofocus>
                <?php if ($query !== ''): ?>
                <a href="<?= url('/search') ?>" class="pub-search-clear" aria-label="Clear search">
                    <i class="fas fa-times-circle"></i>
                </a>
                <?php endif; ?>
            </div>
            <button type="submit" class="btn btn-primary pub-search-submit">
                <i class="fas fa-search"></i> Search
            </button>
        </form>
    </div>

    <?php if ($query !== ''): ?>
        <!-- Result Tabs -->
        <div class="pub-search-tabs">
            <?php 
            $tabCounts = [
                'all'       => ['label' => 'All Results', 'count' => $totalCount],
                'jobs'      => ['label' => 'Jobs', 'count' => count($results['jobs'])],
                'companies' => ['label' => 'Companies', 'count' => count($results['companies'])],
                'blogs'     => ['label' => 'Career Guides', 'count' => count($results['blogs'])],
                'pages'     => ['label' => 'Pages & Tools', 'count' => count($results['pages'])],
                'faqs'      => ['label' => 'FAQs', 'count' => count($results['faqs'])],
            ];
            foreach ($tabCounts as $key => $info):
                $isActive = ($tab === $key);
                $tabUrl = url('/search?q=' . urlencode($query) . ($key !== 'all' ? '&tab=' . $key : ''));
            ?>
            <a href="<?= e($tabUrl) ?>" class="pub-search-tab <?= $isActive ? 'is-active' : '' ?>">
                <?= e($info['label']) ?>
                <span class="pub-search-tab-count">
                    <?= (int)$info['count'] ?>
                </span>
            </a>
            <?php endforeach; ?>
        </div>

        <?php if ($totalCount === 0): ?>
            <!-- No Results Found State -->
            <div class="glass-card text-center pub-search-empty">
                <div class="pub-search-empty-icon">🔍</div>
                <h3 class="nh-ff-heading nh-mb-8 nh-c-text">No direct matches found for "<?= e($query) ?>"</h3>
                <p class="nh-maxw-480 pub-search-empty-copy">
                    Try checking for spelling errors, using simpler keywords, or browsing our popular career sections below.
                </p>
                <div class="nh-d-flex nh-gap-10 nh-jc-center nh-flex-wrap">
                    <a href="<?= url('/jobs') ?>" class="btn btn-outline btn-sm"><i class="fas fa-search"></i> Browse All Jobs</a>
                    <a href="<?= url('/companies') ?>" class="btn btn-outline btn-sm"><i class="fas fa-building"></i> View Companies</a>
                    <a href="<?= url('/govt-jobs') ?>" class="btn btn-outline btn-sm"><i class="fas fa-landmark"></i> Sarkari Jobs</a>
                    <a href="<?= url('/internships') ?>" class="btn btn-outline btn-sm"><i class="fas fa-graduation-cap"></i> Internships</a>
                </div>
            </div>
        <?php else: ?>

            <!-- 1. Jobs Section -->
            <?php if (($tab === 'all' || $tab === 'jobs') && !empty($results['jobs'])): ?>
            <div class="pub-search-sec">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-16">
                    <h3 class="pub-search-sec-h3">
                        <i class="fas fa-briefcase nh-c-primary"></i> Jobs (<?= count($results['jobs']) ?>)
                    </h3>
                    <a href="<?= e(url('/jobs?search=' . urlencode($query))) ?>" class="nh-fs-135 nh-c-primary nh-fw-600 nh-td-none">
                        View all in Job Search <i class="fas fa-arrow-right nh-fs-11"></i>
                    </a>
                </div>
                <div class="pub-grid-jobs">
                    <?php foreach ($results['jobs'] as $job): ?>
                    <div class="glass-card pub-search-job-card">
                        <div>
                            <div class="nh-d-flex nh-jc-between nh-ai-start nh-gap-8 nh-mb-8">
                                <h4 class="pub-search-job-title">
                                    <a href="<?= e($job['url']) ?>" class="nh-c-text nh-td-none"><?= e($job['title']) ?></a>
                                </h4>
                            </div>
                            <div class="nh-c-primary nh-fs-135 nh-fw-600 nh-mb-8">
                                <i class="fas fa-building nh-mr-4"></i> <?= e($job['company']) ?>
                            </div>
                            <div class="nh-d-flex nh-flex-wrap nh-gap-6 nh-fs-12 nh-c-muted">
                                <span><i class="fas fa-map-marker-alt"></i> <?= e($job['location']) ?></span>
                                <span>•</span>
                                <span><i class="fas fa-laptop-house"></i> <?= e($job['work_type']) ?></span>
                                <span>•</span>
                                <span><i class="fas fa-money-bill-wave"></i> <?= e($job['salary']) ?></span>
                            </div>
                        </div>
                        <div class="nh-pt-10 nh-bt-border nh-d-flex nh-jc-between nh-ai-center">
                            <span class="badge pub-search-job-badge"><?= e($job['job_type']) ?></span>
                            <a href="<?= e($job['url']) ?>" class="btn btn-sm btn-outline nh-p-6-14 nh-fs-12">View Details</a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- 2. Companies Section -->
            <?php if (($tab === 'all' || $tab === 'companies') && !empty($results['companies'])): ?>
            <div class="pub-search-sec">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-16">
                    <h3 class="pub-search-sec-h3">
                        <i class="fas fa-building nh-c-green"></i> Companies (<?= count($results['companies']) ?>)
                    </h3>
                    <a href="<?= e(url('/companies?search=' . urlencode($query))) ?>" class="nh-fs-135 nh-c-primary nh-fw-600 nh-td-none">
                        View Companies Directory <i class="fas fa-arrow-right nh-fs-11"></i>
                    </a>
                </div>
                <div class="pub-grid-cards">
                    <?php foreach ($results['companies'] as $comp): ?>
                    <a href="<?= e($comp['url']) ?>" class="glass-card pub-search-comp-card">
                        <div class="pub-search-comp-logo">
                            <?php if ($comp['logo']): ?>
                                <img loading="lazy" decoding="async" src="<?= e($comp['logo']) ?>" alt="<?= e($comp['name']) ?>" width="46" height="46" class="nh-w-100 nh-h-100 nh-obj-contain nh-br-12">
                            <?php else: ?>
                                <?= e(mb_strtoupper(mb_substr($comp['name'], 0, 1))) ?>
                            <?php endif; ?>
                        </div>
                        <div class="nh-flex-1 nh-min-w-0">
                            <div class="nh-fw-700 nh-c-text nh-fs-15 nh-d-flex nh-ai-center nh-gap-6">
                                <span class="nh-ws-nowrap nh-ov-hidden nh-text-ellipsis"><?= e($comp['name']) ?></span>
                                <?php if ($comp['is_verified']): ?><i class="fas fa-check-circle nh-c-green nh-fs-12" title="Verified Employer"></i><?php endif; ?>
                            </div>
                            <div class="nh-fs-125 nh-c-muted nh-ws-nowrap nh-ov-hidden nh-text-ellipsis"><?= e($comp['industry']) ?> • <?= e($comp['location']) ?></div>
                        </div>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- 3. Articles & Career Guides Section -->
            <?php if (($tab === 'all' || $tab === 'blogs') && !empty($results['blogs'])): ?>
            <div class="pub-search-sec">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-16">
                    <h3 class="pub-search-sec-h3">
                        <i class="fas fa-newspaper pub-search-blog-icon"></i> Career Guides & Articles (<?= count($results['blogs']) ?>)
                    </h3>
                    <a href="<?= url('/blogs') ?>" class="nh-fs-135 nh-c-primary nh-fw-600 nh-td-none">
                        View All Articles <i class="fas fa-arrow-right nh-fs-11"></i>
                    </a>
                </div>
                <div class="pub-grid-blogs">
                    <?php foreach ($results['blogs'] as $b): ?>
                    <a href="<?= e($b['url']) ?>" class="glass-card nh-p-16 nh-br-16 nh-td-none nh-d-flex nh-flex-col nh-jc-between nh-gap-10">
                        <div>
                            <span class="pub-search-blog-cat"><?= e($b['category']) ?></span>
                            <h4 class="pub-search-blog-title"><?= e($b['title']) ?></h4>
                            <?php if ($b['excerpt']): ?>
                            <p class="nh-fs-125 nh-c-sec nh-m-0 nh-lh-15"><?= e($b['excerpt']) ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="nh-fs-115 nh-c-muted"><i class="far fa-clock"></i> <?= e($b['date']) ?></div>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- 4. Pages & Tools Section -->
            <?php if (($tab === 'all' || $tab === 'pages') && !empty($results['pages'])): ?>
            <div class="pub-search-sec">
                <h3 class="pub-search-sec-h3 pub-search-sec-h3--mb">
                    <i class="fas fa-compass nh-c-amber"></i> Platform Pages & Features (<?= count($results['pages']) ?>)
                </h3>
                <div class="pub-grid-pages">
                    <?php foreach ($results['pages'] as $p): ?>
                    <a href="<?= e($p['url']) ?>" class="glass-card pub-search-page-card">
                        <div class="pub-search-page-icon">
                            <i class="<?= e($p['icon']) ?>"></i>
                        </div>
                        <div class="nh-flex-1 nh-min-w-0">
                            <div class="nh-fw-700 nh-fs-145 nh-c-text"><?= e($p['title']) ?></div>
                            <div class="nh-fs-12 nh-c-muted nh-ws-nowrap nh-ov-hidden nh-text-ellipsis"><?= e($p['description']) ?></div>
                        </div>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- 5. FAQs Section -->
            <?php if (($tab === 'all' || $tab === 'faqs') && !empty($results['faqs'])): ?>
            <div class="pub-search-sec">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-16">
                    <h3 class="pub-search-sec-h3">
                        <i class="fas fa-question-circle pub-search-faq-icon"></i> FAQs & Help (<?= count($results['faqs']) ?>)
                    </h3>
                    <a href="<?= url('/faqs') ?>" class="nh-fs-135 nh-c-primary nh-fw-600 nh-td-none">
                        Visit Help Center <i class="fas fa-arrow-right nh-fs-11"></i>
                    </a>
                </div>
                <div class="nh-d-flex nh-flex-col nh-gap-12">
                    <?php foreach ($results['faqs'] as $faq): ?>
                    <div class="glass-card nh-p-16-20 nh-br-14">
                        <h4 class="pub-search-faq-q">
                            <span class="nh-c-primary">Q:</span> <?= e($faq['question']) ?>
                        </h4>
                        <p class="nh-m-0 nh-fs-135 nh-c-sec nh-lh-16"><?= e($faq['answer']) ?></p>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

        <?php endif; ?>
    <?php else: ?>
        <!-- Default State: Search Suggestions & Quick Links -->
        <div class="glass-card pub-search-suggest-card">
            <h3 class="pub-search-suggest-h3">
                🔥 Popular Searches & Sections
            </h3>
            <div class="nh-d-flex nh-flex-wrap nh-gap-10 nh-mb-28">
                <a href="<?= url('/search?q=Software+Engineer') ?>" class="badge pub-chip pub-chip--indigo"><i class="fas fa-search nh-fs-11 nh-mr-4"></i> Software Engineer</a>
                <a href="<?= url('/search?q=Remote') ?>" class="badge pub-chip pub-chip--blue"><i class="fas fa-laptop-house nh-fs-11 nh-mr-4"></i> Remote Jobs</a>
                <a href="<?= url('/search?q=Internship') ?>" class="badge pub-chip pub-chip--green"><i class="fas fa-graduation-cap nh-fs-11 nh-mr-4"></i> Internships</a>
                <a href="<?= url('/search?q=Marketing') ?>" class="badge pub-chip pub-chip--amber"><i class="fas fa-chart-line nh-fs-11 nh-mr-4"></i> Marketing</a>
                <a href="<?= url('/search?q=Data+Analyst') ?>" class="badge pub-chip pub-chip--violet"><i class="fas fa-database nh-fs-11 nh-mr-4"></i> Data Analyst</a>
                <a href="<?= url('/search?q=Manager') ?>" class="badge pub-chip pub-chip--red"><i class="fas fa-user-tie nh-fs-11 nh-mr-4"></i> Manager</a>
            </div>

            <h4 class="pub-search-suggest-h4">
                Explore Platform Destinations
            </h4>
            <div class="pub-grid-dest">
                <a href="<?= url('/jobs') ?>" class="pub-dest-link">
                    <i class="fas fa-search nh-c-primary"></i> Browse Active Jobs
                </a>
                <a href="<?= url('/companies') ?>" class="pub-dest-link">
                    <i class="fas fa-building nh-c-green"></i> Top Companies
                </a>
                <a href="<?= url('/govt-jobs') ?>" class="pub-dest-link">
                    <i class="fas fa-landmark nh-c-accent"></i> Sarkari / Govt Jobs
                </a>
                <a href="<?= url('/internships') ?>" class="pub-dest-link">
                    <i class="fas fa-graduation-cap nh-c-primary"></i> Freshers & Internships
                </a>
                <a href="<?= url('/salary-insights') ?>" class="pub-dest-link">
                    <i class="fas fa-chart-pie nh-c-green"></i> Salary Insights
                </a>
                <a href="<?= url('/pricing') ?>" class="pub-dest-link">
                    <i class="fas fa-tags nh-c-amber"></i> Recruiter Pricing
                </a>
            </div>
        </div>
    <?php endif; ?>

</div>
</div>
