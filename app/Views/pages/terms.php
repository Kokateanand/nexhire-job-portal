<link rel="stylesheet" href="<?= asset('css/pages-blog-detail.css') ?>">
<?php
$termsSite = getSetting('site_name', APP_NAME);
$legalOrg = getSetting('company_legal_name', $termsSite);
$legalEmail = function_exists('siteSupportEmail') ? siteSupportEmail() : getSetting('contact_email', getSetting('site_email', 'support@example.com'));
$legalAddress = getSetting('contact_address', '');
$legalCin = getSetting('company_cin', '');
?>
<section class="legal-doc-section">
    <div class="nh-ambient-600 nh-pe-none legal-doc-ambient"></div>
    <div class="container legal-doc-container">
        <div class="blog-top-bar">
            <nav aria-label="Breadcrumb" class="site-breadcrumbs blog-breadcrumbs">
                <ol class="blog-breadcrumbs__list">
                    <li><a href="<?= url('/') ?>" class="blog-breadcrumbs__link"><i class="fas fa-home" aria-hidden="true"></i> Home</a></li>
                    <li aria-hidden="true" class="blog-breadcrumbs__sep">/</li>
                    <li aria-current="page" class="blog-breadcrumbs__current">Terms of Service</li>
                </ol>
            </nav>
            <div class="legal-doc-switcher" role="navigation" aria-label="Legal documents">
                <a href="<?= url('/privacy-policy') ?>" class="legal-doc-tab">Privacy</a>
                <a href="<?= url('/terms') ?>" class="legal-doc-tab active" aria-current="page">Terms</a>
                <a href="<?= url('/cookie-policy') ?>" class="legal-doc-tab">Cookies</a>
            </div>
        </div>

        <article class="glass-card legal-doc-card">
            <div class="blog-eyebrow-row">
                <span class="premium-pill blog-category-pill"><i class="fas fa-file-contract" aria-hidden="true"></i> Terms of Service</span>
                <?= lastUpdatedDate('2026-11-23', 'F j, Y') ?>
                <span class="last-updated-version"><i class="fas fa-check-circle" aria-hidden="true"></i> Version 3.1 &bull; Active Terms</span>
            </div>

            <h1 class="blog-article-title">Terms of <span class="highlight">Service</span></h1>
            <p class="blog-article-lead">
                Please read these terms carefully before using the <?= e($termsSite) ?> automated career portal.
            </p>

            <div class="legal-doc-body">
                <h2>1. Acceptance of Terms</h2>
                <p>By accessing or using the <?= e($termsSite) ?> platform (including our AI resume tailoring, parsing, communities, and mock interview tools), you agree to be bound by these Terms of Service. If you do not agree, please do not access or use the platform.</p>

                <h2>2. Eligibility and Account Security</h2>
                <p>You must be at least 18 years of age (or the legal age of majority in your jurisdiction) to register an account. You represent that all details uploaded (including names, contact numbers, and employment history) are complete and accurate. You are solely responsible for maintaining the confidentiality of your credentials.</p>

                <h2>3. User Obligations and Rules</h2>
                <p>You agree to use <?= e($termsSite) ?> responsibly and legally. You strictly agree NOT to:</p>
                <ul>
                    <li>Submit misleading, false, or stolen resume data or profile documents.</li>
                    <li>Attempt to bypass API protections, scrape job postings or user profiles, or trigger denial-of-service queries.</li>
                    <li>Interfere with security configurations, rate limit boundaries, or transaction processing gateways.</li>
                    <li>Use the chatbot, community boards, or screening questions to spread abusive, harassing, or malicious text.</li>
                </ul>

                <h2>4. Subscriptions, Payments &amp; Billing</h2>
                <p>Recruiter access requires subscription packages:</p>
                <ul>
                    <li>Payments are processed through secure gateways.</li>
                    <li>Subscriptions auto-renew unless paused or canceled prior to the billing cycle.</li>
                    <li>Custom refunds are subject to evaluation under our billing policies. Simulated payment parameters are prohibited when active credit card gateways are configured.</li>
                </ul>

                <h2>5. AI Limitations and Outputs</h2>
                <p><?= e($termsSite) ?> provides AI-generated content (ATS tailoring suggestions, cover letters, mock interview hints) using generative AI. While we optimize prompts for precision, we do not warrant the accuracy, suitability, or completeness of AI suggestions. Candidates are encouraged to audit all files prior to submitting them to hiring teams.</p>

                <h2>6. Limitation of Liability</h2>
                <p>To the maximum extent permitted by law, <?= e($termsSite) ?> shall not be liable for any indirect, incidental, special, exemplary, or consequential damages resulting from your use of, or inability to use, our recruitment platform.</p>

                <h2>7. Changes to Terms</h2>
                <p>We reserve the right to modify these Terms at any time. Significant changes will be broadcast on the platform, and continued use of <?= e($termsSite) ?> constitutes acceptance of revised terms.</p>
            </div>

            <footer class="legal-doc-footer">
                <strong><?= e($legalOrg) ?></strong><br>
                Contact: <a href="mailto:<?= e($legalEmail) ?>" class="nh-c-primary nh-fw-600"><?= e($legalEmail) ?></a><?php if ($legalAddress !== ''): ?> &bull; <?= e($legalAddress) ?><?php endif; ?><?php if ($legalCin !== ''): ?> &bull; CIN: <?= e($legalCin) ?><?php endif; ?>
            </footer>
        </article>
    </div>
</section>
