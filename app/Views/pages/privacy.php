<section class="hero" style="padding-bottom:40px">
    <div class="container text-center">
        <h1 class="hero-title fade-in-up">Privacy <span class="highlight">Policy</span></h1>
        <p class="hero-subtitle fade-in-up" style="animation-delay:0.1s">
            Your privacy is crucial to us. Learn how we handle, protect, and process your personal information.
        </p>
    </div>
</section>

<section class="section" style="padding-top:0">
    <div class="container">
        <div class="glass-card nh-maxw-800" style="padding:40px; margin:0 auto; line-height:1.7; color:var(--text-secondary)">
            <div class="last-updated-meta">
                <?= lastUpdatedDate('2026-11-23', 'F j, Y') ?>
                <span class="last-updated-version"><i class="fas fa-shield-alt" aria-hidden="true"></i> Version 2.4 &bull; Active Policy</span>
            </div>
            
            <?php $legalBrand = getSetting('site_name', APP_NAME); ?>
            <h2 style="color:var(--text-primary); margin-top:30px; margin-bottom:12px; font-family:var(--font-heading)">1. Information We Collect</h2>
            <p>At <?= e($legalBrand) ?>, we collect information to provide a next-generation recruitment service. The types of personal information we collect include:</p>
            <ul style="margin-left:20px; margin-top:8px; margin-bottom:16px; list-style-type:disc">
                <li><strong>Account details:</strong> Email address, mobile number, full name, and password hashes created during registration.</li>
                <li><strong>Profile data:</strong> Education details, employment history, portfolio links, and technical/soft skills.</li>
                <li><strong>Files and resumes:</strong> Uploaded resumes (PDF, DOCX, TXT) and profile photos.</li>
                <li><strong>Usage metrics:</strong> IP addresses, browser types, session activity, cookie consents, and page tracking details.</li>
            </ul>

            <h2 style="color:var(--text-primary); margin-top:30px; margin-bottom:12px; font-family:var(--font-heading)">2. How We Use Your Data</h2>
            <p>We process your personal information for several legitimate purposes, including:</p>
            <ul style="margin-left:20px; margin-top:8px; margin-bottom:16px; list-style-type:disc">
                <li>Facilitating job applications and candidate selections for recruiters.</li>
                <li>Powering AI resume tailoring, parser schema verification, and mock interview tools.</li>
                <li>Sending platform updates, OTP codes, job alerts, and email notifications.</li>
                <li>Monitoring security settings, preventing bot attacks, and enforcing rate limiting.</li>
            </ul>

            <h2 style="color:var(--text-primary); margin-top:30px; margin-bottom:12px; font-family:var(--font-heading)">3. Information Sharing and Disclosure</h2>
            <p>We do not sell your personal data. We share your information only under these circumstances:</p>
            <ul style="margin-left:20px; margin-top:8px; margin-bottom:16px; list-style-type:disc">
                <li><strong>With Employers:</strong> When a Job Seeker applies for a job, or makes their profile searchable.</li>
                <li><strong>Service Providers:</strong> Secure third-party payment gateways (Stripe, Razorpay, PhonePe) and AI model endpoints (Gemini/Google Cloud API).</li>
                <li><strong>Legal Requirements:</strong> To comply with legal processes or protect the rights and safety of our platform and users.</li>
            </ul>

            <h2 style="color:var(--text-primary); margin-top:30px; margin-bottom:12px; font-family:var(--font-heading)">4. Data Protection and Security</h2>
            <p><?= e($legalBrand ?? getSetting('site_name', APP_NAME)) ?> implements enterprise-grade physical, technical, and administrative security controls:
                resumes are stored in a non-executable directory outside the public web root, and login credentials use secure BCRYPT encryption. While we strive to use commercially acceptable means to protect your data, no method of transmission over the Internet is 100% secure.
            </p>

            <h2 style="color:var(--text-primary); margin-top:30px; margin-bottom:12px; font-family:var(--font-heading)">5. Cookies Policy</h2>
            <p>We use essential cookies to manage user login states, protect sessions from cross-site request forgery (CSRF), and support theme selections. We also use analytics cookies (such as Google Analytics) to understand usage statistics. You can control cookie settings through your browser or reject non-essential trackers via our Cookie Consent banner.</p>

            <?php
            $legalOrg = getSetting('company_legal_name', getSetting('site_name', APP_NAME));
            $legalEmail = function_exists('siteSupportEmail') ? siteSupportEmail() : getSetting('contact_email', getSetting('site_email', 'support@example.com'));
            $legalAddress = getSetting('contact_address', '');
            $legalCin = getSetting('company_cin', '');
            ?>
            <h2 style="color:var(--text-primary); margin-top:30px; margin-bottom:12px; font-family:var(--font-heading)">6. Your Rights and Deletion Requests</h2>
            <p>You have the right to access, edit, or request the deletion of your personal data at any time. To purge your account records, please contact our privacy compliance officer at <?= e($legalEmail) ?>.</p>
            
            <hr style="margin:40px 0; border:none; border-top:1px dashed var(--border-color)">
            <p style="text-align:center; font-size:0.9rem; color:var(--text-muted)">
                <?= e($legalOrg) ?><br>
                Email: <?= e($legalEmail) ?><?php if ($legalAddress !== ''): ?> | <?= e($legalAddress) ?><?php endif; ?><?php if ($legalCin !== ''): ?> | Registered CIN: <?= e($legalCin) ?><?php endif; ?>
            </p>
        </div>
    </div>
</section>
