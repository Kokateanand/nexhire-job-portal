<?php
/**
 * NexHire - Floating Contact Action Widget
 * Provides instant multi-channel access (Contact Form, Email, WhatsApp, Phone, Help/FAQs)
 * Full WCAG 2.1 AA accessibility (keyboard trap, Esc dismiss, screen reader labels)
 */
$floatingContactEmail = function_exists('siteSupportEmail') ? siteSupportEmail() : getSetting('contact_email', getSetting('site_email', 'support@example.com'));
$floatingContactPhone = trim((string) getSetting('contact_phone', getSetting('site_phone', '')));
$floatingContactWhatsapp = preg_replace('/[^\d]/', '', $floatingContactPhone);
$floatingContactHours = getSetting('contact_working_hours', 'Mon - Fri: 9:00 AM - 6:00 PM (IST)');

// Central PageContext guard: Enforce allowed contexts (public, user, recruiter; NEVER admin, auth, print)
if (function_exists('canShowWidget') && !canShowWidget('floating_contact')) {
    return;
}
?>
<aside class="floating-contact-wrapper" id="floatingContactWrapper" aria-label="Support & Contact Options">
    <!-- Quick Contact Speed-Dial Popover Menu -->
    <div class="floating-contact-menu" id="floatingContactMenu" role="dialog" aria-labelledby="floatingContactMenuTitle" aria-modal="false" aria-hidden="true">
        <div class="floating-contact-header">
            <div class="floating-contact-header-text">
                <h3 id="floatingContactMenuTitle" class="floating-contact-title">Need Help?</h3>
                <p class="floating-contact-subtitle">Get in touch with our team</p>
            </div>
            <button type="button" class="floating-contact-close-btn" id="floatingContactCloseBtn" aria-label="Close contact options">
                <i class="fas fa-times" aria-hidden="true"></i>
            </button>
        </div>

        <div class="floating-contact-body" role="menu">
            <!-- Channel 1: Contact Inquiry Form -->
            <a href="<?= url('/contact') ?>" class="floating-contact-item" id="floatingContactFormLink" role="menuitem">
                <div class="floating-contact-icon-box icon-box-mail">
                    <i class="fas fa-paper-plane" aria-hidden="true"></i>
                </div>
                <div class="floating-contact-item-info">
                    <span class="floating-contact-item-title">Send a Message</span>
                    <span class="floating-contact-item-desc">Inquiry form with instant tracking</span>
                </div>
                <i class="fas fa-chevron-right floating-contact-arrow" aria-hidden="true"></i>
            </a>

            <!-- Channel 2: Email Support -->
            <a href="mailto:<?= e($floatingContactEmail) ?>" class="floating-contact-item" id="floatingContactEmailLink" role="menuitem">
                <div class="floating-contact-icon-box icon-box-email">
                    <i class="fas fa-envelope" aria-hidden="true"></i>
                </div>
                <div class="floating-contact-item-info">
                    <span class="floating-contact-item-title">Email Support</span>
                    <span class="floating-contact-item-desc"><?= e($floatingContactEmail) ?></span>
                </div>
                <i class="fas fa-chevron-right floating-contact-arrow" aria-hidden="true"></i>
            </a>

            <?php if (!empty($floatingContactWhatsapp)): ?>
            <!-- Channel 3: WhatsApp Direct Chat -->
            <a href="https://wa.me/<?= e($floatingContactWhatsapp) ?>?text=<?= urlencode('Hello ' . (function_exists('siteBrandName') ? siteBrandName() : 'Team') . ' Team, I would like to inquire about your hiring platform.') ?>" target="_blank" rel="noopener noreferrer" class="floating-contact-item" id="floatingContactWhatsappLink" role="menuitem">
                <div class="floating-contact-icon-box icon-box-whatsapp">
                    <i class="fab fa-whatsapp" aria-hidden="true"></i>
                </div>
                <div class="floating-contact-item-info">
                    <span class="floating-contact-item-title">WhatsApp Chat</span>
                    <span class="floating-contact-item-desc">Fast response for urgent queries</span>
                </div>
                <i class="fas fa-external-link-alt floating-contact-arrow nh-fs-11" aria-hidden="true"></i>
            </a>
            <?php endif; ?>

            <?php if (!empty($floatingContactPhone)): ?>
            <!-- Channel 4: Direct Phone Call -->
            <a href="tel:<?= e(preg_replace('/[^\d+]/', '', $floatingContactPhone)) ?>" class="floating-contact-item" id="floatingContactPhoneLink" role="menuitem">
                <div class="floating-contact-icon-box icon-box-phone">
                    <i class="fas fa-phone-alt" aria-hidden="true"></i>
                </div>
                <div class="floating-contact-item-info">
                    <span class="floating-contact-item-title">Call Helpline</span>
                    <span class="floating-contact-item-desc"><?= e($floatingContactPhone) ?></span>
                </div>
                <i class="fas fa-chevron-right floating-contact-arrow" aria-hidden="true"></i>
            </a>
            <?php endif; ?>

            <!-- Channel 5: FAQs & Knowledge Base -->
            <a href="<?= url('/faqs') ?>" class="floating-contact-item" id="floatingContactFaqLink" role="menuitem">
                <div class="floating-contact-icon-box icon-box-faq">
                    <i class="fas fa-question-circle" aria-hidden="true"></i>
                </div>
                <div class="floating-contact-item-info">
                    <span class="floating-contact-item-title">Knowledge Base</span>
                    <span class="floating-contact-item-desc">Search answers to common questions</span>
                </div>
                <i class="fas fa-chevron-right floating-contact-arrow" aria-hidden="true"></i>
            </a>
        </div>

        <div class="floating-contact-footer">
            <span class="floating-contact-hours">
                <i class="far fa-clock" aria-hidden="true"></i> <?= e($floatingContactHours) ?>
            </span>
        </div>
    </div>

    <!-- Floating Action Trigger Button -->
    <button type="button" 
            class="floating-contact-btn" 
            id="floatingContactBtn" 
            aria-haspopup="dialog" 
            aria-expanded="false" 
            aria-controls="floatingContactMenu"
            aria-label="Contact Us - Open contact and support menu"
            title="Contact Support">
        <span class="floating-contact-pulse-ring" aria-hidden="true"></span>
        <span class="floating-contact-btn-icon" aria-hidden="true">
            <i class="fas fa-headset icon-contact-default"></i>
            <i class="fas fa-times icon-contact-close"></i>
        </span>
        <span class="floating-contact-btn-label">Contact Us</span>
    </button>
</aside>
