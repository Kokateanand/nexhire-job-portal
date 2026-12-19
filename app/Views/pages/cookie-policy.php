<section class="hero" style="padding-bottom:40px">
    <div class="container text-center">
        <h1 class="hero-title fade-in-up">Cookie <span class="highlight">Policy</span></h1>
        <p class="hero-subtitle fade-in-up" style="animation-delay:0.1s">
            How we use essential security cookies and optional analytics preferences across <?= e(getSetting('site_name', APP_NAME)) ?>.
        </p>
    </div>
</section>

<section class="section" style="padding-top:0">
    <div class="container">
        <div class="glass-card nh-maxw-800" style="padding:40px; margin:0 auto; line-height:1.7; color:var(--text-secondary)">
            <div class="last-updated-meta">
                <?= lastUpdatedDate('2026-11-29', 'F j, Y') ?>
                <span class="last-updated-version"><i class="fas fa-cookie-bite" aria-hidden="true"></i> Active Policy</span>
            </div>

            <h2 style="color:var(--text-primary); margin-top:30px; margin-bottom:12px; font-family:var(--font-heading)">1. Essential Cookies (Always Active)</h2>
            <p>Essential cookies are required for core security and functionality and cannot be switched off. They are used strictly to:</p>
            <ul style="margin-left:20px; margin-top:8px; margin-bottom:16px; list-style-type:disc">
                <li>Maintain authenticated login sessions via <code>HttpOnly</code> session cookies.</li>
                <li>Protect every form submission against Cross-Site Request Forgery (CSRF).</li>
                <li>Remember your selected UI theme (light/dark) and language locale preference.</li>
            </ul>

            <h2 style="color:var(--text-primary); margin-top:30px; margin-bottom:12px; font-family:var(--font-heading)">2. Optional Analytics Cookies</h2>
            <p>Analytics trackers (such as Google Analytics or Microsoft Clarity, when configured by the site administrator) only load after you explicitly click <strong>Accept All</strong> in our Cookie Consent banner. Choosing <strong>Essential Only</strong> blocks non-essential analytics scripts across all public pages.</p>

            <h2 style="color:var(--text-primary); margin-top:30px; margin-bottom:12px; font-family:var(--font-heading)">3. Managing Cookie Consent</h2>
            <?php $cookieSupportEmail = function_exists('siteSupportEmail') ? siteSupportEmail() : getSetting('support_email', getSetting('contact_email', '')); ?>
            <p>You can update or revoke cookie consent at any time using your browser settings or clearing your site cookies, which re-prompts consent selection on your next public visit. For further privacy inquiries, contact <a href="mailto:<?= e($cookieSupportEmail) ?>" class="nh-c-primary nh-fw-600"><?= e($cookieSupportEmail) ?></a>.</p>
        </div>
    </div>
</section>
