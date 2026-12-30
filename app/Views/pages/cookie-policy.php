<link rel="stylesheet" href="<?= asset('css/pages-blog-detail.css') ?>">
<?php
$cookieBrand = getSetting('site_name', APP_NAME);
$cookieSupportEmail = function_exists('siteSupportEmail') ? siteSupportEmail() : getSetting('support_email', getSetting('contact_email', ''));
$legalOrg = getSetting('company_legal_name', $cookieBrand);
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
                    <li aria-current="page" class="blog-breadcrumbs__current">Cookie Policy</li>
                </ol>
            </nav>
            <div class="legal-doc-switcher" role="navigation" aria-label="Legal documents">
                <a href="<?= url('/privacy-policy') ?>" class="legal-doc-tab">Privacy</a>
                <a href="<?= url('/terms') ?>" class="legal-doc-tab">Terms</a>
                <a href="<?= url('/cookie-policy') ?>" class="legal-doc-tab active" aria-current="page">Cookies</a>
            </div>
        </div>

        <article class="glass-card legal-doc-card">
            <div class="blog-eyebrow-row">
                <span class="premium-pill blog-category-pill"><i class="fas fa-cookie-bite" aria-hidden="true"></i> Cookie Policy</span>
                <?= lastUpdatedDate('2026-11-29', 'F j, Y') ?>
                <span class="last-updated-version"><i class="fas fa-check-circle" aria-hidden="true"></i> Active Policy</span>
            </div>

            <h1 class="blog-article-title">Cookie <span class="highlight">Policy</span></h1>
            <p class="blog-article-lead">
                How we use essential security cookies and optional analytics preferences across <?= e($cookieBrand) ?>.
            </p>

            <div class="legal-doc-body">
                <h2>1. Essential Cookies (Always Active)</h2>
                <p>Essential cookies are required for core security and functionality and cannot be switched off. They are used strictly to:</p>
                <ul>
                    <li>Maintain authenticated login sessions via <code>HttpOnly</code> session cookies.</li>
                    <li>Protect every form submission against Cross-Site Request Forgery (CSRF).</li>
                    <li>Remember your selected UI theme (light/dark) and language locale preference.</li>
                </ul>

                <h2>2. Optional Analytics Cookies</h2>
                <p>Analytics trackers (such as Google Analytics or Microsoft Clarity, when configured by the site administrator) only load after you explicitly click <strong>Accept All</strong> in our Cookie Consent banner. Choosing <strong>Essential Only</strong> blocks non-essential analytics scripts across all public pages.</p>

                <h2>3. Managing Cookie Consent</h2>
                <p>You can update or revoke cookie consent at any time using your browser settings or clearing your site cookies, which re-prompts consent selection on your next public visit. For further privacy inquiries, contact <a href="mailto:<?= e($cookieSupportEmail) ?>" class="nh-c-primary nh-fw-600"><?= e($cookieSupportEmail) ?></a>.</p>
            </div>

            <footer class="legal-doc-footer">
                <strong><?= e($legalOrg) ?></strong><br>
                Email: <a href="mailto:<?= e($cookieSupportEmail) ?>" class="nh-c-primary nh-fw-600"><?= e($cookieSupportEmail) ?></a><?php if ($legalAddress !== ''): ?> &bull; <?= e($legalAddress) ?><?php endif; ?><?php if ($legalCin !== ''): ?> &bull; Registered CIN: <?= e($legalCin) ?><?php endif; ?>
            </footer>
        </article>
    </div>
</section>
