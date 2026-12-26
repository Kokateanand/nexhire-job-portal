<link rel="stylesheet" href="<?= asset('css/pages-blog-detail.css') ?>">

<?php
$blogCatId       = !empty($blog['category_id']) ? (int)$blog['category_id'] : 0;
$blogCatName     = trim((string)($blog['category_name'] ?? ''));
$blogCategoryUrl = $blogCatId > 0 ? url('/blogs?category=' . $blogCatId) : url('/blogs');
$authorName      = trim((string)($blog['author_name'] ?? 'Admin')) ?: 'Admin';
$publishedRaw    = (string)($blog['created_at'] ?? 'now');
$updatedRaw      = (string)($blog['updated_at'] ?? '');
$hasUpdatedDate  = $updatedRaw !== '' && strtotime($updatedRaw) > strtotime($publishedRaw);
$plainContent    = trim(strip_tags((string)($blog['content'] ?? '')));
$wordCount       = $plainContent !== '' ? str_word_count($plainContent) : 0;
$readMinutes     = max(1, (int)ceil($wordCount / 200));
$excerptText     = trim(strip_tags((string)($blog['excerpt'] ?? '')));
$showLeadExcerpt = $excerptText !== '' && strcasecmp($excerptText, $plainContent) !== 0;

$blogBaseUrl     = url('/blogs/' . $blog['slug']);
$fbShareUrl      = utm_share_url($blogBaseUrl, 'facebook', 'blog_share');
$twShareUrl      = utm_share_url($blogBaseUrl, 'twitter', 'blog_share');
$waShareUrl      = utm_share_url($blogBaseUrl, 'whatsapp', 'blog_share');
$liShareUrl      = utm_share_url($blogBaseUrl, 'linkedin', 'blog_share');
$directShareUrl  = utm_share_url($blogBaseUrl, 'direct_share', 'blog_share');
$brandSiteName   = function_exists('siteBrandName') ? siteBrandName() : getSetting('site_name', APP_NAME);
?>

<section class="blog-detail-section">
    <div class="nh-ambient-600 nh-pe-none blog-detail-ambient"></div>
    <div class="container">

        <!-- Top Utility Bar: Semantic Breadcrumbs + Back Link -->
        <div class="blog-top-bar">
            <nav aria-label="Breadcrumb" class="site-breadcrumbs blog-breadcrumbs">
                <ol class="blog-breadcrumbs__list">
                    <li><a href="<?= url('/') ?>" class="blog-breadcrumbs__link"><i class="fas fa-home" aria-hidden="true"></i> Home</a></li>
                    <li aria-hidden="true" class="blog-breadcrumbs__sep">/</li>
                    <li><a href="<?= url('/blogs') ?>" class="blog-breadcrumbs__link">Career Blog</a></li>
                    <?php if ($blogCatName !== ''): ?>
                    <li aria-hidden="true" class="blog-breadcrumbs__sep">/</li>
                    <li><a href="<?= e($blogCategoryUrl) ?>" class="blog-breadcrumbs__link"><?= e($blogCatName) ?></a></li>
                    <?php endif; ?>
                    <li aria-hidden="true" class="blog-breadcrumbs__sep">/</li>
                    <li aria-current="page" class="blog-breadcrumbs__current"><?= e(truncate($blog['title'], 48)) ?></li>
                </ol>
            </nav>

            <a href="<?= url('/blogs') ?>" class="btn btn-outline btn-sm blog-back-btn">
                <i class="fas fa-arrow-left" aria-hidden="true"></i> All Articles
            </a>
        </div>

        <div class="blog-detail-grid">
            <!-- Left Column: Main Article & Discussion -->
            <div class="blog-main-col">
                <article class="glass-card blog-article-card">
                    <!-- Editorial Header Eyebrow Row -->
                    <div class="blog-eyebrow-row">
                        <a href="<?= e($blogCategoryUrl) ?>" class="premium-pill blog-category-pill">
                            <?= e($blogCatName !== '' ? $blogCatName : 'Career Insights') ?>
                        </a>

                        <span class="blog-read-time-pill" title="Estimated reading time">
                            <i class="far fa-clock" aria-hidden="true"></i> <?= $readMinutes ?> min read
                        </span>

                        <?php if ($hasUpdatedDate): ?>
                            <span class="last-updated-badge" title="Refreshed <?= e(timeAgo($updatedRaw)) ?>">
                                <i class="fas fa-history" aria-hidden="true"></i>
                                <span>Updated <time datetime="<?= date('Y-m-d', strtotime($updatedRaw)) ?>" class="last-updated-date"><?= e(formatDate($updatedRaw)) ?></time></span>
                            </span>
                        <?php endif; ?>
                    </div>

                    <!-- Main Post Headline (Strict Single H1) -->
                    <h1 class="blog-article-title"><?= e($blog['title']) ?></h1>

                    <?php if ($showLeadExcerpt): ?>
                        <p class="blog-article-lead"><?= e($excerptText) ?></p>
                    <?php endif; ?>

                    <!-- Unified Author & Share Bar -->
                    <div class="blog-meta-share-bar">
                        <div class="blog-author-inline">
                            <div class="blog-author-chip-avatar">
                                <?php if (!empty($blog['author_photo'])): ?>
                                    <img src="<?= e(webpAsset('uploads/' . $blog['author_photo'])) ?>" alt="<?= e($authorName) ?>" width="40" height="40">
                                <?php else: ?>
                                    <?= e(getInitials($authorName)) ?>
                                <?php endif; ?>
                            </div>
                            <div class="blog-author-inline-info">
                                <div class="blog-author-inline-name">
                                    By <strong><?= e($authorName) ?></strong>
                                    <?php if (!empty($blog['author_job_title'])): ?>
                                        <span class="blog-author-inline-role">&bull; <?= e($blog['author_job_title']) ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="blog-author-inline-date">
                                    Published <time datetime="<?= date('Y-m-d', strtotime($publishedRaw)) ?>"><?= e(formatDate($publishedRaw)) ?></time>
                                </div>
                            </div>
                        </div>

                        <div class="share-bar" aria-label="Share this article">
                            <span class="share-bar-label">Share</span>
                            <a href="https://www.facebook.com/sharer/sharer.php?u=<?= urlencode($fbShareUrl) ?>" target="_blank" rel="noopener noreferrer" class="share-btn fb" title="Share on Facebook" aria-label="Share on Facebook"><i class="fab fa-facebook-f" aria-hidden="true"></i></a>
                            <a href="https://twitter.com/intent/tweet?url=<?= urlencode($twShareUrl) ?>&text=<?= urlencode($blog['title']) ?>" target="_blank" rel="noopener noreferrer" class="share-btn tw" title="Share on X / Twitter" aria-label="Share on Twitter"><i class="fab fa-twitter" aria-hidden="true"></i></a>
                            <a href="https://api.whatsapp.com/send?text=<?= urlencode($blog['title'] . ' - ' . $waShareUrl) ?>" target="_blank" rel="noopener noreferrer" class="share-btn wa" title="Share on WhatsApp" aria-label="Share on WhatsApp"><i class="fab fa-whatsapp" aria-hidden="true"></i></a>
                            <a href="https://www.linkedin.com/shareArticle?mini=true&url=<?= urlencode($liShareUrl) ?>" target="_blank" rel="noopener noreferrer" class="share-btn li" title="Share on LinkedIn" aria-label="Share on LinkedIn"><i class="fab fa-linkedin-in" aria-hidden="true"></i></a>
                            <button type="button" data-copy="<?= htmlspecialchars($directShareUrl, ENT_QUOTES, 'UTF-8') ?>" data-copy-success="Article link copied to clipboard!" class="share-btn copy" title="Copy Link" aria-label="Copy article link"><i class="fas fa-link" aria-hidden="true"></i></button>
                        </div>
                    </div>

                    <!-- Featured Image -->
                    <?php if (!empty($blog['image_path'])): ?>
                        <figure class="blog-featured-media">
                            <img loading="lazy" decoding="async" src="<?= e(webpAsset('uploads/' . $blog['image_path'])) ?>" alt="<?= e($blog['title']) ?>" width="860" height="460" class="blog-featured-img">
                        </figure>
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

                    <!-- Article Topic Tags -->
                    <?php
                    $tagItems = !empty($blog['tags']) ? array_values(array_filter(array_map('trim', explode(',', (string)$blog['tags'])))) : [];
                    if (!empty($tagItems)):
                    ?>
                        <div class="blog-tags-footer">
                            <span class="blog-tags-label"><i class="fas fa-tags" aria-hidden="true"></i> Topics:</span>
                            <div class="blog-tags-list">
                                <?php foreach ($tagItems as $t): ?>
                                    <span class="blog-tag-pill">#<?= e($t) ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Author Bio Section (E-E-A-T Compliance) -->
                    <div class="blog-author-bio-card">
                        <div class="blog-author-bio-avatar">
                            <?php if (!empty($blog['author_photo'])): ?>
                                <img loading="lazy" decoding="async" src="<?= e(webpAsset('uploads/' . $blog['author_photo'])) ?>" alt="<?= e($authorName) ?>" width="72" height="72" class="nh-w-100 nh-h-100 nh-obj-cover">
                            <?php else: ?>
                                <span class="blog-author-bio-initials"><?= e(getInitials($authorName)) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="blog-author-bio-content">
                            <span class="blog-author-eyebrow">About the Author</span>
                            <h3 class="blog-author-bio-heading"><?= e($authorName) ?></h3>
                            <?php if (!empty($blog['author_job_title'])): ?>
                                <div class="blog-author-bio-role"><?= e($blog['author_job_title']) ?></div>
                            <?php endif; ?>
                            <p class="blog-author-bio-text">
                                <?= e($blog['author_bio'] ?: 'A career contributor focused on resume optimization, interview strategies, and practical hiring insights for candidates and employers.') ?>
                            </p>
                            <?php if (!empty($blog['author_linkedin']) || !empty($blog['author_github']) || !empty($blog['author_website'])): ?>
                                <div class="blog-author-socials">
                                    <?php if (!empty($blog['author_linkedin'])): ?>
                                        <a href="<?= e($blog['author_linkedin']) ?>" target="_blank" rel="noopener noreferrer" class="blog-social-link blog-social-link--li" title="LinkedIn Profile" aria-label="Author LinkedIn Profile"><i class="fab fa-linkedin" aria-hidden="true"></i></a>
                                    <?php endif; ?>
                                    <?php if (!empty($blog['author_github'])): ?>
                                        <a href="<?= e($blog['author_github']) ?>" target="_blank" rel="noopener noreferrer" class="blog-social-link blog-social-link--gh" title="GitHub Profile" aria-label="Author GitHub Profile"><i class="fab fa-github" aria-hidden="true"></i></a>
                                    <?php endif; ?>
                                    <?php if (!empty($blog['author_website'])): ?>
                                        <a href="<?= e($blog['author_website']) ?>" target="_blank" rel="noopener noreferrer" class="blog-social-link blog-social-link--web" title="Personal Website" aria-label="Author Website"><i class="fas fa-globe" aria-hidden="true"></i></a>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>

                <!-- Separated Comments Card -->
                <section id="comments" class="glass-card blog-comments-section" aria-labelledby="commentsHeading">
                    <div class="blog-comments-header">
                        <h2 id="commentsHeading" class="blog-comments-title">
                            <i class="fas fa-comments nh-c-primary" aria-hidden="true"></i>
                            Discussion &amp; Comments
                        </h2>
                        <span class="blog-comments-count"><?= count($comments ?? []) ?></span>
                    </div>

                    <?php if (!empty($comments)): ?>
                        <div class="blog-comments-list">
                            <?php foreach ($comments as $c): ?>
                                <?php $cAuthor = trim((string)($c['author_name'] ?? 'Reader')) ?: 'Reader'; ?>
                                <div class="blog-comment-card">
                                    <div class="blog-comment-head">
                                        <div class="blog-comment-author-wrap">
                                            <div class="blog-comment-avatar">
                                                <?php if (!empty($c['user_avatar'])): ?>
                                                    <img src="<?= e(webpAsset('uploads/' . $c['user_avatar'])) ?>" alt="<?= e($cAuthor) ?>" width="38" height="38">
                                                <?php else: ?>
                                                    <?= e(getInitials($cAuthor)) ?>
                                                <?php endif; ?>
                                            </div>
                                            <div>
                                                <div class="blog-comment-author"><?= e($cAuthor) ?></div>
                                                <div class="blog-comment-date"><?= e(formatDateTime((string)$c['created_at'])) ?></div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="blog-comment-body">
                                        <?= nl2br(e($c['comment'])) ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="blog-comments-empty">
                            <i class="far fa-comment-dots blog-comments-empty-icon" aria-hidden="true"></i>
                            <p class="nh-m-0">No comments yet. Share your thoughts or questions below to start the conversation.</p>
                        </div>
                    <?php endif; ?>

                    <!-- Leave a Comment Form -->
                    <div id="comment-form" class="blog-comment-form-wrap">
                        <h3 class="blog-comment-form-title">
                            <i class="fas fa-pen nh-c-primary" aria-hidden="true"></i> Leave a Comment
                        </h3>
                        <form method="POST" action="<?= e(url('/blogs/' . $blog['slug'] . '/comment')) ?>">
                            <?= csrf_field() ?>

                            <div class="blog-comment-grid">
                                <div>
                                    <label for="blogCommentAuthorName" class="form-label blog-form-label">Your Name <span class="nh-c-red">*</span></label>
                                    <input type="text" id="blogCommentAuthorName" name="author_name" class="form-control" placeholder="John Doe" required value="<?= e(Session::userName() ?? '') ?>">
                                </div>
                                <div>
                                    <label for="blogCommentAuthorEmail" class="form-label blog-form-label">Email Address <span class="nh-c-red">*</span></label>
                                    <input type="email" id="blogCommentAuthorEmail" name="author_email" class="form-control" placeholder="john@example.com" required value="<?= e(Session::userEmail() ?? '') ?>">
                                </div>
                            </div>

                            <div class="nh-mb-16">
                                <label for="blogCommentText" class="form-label blog-form-label">Your Comment <span class="nh-c-red">*</span></label>
                                <textarea id="blogCommentText" name="comment" rows="4" class="form-control blog-comment-textarea" placeholder="Share your perspective or ask a question about this article..." required></textarea>
                            </div>

                            <?= CaptchaService::renderWidget('blog_comment') ?>

                            <button type="submit" class="btn btn-primary blog-comment-submit">
                                <i class="fas fa-paper-plane" aria-hidden="true"></i> Post Comment
                            </button>
                        </form>
                    </div>
                </section>
            </div>

            <!-- Right Column: Sticky Editorial Sidebar -->
            <aside class="blog-sidebar" aria-label="Article Sidebar">
                <!-- Recent Articles Widget -->
                <div class="sidebar-widget">
                    <div class="widget-head">
                        <h3 class="widget-title">Recent Articles</h3>
                        <a href="<?= url('/blogs') ?>" class="widget-link">View all</a>
                    </div>

                    <?php if (!empty($recent)): ?>
                        <div class="recent-post-list">
                            <?php foreach ($recent as $r): ?>
                                <?php
                                $rWords = str_word_count(trim(strip_tags((string)($r['content'] ?? ($r['excerpt'] ?? '')))));
                                $rMins = max(1, (int)ceil($rWords / 200));
                                ?>
                                <a href="<?= e(url('/blogs/' . $r['slug'])) ?>" class="recent-post-item">
                                    <?php if (!empty($r['image_path'])): ?>
                                        <img loading="lazy" decoding="async" src="<?= e(webpAsset('uploads/' . $r['image_path'])) ?>" width="84" height="64" class="recent-post-thumb" alt="<?= e($r['title']) ?>">
                                    <?php else: ?>
                                        <div class="recent-post-thumb recent-post-thumb--fallback" aria-hidden="true">
                                            <i class="far fa-newspaper"></i>
                                        </div>
                                    <?php endif; ?>

                                    <div class="recent-post-info">
                                        <span class="recent-post-cat"><?= e($r['category_name'] ?: 'Article') ?></span>
                                        <h4 class="recent-post-title"><?= e($r['title']) ?></h4>
                                        <span class="recent-post-date"><?= e(formatDate((string)$r['created_at'])) ?> &bull; <?= $rMins ?> min</span>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="sidebar-empty-note">
                            <p>You are reading our latest featured career guide. Explore all categories or browse open jobs below.</p>
                            <a href="<?= url('/blogs') ?>" class="btn btn-outline btn-sm nh-w-100">Explore Career Blog</a>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Topics / Categories Explorer Widget -->
                <?php if (!empty($categories)): ?>
                <div class="sidebar-widget">
                    <h3 class="widget-title widget-title--standalone">Browse Topics</h3>
                    <div class="sidebar-topics-list">
                        <?php foreach ($categories as $cat): ?>
                            <?php $isCurrentCat = $blogCatId > 0 && (int)$cat['id'] === $blogCatId; ?>
                            <a href="<?= e(url('/blogs?category=' . (int)$cat['id'])) ?>" class="sidebar-topic-pill<?= $isCurrentCat ? ' is-active' : '' ?>">
                                <span><?= e($cat['name']) ?></span>
                                <span class="sidebar-topic-count"><?= (int)($cat['post_count'] ?? 0) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Job Portal Promotion Widget -->
                <div class="sidebar-widget blog-promo-widget">
                    <div class="blog-promo-icon" aria-hidden="true"><i class="fas fa-briefcase"></i></div>
                    <h3 class="blog-promo-heading">Find Your Dream Job</h3>
                    <p class="blog-promo-copy">Explore verified openings, build an ATS-ready resume, and connect directly with hiring teams.</p>
                    <a href="<?= url('/jobs') ?>" class="btn btn-secondary blog-promo-cta">
                        Browse Jobs Now <i class="fas fa-arrow-right" aria-hidden="true"></i>
                    </a>
                </div>
            </aside>
        </div>

        <!-- Full-Width Related Articles Section -->
        <?php if (!empty($related)): ?>
            <section class="blog-related-section" aria-labelledby="relatedArticlesHeading">
                <div class="blog-related-head">
                    <div>
                        <span class="blog-related-eyebrow">Keep Reading</span>
                        <h2 id="relatedArticlesHeading" class="blog-related-title">Related Articles</h2>
                    </div>
                    <a href="<?= e($blogCatId > 0 ? $blogCategoryUrl : url('/blogs')) ?>" class="btn btn-outline btn-sm blog-related-all-btn">
                        More Career Articles <i class="fas fa-arrow-right" aria-hidden="true"></i>
                    </a>
                </div>

                <div class="blog-related-grid">
                    <?php foreach ($related as $rel): ?>
                        <?php
                        $relWords = str_word_count(trim(strip_tags((string)($rel['content'] ?? ($rel['excerpt'] ?? '')))));
                        $relMins = max(1, (int)ceil($relWords / 200));
                        ?>
                        <a href="<?= e(url('/blogs/' . $rel['slug'])) ?>" class="blog-related-card">
                            <div class="blog-related-media">
                                <?php if (!empty($rel['image_path'])): ?>
                                    <img loading="lazy" decoding="async" src="<?= e(webpAsset('uploads/' . $rel['image_path'])) ?>" alt="<?= e($rel['title']) ?>" width="480" height="270">
                                <?php else: ?>
                                    <div class="blog-related-default-banner">
                                        <div class="blog-related-banner-pattern"></div>
                                        <div class="blog-related-banner-inner">
                                            <div class="blog-related-banner-icon"><i class="fas fa-newspaper" aria-hidden="true"></i></div>
                                            <span class="blog-related-banner-brand"><?= e($brandSiteName) ?></span>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                <div class="blog-related-overlay-meta">
                                    <span><i class="fas fa-user-circle" aria-hidden="true"></i> <?= e($rel['author_name'] ?? 'Admin') ?></span>
                                    <span><i class="far fa-calendar-alt" aria-hidden="true"></i> <?= e(formatDate((string)$rel['created_at'])) ?></span>
                                </div>
                            </div>
                            <div class="blog-related-body">
                                <div class="blog-related-card-top">
                                    <span class="blog-related-cat"><?= e($rel['category_name'] ?: 'Article') ?></span>
                                    <span class="blog-related-read"><i class="far fa-clock" aria-hidden="true"></i> <?= $relMins ?> min read</span>
                                </div>
                                <h3 class="blog-related-card-title"><?= e($rel['title']) ?></h3>
                                <p class="blog-related-card-excerpt"><?= e(cleanSnippet($rel['excerpt'] ?: $rel['content'], 135)) ?></p>
                                <span class="blog-related-card-link">Read Article <i class="fas fa-arrow-right" aria-hidden="true"></i></span>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php else: ?>
            <section class="blog-explore-cta-card" aria-label="Explore Career Resources">
                <div class="blog-explore-cta-copy">
                    <span class="blog-related-eyebrow">More from <?= e($brandSiteName) ?></span>
                    <h2 class="blog-explore-cta-title">Ready to take the next step in your career?</h2>
                    <p class="blog-explore-cta-desc">Browse verified job openings, tailor your resume for ATS filters, or explore more career guides.</p>
                </div>
                <div class="blog-explore-cta-actions">
                    <a href="<?= url('/blogs') ?>" class="btn btn-outline">Career Blog</a>
                    <a href="<?= url('/jobs') ?>" class="btn btn-primary">Explore Open Jobs <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
                </div>
            </section>
        <?php endif; ?>

    </div>
</section>
