<link rel="stylesheet" href="<?= asset('css/pages-contact.css') ?>">

<?php
$hasContactCms = !empty($cmsPage) && is_array($cmsPage);
$contactCmsTitle = ($hasContactCms && trim((string)($cmsPage['title'] ?? '')) !== '')
    ? (function_exists('renderCmsTokens') ? renderCmsTokens((string)$cmsPage['title']) : (string)$cmsPage['title'])
    : '';
$contactCmsSubtitle = ($hasContactCms && trim((string)($cmsPage['subtitle'] ?? '')) !== '')
    ? (function_exists('renderCmsTokens') ? renderCmsTokens((string)$cmsPage['subtitle']) : (string)$cmsPage['subtitle'])
    : '';
$contactCmsBody = '';
if ($hasContactCms && trim((string)($cmsPage['content'] ?? '')) !== '') {
    $rawContactBody = function_exists('sanitizeHtml')
        ? sanitizeHtml((string)$cmsPage['content'])
        : strip_tags((string)$cmsPage['content'], '<h1><h2><h3><h4><p><ul><ol><li><strong><em><a><blockquote><br><hr>');
    $contactCmsBody = function_exists('renderCmsTokens') ? renderCmsTokens($rawContactBody, true) : $rawContactBody;
}
?>
<section class="contact-hero">
    <div class="container text-center">
        <?php if ($contactCmsTitle !== ''): ?>
            <h1 class="hero-title fade-in-up nh-mb-12"><?= e($contactCmsTitle) ?></h1>
        <?php else: ?>
            <h1 class="hero-title fade-in-up nh-mb-12">Get in <span class="highlight" style="background: linear-gradient(135deg, var(--primary-light), var(--accent)); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">Touch</span></h1>
        <?php endif; ?>
        <p class="hero-subtitle fade-in-up nh-maxw-600" style="color: var(--text-secondary); margin: 0 auto; line-height: 1.6">
            <?= e($contactCmsSubtitle !== '' ? $contactCmsSubtitle : "Have a question, feedback, or business proposal? We'd love to hear from you. Our support team is here to assist.") ?>
        </p>
    </div>
</section>

<section style="padding-bottom: 80px; position: relative; z-index: 2;">
    <div class="container">
        <?php if (trim(strip_tags($contactCmsBody)) !== ''): ?>
            <div class="contact-glass-card nh-mb-28 nh-lh-17 nh-c-sec">
                <?= $contactCmsBody ?>
            </div>
        <?php endif; ?>
        <div class="contact-grid">
            <!-- Left Side: Interactive Contact Form -->
            <div class="contact-glass-card">
                <?php
                $contactSuccessMsg = Session::hasFlash('success') ? (Session::getFlash('success')[0] ?? 'Thank you! Your message has been sent successfully.') : null;
                ?>
                <?php if ($contactSuccessMsg): ?>
                    <div class="form-success-state" id="contactSuccessState" role="status" aria-live="polite" tabindex="-1">
                        <div class="form-success-icon-wrap">
                            <div class="form-success-icon-ring"></div>
                            <div class="form-success-icon"><i class="fas fa-check" aria-hidden="true"></i></div>
                        </div>
                        <h3 class="form-success-title">Message Sent Successfully!</h3>
                        <p class="form-success-desc">
                            <?= e($contactSuccessMsg) ?>
                            Our support team will review your inquiry and get back to you within 24 hours.
                        </p>
                        <div class="form-success-details">
                            <div class="form-success-detail-item">
                                <i class="fas fa-clock" aria-hidden="true"></i> <span>Received: Just now</span>
                            </div>
                            <div class="form-success-detail-item">
                                <i class="fas fa-shield-alt" aria-hidden="true"></i> <span>Inquiry Status: Queued</span>
                            </div>
                        </div>
                        <div class="form-success-actions">
                            <button type="button" class="btn btn-primary form-success-reset-btn" id="contactSuccessResetBtn">
                                <i class="fas fa-redo" aria-hidden="true"></i> Send Another Message
                            </button>
                            <a href="<?= url('/jobs') ?>" class="btn btn-outline">
                                <i class="fas fa-search" aria-hidden="true"></i> Browse Jobs
                            </a>
                        </div>
                    </div>
                <?php endif; ?>

                <div id="contactFormWrapper" style="<?= $contactSuccessMsg ? 'display:none;' : '' ?>">
                    <h2 class="nh-mb-28 nh-ff-heading nh-d-flex nh-ai-center nh-gap-12 nh-fs-20 nh-fw-700 nh-c-text">
                        <i class="fas fa-paper-plane nh-c-primary"></i> Send us a Message
                    </h2>
                    <form method="POST" action="<?= url('/contact') ?>" id="contactForm" data-ajax-form="true" data-autosave="public_contact_form" data-success-title="Message Sent Successfully!" data-success-message="Thank you! Your message has been sent successfully. Our support team will review your inquiry shortly." data-action-text="Browse Jobs" data-action-url="<?= url('/jobs') ?>">
                        <?= csrf_field() ?>
                        
                        <div class="contact-form-group">
                            <label for="contact_name" class="form-label">Full Name *</label>
                            <div class="contact-input-wrapper">
                                <input type="text" id="contact_name" name="name" class="form-control <?= Validator::hasError('name') ? 'is-invalid' : '' ?>" required value="<?= Validator::old('name', $authUser['full_name'] ?? '') ?>">
                                <i class="fas fa-user" aria-hidden="true"></i>
                            </div>
                            <?php if (Validator::hasError('name')): ?>
                            <div class="form-error" style="color:#e74c3c; font-size:0.8rem; margin-top:4px; font-weight:500;"><i class="fas fa-exclamation-circle"></i> <?= e(Validator::getError('name')) ?></div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="contact-form-group">
                            <label for="contact_email" class="form-label">Email Address *</label>
                            <div class="contact-input-wrapper">
                                <input type="email" id="contact_email" name="email" class="form-control <?= Validator::hasError('email') ? 'is-invalid' : '' ?>" required value="<?= Validator::old('email', $authUser['email'] ?? '') ?>">
                                <i class="fas fa-envelope" aria-hidden="true"></i>
                            </div>
                            <?php if (Validator::hasError('email')): ?>
                            <div class="form-error" style="color:#e74c3c; font-size:0.8rem; margin-top:4px; font-weight:500;"><i class="fas fa-exclamation-circle"></i> <?= e(Validator::getError('email')) ?></div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="contact-form-group">
                            <label for="contact_phone" class="form-label">Phone Number (Optional)</label>
                            <div class="contact-input-wrapper">
                                <input type="tel" id="contact_phone" name="phone" class="form-control <?= Validator::hasError('phone') ? 'is-invalid' : '' ?>" value="<?= Validator::old('phone', $authUser['mobile'] ?? '') ?>">
                                <i class="fas fa-phone" aria-hidden="true"></i>
                            </div>
                            <?php if (Validator::hasError('phone')): ?>
                            <div class="form-error" style="color:#e74c3c; font-size:0.8rem; margin-top:4px; font-weight:500;"><i class="fas fa-exclamation-circle"></i> <?= e(Validator::getError('phone')) ?></div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="contact-form-group">
                            <label for="contact_subject" class="form-label">Subject *</label>
                            <div class="contact-input-wrapper">
                                <input type="text" id="contact_subject" name="subject" class="form-control <?= Validator::hasError('subject') ? 'is-invalid' : '' ?>" required value="<?= Validator::old('subject') ?>">
                                <i class="fas fa-tag" aria-hidden="true"></i>
                            </div>
                            <?php if (Validator::hasError('subject')): ?>
                            <div class="form-error" style="color:#e74c3c; font-size:0.8rem; margin-top:4px; font-weight:500;"><i class="fas fa-exclamation-circle"></i> <?= e(Validator::getError('subject')) ?></div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="contact-form-group">
                            <label for="contact_message" class="form-label">Message *</label>
                            <div class="contact-input-wrapper">
                                <textarea id="contact_message" name="message" class="form-control <?= Validator::hasError('message') ? 'is-invalid' : '' ?>" placeholder="Tell us more about how we can help..." required><?= Validator::old('message') ?></textarea>
                                <i class="fas fa-comment-alt" aria-hidden="true"></i>
                            </div>
                            <?php if (Validator::hasError('message')): ?>
                            <div class="form-error" style="color:#e74c3c; font-size:0.8rem; margin-top:4px; font-weight:500;"><i class="fas fa-exclamation-circle"></i> <?= e(Validator::getError('message')) ?></div>
                            <?php endif; ?>
                        </div>
                        
                        <?= CaptchaService::renderWidget('contact') ?>

                        <button type="submit" class="btn-contact-submit">
                            <i class="fas fa-paper-plane" aria-hidden="true"></i> Send Message
                        </button>
                    </form>
                </div>
            </div>
            
            <!-- Right Side: Contact Specs & Location Map -->
            <?php
            $contactEmail = function_exists('siteSupportEmail') ? siteSupportEmail() : getSetting('contact_email', getSetting('site_email', 'support@example.com'));
            $contactPhone = trim((string) getSetting('contact_phone', getSetting('site_phone', '')));
            $contactAddress = getSetting('contact_address', getSetting('site_address', (function_exists('siteBrandName') ? siteBrandName() : 'Portal') . ' Headquarters, Business District'));
            $contactWorkingHours = getSetting('contact_working_hours', 'Mon - Fri: 9:00 AM - 6:00 PM (IST)');
            $contactMapCoords = getSetting('contact_map_coords', '28.6273° N, 77.3725° E');
            $contactMapEmbed = getSetting('contact_map_embed', '');

            $cleanSocial = static fn(string $key): string => function_exists('cleanSocialProfileUrl')
                ? cleanSocialProfileUrl(getSetting($key, ''))
                : trim((string) getSetting($key, ''));
            $socialLinks = [
                'facebook' => ['url' => $cleanSocial('social_facebook'), 'icon' => 'fab fa-facebook-f', 'label' => 'Facebook', 'class' => 'facebook'],
                'twitter' => ['url' => $cleanSocial('social_twitter'), 'icon' => 'fab fa-twitter', 'label' => 'Twitter', 'class' => 'twitter'],
                'linkedin' => ['url' => $cleanSocial('social_linkedin'), 'icon' => 'fab fa-linkedin-in', 'label' => 'LinkedIn', 'class' => 'linkedin'],
                'instagram' => ['url' => $cleanSocial('social_instagram'), 'icon' => 'fab fa-instagram', 'label' => 'Instagram', 'class' => 'instagram'],
                'youtube' => ['url' => $cleanSocial('social_youtube'), 'icon' => 'fab fa-youtube', 'label' => 'YouTube', 'class' => 'youtube'],
            ];
            $customSocialUrl = $cleanSocial('social_custom_url');
            $customSocialLabel = getSetting('social_custom_label', 'Official Blog / Community');
            $hasAnySocial = $customSocialUrl !== '' || !empty(array_filter(array_column($socialLinks, 'url')));
            ?>
            <div>
                <div class="contact-glass-card">
                    <h2 class="nh-mb-28 nh-ff-heading nh-d-flex nh-ai-center nh-gap-12 nh-fs-20 nh-fw-700 nh-c-text">
                        <i class="fas fa-info-circle nh-c-accent"></i> Contact Information
                    </h2>
                    
                    <div class="contact-info-list nh-d-flex nh-flex-col nh-gap-24">
                        <div class="info-item nh-d-flex nh-gap-16 nh-ai-start">
                            <div class="info-icon-box" style="background: rgba(108, 99, 255, 0.1); color: var(--primary);">
                                <i class="fas fa-envelope"></i>
                            </div>
                            <div class="info-content">
                                <div class="info-title">Email Address</div>
                                <div class="info-text nh-c-sec nh-fs-14">
                                    <a href="mailto:<?= e($contactEmail) ?>" class="contact-info-link nh-c-sec nh-td-none"><?= e($contactEmail) ?></a>
                                </div>
                            </div>
                        </div>

                        <?php if (!empty($contactPhone)): ?>
                        <div class="info-item nh-d-flex nh-gap-16 nh-ai-start">
                            <div class="info-icon-box" style="background: rgba(16, 185, 129, 0.1); color: #10b981;">
                                <i class="fas fa-phone-alt"></i>
                            </div>
                            <div class="info-content">
                                <div class="info-title">Phone Helpline</div>
                                <div class="info-text nh-c-sec nh-fs-14">
                                    <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $contactPhone)) ?>" class="contact-info-link nh-c-sec nh-td-none"><?= e($contactPhone) ?></a>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>

                        
                        <div class="info-item nh-d-flex nh-gap-16 nh-ai-start">
                            <div class="info-icon-box" style="background: rgba(99, 102, 241, 0.1); color: #6366f1;">
                                <i class="fas fa-map-marker-alt"></i>
                            </div>
                            <div class="info-content">
                                <div class="info-title">Office Address</div>
                                <div class="info-text nh-c-sec nh-fs-14 nh-lh-15"><?= nl2br(e($contactAddress)) ?></div>
                            </div>
                        </div>
                        
                        <div class="info-item nh-d-flex nh-gap-16 nh-ai-start">
                            <div class="info-icon-box" style="background: rgba(0, 217, 165, 0.1); color: var(--accent);">
                                <i class="fas fa-clock"></i>
                            </div>
                            <div class="info-content">
                                <div class="info-title">Working Hours</div>
                                <div class="info-text nh-c-sec nh-fs-14"><?= e($contactWorkingHours) ?></div>
                            </div>
                        </div>
                        
                        <div class="info-item nh-d-flex nh-gap-16 nh-ai-start">
                            <div class="info-icon-box" style="background: rgba(139, 92, 246, 0.1); color: #8b5cf6;">
                                <i class="fas fa-question-circle"></i>
                            </div>
                            <div class="info-content">
                                <div class="info-title">Quick Answers</div>
                                <div class="info-text nh-c-sec nh-fs-14">Check out our dynamic <a href="<?= url('/faqs') ?>" class="nh-c-primary nh-fw-700 nh-td-under">FAQ Page</a> first for instant help!</div>
                            </div>
                        </div>
                    </div>
                    
                    <?php if ($hasAnySocial): ?>
                    <div style="margin-top: 32px; padding-top: 24px; border-top: 1px solid var(--border-color); text-align: center;">
                        <h3 class="nh-fw-700 nh-fs-15 nh-mb-16 nh-c-text">Connect with us</h3>
                        <div class="social-icon-grid nh-d-flex nh-jc-center nh-gap-14 nh-flex-wrap">
                            <?php foreach ($socialLinks as $soc): ?>
                                <?php if (!empty($soc['url'])): ?>
                                    <a href="<?= e($soc['url']) ?>" target="_blank" rel="noopener noreferrer" class="social-circle-btn <?= e($soc['class']) ?>" aria-label="Visit <?= e($soc['label']) ?>" title="<?= e($soc['label']) ?>"><i class="<?= e($soc['icon']) ?>" aria-hidden="true"></i></a>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <?php if (!empty($customSocialUrl)): ?>
                                <a href="<?= e($customSocialUrl) ?>" target="_blank" rel="noopener noreferrer" class="social-circle-btn custom nh-bg-primary nh-c-white" aria-label="<?= e($customSocialLabel) ?>" title="<?= e($customSocialLabel) ?>"><i class="fas fa-link" aria-hidden="true"></i></a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Office Location Vector / Live Map -->
                <div class="map-container-card" style="margin-top: 30px;">
                    <div class="nh-p-16-20 nh-bb-border nh-d-flex nh-ai-center nh-jc-between">
                        <div class="nh-d-flex nh-ai-center nh-gap-8">
                            <i class="fas fa-map-marked-alt nh-c-primary"></i>
                            <span class="nh-fw-700 nh-fs-14 nh-c-text">Office Location Map</span>
                        </div>
                        <a href="https://maps.google.com/?q=<?= urlencode($contactAddress) ?>" target="_blank" rel="noopener noreferrer" class="nh-fs-12 nh-c-primary nh-fw-600 nh-td-none nh-d-iflex nh-ai-center nh-gap-4">
                            Open in Maps <i class="fas fa-external-link-alt nh-fs-10"></i>
                        </a>
                    </div>
                    <div class="simulated-map-container" style="position:relative; width:100%; height:250px; overflow:hidden; background: var(--bg-input);">
                        <?php
                        $safeMapEmbedSrc = '';
                        if (!empty($contactMapEmbed)) {
                            $candidateSrc = trim((string)$contactMapEmbed);
                            if (str_contains($candidateSrc, '<iframe') && preg_match('/\bsrc\s*=\s*["\']([^"\']+)["\']/i', $candidateSrc, $m)) {
                                $candidateSrc = trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
                            }
                            $parts = parse_url($candidateSrc);
                            $host = strtolower($parts['host'] ?? '');
                            $scheme = strtolower($parts['scheme'] ?? '');
                            $allowedMapHosts = ['maps.google.com', 'www.google.com', 'google.com', 'www.openstreetmap.org', 'openstreetmap.org', 'www.bing.com'];
                            if ($scheme === 'https' && in_array($host, $allowedMapHosts, true)) {
                                $safeMapEmbedSrc = $candidateSrc;
                            }
                        }
                        if ($safeMapEmbedSrc === '') {
                            $safeMapEmbedSrc = 'https://maps.google.com/maps?q=' . urlencode($contactAddress) . '&t=&z=14&ie=UTF8&iwloc=&output=embed';
                        }
                        ?>
                        <div id="contactMapFacade" style="width:100%; height:100%; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:20px; text-align:center; background: radial-gradient(circle at 30% 20%, rgba(108,99,255,0.12), transparent 60%), var(--bg-input); gap:10px;">
                            <div style="width:46px; height:46px; border-radius:12px; background:rgba(108,99,255,0.14); color:var(--primary); display:flex; align-items:center; justify-content:center; font-size:20px;">
                                <i class="fas fa-map-marked-alt"></i>
                            </div>
                            <div class="nh-fw-700 nh-fs-14 nh-c-text">Interactive Office Map</div>
                            <div class="nh-maxw-290" style="font-size:12px; color:var(--text-secondary); line-height:1.45"><?= e($contactAddress) ?></div>
                            <?php if (!empty($contactMapCoords)): ?>
                            <div class="nh-fs-11 nh-ff-mono nh-c-muted"><?= e($contactMapCoords) ?></div>
                            <?php endif; ?>
                            <button type="button" id="loadInteractiveMapBtn" class="btn btn-primary btn-sm" data-map-src="<?= e($safeMapEmbedSrc) ?>" style="margin-top:4px; border-radius:8px; padding:7px 14px; font-size:12.5px; font-weight:600; cursor:pointer;">
                                <i class="fas fa-map-pin nh-mr-6"></i>Load Interactive Map
                            </button>
                        </div>
                        <script nonce="<?= cspNonce() ?>">
                        (function() {
                            const btn = document.getElementById('loadInteractiveMapBtn');
                            const container = btn ? btn.closest('.simulated-map-container') : null;
                            if (!btn || !container) return;
                            btn.addEventListener('click', function() {
                                const src = btn.getAttribute('data-map-src');
                                if (!src) return;
                                const iframe = document.createElement('iframe');
                                iframe.src = src;
                                iframe.width = '100%';
                                iframe.height = '100%';
                                iframe.style.border = '0';
                                iframe.style.filter = 'contrast(1.02)';
                                iframe.setAttribute('allowfullscreen', '');
                                iframe.setAttribute('loading', 'lazy');
                                iframe.setAttribute('referrerpolicy', 'no-referrer-when-downgrade');
                                iframe.setAttribute('sandbox', 'allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox');
                                iframe.title = 'Office Location Map';
                                container.innerHTML = '';
                                container.appendChild(iframe);
                            });
                        })();
                        </script>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ContactPage JSON-LD Schema (SEO Best Practice) -->
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "ContactPage",
  "mainEntity": {
    "@type": "Organization",
    "name": "<?= e(getSetting('site_name', APP_NAME)) ?>",
    "url": "<?= url('/') ?>",
    "logo": "<?= e(!empty(getSetting('site_logo')) ? getSettingMediaUrl(getSetting('site_logo')) : asset('images/og-share.webp')) ?>",
    "contactPoint": {
      "@type": "ContactPoint",
      "contactType": "customer support",
      "email": "<?= e($contactEmail) ?>",
      "telephone": "<?= e($contactPhone) ?>",
      "hoursAvailable": "<?= e($contactWorkingHours) ?>"
    }
  }
}
</script>
