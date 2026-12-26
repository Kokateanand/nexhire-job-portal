<link rel="stylesheet" href="<?= asset('css/pages-blogs.css') ?>">

<section style="padding: 120px 0 80px; position:relative; overflow:hidden">
    <div class="nh-ambient-600 nh-pe-none" style="position:absolute; top:-20%; right:-10%; background:radial-gradient(circle, rgba(108, 99, 255, 0.1) 0%, transparent 70%);"></div>
    <div class="container">
        <!-- Title Header -->
        <div class="text-center mb-5">
            <h1 style="font-family:var(--font-heading); font-size:3rem; margin-bottom:10px">Career Resources & News</h1>
            <p class="nh-maxw-600" style="color:var(--text-secondary); margin:0 auto">Read articles on career tips, interview advice, and industry trends curated by <?= e(function_exists('siteBrandName') ? siteBrandName() : 'our') ?>'s HR experts.</p>
        </div>

        <!-- Categories Filter Pill Bar -->
        <?php if (!empty($categories)): ?>
            <div class="category-filter-bar">
                <a href="<?= url('/blogs') ?>" class="category-filter-item <?= ($currentCategory === 'all') ? 'active' : '' ?>">All Posts</a>
                <?php foreach ($categories as $cat): ?>
                    <a href="<?= e(url('/blogs?category=' . $cat['id'])) ?>" class="category-filter-item <?= ($currentCategory == $cat['id']) ? 'active' : '' ?>">
                        <?= e($cat['name']) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Blogs 3-column Grid showcase -->
        <div class="news-blog-grid news-blog-grid--cols-<?= max(1, min(4, (int)($blogColumns ?? 3))) ?>">
            <?php foreach ($blogs as $blog): ?>
                <div class="news-blog-card-item" data-category-id="<?= (int)$blog['category_id'] ?>">
                    <a href="<?= e(url('/blogs/' . $blog['slug'])) ?>" class="news-blog-card">
                        <!-- Image wrapper with author & date red overlay -->
                        <div class="news-card-image-wrap">
                            <?php if (!empty($blog['image_path'])): ?>
                                <img loading="lazy" decoding="async" src="<?= e(webpAsset('uploads/' . $blog['image_path'])) ?>" alt="<?= e($blog['title']) ?>" width="480" height="270">
                            <?php else: ?>
                                <div class="news-card-default-banner">
                                    <div class="news-banner-pattern"></div>
                                    <div class="news-banner-content">
                                        <div class="news-banner-icon-box">
                                            <i class="fas fa-newspaper"></i>
                                        </div>
                                        <span class="news-banner-brand"><?= e(getSetting('site_name', APP_NAME)) ?></span>
                                    </div>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Bottom Overlay Author/Date Bar -->
                            <div class="news-card-author-bar">
                                <span><i class="fas fa-user-circle"></i> <?= e($blog['author_name'] ?? 'Admin') ?></span>
                                <span><i class="far fa-calendar-alt"></i> <?= e(formatDate((string)$blog['created_at'])) ?></span>
                            </div>
                        </div>

                        <!-- Card text body -->
                        <div class="news-card-body">
                            <span class="news-card-cat-badge"><?= e($blog['category_name'] ?: 'Article') ?></span>
                            <h3 class="news-card-title"><?= e($blog['title']) ?></h3>
                            <p class="news-card-excerpt"><?= e(cleanSnippet($blog['excerpt'] ?: $blog['content'], 140)) ?></p>
                        </div>
                    </a>
                </div>
            <?php endforeach; ?>

            <?php if (empty($blogs)): ?>
                <div class="glass-card text-center" style="grid-column: span <?= (int)($blogColumns ?? 3) ?>; padding:50px; color:var(--text-muted)">
                    <i class="fas fa-book-open" style="font-size:3rem; margin-bottom:15px"></i>
                    <?php if (!empty($totalPages) && (int)($currentPage ?? 1) > (int)$totalPages): 
                        $firstPageParams = array_merge($_GET, ['page' => 1]);
                        if ($currentCategory !== 'all') { $firstPageParams['category'] = $currentCategory; }
                    ?>
                        <p>Page <?= (int)$currentPage ?> exceeds available articles (<?= (int)$totalPages ?> total page(s)).</p>
                        <a href="<?= e(url('/blogs?' . http_build_query($firstPageParams))) ?>" class="btn btn-primary mt-2">Back to Page 1</a>
                    <?php else: ?>
                        <p>No blog posts published yet.</p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Pagination Buttons -->
        <?php if ($totalPages > 1): ?>
            <div style="display:flex; justify-content:center; align-items:center; gap:16px; margin-top:40px">
                <?php if ($currentPage > 1): 
                    $prevParams = array_merge($_GET, ['page' => $currentPage - 1]);
                    if ($currentCategory !== 'all') { $prevParams['category'] = $currentCategory; }
                ?>
                    <a href="<?= e(url('/blogs?' . http_build_query($prevParams))) ?>" class="btn btn-outline nh-d-iflex nh-ai-center nh-gap-8">
                        <i class="fas fa-chevron-left"></i> Previous
                    </a>
                <?php endif; ?>
                
                <span class="nh-fs-14 nh-c-sec nh-fw-600">
                    Page <?= (int)$currentPage ?> of <?= (int)$totalPages ?>
                </span>
                
                <?php if ($currentPage < $totalPages): 
                    $nextParams = array_merge($_GET, ['page' => $currentPage + 1]);
                    if ($currentCategory !== 'all') { $nextParams['category'] = $currentCategory; }
                ?>
                    <a href="<?= e(url('/blogs?' . http_build_query($nextParams))) ?>" class="btn btn-outline nh-d-iflex nh-ai-center nh-gap-8">
                        Next <i class="fas fa-chevron-right"></i>
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
