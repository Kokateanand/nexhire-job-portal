<?php $rawSiteName = function_exists('siteBrandName') ? siteBrandName() : getSetting('site_name', 'Job Portal'); $curSiteName = ($rawSiteName !== '' && stripos($rawSiteName, 'NexHire') !== false) ? (trim((string)getSetting('header_brand_name', 'NexHire')) ?: 'NexHire') : $rawSiteName; ?>
<section class="hero" style="padding-bottom:60px">
    <div class="container text-center">
        <h1 class="hero-title fade-in-up">About <span class="highlight"><?= e($curSiteName) ?></span></h1>
        <p class="hero-subtitle fade-in-up" style="animation-delay:0.1s">
            <?= e(getSetting('about_subtitle', "Bridging the gap between talented professionals and leading companies. We're on a mission to transform how people find their dream careers.")) ?>
        </p>
    </div>
</section>

<section class="section" style="padding-top:0">
    <div class="container">
        <div class="grid grid-3 gap-3 stagger-children">
            <div class="glass-card text-center fade-in-up">
                <div style="font-size:3rem;margin-bottom:16px">🎯</div>
                <h2 style="margin-bottom:10px; font-size:1.17rem;">Our Mission</h2>
                <p><?= e(getSetting('about_mission_desc', 'To make job searching simple, transparent, and accessible for everyone. We believe the right opportunity can change a life.')) ?></p>
            </div>
            <div class="glass-card text-center fade-in-up">
                <div style="font-size:3rem;margin-bottom:16px">🚀</div>
                <h2 style="margin-bottom:10px; font-size:1.17rem;">Innovation</h2>
                <p><?= e(getSetting('about_innovation_desc', 'We use modern technology to match candidates with the right opportunities, saving time for both job seekers and recruiters.')) ?></p>
            </div>
            <div class="glass-card text-center fade-in-up">
                <div style="font-size:3rem;margin-bottom:16px">🤝</div>
                <h2 style="margin-bottom:10px; font-size:1.17rem;">Trust</h2>
                <p><?= e(getSetting('about_trust_desc', 'Every company on ' . $curSiteName . ' is verified. We ensure a safe and trustworthy platform for all our users.')) ?></p>
            </div>
        </div>
        
        <div class="glass-card mt-4" style="padding:40px;text-align:center">
            <h2 class="nh-mb-16">Why Choose <?= e($curSiteName) ?>?</h2>
            <p class="nh-maxw-600" style="margin:0 auto 30px"><?= e($curSiteName) ?> connects talented professionals with top companies. Whether you're starting your career or looking for your next big opportunity, we've got you covered.</p>
            <div class="grid grid-4 gap-2 nh-maxw-800" style="margin:0 auto">
                <div><div class="nh-fs-2r nh-fw-800 nh-c-primary">100%</div><div class="nh-fs-13 nh-c-muted">Free for Seekers</div></div>
                <div><div class="nh-fs-2r nh-fw-800 nh-c-accent">24/7</div><div class="nh-fs-13 nh-c-muted">Platform Access</div></div>
                <div><div class="nh-fs-2r nh-fw-800 nh-c-warning">Verified</div><div class="nh-fs-13 nh-c-muted">Employers</div></div>
                <div><div style="font-size:2rem;font-weight:800;color:var(--info)">Fast</div><div class="nh-fs-13 nh-c-muted">Easy Apply</div></div>
            </div>
        </div>

        <!-- Corporate Trust & Compliance (E-E-A-T) -->
        <?php $aboutCin = trim((string)getSetting('company_cin', '')); ?>
        <div style="margin-top:40px; padding:30px; border-top:1px dashed var(--border-color); text-align:center; color:var(--text-muted); font-size:13px; line-height:1.6">
            <p><strong class="nh-c-text">Corporate Transparency & Compliance</strong></p>
            <p><?= e($curSiteName) ?> Career Solutions is a registered corporate platform providing verified digital recruitment services, compliant with data privacy frameworks. Our AI matching tools, resume parsers, and mock interview modules undergo regular quality audits by domain experts.</p>
            <p class="nh-mt-10">Registered Office: <?= e(getSetting('contact_address', getSetting('site_address', 'Tech Park, Sector 62, Noida, Uttar Pradesh, India'))) ?><?php if ($aboutCin !== ''): ?> | Corporate Identification Number (CIN): <?= e($aboutCin) ?><?php endif; ?></p>
        </div>
    </div>
</section>

<!-- AboutPage JSON-LD Schema (LLMO) -->
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "AboutPage",
  "mainEntity": {
    "@type": "Organization",
    "name": <?= json_encode($curSiteName) ?>,
    "url": "<?= url('/') ?>",
    "logo": "<?= asset('images/og-share.webp') ?>",
    "description": <?= json_encode(getSetting('seo_meta_description', getSetting('site_description', 'Next-generation automated career portal designed to bridge the gap between talented professionals and leading companies using AI matching.'))) ?>,
    "knowsAbout": ["Career Development", "Hiring Solutions", "ATS Optimization", "Resume Builder", "AI Mock Interviews"]
  }
}
</script>
