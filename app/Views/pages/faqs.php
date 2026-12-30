<?php
/**
 * NexHire - Frequently Asked Questions (FAQ)
 */
?>
<section class="page-header faqs-page-header">
    <div class="container text-center">
        <h1 class="faqs-page-title">Frequently Asked Questions</h1>
        <p class="nh-maxw-640 faqs-page-sub">
            Find answers to common questions about job searching, recruiter hiring tools, AI resume optimization, and account security.
        </p>
        <div class="nh-mt-16">
            <?= lastUpdatedDate('2026-11-23', 'F Y') ?>
        </div>
    </div>
</section>

<section class="section faqs-section-pad">
    <div class="container container-narrow">
        
        <!-- FAQ Search & Toolbar -->
        <div class="faq-toolbar nh-mb-28">
            <div class="faq-search-wrapper nh-pos-rel nh-mb-20">
                <i class="fas fa-search faq-search-icon" aria-hidden="true"></i>
                <input type="text" 
                       id="faqSearchInput" 
                       class="form-control faq-search-input" 
                       placeholder="Search questions or keywords (e.g. resume, recruiter, pricing)..." 
                       aria-label="Search frequently asked questions" 
                       autocomplete="off">
                <button type="button" 
                        id="faqClearSearchBtn" 
                        class="faq-clear-btn" 
                        aria-label="Clear search query"
                        title="Clear search">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            <!-- Category Filter Tabs -->
            <?php if (!empty($categories)): ?>
                <div class="faq-categories-container">
                    <div class="faq-categories-nav nh-d-flex nh-gap-8 nh-flex-wrap" role="tablist" aria-label="FAQ Categories">
                        <button type="button" 
                                class="faq-category-btn active" 
                                data-category="all" 
                                role="tab" 
                                aria-selected="true">
                            <i class="fas fa-th-large nh-mr-6"></i> All Questions 
                            <span class="category-count">(<?= count($faqs ?? []) ?>)</span>
                        </button>
                        <?php foreach ($categories as $cat): 
                            $catCount = 0;
                            if (!empty($faqs)) {
                                foreach ($faqs as $f) {
                                    if ((int)($f['category_id'] ?? 0) === (int)$cat['id']) $catCount++;
                                }
                            }
                        ?>
                            <button type="button" 
                                    class="faq-category-btn" 
                                    data-category="<?= e($cat['slug']) ?>" 
                                    role="tab" 
                                    aria-selected="false">
                                <?= e($cat['name']) ?>
                                <span class="category-count">(<?= (int)$catCount ?>)</span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Action Bar (Count + Expand/Collapse All) -->
            <div class="faq-action-bar nh-d-flex nh-jc-between nh-ai-center nh-mb-18 nh-fs-14">
                <span id="faqCountBadge" class="faq-count-badge nh-c-sec nh-fw-500">
                    Showing <strong id="faqVisibleCount" class="nh-c-text"><?= count($faqs ?? []) ?></strong> of <?= count($faqs ?? []) ?> questions
                </span>
                <button type="button" 
                        id="faqToggleAllBtn" 
                        class="btn-faq-action" 
                        data-state="collapsed"
                        aria-label="Expand all FAQ questions">
                    <i class="fas fa-layer-group"></i>
                    <span id="faqToggleAllText">Expand All</span>
                </button>
            </div>
            
            <!-- Accessibility Screen Reader Announcer -->
            <div id="faqLiveAnnouncer" class="sr-only" aria-live="polite" aria-atomic="true"></div>
        </div>

        <!-- FAQ Items List -->
        <div class="faq-list nh-d-flex nh-flex-col nh-gap-14" id="faqAccordionList" role="region" aria-label="Frequently Asked Questions List">
        <?php if (!empty($faqs)): ?>
                <?php foreach ($faqs as $i => $faq): 
                    $faqId = $faq['id'];
                    $catSlug = $faq['category_slug'] ?? 'general-help';
                    $catName = $faq['category_name'] ?? 'General';
                ?>
                    <div class="faq-accordion-item <?= $i === 0 ? 'active' : '' ?>" 
                         id="faq-item-<?= (int)$faqId ?>" 
                         data-faq-id="<?= (int)$faqId ?>" 
                         data-category="<?= e($catSlug) ?>">
                        <button type="button" 
                                class="faq-accordion-toggle" 
                                id="faq-toggle-<?= (int)$faqId ?>" 
                                aria-expanded="<?= $i === 0 ? 'true' : 'false' ?>"
                                aria-controls="faq-content-<?= (int)$faqId ?>">
                            <div class="faq-toggle-left nh-d-flex nh-ai-center nh-gap-12 nh-flex-1 nh-ta-left">
                                <span class="faq-question-text"><?= e($faq['question']) ?></span>
                                <span class="badge badge-subtle faq-category-badge">
                                    <?= e($catName) ?>
                                </span>
                            </div>
                            <div class="faq-icon-wrapper" aria-hidden="true">
                                <i class="fas fa-chevron-down faq-accordion-icon"></i>
                            </div>
                        </button>
                        <div class="faq-accordion-content" 
                             id="faq-content-<?= (int)$faqId ?>" 
                             role="region" 
                             aria-labelledby="faq-toggle-<?= (int)$faqId ?>">
                            <div class="faq-answer-inner">
                                <?php
                                $faqAns = (string)($faq['answer'] ?? '');
                                echo preg_match('/<(p|br|ul|ol|li|strong|em|b|i|a|h[1-6]|div|blockquote)\b/i', $faqAns)
                                    ? (function_exists('sanitizeHtml') ? sanitizeHtml($faqAns) : strip_tags($faqAns, '<p><br><ul><ol><li><strong><em><b><i><a>'))
                                    : nl2br(e($faqAns));
                                ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
        <?php else: ?>
            <!-- Fallback standard FAQs -->
                <div class="faq-accordion-item active" id="faq-item-fallback-1" data-faq-id="fallback-1" data-category="for-job-seekers">
                    <button type="button" class="faq-accordion-toggle" id="faq-toggle-fallback-1" aria-expanded="true" aria-controls="faq-content-fallback-1">
                        <div class="faq-toggle-left nh-d-flex nh-ai-center nh-gap-12 nh-flex-1 nh-ta-left">
                            <span class="faq-question-text">How do I apply for jobs on <?= e(function_exists('siteBrandName') ? siteBrandName() : 'the portal') ?>?</span>
                            <span class="badge badge-subtle faq-category-badge">For Job Seekers</span>
                        </div>
                        <div class="faq-icon-wrapper" aria-hidden="true">
                            <i class="fas fa-chevron-down faq-accordion-icon"></i>
                        </div>
                    </button>
                    <div class="faq-accordion-content" id="faq-content-fallback-1" role="region" aria-labelledby="faq-toggle-fallback-1">
                        <div class="faq-answer-inner">
                            Simply create a free job seeker profile, upload your resume, browse available vacancies in the Jobs section, and click "Apply Now".
                        </div>
                    </div>
                </div>
        <?php endif; ?>
        </div>

        <!-- Empty Search State -->
        <div id="faqEmptyState" class="faq-empty-search text-center">
            <div class="faq-empty-icon">
                <i class="fas fa-search"></i>
            </div>
            <h2 class="faq-empty-title">No matching questions found</h2>
            <p class="nh-maxw-440 faq-empty-sub">
                We couldn't find any FAQs matching your query "<strong id="faqEmptySearchTerm" class="nh-c-primary"></strong>". Try refining your search or explore other categories.
            </p>
            <button type="button" id="faqResetSearchBtn" class="btn btn-outline-primary faq-reset-btn">
                <i class="fas fa-undo nh-mr-6"></i> Reset Search & Filters
            </button>
        </div>

        <!-- Help / Support Card -->
        <?php
        $faqWorkingHours = trim((string) getSetting('contact_working_hours', 'Mon - Fri: 9:00 AM - 6:00 PM (IST)'));
        if ($faqWorkingHours === '') {
            $faqWorkingHours = 'Mon - Fri: 9:00 AM - 6:00 PM (IST)';
        }
        ?>
        <div class="glass-card text-center faq-support-card">
            <div class="faq-support-icon">
                <i class="fas fa-comments"></i>
            </div>
            <h2 class="faq-support-title">Still have questions?</h2>
            <p class="nh-maxw-520 faq-support-sub">
                Can't find the answer you're looking for? Our recruitment support team is available during <?= e($faqWorkingHours) ?> to assist job seekers and hiring teams.
            </p>
            <a href="<?= url('/contact') ?>" class="btn btn-primary faq-support-cta">
                <i class="fas fa-envelope nh-mr-6"></i> Contact Support
            </a>
        </div>
    </div>
</section>
