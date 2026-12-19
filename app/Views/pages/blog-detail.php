<link rel="stylesheet" href="<?= asset('css/pages-blog-detail.css') ?>">

<section class="blog-detail-section">
    <div class="nh-ambient-600 nh-pe-none blog-detail-ambient"></div>
    <div class="container">
        
        <!-- Semantic Visual Breadcrumb Navigation -->
        <nav aria-label="Breadcrumb" class="site-breadcrumbs blog-breadcrumbs">
            <ol class="nh-d-flex nh-flex-wrap nh-ai-center nh-gap-8 nh-list-none nh-p-0 nh-m-0">
                <li><a href="<?= url('/') ?>" class="nh-c-muted nh-td-none"><i class="fas fa-home" aria-hidden="true"></i> Home</a></li>
                <li aria-hidden="true" class="blog-breadcrumbs__sep">/</li>
                <li><a href="<?= url('/blogs') ?>" class="nh-c-muted nh-td-none">Career Blog</a></li>
                <?php if (!empty($blog['category_name'])): ?>
                <li aria-hidden="true" class="blog-breadcrumbs__sep">/</li>
                <li><a href="<?= e(url('/blogs?category=' . urlencode($blog['category_name']))) ?>" class="nh-c-muted nh-td-none"><?= e($blog['category_name']) ?></a></li>
                <?php endif; ?>
                <li aria-hidden="true" class="blog-breadcrumbs__sep">/</li>
                <li aria-current="page" class="nh-c-text nh-fw-600"><?= e(truncate($blog['title'], 40)) ?></li>
            </ol>
        </nav>

        <!-- Back Navigation Button -->
        <a href="<?= url('/blogs') ?>" class="btn btn-outline btn-sm blog-back-btn">
            <i class="fas fa-arrow-left"></i> Back to Blogs
        </a>

        <div class="blog-detail-grid">
            <!-- Left Column: Main Article Content -->
            <article class="glass-card blog-article-card">
                <!-- Category badge -->
                <span class="premium-pill blog-category-pill">
                    <?= e($blog['category_name'] ?: 'Published Article') ?>
                </span>
                
                <!-- Main Post Title -->
                <h1 class="blog-article-title">
                    <?= e($blog['title']) ?>
                </h1>
                
                <!-- Meta data info (Author, Date) -->
                <div class="blog-meta-bar">
                    <div class="nh-d-flex nh-ai-center nh-gap-8">
                        <div class="blog-author-chip-avatar">
                            <?= e(getInitials($blog['author_name'] ?? 'A')) ?>
                        </div>
                        <span>By <strong><?= e($blog['author_name'] ?? 'Admin') ?></strong></span>
                        <span>&bull;</span>
                        <span>Published: <time datetime="<?= date('Y-m-d', strtotime($blog['created_at'])) ?>"><?= e(formatDate((string)$blog['created_at'])) ?></time></span>
                        <?php if (!empty($blog['updated_at']) && strtotime($blog['updated_at']) > strtotime($blog['created_at'])): ?>
                            <span>&bull;</span>
                            <span class="last-updated-badge" title="Refreshed <?= timeAgo($blog['updated_at']) ?>">
                                <i class="fas fa-history" aria-hidden="true"></i>
                                <span>Last updated: <time datetime="<?= date('Y-m-d', strtotime($blog['updated_at'])) ?>" class="last-updated-date"><?= e(formatDate((string)$blog['updated_at'])) ?></time></span>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Sharing Social Buttons -->
                <?php
                $blogBaseUrl = url('/blogs/' . $blog['slug']);
                $fbShareUrl = utm_share_url($blogBaseUrl, 'facebook', 'blog_share');
                $twShareUrl = utm_share_url($blogBaseUrl, 'twitter', 'blog_share');
                $waShareUrl = utm_share_url($blogBaseUrl, 'whatsapp', 'blog_share');
                $liShareUrl = utm_share_url($blogBaseUrl, 'linkedin', 'blog_share');
                $directShareUrl = utm_share_url($blogBaseUrl, 'direct_share', 'blog_share');
                ?>
                <div class="share-bar">
                    <span class="nh-fs-12 nh-fw-700 nh-c-muted nh-tt-upper nh-ls-05 nh-mr-8">Share:</span>
                    <a href="https://www.facebook.com/sharer/sharer.php?u=<?= urlencode($fbShareUrl) ?>" target="_blank" class="share-btn fb" title="Share on Facebook"><i class="fab fa-facebook-f"></i></a>
                    <a href="https://twitter.com/intent/tweet?url=<?= urlencode($twShareUrl) ?>&text=<?= urlencode($blog['title']) ?>" target="_blank" class="share-btn tw" title="Share on Twitter"><i class="fab fa-twitter"></i></a>
                    <a href="https://api.whatsapp.com/send?text=<?= urlencode($blog['title'] . ' - ' . $waShareUrl) ?>" target="_blank" class="share-btn wa" title="Share on WhatsApp"><i class="fab fa-whatsapp"></i></a>
                    <a href="https://www.linkedin.com/shareArticle?mini=true&url=<?= urlencode($liShareUrl) ?>" target="_blank" class="share-btn li" title="Share on LinkedIn"><i class="fab fa-linkedin-in"></i></a>
                    <button type="button" data-copy="<?= htmlspecialchars($directShareUrl) ?>" data-copy-success="Article link copied to clipboard!" class="share-btn copy" title="Copy Link" aria-label="Copy article link"><i class="fas fa-link"></i></button>
                </div>

                <!-- Tag Pills -->
                <?php if (!empty($blog['tags'])): ?>
                    <div class="nh-d-flex nh-flex-wrap nh-gap-8 nh-mb-28">
                        <?php foreach (explode(',', $blog['tags']) as $t): ?>
                            <span class="blog-tag-pill">
                                #<?= e(trim($t)) ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <!-- Featured Image -->
                <?php if (!empty($blog['image_path'])): ?>
                    <img loading="lazy" decoding="async" src="<?= e(webpAsset('uploads/' . $blog['image_path'])) ?>" alt="<?= e($blog['title']) ?>" width="800" height="460" class="blog-featured-img">
                <?php endif; ?>

                <!-- Post HTML Content Body (Strictly Sanitized against XSS) -->
                <div class="article-content blog-article-body">
                    <?php
                    $blogHtml = sanitizeHtml($blog['content'] ?? '');
                    if (stripos($blogHtml, '<table') !== false) {
                        $blogHtml = preg_replace_callback('/(<div\b[^>]*class="[^"]*table-responsive[^"]*"[^>]*>\s*<table\b.*?<\/table>\s*<\/div>)|(<table\b[^>]*>.*?<\/table>)/is', static function (array $m): string {
                            return !empty($m[1]) ? $m[0] : '<div class="table-responsive" tabindex="0">' . $m[2] . '</div>';
                        }, $blogHtml);
                    }
                    echo $blogHtml;
                    ?>
                </div>

                <!-- Author Bio Section (E-E-A-T Compliance) -->
                <div class="glass-card blog-author-bio-card">
                    <div class="blog-author-bio-avatar">
                        <?php if (!empty($blog['author_photo'])): ?>
                            <img loading="lazy" decoding="async" src="<?= e(webpAsset('uploads/' . $blog['author_photo'])) ?>" alt="<?= e($blog['author_name']) ?>" width="80" height="80" class="nh-w-100 nh-h-100 nh-obj-cover">
                        <?php else: ?>
                            <span class="blog-author-bio-initials"><?= e(getInitials($blog['author_name'] ?? 'A')) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="nh-flex-min-250">
                        <h4 class="blog-author-bio-heading">
                            Meet the Author: <?= e($blog['author_name'] ?? 'Admin') ?>
                        </h4>
                        <?php if (!empty($blog['author_job_title'])): ?>
                            <div class="blog-author-bio-role">
                                <?= e($blog['author_job_title']) ?>
                            </div>
                        <?php endif; ?>
                        <p class="blog-author-bio-text">
                            <?= e($blog['author_bio'] ?: 'A professional contributor focused on delivering career advice, resume optimization guides, and recruitment trends to support candidates and recruiters.') ?>
                        </p>
                        <!-- Author Social Links -->
                        <div class="nh-d-flex nh-gap-14 nh-ai-center">
                            <?php if (!empty($blog['author_linkedin'])): ?>
                                <a href="<?= e($blog['author_linkedin']) ?>" target="_blank" class="blog-social-link blog-social-link--li" title="LinkedIn Profile"><i class="fab fa-linkedin"></i></a>
                            <?php endif; ?>
                            <?php if (!empty($blog['author_github'])): ?>
                                <a href="<?= e($blog['author_github']) ?>" target="_blank" class="blog-social-link blog-social-link--gh" title="GitHub Profile"><i class="fab fa-github"></i></a>
                            <?php endif; ?>
                            <?php if (!empty($blog['author_website'])): ?>
                                <a href="<?= e($blog['author_website']) ?>" target="_blank" class="blog-social-link blog-social-link--web" title="Personal Website"><i class="fas fa-globe"></i></a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Blog Comments Section with Anti-Bot Protection -->
                <div id="comments" class="blog-comments-section">
                    <h3 class="nh-ff-heading nh-fs-22 nh-fw-700 nh-c-text nh-mb-24 nh-d-flex nh-ai-center nh-gap-10">
                        <i class="fas fa-comments nh-c-primary"></i>
                        Discussion & Comments (<?= count($comments ?? []) ?>)
                    </h3>

                    <!-- Display Comments -->
                    <?php if (!empty($comments)): ?>
                        <div class="blog-comments-list">
                            <?php foreach ($comments as $c): ?>
                                <div class="blog-comment-card">
                                    <div class="nh-d-flex nh-ai-center nh-jc-between nh-mb-10">
                                        <div class="nh-d-flex nh-ai-center nh-gap-12">
                                            <div class="blog-comment-avatar">
                                                <?= e(strtoupper(substr($c['author_name'], 0, 1))) ?>
                                            </div>
                                            <div>
                                                <div class="nh-fw-700 nh-fs-145 nh-c-text"><?= e($c['author_name']) ?></div>
                                                <div class="nh-fs-115 nh-c-muted"><?= e(formatDateTime((string)$c['created_at'])) ?></div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="nh-fs-14 nh-c-sec nh-lh-16">
                                        <?= nl2br(e($c['comment'])) ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="blog-comments-empty">
                            <i class="far fa-comment-dots blog-comments-empty-icon"></i>
                            No comments yet. Be the first to share your thoughts on this article!
                        </div>
                    <?php endif; ?>

                    <!-- Leave a Comment Form -->
                    <div id="comment-form" class="blog-comment-form-wrap">
                        <h4 class="nh-ff-heading nh-fs-18 nh-fw-700 nh-c-text nh-mb-16">
                            <i class="fas fa-pen nh-c-primary"></i> Leave a Comment
                        </h4>
                        <form method="POST" action="<?= e(url('/blogs/' . $blog['slug'] . '/comment')) ?>">
                            <?= csrf_field() ?>
                            
                            <div class="blog-comment-grid">
                                <div>
                                    <label for="blogCommentAuthorName" class="form-label nh-d-block nh-fs-13 nh-fw-600 nh-mb-6 nh-c-text">Your Name *</label>
                                    <input type="text" id="blogCommentAuthorName" name="author_name" class="form-control nh-w-100 nh-p-10-14 nh-br-10 nh-b-border nh-bg-input nh-fs-14" placeholder="John Doe" required value="<?= e(Session::userName() ?? '') ?>">
                                </div>
                                <div>
                                    <label for="blogCommentAuthorEmail" class="form-label nh-d-block nh-fs-13 nh-fw-600 nh-mb-6 nh-c-text">Email Address *</label>
                                    <input type="email" id="blogCommentAuthorEmail" name="author_email" class="form-control nh-w-100 nh-p-10-14 nh-br-10 nh-b-border nh-bg-input nh-fs-14" placeholder="john@example.com" required value="<?= e(Session::userEmail() ?? '') ?>">
                                </div>
                            </div>

                            <div class="nh-mb-16">
                                <label for="blogCommentText" class="form-label nh-d-block nh-fs-13 nh-fw-600 nh-mb-6 nh-c-text">Your Comment *</label>
                                <textarea id="blogCommentText" name="comment" rows="4" class="form-control nh-w-100 nh-p-12-14 nh-br-10 nh-b-border nh-bg-input nh-fs-14" placeholder="Share your perspective or ask a question about this article..." required></textarea>
                            </div>

                            <!-- Bot Protection -->
                            <?= CaptchaService::renderWidget('blog_comment') ?>

                            <button type="submit" class="btn btn-primary blog-comment-submit">
                                <i class="fas fa-paper-plane"></i> Post Comment
                            </button>
                        </form>
                    </div>
                </div>
            </article>

            <!-- Right Column: Sidebar Widgets -->
            <aside class="blog-sidebar">
                <!-- Recent Posts widget -->
                <div class="sidebar-widget">
                    <h3 class="widget-title">Recent Articles</h3>
                    
                    <?php if (!empty($recent)): ?>
                        <?php foreach ($recent as $r): ?>
                            <a href="<?= e(url('/blogs/' . $r['slug'])) ?>" class="recent-post-item">
                                <?php if (!empty($r['image_path'])): ?>
                                    <img loading="lazy" decoding="async" src="<?= e(webpAsset('uploads/' . $r['image_path'])) ?>" width="80" height="60" class="recent-post-thumb" alt="Thumbnail">
                                <?php else: ?>
                                    <div class="recent-post-thumb nh-d-flex nh-ai-center nh-jc-center nh-fs-16 nh-c-muted">
                                        <i class="far fa-image"></i>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="recent-post-info">
                                    <span class="recent-post-cat"><?= e($r['category_name'] ?: 'Article') ?></span>
                                    <h4 class="recent-post-title"><?= e($r['title']) ?></h4>
                                    <span class="recent-post-date"><?= e(formatDate((string)$r['created_at'])) ?></span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="nh-c-muted nh-fs-13">No other recent articles published.</p>
                    <?php endif; ?>
                </div>

                <!-- Site promotion widget -->
                <div class="sidebar-widget blog-promo-widget">
                    <h4 class="nh-ff-heading nh-fw-800 nh-fs-20 nh-mb-10 nh-c-white">Find Your Dream Job</h4>
                    <p class="blog-promo-copy">Explore thousands of open roles, set job alerts, and let premium companies discover your profile.</p>
                    <a href="<?= url('/jobs') ?>" class="btn btn-secondary blog-promo-cta">Browse Jobs Now</a>
                </div>
            </aside>
        </div>
        
    </div>
</section>



// BlogPosting and BreadcrumbList JSON-LD are emitted centrally in the page layout via SchemaService.
