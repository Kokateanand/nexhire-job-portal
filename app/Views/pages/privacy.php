<link rel="stylesheet" href="<?= asset('css/pages-blog-detail.css') ?>">
<?php
$legalBrand = getSetting('site_name', APP_NAME);
$legalOrg = getSetting('company_legal_name', $legalBrand);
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
                    <li aria-current="page" class="blog-breadcrumbs__current">Privacy Policy</li>
                </ol>
            </nav>
            <div class="legal-doc-switcher" role="navigation" aria-label="Legal documents">
                <a href="<?= url('/privacy-policy') ?>" class="legal-doc-tab active" aria-current="page">Privacy</a>
                <a href="<?= url('/terms') ?>" class="legal-doc-tab">Terms</a>
                <a href="<?= url('/cookie-policy') ?>" class="legal-doc-tab">Cookies</a>
            </div>
        </div>

        <article class="glass-card legal-doc-card">
            <div class="blog-eyebrow-row">
                <span class="premium-pill blog-category-pill"><i class="fas fa-shield-alt" aria-hidden="true"></i> Privacy Policy</span>
                <?= lastUpdatedDate('2026-11-23', 'F j, Y') ?>
                <span class="last-updated-version"><i class="fas fa-check-circle" aria-hidden="true"></i> Version 2.4 &bull; Active Policy</span>
            </div>

            <h1 class="blog-article-title">Privacy <span class="highlight">Policy</span></h1>
            <p class="blog-article-lead">
                Your privacy is crucial to us. Learn how we handle, protect, and process your personal information.
            </p>

            <div class="legal-doc-body">
                <h2>1. Information We Collect</h2>
                <p>At <?= e($legalBrand) ?>, we collect information to provide a next-generation recruitment service. The types of personal information we collect include:</p>
                <ul>
                    <li><strong>Account details:</strong> Email address, mobile number, full name, and password hashes created during registration.</li>
                    <li><strong>Profile data:</strong> Education details, employment history, portfolio links, and technical/soft skills.</li>
                    <li><strong>Files and resumes:</strong> Uploaded resumes (PDF, DOCX, TXT) and profile photos.</li>
                    <li><strong>Usage metrics:</strong> IP addresses, browser types, session activity, cookie consents, and page tracking details.</li>
                </ul>

                <h2>2. How We Use Your Data</h2>
                <p>We process your personal information for several legitimate purposes, including:</p>
                <ul>
                    <li>Facilitating job applications and candidate selections for recruiters.</li>
                    <li>Powering AI resume tailoring, parser schema verification, and mock interview tools.</li>
                    <li>Sending platform updates, OTP codes, job alerts, and email notifications.</li>
                    <li>Monitoring security settings, preventing bot attacks, and enforcing rate limiting.</li>
                </ul>

                <h2>3. Information Sharing and Disclosure</h2>
                <p>We do not sell your personal data. We share your information only under these circumstances:</p>
                <ul>
                    <li><strong>With Employers:</strong> When a Job Seeker applies for a job, or makes their profile searchable.</li>
                    <li><strong>Service Providers:</strong> Secure third-party payment gateways (Stripe, Razorpay, PhonePe) and AI model endpoints (Gemini/Google Cloud API).</li>
                    <li><strong>Legal Requirements:</strong> To comply with legal processes or protect the rights and safety of our platform and users.</li>
                </ul>

                <h2>4. Data Protection and Security</h2>
                <p><?= e($legalBrand) ?> implements enterprise-grade physical, technical, and administrative security controls: resumes are stored in a non-executable directory outside the public web root, and login credentials use secure BCRYPT encryption. While we strive to use commercially acceptable means to protect your data, no method of transmission over the Internet is 100% secure.</p>

                <h2>5. Cookies Policy</h2>
                <p>We use essential cookies to manage user login states, protect sessions from cross-site request forgery (CSRF), and support theme selections. We also use analytics cookies (such as Google Analytics) to understand usage statistics. You can control cookie settings through your browser or reject non-essential trackers via our Cookie Consent banner. Read our full <a href="<?= url('/cookie-policy') ?>" class="nh-c-primary nh-fw-600">Cookie Policy</a> for details.</p>

                <h2>6. Your Rights and Deletion Requests</h2>
                <p>You have the right to access, edit, or request the deletion of your personal data at any time. To purge your account records, please contact our privacy compliance officer at <a href="mailto:<?= e($legalEmail) ?>" class="nh-c-primary nh-fw-600"><?= e($legalEmail) ?></a>.</p>
            </div>

            <footer class="legal-doc-footer">
                <strong><?= e($legalOrg) ?></strong><br>
                Email: <a href="mailto:<?= e($legalEmail) ?>" class="nh-c-primary nh-fw-600"><?= e($legalEmail) ?></a><?php if ($legalAddress !== ''): ?> &bull; <?= e($legalAddress) ?><?php endif; ?><?php if ($legalCin !== ''): ?> &bull; Registered CIN: <?= e($legalCin) ?><?php endif; ?>
            </footer>
        </article>
    </div>
</section>
