<?php $termsSite = getSetting('site_name', APP_NAME); ?>
<section class="hero" style="padding-bottom:40px">
    <div class="container text-center">
        <h1 class="hero-title fade-in-up">Terms of <span class="highlight">Service</span></h1>
        <p class="hero-subtitle fade-in-up" style="animation-delay:0.1s">
            Please read these terms carefully before using the <?= e($termsSite) ?> automated career portal.
        </p>
    </div>
</section>

<section class="section" style="padding-top:0">
    <div class="container">
        <div class="glass-card nh-maxw-800" style="padding:40px; margin:0 auto; line-height:1.7; color:var(--text-secondary)">
            <div class="last-updated-meta">
                <?= lastUpdatedDate('2026-11-23', 'F j, Y') ?>
                <span class="last-updated-version"><i class="fas fa-file-contract" aria-hidden="true"></i> Version 3.1 &bull; Active Terms</span>
            </div>
            
            <h2 style="color:var(--text-primary); margin-top:30px; margin-bottom:12px; font-family:var(--font-heading)">1. Acceptance of Terms</h2>
            <p>By accessing or using the <?= e($termsSite) ?> platform (including our AI resume tailoring, parsing, communities, and mock interview tools), you agree to be bound by these Terms of Service. If you do not agree, please do not access or use the platform.</p>

            <h2 style="color:var(--text-primary); margin-top:30px; margin-bottom:12px; font-family:var(--font-heading)">2. Eligibility and Account Security</h2>
            <p>You must be at least 18 years of age (or the legal age of majority in your jurisdiction) to register an account. You represent that all details uploaded (including names, contact numbers, and employment history) are complete and accurate. You are solely responsible for maintaining the confidentiality of your credentials.</p>

            <h2 style="color:var(--text-primary); margin-top:30px; margin-bottom:12px; font-family:var(--font-heading)">3. User Obligations and Rules</h2>
            <p>You agree to use <?= e($termsSite) ?> responsibly and legally. You strictly agree NOT to:</p>
            <ul style="margin-left:20px; margin-top:8px; margin-bottom:16px; list-style-type:disc">
                <li>Submit misleading, false, or stolen resume data or profile documents.</li>
                <li>Attempt to bypass API protections, scrape job postings or user profiles, or trigger denial-of-service queries.</li>
                <li>Interfere with security configurations, rate limit boundaries, or transaction processing gateways.</li>
                <li>Use the chatbot, community boards, or screening questions to spread abusive, harassing, or malicious text.</li>
            </ul>

            <h2 style="color:var(--text-primary); margin-top:30px; margin-bottom:12px; font-family:var(--font-heading)">4. Subscriptions, Payments & Billing</h2>
            <p>Recruiter access requires subscription packages:
                - Payments are processed through secure gateways.
                - Subscriptions auto-renew unless paused or canceled prior to the billing cycle.
                - Custom refunds are subject to evaluation under our billing policies. Simulated payment parameters are prohibited when active credit card gateways are configured.
            </p>

            <h2 style="color:var(--text-primary); margin-top:30px; margin-bottom:12px; font-family:var(--font-heading)">5. AI Limitations and Outputs</h2>
            <p><?= e($termsSite ?? getSetting('site_name', APP_NAME)) ?> provides AI-generated content (ATS tailoring suggestions, cover letters, mock interview hints) using generative AI. While we optimize prompts for precision, we do not warrant the accuracy, suitability, or completeness of AI suggestions. Candidates are encouraged to audit all files prior to submitting them to hiring teams.</p>

            <h2 style="color:var(--text-primary); margin-top:30px; margin-bottom:12px; font-family:var(--font-heading)">6. Limitation of Liability</h2>
            <p>To the maximum extent permitted by law, <?= e($termsSite ?? getSetting('site_name', APP_NAME)) ?> shall not be liable for any indirect, incidental, special, exemplary, or consequential damages resulting from your use of, or inability to use, our recruitment platform.</p>

            <h2 style="color:var(--text-primary); margin-top:30px; margin-bottom:12px; font-family:var(--font-heading)">7. Changes to Terms</h2>
            <p>We reserve the right to modify these Terms at any time. Significant changes will be broadcast on the platform, and continued use of <?= e($termsSite ?? getSetting('site_name', APP_NAME)) ?> constitutes acceptance of revised terms.</p>

            <?php
            $legalOrg = getSetting('company_legal_name', getSetting('site_name', APP_NAME));
            $legalEmail = function_exists('siteSupportEmail') ? siteSupportEmail() : getSetting('contact_email', getSetting('site_email', 'support@example.com'));
            $legalAddress = getSetting('contact_address', '');
            $legalCin = getSetting('company_cin', '');
            ?>
            <hr style="margin:40px 0; border:none; border-top:1px dashed var(--border-color)">
            <p style="text-align:center; font-size:0.9rem; color:var(--text-muted)">
                <?= e($legalOrg) ?><br>
                Contact: <?= e($legalEmail) ?><?php if ($legalAddress !== ''): ?> | <?= e($legalAddress) ?><?php endif; ?><?php if ($legalCin !== ''): ?> | CIN: <?= e($legalCin) ?><?php endif; ?>
            </p>
        </div>
    </div>
</section>
