<section class="hero pricing-hero">
    <div class="container container-narrow">
        <span class="badge badge-accent nh-mb-12 nh-fw-700 nh-p-6-14">
            <i class="fas fa-gem"></i> FLEXIBLE RECRUITER TIERS
        </span>
        <h1 class="pricing-hero-title">
            Transparent Pricing for <span class="pricing-hero-highlight">High-Growth Teams</span>
        </h1>
        <p class="nh-maxw-640 pricing-hero-subtitle">
            Scale your recruitment with automated candidate screening, instant resume access, and AI-powered hiring tools. No hidden fees.
        </p>
    </div>
</section>

<section class="section">
    <div class="container">
        <?php if (empty($plans)): ?>
            <div class="dashboard-card pricing-empty-card">
                <i class="fas fa-tags pricing-empty-icon"></i>
                <h3 class="nh-fs-20 nh-fw-700">Custom Enterprise Packages</h3>
                <p class="nh-c-muted nh-mb-20">Contact our sales team for bespoke high-volume enterprise hiring solutions.</p>
                <a href="<?= url('/contact') ?>" class="btn btn-primary"><i class="fas fa-envelope"></i> Contact Sales</a>
            </div>
        <?php else: ?>
            <div class="pricing-grid">
                <?php foreach ($plans as $plan): 
                    $popular = !empty($plan['is_popular']);
                ?>
                    <div class="dashboard-card pricing-plan-card <?= $popular ? 'is-popular' : '' ?>">
                        
                        <?php if ($popular): ?>
                            <div class="pricing-popular-pill">
                                <i class="fas fa-crown nh-mr-4"></i> Most Popular
                            </div>
                        <?php endif; ?>

                        <div>
                            <h2 class="pricing-plan-name">
                                <?= e($plan['name']) ?>
                            </h2>
                            <p class="pricing-plan-desc">
                                <?= e($plan['description']) ?>
                            </p>

                            <div class="pricing-price-box">
                                <span class="pricing-price-val">
                                    <?= e(formatCurrency((float) ($plan['price'] ?? 0), 0)) ?>
                                </span>
                                <span class="nh-c-muted nh-fs-135 nh-fw-500">
                                    / <?= (int)$plan['duration_days'] ?> days
                                </span>
                            </div>

                            <hr class="pricing-divider">

                            <ul class="pricing-feature-list">
                                <li class="nh-d-flex nh-ai-center nh-gap-10">
                                    <div class="pricing-feature-check">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <span><strong><?= $plan['job_post_limit'] === null ? 'Unlimited' : (int)$plan['job_post_limit'] ?></strong> Active Job Postings</span>
                                </li>
                                <li class="nh-d-flex nh-ai-center nh-gap-10">
                                    <div class="pricing-feature-check">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <span><strong><?= $plan['resume_view_limit'] === null ? 'Unlimited' : (int)$plan['resume_view_limit'] ?></strong> Verified Resume Views</span>
                                </li>
                                <?php if (!empty($plan['featured_jobs'])): ?>
                                <li class="nh-d-flex nh-ai-center nh-gap-10">
                                    <div class="pricing-feature-check">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <span><strong><?= (int)$plan['featured_jobs'] ?></strong> Featured Job Boosts</span>
                                </li>
                                <?php endif; ?>
                                <li class="nh-d-flex nh-ai-center nh-gap-10">
                                    <div class="pricing-feature-check">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <span>ATS Applicant Pipeline &amp; Kanban</span>
                                </li>
                                <li class="nh-d-flex nh-ai-center nh-gap-10">
                                    <div class="pricing-feature-check">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <span>Direct Candidate Messaging Hub</span>
                                </li>
                            </ul>
                        </div>

                        <div>
                            <?php if (Session::isLoggedIn() && Session::isRole(ROLE_RECRUITER)): ?>
                                <a href="<?= url('/recruiter/plans') ?>" class="btn <?= $popular ? 'btn-primary' : 'btn-outline' ?> nh-w-100 nh-ta-center nh-jc-center">
                                    <i class="fas fa-arrow-right"></i> Choose Plan
                                </a>
                            <?php else: ?>
                                <a href="<?= url('/register/recruiter') ?>" class="btn <?= $popular ? 'btn-primary' : 'btn-outline' ?> nh-w-100 nh-ta-center nh-jc-center">
                                    <i class="fas fa-rocket"></i> Get Started
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Pricing FAQ section -->
        <div class="nh-maxw-800 pricing-faq-wrap">
            <div class="nh-ta-center nh-mb-28">
                <h2 class="pricing-faq-heading">
                    Frequently Asked Questions
                </h2>
                <p class="nh-c-muted nh-fs-14">Everything you need to know about billing and employer subscriptions.</p>
            </div>

            <div class="faq-list nh-d-flex nh-flex-col nh-gap-14">
                <div class="faq-accordion-item active" id="pricing-faq-item-1">
                    <button type="button" class="faq-accordion-toggle" id="pricing-faq-toggle-1" aria-expanded="true" aria-controls="pricing-faq-content-1">
                        <span class="faq-question-text">Can I upgrade or cancel my plan at any time?</span>
                        <div class="faq-icon-wrapper" aria-hidden="true">
                            <i class="fas fa-plus faq-accordion-icon"></i>
                        </div>
                    </button>
                    <div class="faq-accordion-content" id="pricing-faq-content-1" role="region" aria-labelledby="pricing-faq-toggle-1">
                        <div class="faq-answer-inner">
                            Yes, you can upgrade your plan or toggle auto-renewal on/off at any time from your Recruiter Billing dashboard. Upgrades take effect immediately.
                        </div>
                    </div>
                </div>

                <div class="faq-accordion-item" id="pricing-faq-item-2">
                    <button type="button" class="faq-accordion-toggle" id="pricing-faq-toggle-2" aria-expanded="false" aria-controls="pricing-faq-content-2">
                        <span class="faq-question-text">What payment methods are supported?</span>
                        <div class="faq-icon-wrapper" aria-hidden="true">
                            <i class="fas fa-plus faq-accordion-icon"></i>
                        </div>
                    </button>
                    <div class="faq-accordion-content" id="pricing-faq-content-2" role="region" aria-labelledby="pricing-faq-toggle-2">
                        <div class="faq-answer-inner">
                            We support UPI, Net Banking, Credit/Debit cards (Visa, MasterCard, RuPay), and corporate wallets via our secure Razorpay gateway with instant GST invoice generation.
                        </div>
                    </div>
                </div>

                <div class="faq-accordion-item" id="pricing-faq-item-3">
                    <button type="button" class="faq-accordion-toggle" id="pricing-faq-toggle-3" aria-expanded="false" aria-controls="pricing-faq-content-3">
                        <span class="faq-question-text">Do unused resume view credits expire?</span>
                        <div class="faq-icon-wrapper" aria-hidden="true">
                            <i class="fas fa-plus faq-accordion-icon"></i>
                        </div>
                    </button>
                    <div class="faq-accordion-content" id="pricing-faq-content-3" role="region" aria-labelledby="pricing-faq-toggle-3">
                        <div class="faq-answer-inner">
                            Resume view credits remain valid for the entire active duration of your subscription plan. When renewed, active quotas rollover seamlessly.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
